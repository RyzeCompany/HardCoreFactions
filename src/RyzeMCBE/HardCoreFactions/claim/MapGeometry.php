<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\claim;

final class MapGeometry{
    /** Four corner pillars, 40 blocks tall from the player's Y, as in Vital. */
    public static function pillars(array $claim, int $playerY, int $minY, int $maxY) : array{
        $positions = [];
        foreach([[$claim["x1"], $claim["z1"]], [$claim["x2"], $claim["z2"]],
            [$claim["x1"], $claim["z2"]], [$claim["x2"], $claim["z1"]]] as [$x, $z]){
            for($y = max($minY, $playerY); $y < min($maxY, $playerY + 40); ++$y){
                $positions[$x . ":" . $y . ":" . $z] = [$x, $y, $z];
            }
        }
        return array_values($positions);
    }
}
