<?php

declare(strict_types=1);

require_once __DIR__ . "/../src/RyzeMCBE/HardCoreFactions/claim/MapGeometry.php";
require_once __DIR__ . "/../src/RyzeMCBE/HardCoreFactions/claim/ClaimGeometry.php";
require_once __DIR__ . "/../src/RyzeMCBE/HardCoreFactions/faction/FactionState.php";

use RyzeMCBE\HardCoreFactions\claim\MapGeometry;
use RyzeMCBE\HardCoreFactions\faction\FactionState;

function expect(bool $ok, string $label) : void{
    if(!$ok){throw new RuntimeException($label);}
    echo "OK: " . $label . PHP_EOL;
}
function disallowed(callable $run, string $label) : void{
    try{$run();}catch(DomainException){expect(true, $label); return;}
    throw new RuntimeException("No se rechazo: " . $label);
}
function p(int $x, int $z, string $world = "world") : array{return ["world" => $world, "x" => $x, "y" => 64, "z" => $z];}

$rectangle = ["world" => "world", "x1" => -20, "x2" => 10, "z1" => -30, "z2" => 40];
$pillars = MapGeometry::pillars($rectangle, 64, -64, 320);
expect(count($pillars) === 160 && $pillars[0] === [-20, 64, -30] && $pillars[39] === [-20, 103, -30], "cuatro columnas de 40 bloques desde Y actual");
expect(count(MapGeometry::pillars($rectangle, 315, -64, 320)) === 20, "recorta altura maxima del mundo");
expect(count(MapGeometry::pillars($rectangle, -70, -64, 320)) === 136, "recorta altura minima sin desplazar el extremo superior");
expect(count(MapGeometry::pillars(["x1" => 2, "x2" => 2, "z1" => 3, "z2" => 3], 64, -64, 320)) === 40, "deduplica esquinas de claims de un bloque");

$s = new FactionState();
foreach(["leader", "co", "owner", "member", "enemy"] as $uuid){$s->observe($uuid, ucfirst($uuid));}
$s->create("leader", "Alpha", 1000);
foreach(["co", "owner", "member"] as $uuid){$s->invite("leader", $uuid, 1000); $s->join($uuid, "Alpha", 1000);}
$s->setCoLeader("leader", "co", true);
$s->setFactionBalance("Alpha", 10000);
$s->claim("leader", p(500, 500), p(520, 520));
$record = $s->registerSubclaim("owner", "world", 505, 64, 506, 3000);
expect($record["owner"] === "owner" && $record["faction"] === "alpha", "miembro crea subclaim identificado por UUID");
expect($s->canUseSubclaim("owner", $record, 3000), "dueno puede abrir el cofre");
expect($s->canUseSubclaim("leader", $record, 3000) && $s->canUseSubclaim("co", $record, 3000), "lider y co-lider pueden abrir o romper cofre");
expect(!$s->canUseSubclaim("member", $record, 3000) && !$s->canUseSubclaim("enemy", $record, 3000), "otros miembros y enemigos no tienen acceso privado");
expect(!$s->canUseSubclaim(null, $record, 3000), "automatizacion sin propietario no extrae de un subclaim activo");
expect($s->canUseSubclaim("owner", $record, 3000, true), "dueno puede editar o romper cartel");
expect(!$s->canUseSubclaim("leader", $record, 3000, true) && !$s->canUseSubclaim("co", $record, 3000, true), "cartel reservado al dueno como en Vital");
disallowed(fn() => $s->registerSubclaim("member", "world", 505, 64, 506, 3000), "no reasignar cartel ajeno activo");
disallowed(fn() => $s->registerSubclaim("owner", "world", 900, 64, 900, 3000), "no crear fuera del claim");
disallowed(fn() => $s->registerSubclaim("owner", "Nether", 505, 64, 506, 3000), "no crear usando coordenadas de otro mundo");
disallowed(fn() => $s->registerSubclaim("enemy", "world", 505, 64, 507, 3000), "no crear en faccion ajena");
$s->observe("owner", "OwnerRenamed");
expect($s->canUseSubclaim("owner", $record, 3000) && !$s->canUseSubclaim("member", $record, 3000), "renombrar jugador no cambia propiedad UUID");
$copy = new FactionState($s->snapshot());
expect($copy->subclaimAt("world", 505, 64, 506) === $record, "snapshot restaura registro privado completo");
$copy->leave("owner", 3000);
expect(!$copy->subclaimActive($record, 3000) && $copy->canUseSubclaim("member", $record, 3000), "salir de la faccion desactiva el subclaim anterior");
for($i = 0; $i < 4; ++$i){$s->death("leader", 3000);}
expect($s->info("alpha", 3000)["dtr"] === 0.0 && $s->canUseSubclaim("enemy", $record, 3000), "DTR cero abre cofre y cartel privados");
disallowed(fn() => $s->registerSubclaim("owner", "world", 505, 64, 507, 3000), "no crear privacidad nueva estando raidable");
expect(!$s->canUseSubclaim("member", $record, 4800), "recuperar DTR restaura privacidad");
$copy = new FactionState($s->snapshot());
$copy->unclaim("leader", 4800);
expect($copy->subclaimAt("world", 505, 64, 506) === null, "unclaim elimina subclaims asociados");
$copy = new FactionState($s->snapshot());
$copy->administrativeUnclaim("Alpha");
expect($copy->subclaimAt("world", 505, 64, 506) === null, "borrado administrativo limpia subclaims");
$copy = new FactionState($s->snapshot());
$copy->disband("leader");
expect($copy->subclaimAt("world", 505, 64, 506) === null, "disolver no deja candados huerfanos");
$s->removeSubclaim("world", 505, 64, 506);
expect($s->subclaimAt("world", 505, 64, 506) === null, "borrar cartel elimina registro");

$safe = new FactionState();
$safe->administrativeClaim("Nether_Spawn", p(-20, -20, "Nether"), p(20, 20, "Nether"), true);
expect($safe->regionAt("Nether", 0, 0)["type"] === "spawn", "Nether_Spawn usa el mismo tipo seguro que Spawn");
$legacy = $safe->snapshot(); $legacy["system-claims"]["nether_spawn"]["type"] = "protection";
$restored = new FactionState($legacy);
expect($restored->regionAt("Nether", 0, 0)["type"] === "spawn" && $restored->consumeDirty(), "zona Nether_Spawn anterior se actualiza y queda pendiente de guardar");
$restored->administrativeClaim("NorthRoad", p(500, 500), p(510, 510), true);
expect($restored->regionAt("world", 505, 505)["type"] === "protection", "roads conservan proteccion sin volverse spawn");
echo "Mapas, reglas de subclaims y Nether_Spawn verificados." . PHP_EOL;
