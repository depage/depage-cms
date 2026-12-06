<?php

namespace Depage\WebSocket\JsTree;

class Application implements \Wrench\Application\DataHandlerInterface,
    \Wrench\Application\ConnectionHandlerInterface
{
    // {{{ variables
    private $clients = [];
    private $deltaUpdates = [];
    protected $log;
    protected $defaults = array(
        "db" => null,
        "auth" => null,
        'env' => "development",
        'timezone' => "UTC",
    );
    protected $options = null;
    protected $pdo = null;
    // }}}

    // {{{ __construct
    function __construct() {
        $conf = new \Depage\Config\Config();
        $conf->readConfig(\Depage\Depage\Runner::getConfigPath());
        $this->options = $conf->getFromDefaults($this->defaults);

        $this->log = \Depage\Log\LogFactory::factory([], "websocket-jstree");

        // get database instance
        $this->pdo = new \Depage\Db\Pdo (
            $this->options->db->dsn, // dsn
            $this->options->db->user, // user
            $this->options->db->password, // password
            array(
                'prefix' => $this->options->db->prefix, // database prefix
            )
        );

        /* get auth object
        $this->auth = \Depage\Auth\Auth::factory(
            $this->pdo, // db_pdo
            $this->options->auth->realm, // auth realm
            DEPAGE_BASE, // domain
            $this->options->auth->method // method
        ); */
    }
    // }}}
    // {{{ onConnect
    public function onConnect(\Wrench\Connection $client): void
    {
    }
    // }}}
    // {{{ onDisconnect
    public function onDisconnect(\Wrench\Connection $client): void
    {
        foreach ($this->clients as $cid => $clients) {
            $this->unsubscribe($client, $cid);
        }
    }
    // }}}
    // {{{ onData
    public function onData(string $data, \Wrench\Connection $client):void
    {
        $data = json_decode($data);
        if (!$data) return;

        if ($data->action == "subscribe") {
            $this->subscribe($client, $data->projectName, $data->docId);
        } else if ($data->action == "unsubscribe") {
            $this->unsubscribe($client, "{$data->projectName}_{$data->docId}");
        } else if ($data->action == "forwandDeltaUpdate") {
            unset($data->action);

            $forwardData = json_encode($data);
            $cid = "{$data->projectName}_{$data->docId}";

            if (!empty($this->clients[$cid])) {
                // send to clients
                foreach ($this->clients[$cid] as $client) {
                    try {
                        $client->send($forwardData);
                    } catch (\Wrench\Exception\SocketException | \Wrench\Exception\ConnectionException $e) {
                        $this->onDisconnect($client);
                    }
                }
            }
        }
    }
    // }}}
    // {{{ subscribe()
    /**
     * @brief subscribe
     *
     * @param mixed $client
     * @return void
     **/
    protected function subscribe($client, $projectName, $docId)
    {
        $cid = "{$projectName}_{$docId}";

        if (empty($this->clients[$cid])) {
            $this->log->debug("Subscribing client {$client->getId()} to {$cid}");
            //error_log("Creating new deltaUpdates for $cid");
            $this->clients[$cid] = [];
            $prefix = "{$this->pdo->prefix}_proj_{$projectName}";

            // get cache options from config
            $dp = new \Depage\Depage\Runner();
            $xmldbCache = \Depage\Cache\Cache::factory($prefix, array(
                'disposition' => $dp->conf->cache->xmldb->disposition,
                'host' => $dp->conf->cache->xmldb->host,
            ));

            $project = \Depage\Cms\Project::loadByName($this->pdo, $xmldbCache, $projectName);
            $xmldb = $project->getXmlDb();

            $this->deltaUpdates[$cid] = new \Depage\WebSocket\JsTree\DeltaUpdates($prefix, $this->pdo, $xmldb, $docId, $project);
        }

        $this->clients[$cid][$client->getId()] = $client;
    }
    // }}}
    // {{{ unsubscribe()
    /**
     * @brief unsubscribe
     *
     * @param mixed $
     * @return void
     **/
    protected function unsubscribe($client, $cid)
    {
        $id = $client->getId();
        if (isset($this->clients[$cid][$id])) {
            $this->log->debug("Unsubscribing client {$client->getId()} from {$cid}");
            unset($this->clients[$cid][$id]);

            if (empty($this->clients[$cid])) {
                unset($this->clients[$cid]);
                unset($this->deltaUpdates[$cid]);
            }
        }
    }
    // }}}
}

// vim:set ft=php sw=4 sts=4 fdm=marker et :
