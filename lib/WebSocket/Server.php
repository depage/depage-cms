<?php

if (php_sapi_name() != 'cli') die();

ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once(__DIR__ . '/../../vendor/autoload.php');
require_once(__DIR__ . "/../Depage/Runner.php");

$log = \Depage\Log\LogFactory::factory([], "websocket");

$server = new \Wrench\Server('ws://0.0.0.0:8000/', [
    // without a logger the wrench server swallows handshake and socket
    // errors in a NullLogger, which makes a failing connection look like
    // the browser is at fault
    'logger' => $log,
    // accepts both "jstree" and "<base path>/jstree", so a proxy in front
    // may forward the request path unchanged
    'connection_manager_class' => \Depage\WebSocket\Listener\PathConnectionManager::class,
]);

$originPolicy = new \Depage\WebSocket\Listener\OriginPolicy([
    'https://127.0.0.1',
    'https://localhost',
    'https://edit.depage.net',
    'https://editbeta.depage.net',
    'https://' . parse_url(\DEPAGE_BASE, \PHP_URL_HOST),
], [
    // monitored by monit, which uses a configurable origin
    'monit',
]);
$originPolicy->listen($server);

$log->info("Starting WebSocket server");

set_error_handler(function ($errno, $errstr, $errfile, $errline) use ($log) {
    $log->error("WebSocket server error: [$errno] $errstr in $errfile:$errline");
});

$monit = new \Depage\WebSocket\Monit\Application();
$monit->listen($server);

$server->registerApplication('jstree', new \Depage\WebSocket\JsTree\Application());
$server->registerApplication('notifications', new \Depage\WebSocket\Notifications\Application());
$server->registerApplication('health', new \Depage\WebSocket\Healthcheck\Application());
$server->registerApplication('monit', $monit);

try {
    $server->run();
} catch (\Exception $e) {
    $log->critical("WebSocket server error: " . $e->getMessage() . " in " . $e->getFile() . ":" . $e->getLine());
    exit(1);
}

$log->info("WebSocket server stopped.");
