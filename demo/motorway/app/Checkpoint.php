<?php
declare(strict_types=1);
namespace Motorway;

final class Checkpoint
{
    // Private local state. No snapshot is accepted from an HTTP or WebSocket client.
    public static function load(string $path): array
    {
        if (is_file($path)) {
            $saved=unserialize(file_get_contents($path),['allowed_classes'=>[Simulation::class,Diversion::class]]);
            if (!is_array($saved) || ($saved['format']??null)!==1 ||
                !($saved['simulation']??null) instanceof Simulation || !is_int($saved['seq']??null)) {
                throw new \RuntimeException('Invalid traffic checkpoint.');
            }
            return [$saved['simulation'],$saved['seq']];
        }
        $migration=dirname($path).'/migration.json';
        if (is_file($migration)) {
            $frame=json_decode(file_get_contents($migration),true,flags:JSON_THROW_ON_ERROR);
            $sim=Simulation::fromWire($frame);
            self::save($path,$sim,$frame['seq']);
            unlink($migration);
            return [$sim,$frame['seq']];
        }
        return [new Simulation(Controls::read()),0];
    }
    public static function save(string $path,Simulation $simulation,int $seq): void
    {
        $data=serialize(['format'=>1,'simulation'=>$simulation,'seq'=>$seq]);
        if (file_put_contents($path.'.new',$data)!==strlen($data) || !rename($path.'.new',$path)) {
            throw new \RuntimeException('Cannot persist live traffic.');
        }
    }
}
