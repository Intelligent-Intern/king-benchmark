<?php
declare(strict_types=1);

use King\IIBIN;
use King\WebSocket\Server;

[$script, $port, $count, $rounds, $periodMs] = $argv;
$server = new Server('127.0.0.1', (int)$port);
IIBIN::defineSchema('Update', [
    'seq' => ['tag' => 1, 'type' => 'uint32'],
    'body' => ['tag' => 2, 'type' => 'bytes'],
]);
$payload = str_repeat('abcdefgh', 1024);
$peers = [];
echo "READY\n";
flush();
try {
    for ($i = 0; $i < (int)$count; $i++) {
        $peers[] = $server->accept();
    }
    $starts = [];
    $ends = [];
    // The marker arms the reader pauses. Allow a short interval before the first update.
    $server->broadcastBinary(IIBIN::encode('Update', ['seq' => 0]));
    $origin = hrtime(true) + 100_000_000;
    for ($seq = 1; $seq <= (int)$rounds; ++$seq) {
        $target = $origin + ($seq - 1) * (int)$periodMs * 1_000_000;
        $sleep = $target - hrtime(true);
        if ($sleep > 0) time_nanosleep(intdiv($sleep, 1_000_000_000), $sleep % 1_000_000_000);
        $starts[] = hrtime(true);
        $server->broadcastBinary(IIBIN::encode('Update', ['seq' => $seq, 'body' => $payload]));
        $ends[] = hrtime(true);
    }
    $expected = IIBIN::encode('Update', ['seq' => (int)$rounds]);
    foreach ($peers as $peer) {
        if ($peer->receive(10000) !== $expected) throw new RuntimeException('Missing final cursor');
    }
    preg_match('/^VmHWM:\s+(\d+)/m', file_get_contents('/proc/self/status'), $peak);
    echo json_encode(['origin_ns' => $origin, 'start_ns' => $starts, 'end_ns' => $ends,
        'peak_rss_kib' => (int)$peak[1], 'acks' => count($peers)], JSON_THROW_ON_ERROR), "\n";
} finally {
    $server->stop();
}
