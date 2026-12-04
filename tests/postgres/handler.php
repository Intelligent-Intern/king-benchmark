<?php
if (getenv('PG_ENCODER') === 'pdo-json') {
    require __DIR__.'/../server-bench/chirper/chirps.php';
    $db = new PDO('pgsql:host='.getenv('PGHOST').';port='.getenv('PGPORT').';dbname=postgres', 'bench_reader', null,
        [PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $db->exec('SET search_path TO bench, pg_catalog');
    return static fn(array $request):array => chirps($db,$request['uri'],41834);
}
$inDb = getenv('PG_ENCODER') === 'db';
return static function (array $request) use ($inDb): array {
    $parts = explode('?', $request['uri'], 2);
    $list = $parts[0] === '/api/v1/chirps';
    if ($list) {
        $key = match ($parts[1] ?? '') {
            '', 'page=1' => 1,
            'page=2' => 2,
            default => 0,
        };
    } elseif (preg_match('~^/api/v1/chirps/([0-9]{1,3})$~D', $parts[0], $m)) {
        $key = (int)$m[1];
    } else {
        $key = 0;
    }
    if ($key < 1 || $key > 200) return ['status'=>404,'body'=>''];
    return ['headers'=>['content-type'=>'application/octet-stream'],
        'body'=>bench_chirper($list, $key, $inDb)];
};
