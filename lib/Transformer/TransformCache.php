<?php

namespace Depage\Transformer;

class TransformCache
{
    // {{{ variables
    protected $pdo;
    protected $projectName;
    protected $cache;
    protected $tableName;

    // {{{ traces
    /**
     * whether the cache lifecycle is traced
     *
     * set with DEPAGE_TRANSFORM_TRACE=1, the same switch the transformer uses.
     * the traces show which transform entries are invalidated, created and
     * served from cache, which is needed to find out why a page keeps a stale
     * render after the page tree changed.
     *
     * @var bool
     */
    protected $traces = false;
    // }}}

    // {{{ __construct()
    /**
     * @brief __construct
     *
     * @param mixed $pdo
     * @param string $projectName
     * @return void
     **/
    public function __construct($pdo, $projectName)
    {
        $this->pdo = $pdo;
        $this->projectName = $projectName;
        $this->cache = \Depage\Cache\Cache::factory("transform/{$this->projectName}");
        $this->tableName = $this->pdo->prefix . "_proj_" . $this->projectName . "_transform_used_docs";

        $this->traces = getenv("DEPAGE_TRANSFORM_TRACE") === "1";
    }
    // }}}
    // {{{ trace()
    /**
     * @brief trace
     *
     * writes a cache trace line when DEPAGE_TRANSFORM_TRACE=1 is set.
     *
     * @param string $message
     *
     * @return null
     */
    protected function trace($message)
    {
        if (!$this->traces) {
            return;
        }

        // the cache and the transformer trace to the same file, so one
        // request reads as a single timeline in logs/transform-trace.log
        \Depage\Log\LogFactory::traceLogger()->debug("depage-transform-cache: " . $message);
    }
    // }}}
    // {{{ exists()
    /**
     * @brief exists
     *
     * @param int $docId
     * @param string $templateName
     * @param string $subId
     * @return void
     **/
    public function exist($docId, $templateName, $subId = "default"):bool
    {
        $query = $this->pdo->prepare("SELECT COUNT(transformId) FROM {$this->tableName} WHERE docId = ? AND template = ?;");
        $query->execute([
            $docId,
            $templateName,
        ]);

        if ($query->fetchColumn() == 0) {
            return false;
        }

        $cachePath = $this->getCachePathFor($docId, $templateName, $subId);

        return $this->cache->exist($cachePath);
    }
    // }}}
    // {{{ get()
    /**
     * @brief get
     *
     * @param int $docId
     * @param string $templateName
     * @param string $subId
     * @return void
     **/
    public function get($docId, $templateName, $subId = "default"):mixed
    {
        $cachePath = $this->getCachePathFor($docId, $templateName, $subId);

        return $this->cache->getFile($cachePath);
    }
    // }}}
    // {{{ set()
    /**
     * @brief set
     *
     * @param int $docId
     * @param array $usedDocuments
     * @param string $content
     * @param string $templateName
     * @param string $subId
     * @return void
     **/
    public function set($docId, $usedDocuments, $content, $templateName, $subId = "default"):void
    {
        $usedDocuments[] = $docId;
        $cachePath = $this->getCachePathFor($docId, $templateName, $subId);

        $this->trace(
            "set: transformId={$docId} template='{$templateName}' subId='{$subId}' deps=[" . implode(",", $usedDocuments) . "]"
                . " bytes=" . strlen((string) $content)
        );

        $this->cache->setFile($cachePath, $content);

        $query = $this->pdo->prepare("INSERT IGNORE INTO {$this->tableName} (transformId, docId, template) VALUES (?, ?, ?);");

        foreach ($usedDocuments as $id) {
            $query->execute([
                $docId,
                $id,
                $templateName,
            ]);
        }
    }
    // }}}
    // {{{ delete()
    /**
     * @brief delete
     *
     * @param int $docId
     * @param string $templateName
     * @param string $subId
     * @return bool
     **/
    protected function delete($docId, $templateName, $subId = "")
    {
        $cachePath = $this->getCachePathFor($docId, $templateName, $subId);

        return $this->cache->delete($cachePath);
    }
    // }}}
    // {{{ getUsedFor()
    /**
     * @brief getUsedFor
     *
     * @param int $docId
     * @param string $templateName
     * @return array
     **/
    public function getUsedFor($docId, $templateName):array
    {
        $query = $this->pdo->prepare("SELECT DISTINCT docId FROM {$this->tableName} WHERE transformId = ? AND template LIKE ?");
        $query->execute([
            $docId,
            $templateName . "%",
        ]);

        return $query->fetchAll(\PDO::FETCH_COLUMN, 0);
    }
    // }}}
    // {{{ clearFor()
    /**
     * @brief clearFor
     *
     * @param int $docId
     * @param string $templateName
     * @param string $subId
     * @return void
     **/
    public function clearFor($docId, $templateName, $subId = ""):void
    {
        $query = $this->pdo->prepare("SELECT DISTINCT transformId, template FROM {$this->tableName} WHERE docId = ? AND template LIKE ?");
        $query->execute([
            $docId,
            $templateName . "%",
        ]);
        $deleteQuery = $this->pdo->prepare("DELETE FROM {$this->tableName} WHERE transformId = ? AND template = ?");

        $matched = [];
        while ($result = $query->fetchObject()) {
            $matched[] = $result->transformId . "/" . $result->template;
            $deleteQuery->execute([
                $result->transformId,
                $result->template,
            ]);
            $this->delete($result->transformId, $result->template, $subId);
        }

        // the matched list shows which transforms were invalidated for a
        // changed document. an empty list means the dependency was not
        // recorded when the transform was cached, which is why a page keeps
        // its stale render after the page tree changed.
        $this->trace(
            "clearFor: docId={$docId} template LIKE '{$templateName}%' subId='{$subId}' matched=" . count($matched)
                . " [" . implode(", ", $matched) . "]"
        );
    }
    // }}}
    // {{{ clearAll()
    /**
     * @brief clearAll
     *
     * @return bool
     **/
    public function clearAll()
    {
        $deleteQuery = $this->pdo->prepare("TRUNCATE {$this->tableName};");
        $deleteQuery->execute();

        return $this->cache->clear();
    }
    // }}}
    // {{{ getCachePathFor()
    /**
     * @brief getCachePathFor
     *
     * @param int $docId
     * @param string $templateName
     * @param string $subId
     * @return string
     **/
    protected function getCachePathFor($docId, $templateName, $subId = "default"):string
    {
        return "$templateName/$docId/$subId";
    }
    // }}}
}

/* vim:set ft=php sw=4 sts=4 fdm=marker et : */
