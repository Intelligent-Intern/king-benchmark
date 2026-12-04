<?php
declare(strict_types=1);
require __DIR__.'/app/Simulation.php';
require __DIR__.'/app/Controls.php';
use King\IIBIN;
use King\WebSocket\Server;
require __DIR__.'/app/Checkpoint.php';
use Motorway\{Simulation,Controls,Checkpoint};
IIBIN::defineSchema('RoadFrame',['vehicles'=>['tag'=>1,'type'=>'bytes'],'stats'=>['tag'=>2,'type'=>'string'],'seq'=>['tag'=>3,'type'=>'uint32']]);
$s=new Server('127.0.0.1',8738);
$path=__DIR__.'/storage/app/live.bin';
[$sim,$seq]=Checkpoint::load($path);
$peers=[];$last=hrtime(true);$saved=$last;
$running=true;
pcntl_async_signals(true);
$stop=static function()use(&$running){$running=false;};
pcntl_signal(SIGTERM,$stop);pcntl_signal(SIGINT,$stop);
while($running) {
    try {
        $peer=$s->accept();
        $info=$peer->getInfo();
        if ((array_change_key_case($info['headers'])['origin'][0]??'')==='https://benchmark.debugteam.de') $peers[]=$peer;
        else $peer->close(1008,'Origin');
    } catch (King\WebSocketTimeoutException) {
    } catch (King\WebSocketException|King\SystemException $e) {error_log($e->getMessage());}
    $now=hrtime(true);
    if ($now-$last<200000000) continue;
    $sim->settings=Controls::read();
    $remaining=min(1.,($now-$last)/1e9)*$sim->settings['rate'];$last=$now;
    while ($remaining>.0001) {$dt=min(.25,$remaining);$sim->step($dt);$remaining-=$dt;}
    $snapshot=$sim->snapshot();
    $stats=json_decode($snapshot['stats'],true,flags:JSON_THROW_ON_ERROR);
    $stats['viewers']=count($peers);
    $snapshot['stats']=json_encode($stats,JSON_THROW_ON_ERROR);
    $snapshot['seq']=++$seq;
    if ($now-$saved>=10000000000) {Checkpoint::save($path,$sim,$seq);$saved=$now;}
    $payload=IIBIN::encode('RoadFrame',$snapshot);
    foreach ($peers as $key=>$connection) {
        try {
            // Process close and ping frames. The spectator channel is read-only.
            if ($connection->receive(0)!==null) {
                $connection->close(1008,'Read-only stream');
                unset($peers[$key]);
                continue;
            }
            @$connection->sendBinary($payload);
        } catch (King\WebSocketException|King\SystemException) {unset($peers[$key]);}
    }
}

Checkpoint::save($path,$sim,$seq);
