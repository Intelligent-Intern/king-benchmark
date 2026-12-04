<?php
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Motorway\Controls;
foreach (['/'=>false,'/control'=>true] as $path=>$control)
    Route::get($path,fn()=>view('motorway',['control'=>$control]));
Route::post('/controls',function (Request $r) {
    $data=$r->validate(['mode'=>'sometimes|in:density,count','target'=>'required_if:mode,count|integer|between:1,900','density'=>'sometimes|integer|between:2,75','speed'=>'sometimes|integer|between:30,140',
        'rate'=>'sometimes|integer|in:1,4,8,16,32','closedLane'=>'sometimes|integer|between:-1,2','closure'=>'sometimes|boolean','sensors'=>'sometimes|boolean']);
    if (isset($data['closure'])) {
        $data['closedLane'] ??= $data['closure'] ? 2 : -1;
        unset($data['closure']);
    }
    return Controls::save($data);
});
