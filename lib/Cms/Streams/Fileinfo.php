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

        $url = parse_url($path);
        $ref = rawurldecode($url['host'] ?? '');
        $parts = explode("/", ltrim($url['path'] ?? '', "/"));
        $extended = ($parts[0] ?? '') === 'false' ? "false" : "true";

        if ($ref === '') {
            return false;
        }

        $doc = $this->funcClass->fileinfo($ref, $extended);
        $this->data = $doc->saveXML();

        return true;
    }
    // }}}
}

/* vim:set ft=php sw=4 sts=4 fdm=marker et : */
