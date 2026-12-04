<?php
declare(strict_types=1);

use King\IIBIN;
use King\WebSocket\Server;

[$script, $port, $count, $rounds] = $argv;
$count = (int)$count;
$rounds = (int)$rounds;
IIBIN::defineSchema('Fanout', ['seq' => ['tag' => 1, 'type' => 'uint32']]);
$server = new Server('127.0.0.1', (int)$port);
$peers = [];
echo "READY\n";
flush();
try {
    for ($i = 0; $i < $count; $i++) {
        $peer = $server->accept();
        $hello = IIBIN::decode('Fanout', $peer->receive(10000));
        if ($hello['seq'] !== 0) throw new RuntimeException('Invalid subscription');
        $peers[] = $peer;
    }
    $connections = count($server->getConnections());
    if ($connections !== $count) throw new RuntimeException('Missing registered peers');
    $fds = count(scandir('/proc/self/fd')) - 2;
    preg_match('/^VmRSS:\s+(\d+)/m', file_get_contents('/proc/self/status'), $rss);
    $start = hrtime(true);
    for ($i = 1; $i <= $rounds; $i++) {
        $server->broadcastBinary(IIBIN::encode('Fanout', ['seq' => $i]));
    }
    $sent = hrtime(true);
    foreach ($peers as $peer) {
        $ack = IIBIN::decode('Fanout', $peer->receive(15000));
        if ($ack['seq'] !== $rounds) throw new RuntimeException('Missing final acknowledgement');
    }
    echo json_encode(['peers' => $connections, 'rounds' => $rounds, 'verified_deliveries' => $count * $rounds,
        'rss_kib_before_send' => (int)$rss[1], 'open_fds_snapshot' => $fds,
        'send_ms' => ($sent - $start) / 1e6, 'all_ack_ms' => (hrtime(true) - $start) / 1e6],
        JSON_THROW_ON_ERROR), "\n";
} finally {
    $server->stop();
}
