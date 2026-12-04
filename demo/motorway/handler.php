<?php
declare(strict_types=1);

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Facade;

require_once __DIR__.'/vendor/autoload.php';
require_once __DIR__.'/app/Simulation.php';
require_once __DIR__.'/app/Controls.php';

return static function (array $wire): array {
    $method = $wire['method'];
    $uri = $wire['uri'];
    $path = explode('?', $uri, 2)[0];
    $assets = ['/icon.png'=>'image/png','/map.js'=>'text/javascript','/iibin.js'=>'text/javascript','/road.css'=>'text/css','/dm-sans.woff2'=>'font/woff2'];
    $authority=$wire['authority'] ?? '';
    if (!in_array(strtolower($authority),['benchmark.debugteam.de','benchmark.debugteam.de:443'],true)) return ['status'=>421,'body'=>'Unknown host'];
    if (isset($assets[$path]) && in_array($method,['GET','HEAD'],true)) {
        return ['headers'=>['Content-Type'=>$assets[$path],'X-Content-Type-Options'=>'nosniff'],
            'body'=>$method==='HEAD'?'':file_get_contents(__DIR__.'/public'.$path)];
    }
    if (!in_array($path,['/','/control','/controls'],true)) return ['status'=>404,'body'=>'Not found'];
    $headers = array_change_key_case($wire['headers'] ?? []);
    $server = [];
    foreach ($headers as $name => $values) {
        $key = strtoupper(str_replace('-', '_', $name));
        $key = in_array($key, ['CONTENT_TYPE', 'CONTENT_LENGTH'], true) ? $key : 'HTTP_'.$key;
        $server[$key] = implode(', ', (array)$values);
    }
    $cookies = [];
    foreach (explode(';', $server['HTTP_COOKIE'] ?? '') as $cookie) {
        $parts = explode('=', trim($cookie), 2);
        if (count($parts) === 2) $cookies[$parts[0]] = rawurldecode($parts[1]);
    }
    $server['HTTP_HOST']='benchmark.debugteam.de';
    $server['HTTPS']='on';
    if ($path!=='/') {
        $secret=getenv('TRAFFIC_OPERATOR_PASSWORD');
        if (!$secret || !hash_equals('Basic '.base64_encode('operator:'.$secret),$server['HTTP_AUTHORIZATION']??'')) {
            return ['status'=>401,'headers'=>['WWW-Authenticate'=>'Basic realm="Traffic control", charset="UTF-8"','Cache-Control'=>'no-store'],'body'=>'Operator sign-in required.'];
        }
        if ($method==='POST' && ($server['HTTP_ORIGIN']??'')!=='https://benchmark.debugteam.de') return ['status'=>403,'body'=>'Unexpected origin'];
    }
    Facade::clearResolvedInstances();
    $app = require __DIR__.'/bootstrap/app.php';
    $kernel = $app->make(Kernel::class);
    $request = Request::create('https://'.$server['HTTP_HOST'].$uri, $method, [], $cookies, [], $server, $wire['body'] ?? '');
    $response = $kernel->handle($request);
    try {
        $out = [];
        foreach ($response->headers->allPreserveCaseWithoutCookies() as $key => $values) {
            $out[$key] = implode(', ', $values);
        }
        // The UI passes CSRF explicitly via X-CSRF-TOKEN. Only the session cookie
        // is needed. King's worker response accepts one value per header name.
        foreach ($response->headers->getCookies() as $cookie) {
            if ($cookie->getName() === $app['config']['session.cookie']) $out['Set-Cookie'] = (string)$cookie;
        }
        $out['Cache-Control']='no-store';
        $out['Referrer-Policy']='same-origin';
        $out['X-Content-Type-Options']='nosniff';
        $out['Content-Security-Policy']="default-src 'self'; connect-src 'self' wss://benchmark.debugteam.de; object-src 'none'; frame-ancestors 'none'; base-uri 'none'";
        return ['status' => $response->getStatusCode(), 'headers' => $out, 'body' => (string)$response->getContent()];
    } finally {
        $kernel->terminate($request, $response);
        $app->flush();
    }
};
