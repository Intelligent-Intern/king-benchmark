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
