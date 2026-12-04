<?php
declare(strict_types=1);
require __DIR__.'/schema.php';
$fixture = rtrim(file_get_contents(__DIR__ . '/page.json'), "\r\n");
$d = json_decode($fixture, true, 512, JSON_THROW_ON_ERROR);
$json=static fn()=>json_encode($d,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
$bin=static fn()=>king_proto_encode('Page',$d);
$b=king_proto_decode('Page',$bin());
$b['prev_page_url']??=null;
foreach ($b['links'] as &$link) { $link['url']??=null; $link['page']??=null; }
unset($link);
if ($b!=$d || $json()!==$fixture) throw new RuntimeException('semantic mismatch');
foreach([0,1,2,3,4,5,6,7,8,9,10] as $i) {
    $runs=['json'=>$json,'iibin'=>$bin];
    if($i%2) $runs=array_reverse($runs,true);
    foreach($runs as $name=>$encode){
        $n=$i?3000:100;$t=hrtime(true);
        for($j=0;$j<$n;$j++) $out=$encode();
        if($i) printf("%s,%d,%d,%.3f\n",$name,$i,strlen($out),(hrtime(true)-$t)/$n/1000);
    }
}
