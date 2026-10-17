<?php

declare(strict_types=1);

require_once __DIR__ . "/../src/RyzeMCBE/HardCoreFactions/rank/RankPermissionResolver.php";

use RyzeMCBE\HardCoreFactions\rank\RankPermissionResolver;

function check(bool $ok, string $label) : void{
    if(!$ok){
        throw new RuntimeException("Fallo: " . $label);
    }
    echo "OK: " . $label . PHP_EOL;
}

$ranks = [
    "default" => ["inherits" => [], "permissions" => ["hcf.chat" => true, "hcf.fly" => false]],
    "vip" => ["inherits" => ["default"], "permissions" => ["hcf.kit" => true]],
    "staff" => ["inherits" => ["default"], "permissions" => ["hcf.fly" => true]],
    "owner" => ["inherits" => ["vip", "staff"], "permissions" => ["hcf.kit" => false]]
];

$result = RankPermissionResolver::resolve($ranks, "default");
check($result === ["hcf.chat" => true, "hcf.fly" => false], "rango base y denegacion");

$result = RankPermissionResolver::resolve($ranks, "vip");
check($result["hcf.chat"] && $result["hcf.kit"] && !$result["hcf.fly"], "herencia simple");

$result = RankPermissionResolver::resolve($ranks, "owner");
check($result["hcf.fly"] && !$result["hcf.kit"], "padres multiples y precedencia local");

$result = RankPermissionResolver::resolve($ranks, "owner", ["hcf.fly" => false, "hcf.kit" => true]);
check(!$result["hcf.fly"] && $result["hcf.kit"], "permisos individuales prioritarios");

$diamond = $ranks + [
    "elite" => ["inherits" => ["vip", "staff"], "permissions" => ["hcf.rare" => true]]
];
$result = RankPermissionResolver::resolve($diamond, "elite");
check($result["hcf.fly"] && $result["hcf.kit"] && $result["hcf.rare"], "herencia en diamante");

try{
    RankPermissionResolver::resolve([
        "a" => ["inherits" => ["b"], "permissions" => []],
        "b" => ["inherits" => ["a"], "permissions" => []]
    ], "a");
    throw new RuntimeException("No se detecto el ciclo");
}catch(DomainException $e){
    check(true, "deteccion de ciclo");
}

try{
    RankPermissionResolver::resolve($ranks, "unknown");
    throw new RuntimeException("No se detecto grupo inexistente");
}catch(DomainException $e){
    check(true, "rango inexistente");
}

echo "Pruebas finalizadas correctamente." . PHP_EOL;
