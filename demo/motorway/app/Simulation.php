<?php
declare(strict_types=1);

namespace Motorway;

final class Diversion
{
    public bool $active = false;
    private float $clearFor = 0;

    public function clearanceSeconds(): float {return $this->active ? min(60,$this->clearFor) : 0;}
    public function observe(?int $length, float $seconds): void
    {
        if ($length === null) {
            $this->clearFor = 0;
            return;
        }
        if ($length >= 1500) $this->active = true;
        $this->clearFor = $length < 1000 ? $this->clearFor + $seconds : 0;
        if ($this->clearFor >= 60) $this->active = false;
    }
}

final class Simulation
{
    public const DEFAULTS = ['mode'=>'density','target'=>192,'density'=>16,'speed'=>100,'rate'=>8,'closedLane'=>-1,'sensors'=>true];
    public array $settings;
    public array $cars = [];
    public array $sensors = [];
    public Diversion $diversion;
    public float $time = 0;
    public int $diverted = 0;
    public int $exited = 0;
    public int $arrived = 0;
    public int $queue = 0;
    public int $inflowCrossings = 0;
    private int $id = 0;
    private array $demand = [0.,0.,0.];
    private array $flow = [0,0,0];
    private array $counts = [0,0,0];
    private array $speeds = [0.,0.,0.];
    private array $occupied = [0.,0.,0.];
    private float $window = 0;
    private float $sample = 0;
    public const POSTS = [300,1900,3350];

    public function __construct(array $settings = [])
    {
        $this->settings = $settings+self::DEFAULTS;
        $this->diversion = new Diversion();
        $total = $this->settings['mode']==='count' ? $this->settings['target'] : 12*$this->settings['density'];
        for ($lane=0; $lane<3; $lane++) {
            $n = intdiv($total,3) + (int)($lane<$total%3);
            for ($i=0; $i<$n; $i++) {
                $this->spawn(($i+.2+$lane*.27)*4000/$n,$lane,$this->settings['speed']/3.6);
            }
        }
        $this->sensors = array_fill(0,3,['speed'=>null,'flow'=>0,'occupancy'=>0]);
    }

    public static function fromWire(array $frame): self
    {
        $state=$frame['stats'];
        $s=new self($state['settings']);
        $s->cars=[]; $s->exited=$state['exited']; $s->diverted=$state['diverted'];
        $s->id=0; $s->time=$state['time']; $s->queue=$state['queue'];
        $s->diversion->active=$state['diversion']; $s->sensors=$state['sensors'];
        foreach ($frame['cars'] as [$id,$x,$lane,$v]) {
            $s->cars[$id]=['x'=>$x,'lane'=>$lane,'v'=>$v/3.6,'exit'=>$lane===3];
            $s->id=max($s->id,$id);
        }
        $s->arrived=count($s->cars)+$s->exited+$s->diverted;
        $s->id=max($s->id,$s->arrived);
        return $s;
    }

    private function spawn(float $x,int $lane,float $v): void
    {
        $this->cars[++$this->id] = ['x'=>$x,'lane'=>$lane,'v'=>$v,'exit'=>false];
        $this->arrived++;
    }

    public function step(float $dt): void
    {
        // Front to back, so a lane change immediately reserves its new gap.
        uasort($this->cars,static fn($a,$b)=>$b['x']<=>$a['x']);
        $behind = [[],[],[],[]];
        foreach ($this->cars as $id=>$car) $behind[$car['lane']][]=$id;
        $cursor=[0,0,0,0]; $front=[INF,INF,INF,INF]; $detected=[[],[],[]];
        $limit=$this->settings['speed']/3.6;
        $closed=(int)$this->settings['closedLane'];
        // A densely packed fleet cannot travel at free-flow speed with safe headways.
        if ($this->settings['mode']==='count') {
            $spacing=12000/$this->settings['target'];
            $limit=min($limit,max(1.0,($spacing-8)/1.9));
        }
        foreach ($this->cars as $id=>&$car) {
            $x=$car['x']; $lane=$car['lane']; $v=$car['v']; $cursor[$lane]++;
            if ($this->diversion->active && $x>=750 && $x<1370) $car['exit']=true;
            $target=$lane;
            if ($car['exit'] && $lane<2 && $x<1390) $target=$lane+1;
            elseif ($lane===$closed && $x>=2950 && $x<3400) {
                $target=$closed===1 ? ($front[0]>$front[2]?0:2) : 1;
            }
            elseif ($lane===1 && !$car['exit'] && ($closed===2 || $closed===0) && $x>3000 && $x<3340) {
                $other=2-$closed;
                if ($front[$other]>$front[1]+24) $target=$other;
            }
            if ($target!==$lane) {
                $next=$behind[$target][$cursor[$target]]??null;
                $gapBack=$next===null ? INF : $x-$this->cars[$next]['x'];
                if ($front[$target]-$x>9+0.45*$v && $gapBack>9+0.4*($this->cars[$next]['v']??0)) {
                    $lane=$car['lane']=$target;
                }
            }
            if ($lane===2 && $car['exit'] && $x>=1390 && $x<1440 && $front[3]-$x>8) {
                $lane=$car['lane']=3;
            }
            $stop=$front[$lane]-7.5;
            if ($lane===$closed && $x<3400) $stop=min($stop,3399.5);
            $desired=$limit*(.88+.02*($id%9));
            if ($lane===3) $desired=min($desired,14);
            elseif ($closed>=0 && $x>3320 && $x<3480) $desired=min($desired,3.8);
            $gap=max(0,$stop-$x);
            $safe=min($desired,$gap/1.05);
            $v=max(0,min($v+2.2*$dt,max($safe,$v-4.8*$dt),$gap/$dt));
            $nx=$x+$v*$dt;
            // Do not jump the ramp mouth on a long update.
            if ($lane===2 && $car['exit'] && $x<1390 && $nx>=1390) $nx=1390;
            $car['x']=$nx; $car['v']=$v; $front[$lane]=$nx;
            if ($lane!==3) {
                foreach (self::POSTS as $k=>$at) {
                    if ($x<$at && $nx>=$at) { $this->flow[$k]++; if ($k===0) $this->inflowCrossings++; }
                    if ($nx>=$at-22 && $nx<$at+22) {
                        $this->counts[$k]++; $this->speeds[$k]+=$v;
                    }
                    if ($nx>=$at-1 && $nx<$at+5) $detected[$k][$lane]=true;
                }
            }
            if ($nx>=($lane===3?1790:4000)) {
                if ($lane===3) $this->diverted++; else $this->exited++;
                unset($this->cars[$id]);
            }
        }
        unset($car);
        for ($lane=0;$lane<3;$lane++) {
            // Reserve at most one waiting arrival per lane at the upstream boundary.
            $fixedCount = $this->settings['mode']==='count';
            if ($fixedCount && count($this->cars)>=$this->settings['target']) {
                $this->demand[$lane]=0.;
                continue;
            }
            $arrivals = $fixedCount ? 1.8 : $this->settings['density']*$limit/1000;
            $this->demand[$lane]=min(1.0,$this->demand[$lane]+$arrivals*$dt);
            if ($this->demand[$lane]>=1 && $front[$lane]>=12) {
                $this->spawn(0,$lane,min($limit,($front[$lane]-8)/1.1)); $this->demand[$lane]=0;
            }
        }
        $this->time+=$dt; $this->window+=$dt; $this->sample+=$dt;
        foreach ($detected as $k=>$lanes) $this->occupied[$k]+=count($lanes)*$dt/3;
        if ($this->window>=5) {
            if ($this->settings['sensors']) foreach (self::POSTS as $k=>$at) {
                $this->sensors[$k]=['speed'=>$this->counts[$k]?round(3.6*$this->speeds[$k]/$this->counts[$k]):null,
                    'flow'=>round(60*$this->flow[$k]/$this->window),'occupancy'=>round(100*$this->occupied[$k]/$this->window)];
            }
            $this->counts=$this->flow=[0,0,0];$this->speeds=$this->occupied=[0.,0.,0.];$this->window=0;
        }
        if ($this->sample>=1) {
            if ($this->settings['sensors']) {
                // A virtual 50 m detector zone reports low-speed occupancy. Only consecutive
                // occupied zones attached to the bottleneck contribute to the estimate.
                $slow=array_fill(0,68,0);
                foreach ($this->cars as $c) if ($c['lane']!==3 && $c['x']<3400 && $c['v']<8.34) $slow[(int)($c['x']/50)]++;
                $n=0;
                for ($i=67;$i>=0 && $slow[$i]>=3;$i--) $n++;
                $this->queue=$n*50;
            }
            $this->diversion->observe($this->settings['sensors']?$this->queue:null,$this->sample);
            $this->sample=0;
        }
    }

    public function snapshot(): array
    {
        $bytes=''; $main=0;
        foreach ($this->cars as $id=>$c) {
            $bytes.=pack('NnCC',$id,(int)round($c['x']*10),$c['lane'],min(255,(int)round($c['v']*3.6)));
            if ($c['lane']!==3) $main++;
        }
        return ['vehicles'=>$bytes,'stats'=>json_encode(['settings'=>$this->settings,'time'=>(int)$this->time,
            'queue'=>$this->queue,'diversion'=>$this->diversion->active,'clearing'=>(int)$this->diversion->clearanceSeconds(),'diverted'=>$this->diverted,'exited'=>$this->exited,
            'active'=>count($this->cars),'density'=>round($main/12,1),'sensors'=>$this->sensors],JSON_THROW_ON_ERROR)];
    }
}
