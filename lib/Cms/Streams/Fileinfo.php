<?php

namespace Depage\Cms\Streams;

/**
 * fileinfo:// stream
 *
 * exposes the file info of a library reference as an xml document, so that
 * templates can read it with document('fileinfo://…') instead of calling
 * dp:fileinfo(). the php callback variant returns a DOMDocument from a php
 * function, and on some libxml2 builds libxslt crashes while evaluating an
 * xpath expression over such a document (php_dom_xpath_callback_dispatch,
 * null pointer dereference). a document() load goes through libxslt's normal
 * entity loading path and returns a regular node-set.
 *
 * the url carries the reference and the extended flag:
 *
 *     fileinfo://<urlencoded libref or libid>/<extended>
 *
 * document() caches its results per url for the lifetime of a transform, so
 * repeated lookups of the same reference are only resolved once.
 */
class Fileinfo extends Base
{
    protected static $parameters = [];

    // {{{ stream_open()
    public function stream_open($path, $mode, $options, &$opened_path)
    {
        $this->init();

        // the url is fileinfo://ref/<libref or libid>. the first segment is a
        // fixed marker, so the reference is always the whole remaining path
        // and never has to be parsed for delimiters. it may therefore contain
        // slashes and, as in 'libref://folder/file.jpg', a scheme of its own.
        $url = parse_url($path);
        $path = ltrim($url['path'] ?? '', "/");
        if (str_starts_with($path, 'ref/')) {
            $path = substr($path, 4);
        }

        // the marker for an empty reference, see dp:fileinfo()
        if ($path === '' || $path === 'empty') {
            $doc = new \DOMDocument();
            $node = $doc->createElement("file");
            $node->setAttribute("exists", "false");
            $doc->appendChild($node);
            $this->data = $doc->saveXML();

            return true;
        }

        $doc = $this->funcClass->fileinfo($path);
        $this->data = $doc->saveXML();

        return true;
    }
    // }}}
}

/* vim:set ft=php sw=4 sts=4 fdm=marker et : */
