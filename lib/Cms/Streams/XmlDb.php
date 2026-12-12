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
        $cacheKey = $docName . "\0" . $xpath;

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

                // only add status attributes when transforming main page document
                if ($this->transformer->currentSubtype == "") {
                    $xmlnav->addStatusAttributes($xmlnav->getPageXml(), $this->transformer->currentPath);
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
