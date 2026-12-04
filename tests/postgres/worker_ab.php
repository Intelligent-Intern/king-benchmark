<?php
$database = require __DIR__.'/handler.php';
$small = str_repeat('K', 64);
$large = str_repeat('L', 16384);
return static function (array $request) use ($database, $small, $large): array {
    $body = match ($request['uri']) {
        '/small' => $small,
        '/large' => $large,
        default => null,
    };
    if ($body === null) return $database($request);
    return ['headers' => ['content-type' => 'application/octet-stream'], 'body' => $body];
};
