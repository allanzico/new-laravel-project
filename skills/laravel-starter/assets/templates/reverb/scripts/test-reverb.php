<?php

use Illuminate\Support\Facades\Broadcast;

require __DIR__.'/local.php';
[, $host, $proxy] = $argv;
verify((bool) filter_var($proxy, FILTER_VALIDATE_IP), 'reverb proxy IP');
$key = (string) config('reverb.apps.apps.0.key');
verify($key !== '', 'REVERB_APP_KEY configured');

$ctx = stream_context_create([
    'ssl' => [
        'cafile' => '/tmp/local-ca.crt',
        'verify_peer' => true,
        'verify_peer_name' => true,
        'peer_name' => $host,
        'SNI_enabled' => true,
    ],
]);
$sock = @stream_socket_client("ssl://$proxy:443", $errno, $errstr, 10, STREAM_CLIENT_CONNECT, $ctx);
verify($sock !== false, "TLS connect to $proxy:443 failed: $errstr ($errno)");
stream_set_timeout($sock, 10);

$wsKey = base64_encode(random_bytes(16));
$req = "GET /app/$key?protocol=7&client=js&version=8.4.0 HTTP/1.1\r\n"
    ."Host: $host\r\n"
    ."Upgrade: websocket\r\n"
    ."Connection: Upgrade\r\n"
    ."Sec-WebSocket-Key: $wsKey\r\n"
    ."Sec-WebSocket-Version: 13\r\n\r\n";
fwrite($sock, $req);

$headers = '';
while (! str_contains($headers, "\r\n\r\n")) {
    $chunk = fgets($sock, 4096);
    verify($chunk !== false, 'Handshake closed');
    $headers .= $chunk;
}
verify(str_contains($headers, '101 Switching Protocols'), "Expected 101 Switching Protocols, got:\n$headers");

$readFrame = static function () use ($sock): array {
    $b = fread($sock, 2);
    verify(strlen($b) === 2, 'Short WS header');
    $opcode = ord($b[0]) & 0x0F;
    $len = ord($b[1]) & 0x7F;
    if ($len === 126) {
        $ext = fread($sock, 2);
        $len = unpack('n', $ext)[1];
    } elseif ($len === 127) {
        $ext = fread($sock, 8);
        $len = unpack('J', $ext)[1];
    }
    $payload = '';
    while (strlen($payload) < $len) {
        $part = fread($sock, $len - strlen($payload));
        verify($part !== false && $part !== '', 'WS payload truncated');
        $payload .= $part;
    }

    return ['opcode' => $opcode, 'payload' => $payload];
};

$sendFrame = static function (string $text) use ($sock): void {
    $mask = random_bytes(4);
    $len = strlen($text);
    $head = chr(0x81);
    if ($len < 126) {
        $head .= chr(0x80 | $len);
    } else {
        $head .= chr(0x80 | 126).pack('n', $len);
    }
    $masked = '';
    for ($i = 0; $i < $len; $i++) {
        $masked .= $text[$i] ^ $mask[$i % 4];
    }
    fwrite($sock, $head.$mask.$masked);
};

$connected = json_decode($readFrame()['payload'], true, flags: JSON_THROW_ON_ERROR);
verify(($connected['event'] ?? '') === 'pusher:connection_established', 'Expected connection_established');

$sendFrame(json_encode(['event' => 'pusher:subscribe', 'data' => ['channel' => 'starter-health']], JSON_THROW_ON_ERROR));
$sub = json_decode($readFrame()['payload'], true, flags: JSON_THROW_ON_ERROR);
verify(($sub['event'] ?? '') === 'pusher_internal:subscription_succeeded', 'Expected subscription_succeeded');

Broadcast::on('starter-health')->as('ping')->with(['status' => 'ok'])->sendNow();
$msg = json_decode($readFrame()['payload'], true, flags: JSON_THROW_ON_ERROR);
verify(($msg['event'] ?? '') === 'ping' && str_contains((string) ($msg['data'] ?? ''), 'ok'), 'Expected live broadcast ping over Reverb');
fclose($sock);
echo "PASS Reverb TLS WebSocket handshake, subscription and live broadcast\n";
