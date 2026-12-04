<?php

namespace Depage\WebSocket\Monit;

/**
 * @brief Monit websocket health check
 *
 * Compatible with monit's "protocol websocket" check, which establishes a
 * connection, sends a masked ping and expects a pong, then sends a close frame
 * and expects a close frame back (see monit's src/protocols/websocket.c).
 *
 * The connection is intentionally left open in onConnect: the handshake
 * acknowledgement is followed by the ping/pong and close handshake which
 * Wrench handles in \Wrench\Connection::handlePayload(). Closing the socket
 * right after the handshake - like the plain health check does - makes monit
 * fail because it never receives the pong.
 *
 * Wrench replies to ping/pong and close frames by itself and does not forward
 * them to the application, so activity is tracked through the client data
 * event which is emitted for every frame read from the client.
 */
class Application implements \Wrench\Application\ConnectionHandlerInterface,
    \Wrench\Listener\ListenerInterface,
    \Wrench\Application\UpdateHandlerInterface
{
    // {{{ variables
    /**
     * @brief Seconds of inactivity after which a connection is closed
     */
    public const IDLE_TIMEOUT = 10;

    /**
     * @brief Connected clients keyed by connection id => [connection, last activity time]
     */
    protected $clients = [];
    // }}}

    // {{{ listen
    /**
     * @brief listen
     *
     * @param \Wrench\Server $server
     * @return void
     **/
    public function listen(\Wrench\Server $server): void
    {
        $server->addListener(\Wrench\Server::EVENT_CLIENT_DATA, [$this, 'onClientData']);
    }
    // }}}
    // {{{ onClientData
    /**
     * @brief onClientData
     *
     * Called for every frame received from a client, including ping and close
     * frames.
     *
     * @param mixed $socket
     * @return void
     **/
    public function onClientData($socket, \Wrench\Connection $client): void
    {
        $id = $client->getId();

        if (isset($this->clients[$id])) {
            $this->clients[$id][1] = time();
        }
    }
    // }}}
    // {{{ onConnect
    public function onConnect(\Wrench\Connection $client): void
    {
        $this->clients[$client->getId()] = [$client, time()];
    }
    // }}}
    // {{{ onDisconnect
    public function onDisconnect(\Wrench\Connection $client): void
    {
        unset($this->clients[$client->getId()]);
    }
    // }}}
    // {{{ onUpdate
    /**
     * @brief onUpdate
     *
     * Closes connections that were never pinged and never closed, so that
     * half-open connections do not pile up.
     *
     * @return void
     **/
    public function onUpdate(): void
    {
        $now = time();

        foreach ($this->clients as $id => [$client, $lastActivity]) {
            if ($now - $lastActivity > static::IDLE_TIMEOUT) {
                unset($this->clients[$id]);
                $client->close();
            }
        }
    }
    // }}}
}

// vim:set ft=php sw=4 sts=4 fdm=marker et :
