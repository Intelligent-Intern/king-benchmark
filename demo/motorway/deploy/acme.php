<?php
$host = 'benchmark.debugteam.de';
$handler = static function(array $request) use ($host): array {
    $path = $request['uri'] ?? '/';
    if (preg_match('~^/\.well-known/acme-challenge/([A-Za-z0-9_-]{1,128})$~D', $path, $match)) {
        $file = '/var/lib/nordkai-acme/.well-known/acme-challenge/'.$match[1];
        return is_file($file) ? ['body'=>file_get_contents($file)] : ['status'=>404,'body'=>''];
    }
    return ['status'=>308,'headers'=>['Location'=>'https://'.$host.'/'],'body'=>''];
};
while(true) king_http1_server_listen_once('0.0.0.0',80,['tcp.persistent_listener'=>true],$handler);
