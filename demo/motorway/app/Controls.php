<?php
namespace Motorway;

final class Controls
{
    private static function file(): string {return __DIR__.'/../storage/app/traffic.json';}
    public static function read(): array
    {
        $path=self::file();
        $s=is_file($path)?json_decode(file_get_contents($path),true,flags:JSON_THROW_ON_ERROR):[];
        if (!isset($s['closedLane'])) $s['closedLane']=!empty($s['closure'])?2:-1;
        unset($s['closure']);
        return $s+Simulation::DEFAULTS;
    }
    public static function save(array $input): array
    {
        $path=self::file();
        $lock=fopen($path.'.lock','c');
        if (!$lock || !flock($lock,LOCK_EX)) throw new \RuntimeException('Controls are unavailable.');
        try {
            $s=self::read();
            foreach($input as $k=>$v) $s[$k]=$v;
            if (file_put_contents($path.'.new',json_encode($s,JSON_THROW_ON_ERROR))===false || !rename($path.'.new',$path)) {
                throw new \RuntimeException('Settings could not be saved.');
            }
            return $s;
        } finally {fclose($lock);}
    }
}
