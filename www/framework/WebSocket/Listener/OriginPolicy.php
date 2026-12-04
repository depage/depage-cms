<?php

namespace Depage\WebSocket\Listener;

/**
 * @brief Origin policy with support for exempt endpoints
 *
 * Endpoints that are used by monitoring tools rather than by browsers can be
 * excluded from the origin check, e.g. to allow monit to check the websocket
 * server with an arbitrary origin.
 */
class OriginPolicy extends \Wrench\Listener\OriginPolicy
{
    /**
     * @brief Paths (without leading slash) that bypass the origin check
     *
     * @var array
     */
    protected $excludedPaths = [];

    // {{{ __construct
    /**
     * @brief __construct
     *
     * @param array $allowed
     * @param array $excludedPaths
     **/
    public function __construct(array $allowed, array $excludedPaths = [])
    {
        parent::__construct($allowed);

        $this->excludedPaths = array_map(fn($path) => trim($path, '/'), $excludedPaths);
    }
    // }}}
    // {{{ onHandshakeRequest
    public function onHandshakeRequest(
        \Wrench\Connection $connection,
        string $path,
        string $origin,
        string $key,
        array $extensions
    ): void {
        if (in_array(trim($path, '/'), $this->excludedPaths, true)) {
            return;
        }

        if (!$this->isAllowed($origin)) {
            $connection->close(\Wrench\Protocol\Protocol::CLOSE_NORMAL, 'Not allowed origin during handshake request');
        }
    }
    // }}}
}

// vim:set ft=php sw=4 sts=4 fdm=marker et :
