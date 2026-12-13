<?php

namespace Depage\Cms\Streams;

class Pageref extends Base {
    protected static $parameters = [];

    // {{{ stream_open()
    public function stream_open($path, $mode, $options, &$opened_path)
    {
        $this->init();

        $url = parse_url($path);
        $path = $url['path'] ?? "";
        $parts = explode("/", $path);

        $pageId = $url['host'] ?? "";
        // the language is resolved from the running transform's context when
        // the url does not name one, so a nested subdocument keeps its own
        // language instead of the transformer's last one.
        $lang = isset($parts[1]) && $parts[1] !== "" ? $parts[1] : null;
        $absolute = isset($parts[2]) ? $parts[2] : "";

        $this->data = '<return>' . htmlspecialchars($this->funcClass->getPageRef($pageId, $lang, $absolute)) . '</return>';

        return true;
    }
    // }}}
}

/* vim:set ft=php sw=4 sts=4 fdm=marker et : */
