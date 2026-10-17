<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\rank;

use DomainException;

/**
 * Resolver independiente de la API: los padres se aplican antes que el grupo;
 * los permisos individuales, después. Cada nodo admite true y false.
 */
final class RankPermissionResolver{

    /**
     * @param array<string, mixed> $ranks
     * @param array<string, mixed> $individual
     * @return array<string, bool>
     */
    public static function resolve(array $ranks, string $rank, array $individual = []) : array{
        $cache = [];
        $stack = [];
        $walk = function(string $group) use (&$walk, &$cache, &$stack, $ranks) : array{
            if(isset($stack[$group])){
                throw new DomainException("Herencia circular de rangos: " . $group);
            }
            if(array_key_exists($group, $cache)){
                return $cache[$group];
            }
            $data = $ranks[$group] ?? null;
            if(!is_array($data)){
                throw new DomainException("Rango inexistente o invalido: " . $group);
            }
            $stack[$group] = true;
            $result = [];
            $parents = $data["inherits"] ?? [];
            if(!is_array($parents)){
                throw new DomainException("Herencia invalida de " . $group);
            }
            foreach($parents as $parent){
                if(is_string($parent) && array_key_exists($parent, $ranks)){
                    $result = array_replace($result, $walk($parent));
                }
            }
            $own = $data["permissions"] ?? [];
            if(!is_array($own)){
                throw new DomainException("Permisos invalidos de " . $group);
            }
            foreach($own as $node => $allowed){
                if(is_string($node) && is_bool($allowed)){
                    $result[$node] = $allowed;
                }
            }
            unset($stack[$group]);
            return $cache[$group] = $result;
        };
        $effective = $walk($rank);
        foreach($individual as $node => $allowed){
            if(is_string($node) && is_bool($allowed)){
                $effective[$node] = $allowed;
            }
        }
        return $effective;
    }
}
