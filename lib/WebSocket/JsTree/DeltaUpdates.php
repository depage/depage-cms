<?php

namespace Depage\WebSocket\JsTree;

class DeltaUpdates {
    // clients will update themselves about every 3 seconds maximum. retain enough updates to update partially.
    // if we estimate 10 updates per second, then retain at least 30 updates. some buffer on top and we should be good.
    const MAX_UPDATES_BEFORE_RELOAD = 50;

    // {{{ variables
    protected $table_name;
    protected $pdo;
    protected $xmldb;
    protected $doc_id;
    protected $project;
    protected $seq_nr;
    protected $log;
    // }}}

    public function __construct($table_prefix, $pdo, $xmldb, $doc_id, $project, $seq_nr = -1)
    {
        $this->table_name = $table_prefix . "_xmldeltaupdates";
        $this->pdo = $pdo;
        $this->xmldb = $xmldb;
        $this->doc_id = (int)$doc_id;
        $this->project = $project;

        $this->log = \Depage\Log\LogFactory::factory([], "websocket-jstree");

        $this->seq_nr = (int) $seq_nr;
        if ($this->seq_nr == -1) {
            $this->seq_nr = $this->currentChangeNumber();
        }
    }

    public function currentChangeNumber()
    {
        $query = $this->pdo->prepare("SELECT MAX(id) AS id FROM " . $this->table_name . " WHERE doc_id = ?");
        if ($query->execute(array($this->doc_id)))
            if ($row = $query->fetch())
                return (int)$row["id"];

        return -1;
    }

    public function recordChange($parent_id)
    {
        $query = $this->pdo->prepare("INSERT INTO " . $this->table_name . " (node_id, doc_id) VALUES (?, ?)");
        $query->execute(array((int)$parent_id, $this->doc_id));
    }

    public function discardOldChanges()
    {
        $delete_query = $this->pdo->prepare("DELETE FROM " . $this->table_name . " WHERE id < ? AND doc_id = ?");
        $delete_query->execute([
            (int)$this->seq_nr,
            $this->doc_id],
        );
    }

    private function changedParentIds()
    {
        $parent_ids = array();

        $query = $this->pdo->prepare("SELECT id, node_id FROM " . $this->table_name . " WHERE id > ? AND doc_id = ? ORDER BY id ASC");
        if ($query->execute(array($this->seq_nr, $this->doc_id))) {
            while ($row = $query->fetch()) {
                $node_id = (int) $row["node_id"];
                if (!in_array($node_id, $parent_ids))
                    $parent_ids[] = $node_id;

                // set seq_nr to seq_nr of processed change
                $this->seq_nr = $row["id"];
            }
        }

        return $parent_ids;
    }

    // returns an associative array of parent node id keys and children node values, that where involved in a recent change
    public function changedNodes()
    {
        $changed_nodes = array();

        if ($doc = $this->xmldb->getDoc($this->doc_id)) {
            // do a partial update with only immediate children by default
            $initial_seq_nr = $this->seq_nr;
            $parent_ids = $this->changedParentIds();

            // very unlikely case that more delta updates happened than will be retained in db. reload whole document
            if ($this->seq_nr - $initial_seq_nr > self::MAX_UPDATES_BEFORE_RELOAD) {
                $doc_info = $doc->getDocInfo();
                $parent_ids = array($doc_info->rootid);
            }

            $changed_nodes = array();
            foreach ($parent_ids as $parent_id) {
                try {
                    $changed_nodes[$parent_id] = $doc->getSubdocByNodeId($parent_id, true);
                } catch (\Depage\XmlDb\Exceptions\XmlDbException $e) {
                    // ignore update
                }
            }
        }

        return $changed_nodes;
    }

    public function encodedDeltaUpdate()
    {
        $changed_nodes = $this->changedNodes();
        if (empty($changed_nodes)) {
            return "";
        }

        $result = array(
            'action' => 'forwandDeltaUpdate',
            'nodes' => \Depage\Cms\JsTreeXmlToHtml::toHTML($changed_nodes, $this->project),
            'projectName' => $this->project->name,
            'docId' => $this->doc_id,
            'seqNr' => $this->seq_nr,
        );

        return new \Depage\Json\Json($result);
    }

    public function sendChangesTo($url = null)
    {
        if (empty($url)) {
            return;
        }

        // sending the delta update is only a notification: the change itself
        // is already recorded in the database, so a websocket problem must
        // never break the request that made the change. otherwise the
        // browser gets no answer at all and shows the tree in an old state
        // even though the node was saved.
        $client = null;
        try {
            $url = "$url/jstree";
            // a short socket timeout keeps a down or unreachable websocket
            // server from stalling the request that triggered the change
            $client = new \Wrench\Client($url, \DEPAGE_BASE, [
                "socket_options" => [
                    "timeout_connect" => 1,
                    "timeout_socket" => 1,
                ],
            ]);

            $connected = $client->connect();

            if ($connected) {
                $client->sendData($this->encodedDeltaUpdate());
            } else {
                $this->log->warning("Failed to connect to $url for sending delta update.");
            }
        } catch (\Throwable $e) {
            $this->log->error("Error sending delta update: " . $e->getMessage());
        }

        if ($client !== null) {
            try {
                $client->disconnect();
            } catch (\Throwable $e) {
                $this->log->error("Error disconnecting delta update client: " . $e->getMessage());
            }
        }

        // old changes are discarded even if the update could not be sent,
        // the clients that missed it reload their part of the tree when the
        // next update arrives
        $this->discardOldChanges();
    }
}
