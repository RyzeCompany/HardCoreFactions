<?php

declare(strict_types=1);

require_once __DIR__ . "/../src/RyzeMCBE/HardCoreFactions/claim/ClaimGeometry.php";
require_once __DIR__ . "/../src/RyzeMCBE/HardCoreFactions/faction/FactionState.php";

use RyzeMCBE\HardCoreFactions\claim\ClaimGeometry;
use RyzeMCBE\HardCoreFactions\faction\FactionState;

function verify(bool $result, string $label) : void{
    if(!$result){throw new RuntimeException($label);}
    echo "OK: " . $label . PHP_EOL;
}

function rejected(callable $run, string $label) : void{
    try{$run();}catch(DomainException){verify(true, $label); return;}
    throw new RuntimeException("Se permitio: " . $label);
}

function point(int $x, int $z, int $y = 64, string $world = "world") : array{
    return ["world" => $world, "x" => $x, "y" => $y, "z" => $z];
}

$s = new FactionState();
foreach(["alice", "bob", "charlie", "dave"] as $id){$s->observe($id, ucfirst($id));}
$s->create("alice", "Alpha", 1000);
$s->create("charlie", "Bravo", 1000);
$s->invite("alice", "bob", 1000);
$s->join("bob", "Alpha", 1000);
verify($s->balance("alice") === 0 && $s->factionBalance("alpha") === 200, "saldo personal 0 y banco inicial 200 como Vital");
$a = point(500, 500); $b = point(510, 510);
verify($s->quoteClaim("alice", $a, $b) === 560, "coste diagonal truncada 14 por 40, no area");
verify($s->quoteClaim("alice", $b, $a) === 560, "seleccion invertida conserva coste");
verify($s->quoteClaim("alice", $a, point(500, 500, 74)) === 400, "la altura participa en el coste igual que en Vital");
verify($s->quoteClaim("alice", $a, point(700, 500)) === 8000, "distancia 200 permitida");
rejected(fn() => $s->quoteClaim("alice", $a, point(701, 500)), "distancia 201 rechazada");
rejected(fn() => $s->quoteClaim("alice", $a, point(510, 510, 64, "Nether")), "no mezclar esquinas de mundos");
rejected(fn() => $s->quoteClaim("alice", point(10, 10), point(20, 20)), "faccion no reclama cerca de spawn");
rejected(fn() => $s->quoteClaim("bob", $a, $b), "miembro no puede iniciar ni confirmar claim");
rejected(fn() => $s->claim("alice", $a, $b), "banco insuficiente impide compra");
verify($s->claimFor("alpha") === null && $s->factionBalance("alpha") === 200, "compra rechazada no cobra ni crea claim");

$s->setFactionBalance("Alpha", 2000);
$s->withdraw("alice", "500");
verify($s->balance("alice") === 500 && $s->factionBalance("alpha") === 1500, "retiro mueve ambos saldos");
$s->pay("alice", "bob", 120);
verify($s->balance("alice") === 380 && $s->balance("bob") === 120, "pago sin crear dinero");
$s->deposit("bob", "all");
verify($s->balance("bob") === 0 && $s->factionBalance("alpha") === 1620, "miembro deposita all en su banco");
rejected(fn() => $s->withdraw("bob", "1"), "miembro no puede retirar");
$s->setCoLeader("alice", "bob", true);
$s->withdraw("bob", "20");
verify($s->balance("bob") === 20 && $s->factionBalance("alpha") === 1600, "co-lider puede retirar");
foreach(["0", "-1", "1.5", "1e3", "NaN", "99999999999999999999999999"] as $invalid){
    rejected(fn() => $s->deposit("alice", $invalid), "rechazar cantidad invalida " . $invalid);
}
$balance = $s->balance("alice");
rejected(fn() => $s->pay("alice", "alice", 1), "rechazar autopago");
rejected(fn() => $s->pay("alice", "bob", 9999), "rechazar saldo insuficiente en pagos");
verify($s->balance("alice") === $balance && $s->balance("bob") === 20, "rechazos conservan saldos");

$s->claim("bob", $a, $b);
verify($s->factionBalance("alpha") === 1040, "claim cobra exactamente una vez al banco");
rejected(fn() => $s->claim("alice", point(520, 520), point(530, 530)), "solo un claim por faccion");
verify($s->canBuild("bob", "world", 500, -50, 500, 3000, "world"), "miembro construye en todo el alto del claim");
verify(!$s->canBuild("charlie", "world", 510, 200, 510, 3000, "world"), "enemigo bloqueado incluso en bordes inclusivos");
verify($s->canBuild("charlie", "Nether", 500, 64, 500, 3000, "world"), "mismas coordenadas en otro mundo no coinciden");
verify($s->canBuild("charlie", "world", 511, 64, 510, 3000, "world"), "fuera del claim permite construir");
verify($s->canBuild("charlie", "world", 505, 64, 505, 3000, "world", "End", true), "god tiene bypass explicito");
verify(!$s->canBuild("alice", "world", 0, 64, 0, 3000, "world"), "warzone del mundo principal protegida");
verify(!$s->canBuild("alice", "End", 900, 64, 900, 3000, "world"), "End de Vital permanece protegido");
rejected(fn() => $s->quoteClaim("charlie", point(505, 505), point(520, 520)), "rectangulo parcialmente solapado rechazado");
rejected(fn() => $s->quoteClaim("charlie", point(490, 490), point(520, 520)), "rectangulo que contiene otro rechazado");
rejected(fn() => $s->quoteClaim("charlie", point(510, 510), point(520, 520)), "compartir una esquina ya ocupada rechazado");

$s->death("alice", 3000); $s->death("bob", 3000);
verify($s->info("alpha", 3000)["dtr"] === 0.0, "DTR llega exactamente a cero");
verify($s->canBuild("charlie", "world", 505, 64, 505, 3000, "world"), "raidable con DTR cero permite acceso enemigo");
rejected(fn() => $s->unclaim("alice", 3000), "no liberar territorio estando raidable");
rejected(fn() => $s->claim("charlie", $a, $b), "territorio raidable sigue teniendo dueno, no se roba el claim");
verify(!$s->canBuild("charlie", "world", 505, 64, 505, 4800, "world"), "al recuperar DTR vuelve la proteccion");
$s->unclaim("alice", 4800);
verify($s->regionAt("world", 505, 505) === null && $s->factionBalance("alpha") === 1040, "unclaim invalida indice y no devuelve dinero");

// Administrative claims require neither faction membership nor funds.
$beforeBank = $s->factionBalance("alpha");
$s->administrativeClaim("Spawn", point(-20, -20), point(20, 20), true);
$s->administrativeClaim("SouthRoad", point(600, 490), point(1000, 495), true);
verify($s->factionBalance("alpha") === $beforeBank && $s->getFactionId("dave") === null,
    "zonas administrativas no cobran y no crean membresias ficticias");
verify($s->regionAt("world", 0, 0)["type"] === "spawn", "Spawn se registra como zona segura");
verify($s->regionAt("world", 700, 492)["type"] === "protection", "otros nombres son proteccion, no zona sin PVP");
verify(!$s->canBuild("alice", "world", 700, 64, 492, 4800, "world"), "zonas administrativas bloquean incluso al lider");
rejected(fn() => $s->administrativeClaim("SouthRoad", point(1100, 500), point(1150, 500), true), "no duplicar nombre administrativo");
rejected(fn() => $s->administrativeClaim("OtherRoad", point(700, 492), point(800, 492), true), "god tampoco sobreescribe claims existentes");
rejected(fn() => $s->administrativeClaim("Alpha", point(700, 700), point(710, 710), true), "zona no suplanta nombre de faccion");
rejected(fn() => $s->create("dave", "SouthRoad", 4800), "faccion no suplanta nombre de zona");
$s->validateAdministrativeSelection(point(700, 700), point(1000, 700), false);
verify(true, "seleccion administrativa grande no exige god");
$s->administrativeClaim("Fungus", point(575, 425, 90), point(425, 575, 90));
verify($s->regionAt("world", 425, 575)["name"] === "Fungus" &&
    $s->regionAt("world", 575, 425)["name"] === "Fungus",
    "opclaim admite ambas esquinas invertidas del KOTH grande de la captura");
$s->administrativeClaim("LargeKoth", point(2000, 2000), point(3000, 3000));
verify($s->regionAt("world", 2500, 2500)["type"] === "protection" &&
    $s->factionBalance("alpha") === $beforeBank, "zona administrativa supera 250 bloques sin cobrar");
rejected(fn() => $s->administrativeClaim("Overlap", point(600, 480), point(1100, 600)),
    "zona administrativa grande sin god conserva comprobacion de solapamientos");
rejected(fn() => $s->validateAdministrativeSelection(point(-500, 500), point(500, -500), false),
    "zona administrativa grande sin god no atraviesa warzone");
$s->validateAdministrativeSelection(point(-100, -100), point(-50, -50), true);
verify(true, "god permite marcar spawn sin cobrar");
rejected(fn() => $s->administrativeClaim("Other", point(700, 700), point(710, 710, 64, "Nether"), true), "administrativo tambien exige un solo mundo");
$restored = new FactionState($s->snapshot());
verify($restored->regionAt("world", 700, 492)["name"] === "SouthRoad" && $restored->factionBalance("alpha") === 1040,
    "restaurar zonas administrativas y bancos conserva datos");
verify($restored->regionAt("world", 2500, 2500)["name"] === "LargeKoth",
    "zona administrativa grande conserva limites despues de restaurar");
$restored->administrativeUnclaim("southroad");
verify($restored->regionAt("world", 700, 492) === null, "borrado administrativo invalida indice");
$s->setFactionBalance("Bravo", 1000);
$s->administrativeUnclaim("Fungus");
$s->claim("charlie", $a, $b);
$s->disband("charlie");
verify($s->regionAt("world", 505, 505) === null, "disolver libera el claim y su indice");

// Revalidate both authorization and competing claims when accept arrives.
$s->quoteClaim("bob", point(900, 900), point(910, 910));
$s->setCoLeader("alice", "bob", false);
rejected(fn() => $s->claim("bob", point(900, 900), point(910, 910)), "democion durante seleccion impide accept");
$s->quoteClaim("alice", point(900, 900), point(910, 910));
$s->administrativeClaim("LateClaim", point(905, 905), point(915, 915));
rejected(fn() => $s->claim("alice", point(900, 900), point(910, 910)), "otro claim tras cotizar obliga a rechazar accept");
verify($s->factionBalance("alpha") === 1040, "accept rechazado conserva el banco");

$overflow = new FactionState();
$overflow->observe("owner", "Owner"); $overflow->observe("target", "Target");
$overflow->create("owner", "Overflow", 1);
$overflow->setFactionBalance("Overflow", PHP_INT_MAX);
$overflow->withdraw("owner", "all");
$overflow->setFactionBalance("Overflow", 1);
rejected(fn() => $overflow->withdraw("owner", "all"), "retiro no produce overflow de entero");
verify($overflow->balance("owner") === PHP_INT_MAX && $overflow->factionBalance("overflow") === 1,
    "overflow no modifica ni emisor ni receptor");
echo "Claims, protecciones y economia verificados." . PHP_EOL;
