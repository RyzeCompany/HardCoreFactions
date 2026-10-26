<?php
declare(strict_types=1);
namespace RyzeMCBE\HardCoreFactions\classes;

final class MiningProgression{
    public const DEFAULTS=[50=>['haste'=>2],100=>['speed'=>0],125=>['haste'=>3],250=>['fire_resistance'=>0],400=>['speed'=>1],600=>['regeneration'=>0],1000=>['resistance'=>1]];
    public static function effects(array $base,int $diamonds,array $steps=self::DEFAULTS) : array{
        foreach($steps as $threshold=>$effects){if($diamonds>=(int)$threshold){foreach($effects as $name=>$level){$base[$name]=max($base[$name]??-1,$level);}}}
        return $base;
    }
}
