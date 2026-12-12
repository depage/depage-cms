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

        // the url is transformed://doc/<docId>/<lang>/<subtype>. the first
        // segment is a fixed marker, so the parts are unambiguous even when
        // the document id is a name like 'pages'
        $url = parse_url($path);
        $path = ltrim($url['path'] ?? '', "/");
        if (str_starts_with($path, 'doc/')) {
            $path = substr($path, 4);
        }

        $parts = explode("/", $path);
        $docId = $parts[0] ?? '';
        $lang = $parts[1] ?? '';
        $subtype = $parts[2] ?? '';

        // markers for empty arguments, see dp:transformDoc()
        if ($lang === 'none') {
            $lang = '';
        }
        if ($subtype === 'none') {
            $subtype = '';
        }

        // libxslt caches document() by the literal url for the whole transform
        // run. logging every url shows whether the page and one of its
        // subdocuments resolve to the same url and therefore share that cache,
        // which would hand one of them the other's document.
        if (isset($this->transformer)) {
            $this->transformer->traceStream(
                "transformed stream: url='{$path}' docId='{$docId}' lang='{$lang}' subtype='" . ($subtype === "" ? "_" : $subtype) . "'"
            );
        }

        // an empty document id cannot be transformed; answer with an empty
        // document so callers get an empty node-set instead of an error
        if ($docId === '' || $docId === 'empty') {
            $doc = new \DOMDocument();
            $doc->appendChild($doc->createElement("document"));
            $this->data = $doc->saveXML();

            return true;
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
