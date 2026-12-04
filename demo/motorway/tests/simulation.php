<?php
require dirname(__DIR__).'/app/Simulation.php';
use Motorway\{Diversion,Simulation};
function check($ok,$msg){if (!$ok) throw new RuntimeException($msg);}
$d=new Diversion();$d->observe(1490,1);check(!$d->active,'early diversion');
$d->observe(1500,1);check($d->active,'threshold');$d->observe(null,100);check($d->active,'missing data');
$d->observe(999,59);check($d->active,'early clear');$d->observe(999,1);check(!$d->active,'clear');
$s=new Simulation(['density'=>40,'closedLane'=>2]);$peak=0;$first=null;
for($i=0;$i<5000;$i++){
    $s->step(.25);$peak=max($peak,$s->queue);
    if($first===null && $s->diversion->active)$first=$s->time;
    if($s->diverted>12)break;
}
check($peak>=1500 && $s->diverted>12,'traffic did not take exit; peak '.$peak);
check(count($s->cars)+$s->exited+$s->diverted===$s->arrived,'vehicle conservation');
echo "Diversion at {$first} s, peak {$peak} m, {$s->diverted} cars left via ramp.\n";
$s->settings['density']=5;$s->settings['closedLane']=-1;
for($i=0;$i<4000 && $s->diversion->active;$i++)$s->step(.25);
check(!$s->diversion->active,'no recovery');
$light=new Simulation(['density'=>2,'closedLane'=>2]);
for ($i=0;$i<1600;$i++) {$light->step(.25);check(!$light->diversion->active,'light traffic diverted');}
$before=count($light->cars);
$light->settings['density']=60;
$light->step(.25);
check(count($light->cars)<=$before+3,'density spawns vehicles inside the corridor');
$light->settings['sensors']=false;$q=$light->queue;
for ($i=0;$i<40;$i++) $light->step(.25);
check($q===$light->queue,'offline detectors changed the estimate');
echo "Clearance, light traffic, boundary inflow and detector outage verified.\n";
$counted=new Simulation(['mode'=>'count','target'=>101]);
check(count($counted->cars)===101,'uneven initial fleet');
$counted->settings['target']=250;
for ($i=0;$i<3200 && count($counted->cars)<250;$i++) {
    $counted->step(.25);check(count($counted->cars)<=250,'target overshot');
}
check(count($counted->cars)===250,'failed to increase fleet');
$counted->settings['target']=17;$arrivals=$counted->arrived;
$counted->step(.25);check(count($counted->cars)>17 && $counted->arrived===$arrivals,'cars were removed from the road');
for ($i=0;$i<3600 && count($counted->cars)>17;$i++) $counted->step(.25);
check(count($counted->cars)===17,'failed to shrink fleet');
$single=new Simulation(['mode'=>'count','target'=>1]);check(count($single->cars)===1,'single car');
echo "Vehicle counts 1 / 101 → 250 → 17 verified.\n";
require dirname(__DIR__).'/app/Checkpoint.php';
$save=tempnam(sys_get_temp_dir(),'traffic-test-');
try {
    Motorway\Checkpoint::save($save,$counted,721);
    [$resumed,$seq]=Motorway\Checkpoint::load($save);
    check($seq===721 && $resumed->snapshot()===$counted->snapshot(),'restore mismatch');
    $resumed->step(.25);$counted->step(.25);
    check($resumed->snapshot()===$counted->snapshot(),'restore drift');
} finally {unlink($save);}
foreach([0,1,2] as $lane) {
    $test=new Simulation(['density'=>36,'closedLane'=>$lane]);
    for($i=0;$i<500;$i++) $test->step(.25);
    foreach($test->cars as $vehicle) {
        check($vehicle['lane']!==$lane || $vehicle['x']<3400 || $vehicle['x']>3480,'vehicle entered closed area');
    }
}
echo "All three lane closures and exact checkpoint continuation verified.\n";
