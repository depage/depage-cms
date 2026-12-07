<?php

namespace Depage\WebSocket\Listener;

/**
 * @brief Connection manager that ignores the base path of the installation
 *
 * The client builds the websocket url from the base url of the installation,
 * e.g. wss://example.com/depage-cms/jstree. The reverse proxy that forwards
 * the upgrade to this server may keep that path, so the application is looked
 * up by the last path segment(s) instead of the whole path.
 *
 * Without a proxy in front, the path is the plain application name
 * ("jstree"), which is still found.
 */
class PathConnectionManager extends \Wrench\ConnectionManager
{
    /**
     * @brief strip the base path before looking up the application
     */
    public function getApplicationForPath(string $path): ?object
    {
        $path = trim($path, "/");

        // try the path as it is first, so a plain "jstree" keeps working
        $application = parent::getApplicationForPath($path);
        if ($application !== null) {
            return $application;
        }

        // remove the base path of the installation, e.g.
        // "depage-cms/jstree" -> "jstree"
        $basePath = $this->getBasePath();
        if ($basePath !== "" && strpos($path, $basePath . "/") === 0) {
            $path = substr($path, strlen($basePath) + 1);

            return parent::getApplicationForPath($path);
        }

        return null;
    }

    // {{{ getBasePath
    /**
     * @brief the base path of the installation without leading or trailing
     *        slashes, empty if the installation is at the domain root
     *
     * @return string
     */
    protected function getBasePath(): string
    {
        if (!defined("DEPAGE_BASE")) {
            return "";
        }

        $path = parse_url(\DEPAGE_BASE, PHP_URL_PATH);

        return trim((string) $path, "/");
    }
    // }}}
}

/* vim:set ft=php sw=4 sts=4 fdm=marker et : */
