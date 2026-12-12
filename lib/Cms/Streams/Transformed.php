<?php

namespace Depage\Cms\Streams;

/**
 * transformed:// stream
 *
 * exposes a transformed subdocument as an xml document, so that templates can
 * read it with document('transformed://…') instead of calling dp:transformDoc().
 *
 * the php callback variant returns a DOMDocument from a php function, and on
 * some libxml2 builds libxslt crashes while evaluating an xpath expression
 * over such a document (php_dom_xpath_callback_dispatch, null pointer
 * dereference). a document() load goes through libxslt's normal entity
 * loading path and returns a regular node-set.
 *
 * the url carries every argument that influences the result, so that
 * libxslt's per-url cache cannot return a document for the wrong subtype or
 * language:
 *
 *     transformed://<docId>/<lang>/<subtype>
 *
 * the preview type and the publish id are part of the transformer (and thus
 * of the transform cache key), not of the url.
 */
class Transformed extends Base
{
    protected static $parameters = [];

    // {{{ stream_open()
    public function stream_open($path, $mode, $options, &$opened_path)
    {
        $this->init();

        $url = parse_url($path);
        $docId = rawurldecode($url['host'] ?? '');
        $parts = explode("/", ltrim($url['path'] ?? '', "/"));
        $lang = rawurldecode($parts[0] ?? '');
        $subtype = rawurldecode($parts[1] ?? '');

        if ($docId === '') {
            return false;
        }

        $doc = $this->transformer->transformSubdoc($docId, $lang, $subtype);

        if (!$doc instanceof \DOMDocument) {
            return false;
        }

        $this->data = $doc->saveXML();

        return true;
    }
    // }}}
}

/* vim:set ft=php sw=4 sts=4 fdm=marker et : */
