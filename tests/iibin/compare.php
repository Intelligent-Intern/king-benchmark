<?php
declare(strict_types=1);
function schema(string $name,array $types):void {
    $def=[];$tag=1;
    foreach($types as $key=>$type) $def[$key]=['tag'=>$tag++,'type'=>$type];
    king_proto_define_schema($name,$def);
}
schema('Author',['id'=>'uint32','username'=>'string','created_at'=>'string','updated_at'=>'string']);
schema('Chirp',['id'=>'uint32','text'=>'string','author_id'=>'uint32','created_at'=>'string','updated_at'=>'string','author'=>'Author']);
schema('PageLink',['url'=>'string','label'=>'string','page'=>'uint32','active'=>'bool']);
schema('Page',['current_page'=>'uint32','data'=>'repeated_Chirp','first_page_url'=>'string','from'=>'uint32','last_page'=>'uint32','last_page_url'=>'string','links'=>'repeated_PageLink','next_page_url'=>'string','path'=>'string','per_page'=>'uint32','prev_page_url'=>'string','to'=>'uint32','total'=>'uint32']);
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
