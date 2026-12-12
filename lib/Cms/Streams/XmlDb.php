<?php

namespace Depage\Cms\Streams;

class XmlDb extends Base
{
    protected static $parameters = [];
    protected $xmldb = null;

    // {{{ documents cache
    /**
     * documents that were already loaded through this stream
     *
     * a transform asks for the same xmldb document several times, e.g. the
     * pages document from dp:getPageNode() and from the navigation in the
     * templates. the xmldb document cache would still load and rebuild the
     * document on every request, and every load walks the tree and runs the
     * doctype handler, so the serialized result is kept for the lifetime of
     * the stream, which is the transform.
     *
     * the key contains the document name and the xpath, so a partial load
     * through getDocXmlXpath() is cached separately from the whole document.
     * the used documents are still registered on every open, so the
     * transform cache knows the dependencies.
     *
     * @var array
     */
    protected static $documents = [];
    // }}}

    // {{{ resetDocuments()
    /**
     * forgets the cached documents
     *
     * registered by the transformer before the streams are set up, so that
     * a new transform never sees documents from a previous one.
     *
     * @return null
     */
    public static function resetDocuments()
    {
        self::$documents = [];
    }
    // }}}

    // {{{ stream_open()
    public function stream_open($path, $mode, $options, &$opened_path)
    {
        $this->init();

        $url = parse_url($path);
        $docName = $url['host'] ?? '';
        $xpath = isset($url['path']) ? substr($url['path'], 1) : '';

        // the pages document is served in two variants and one request can need
        // both of them at the same time: the page transform reads it with the
        // @status the active url would carry, while a subdocument (nav, content,
        // teaser) only needs the tree and never reads @status. the variants are
        // cached separately so an un-statused copy loaded while running a
        // subdocument can never be served to the page transform, which has to
        // tell the active page from it. the variant follows the transform that
        // asks for the document, so templates do not need to change.
        $context = isset($this->funcClass) ? $this->funcClass->context() : null;
        $withStatus = false;
        $statusUrl = null;
        if ($docName === 'pages') {
            if ($context !== null) {
                if ($context->subtype === "_") {
                    $withStatus = true;
                    $statusUrl = $context->currentPath;
                }
            } else if (isset($this->transformer) && $this->transformer->currentSubtype == "") {
                // fallback for stream use outside a tracked transform
                $withStatus = true;
                $statusUrl = $this->transformer->currentPath;
            }
        }
        $cacheKey = $docName . "\0" . $xpath . "\0" . ($withStatus ? "status:" . $statusUrl : "raw");

        if (isset(self::$documents[$cacheKey])) {
            [, $serialized] = self::$documents[$cacheKey];

            if (isset($this->transformer)) {
                $this->transformer->addToUsedDocuments(self::$documents[$cacheKey][0]);
            }

            $this->data = $serialized;

            return true;
        }

        if (!empty($docName) && $docId = $this->xmldb->docExists($docName)) {
            if (!empty($xpath)) {
                $data = $this->xmldb->getDocXmlXpath($docName, $xpath);
            } else {
                $data = $this->xmldb->getDocXml($docName);
            }

            if (!$data) {
                return false;
            }

            if (isset($this->transformer)) {
                $this->transformer->addToUsedDocuments($docId);
            }

            // proj:pages_struct
            if ($data->documentElement->nodeName == "proj:pages_struct" && isset($this->transformer)) {
                // add status attributes for page tree
                $xmlnav = new \Depage\Cms\XmlNav();
                // the transformer may route html pages through php, in which
                // case the requested url (.php) differs from the stored one
                // (.html) and both have to be taken into account
                $xmlnav->routeHtmlThroughPhp = $this->transformer->routeHtmlThroughPhp;
                $xmlnav->setPageXml($data);

                // only the page transform (not a subdocument that is pulled in
                // during it) reads the @status attributes, so only that load
                // applies them. the cache key above keeps the two variants
                // apart, so a raw copy is never served where a statused one is
                // needed.
                if ($withStatus) {
                    $xmlnav->addStatusAttributes($xmlnav->getPageXml(), $statusUrl);
                }
            }
            $this->data = $data->saveXML();

            self::$documents[$cacheKey] = [$docId, $this->data];

            return true;
        } else {
            return false;
        }
    }
    // }}}
}

/* vim:set ft=php sw=4 sts=4 fdm=marker et : */
