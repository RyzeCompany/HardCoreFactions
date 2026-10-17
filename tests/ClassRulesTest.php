<?php

declare(strict_types=1);

require_once __DIR__ . "/../src/RyzeMCBE/HardCoreFactions/classes/ClassRules.php";
use RyzeMCBE\HardCoreFactions\classes\ClassRules;
function checkClass(bool $ok, string $label) : void{
    if(!$ok){throw new RuntimeException($label);} echo "OK: " . $label . PHP_EOL;
}
$settings = yaml_parse_file(__DIR__ . "/../resources/classes.yml"); $rules = new ClassRules($settings["classes"]);
$expected = [
    "bard" => ["golden_helmet", "golden_chestplate", "golden_leggings", "golden_boots"],
    "archer" => ["leather_helmet", "leather_chestplate", "leather_leggings", "leather_boots"],
    "rogue" => ["chainmail_helmet", "chainmail_chestplate", "chainmail_leggings", "chainmail_boots"],
    "mage" => ["golden_helmet", "chainmail_chestplate", "chainmail_leggings", "golden_boots"],
    "miner" => ["iron_helmet", "iron_chestplate", "iron_leggings", "iron_boots"],
    "ninja" => ["golden_helmet", "leather_chestplate", "leather_leggings", "golden_boots"]
];
foreach($expected as $name => $armor){
    checkClass($rules->detect($armor) === $name, "armadura completa activa " . $name);
    $mixed = $armor; $mixed[0] = "air";
    checkClass($rules->detect($mixed) === null, "pieza faltante desactiva " . $name);
}
checkClass($rules->definition("archer")["max-energy"] === 60 && $rules->definition("bard")["max-energy"] === 120 &&
    $rules->definition("mage")["max-energy"] === 120, "limites de energia coinciden con Vital");
checkClass($rules->definition("bard")["abilities"]["blaze_powder"]["ticks"] === 150 &&
    $rules->definition("bard")["abilities"]["magma_cream"]["ticks"] === 2500, "duraciones especiales de Bard no se redondean ni reemplazan");
checkClass($rules->definition("archer")["abilities"]["sugar"]["cost"] === 20 &&
    $rules->definition("archer")["abilities"]["feather"]["cost"] === 30, "Archer usa los costes de Vital");
foreach($rules->definition("mage")["abilities"] as $ability){checkClass($ability["targets"] === "enemies", "hechizo Mage respeta objetivo enemigo anunciado");}
checkClass(ClassRules::cardinal(0) === ClassRules::cardinal(360) && ClassRules::cardinal(90) === "W" &&
    ClassRules::cardinal(270) === "E", "sectores de orientacion de Rogue conservan limites y normalizan yaw");
checkClass($settings["rogue-backstab-damage"] === 8.0 && $settings["rogue-cooldown-seconds"] === 6,
    "backstab conserva ocho puntos extra y seis segundos de cooldown");
checkClass($settings["archer-mark-seconds"] === 10 && $settings["archer-mark-extra-damage"] === 2.0,
    "Archer conserva el bonus real de Vital y su marca de diez segundos");
echo "Reglas de clases verificadas." . PHP_EOL;
