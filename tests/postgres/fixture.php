<?php
require __DIR__.'/../iibin/schema.php';
$f = json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR);
$bodies = [];
foreach ($f['Bodies'] as $path => $json) {
    $value = json_decode($json,true,512,JSON_THROW_ON_ERROR);
    $wire = king_proto_encode(isset($value['data'])?'Page':'Chirp',$value);
    $bodies[$path] = base64_encode($wire);
}
echo json_encode(['Paths'=>$f['Paths'],'BinaryBodies'=>$bodies],JSON_THROW_ON_ERROR);
