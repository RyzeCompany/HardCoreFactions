<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\claim;

use DomainException;

final class ClaimGeometry{
    public static function rectangle(array $a, array $b) : array{
        if($a["world"] !== $b["world"]){
            throw new DomainException("Las dos posiciones deben estar en el mismo mundo.");
        }
        return ["world" => $a["world"], "x1" => min($a["x"], $b["x"]), "x2" => max($a["x"], $b["x"]),
            "z1" => min($a["z"], $b["z"]), "z2" => max($a["z"], $b["z"])];
    }

    /** Vital charges the truncated 3D diagonal, not area or perimeter. */
    public static function distance(array $a, array $b) : int{
        return (int) sqrt(($a["x"] - $b["x"]) ** 2 + ($a["y"] - $b["y"]) ** 2 + ($a["z"] - $b["z"]) ** 2);
    }

    public static function overlaps(array $a, array $b) : bool{
        return $a["world"] === $b["world"] && $a["x1"] <= $b["x2"] && $a["x2"] >= $b["x1"] &&
            $a["z1"] <= $b["z2"] && $a["z2"] >= $b["z1"];
    }

    public static function contains(array $r, string $world, int $x, int $z) : bool{
        return $r["world"] === $world && $x >= $r["x1"] && $x <= $r["x2"] && $z >= $r["z1"] && $z <= $r["z2"];
    }

    public static function nearOrigin(int $x, int $y, int $z, int $originY = 0) : bool{
        return $x ** 2 + ($y - $originY) ** 2 + $z ** 2 < 400 ** 2;
    }

    /** Equivalent to Vital's overlap scan at y=0 around its (0,100,0) warzone. */
    public static function overlapsWarzone(array $r) : bool{
        $x = max($r["x1"], min(0, $r["x2"]));
        $z = max($r["z1"], min(0, $r["z2"]));
        return self::nearOrigin($x, 0, $z, 100);
    }
}
