<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\classes;

use RuntimeException;

final class ClassRules{
    public function __construct(private array $definitions){
        foreach($definitions as $definition){
            if(count($definition["armor"] ?? []) !== 4){throw new RuntimeException("Armadura de clase invalida.");}
            foreach($definition['progression']??[] as $threshold=>$effects){
                if(!is_int($threshold)||$threshold<1||!is_array($effects)){throw new RuntimeException('Umbral de mineria invalido.');}
                foreach($effects as $name=>$level){
                    if(!is_string($name)||!is_int($level)||$level<0||$level>255){throw new RuntimeException('Efecto de progresion invalido.');}
                }
            }
            foreach($definition["abilities"] ?? [] as $ability){
                if(($ability["cost"] ?? 0) < 1 || ($ability["ticks"] ?? 0) < 1 ||
                    !in_array($ability["targets"] ?? null, ["self", "allies", "enemies"], true)){
                    throw new RuntimeException("Habilidad de clase invalida.");
                }
            }
        }
    }

    public function definitions() : array{return $this->definitions;}
    public function definition(string $class) : array{return $this->definitions[$class] ?? [];}
    public function detect(array $armor) : ?string{
        foreach($this->definitions as $name => $definition){if($armor === $definition["armor"]){return $name;}}
        return null;
    }

    /** Cardinal sectors used to determine backstabs. */
    public static function cardinal(float $yaw) : string{
        $degrees = fmod($yaw - 90.0, 360.0);
        if($degrees < 0){$degrees += 360;}
        if($degrees >= 22.5 && $degrees < 157.5){return "N";}
        if($degrees >= 157.5 && $degrees < 202.5){return "E";}
        if($degrees >= 202.5 && $degrees < 337.5){return "S";}
        return "W";
    }
}
