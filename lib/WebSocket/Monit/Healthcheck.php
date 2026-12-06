<?php

namespace Depage\WebSocket\Monit;

if (php_sapi_name() != 'cli') die();

require_once(__DIR__ . '/../../../vendor/autoload.php');

$url = $argv[1] ?? 'ws://127.0.0.1:8000/monit';
$origin = $argv[2] ?? 'https://localhost';

$parts = parse_url($url);
if (!$parts || empty($parts['host'])) {
    fwrite(STDERR, "usage: {$argv[0]} [ws(s)://host[:port][/path]] [origin]\n");
    exit(2);
}

$scheme = $parts['scheme'] ?? 'ws';
$port = $parts['port'] ?? ($scheme == 'wss' ? 443 : 80);
$path = ($parts['path'] ?? '/') . (isset($parts['query']) ? '?' . $parts['query'] : '');
$host = $parts['host'];
$hostHeader = $host . ($port == ($scheme == 'wss' ? 443 : 80) ? '' : ':' . $port);
$transport = $scheme == 'wss' ? 'ssl' : 'tcp';

// Same exchange as monit's check_websocket():
// handshake -> masked ping -> pong -> masked close -> close
$key = base64_encode(random_bytes(16));
$socket = @stream_socket_client("{$transport}://{$host}:{$port}", $errno, $errstr, 5);
if (!$socket) {
    fwrite(STDERR, "connect to {$host}:{$port} failed: {$errstr}\n");
    exit(1);
}
stream_set_timeout($socket, 5);

fwrite($socket,
    "GET {$path} HTTP/1.1\r\n"
    . "Host: {$hostHeader}\r\n"
    . "Upgrade: websocket\r\n"
    . "Connection: Upgrade\r\n"
    . "Sec-WebSocket-Key: {$key}\r\n"
    . "Sec-WebSocket-Version: 13\r\n"
    . "Origin: {$origin}\r\n"
    . "\r\n"
);

// {{{ readFrame
$readFrame = function ($socket) {
    $header = fread($socket, 2);
    if (strlen($header) != 2) return null;

    $length = ord($header[1]) & 0x7F;
    if ($length == 126) {
        $length = unpack('n', fread($socket, 2))[1];
    } elseif ($length == 127) {
        $length = unpack('J', fread($socket, 8))[1];
    }
    $payload = $length ? fread($socket, $length) : '';

    if (strlen($payload) != $length) return null;

    return [ord($header[0]) & 0x0F, $payload];
};
// }}}
// {{{ writeFrame
// client frames must be masked
$writeFrame = function ($socket, int $opcode, string $payload = '') {
    $mask = random_bytes(4);
    $length = strlen($payload);
    $masked = $length
        ? $payload ^ substr(str_repeat($mask, intdiv($length + 3, 4)), 0, $length)
        : '';

    fwrite($socket, chr(0x80 | $opcode) . chr(0x80 | $length) . $mask . $masked);
};
// }}}
// {{{ readUntil
// drain frames until the expected opcode arrives, like monit does
$readUntil = function ($socket, int $opcode) use ($readFrame) {
    for ($i = 0; $i < 1000; $i++) {
        $frame = $readFrame($socket);
        if (!$frame) return false;
        if ($frame[0] == $opcode) return true;
    }

    return false;
};
// }}}

$status = fgets($socket);
if (!preg_match('#^HTTP/\d\.\d (\d{3})#', $status ?? '', $m) || $m[1] != 101) {
    fwrite(STDERR, "handshake failed: " . trim($status ?: "no response") . "\n");
    exit(1);
}

$headers = [];
while (($line = fgets($socket)) !== false && $line != "\r\n") {
    [$name, $value] = array_map('trim', explode(':', $line, 2)) + [1 => ''];
    $headers[strtolower($name)] = $value;
}

$accept = base64_encode(sha1($key . '258EAFA5-E914-47DA-95CA-C5AB0DC85B11', true));
if (($headers['sec-websocket-accept'] ?? '') != $accept) {
    fwrite(STDERR, "handshake failed: invalid Sec-WebSocket-Accept\n");
    exit(1);
}

$writeFrame($socket, 0x9); // ping
if (!$readUntil($socket, 0xA)) {
    fwrite(STDERR, "no pong received\n");
    exit(1);
}

$writeFrame($socket, 0x8); // close
if (!$readUntil($socket, 0x8)) {
    fwrite(STDERR, "no close response received\n");
    exit(1);
}

fclose($socket);

echo "ok\n";
exit(0);

// vim:set ft=php sw=4 sts=4 fdm=marker et :
