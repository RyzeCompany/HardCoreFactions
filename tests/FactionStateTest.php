<?php

declare(strict_types=1);

require_once __DIR__ . "/../src/RyzeMCBE/HardCoreFactions/faction/FactionState.php";

use RyzeMCBE\HardCoreFactions\faction\FactionState;

function assertion(bool $ok, string $label) : void{
    if(!$ok){
        throw new RuntimeException("Fallo: " . $label);
    }
    echo "OK: " . $label . PHP_EOL;
}

$f = new FactionState([], 1800, 1.0, -1.0, 1.0, 5.0);
$f->observe("alice-uuid", "Alice");
$f->observe("bob-uuid", "Bob");
$f->observe("charlie-uuid", "Charlie");
$f->create("alice-uuid", "TestFaction", 1000);
assertion($f->getFactionId("alice-uuid") === "testfaction", "creacion de faccion");
assertion($f->info("TestFaction", 1000)["dtr"] === 1.0, "DTR inicial");
$f->invite("alice-uuid", "bob-uuid", 1000);
assertion($f->pendingInvites("bob-uuid", 1000) === ["TestFaction"], "invitaciones pendientes");
$f->deny("bob-uuid", "testfaction", 1000);
assertion($f->pendingInvites("bob-uuid", 1000) === [], "rechazar invitacion");
$f->invite("alice-uuid", "bob-uuid", 1000);
try{
    $f->join("bob-uuid", "TestFaction", 1601);
    throw new RuntimeException("Se acepto invitacion expirada");
}catch(DomainException){
    assertion(true, "expiracion de invitaciones");
}
$f->invite("alice-uuid", "bob-uuid", 1601);
$f->join("bob-uuid", "TestFaction", 1601);
assertion($f->info("testfaction", 1601)["maxDtr"] === 2.0, "DTR maximo por miembros");
assertion(abs($f->info("testfaction", 2501)["dtr"] - 1.5) < 0.001, "regeneracion lineal");
$f->death("bob-uuid", 2501);
assertion(abs($f->info("testfaction", 2501)["dtr"] - 0.5) < 0.001, "DTR desciende por muerte");
assertion(abs($f->info("testfaction", 3100)["dtr"] - (0.5 + 1.5 * (599 / 900))) < 0.001, "muerte sin raid conserva fin de regeneracion");
$f->death("alice-uuid", 3100);
$f->death("alice-uuid", 3100); // Dos muertes sucesivas llevan a raid
assertion($f->info("testfaction", 3100)["raidable"] === true, "faccion raidable con DTR <= cero");
assertion($f->info("testfaction", 3100)["recoveryTo"] === 4900, "raid reinicia recuperacion");
assertion(abs($f->info("testfaction", 4900)["dtr"] - 2.0) < 0.001, "regeneracion recupera maximo");
$f->setCoLeader("alice-uuid", "bob-uuid", true);
$f->invite("bob-uuid", "charlie-uuid", 4900);
$f->join("charlie-uuid", "testfaction", 4901);
$f->kick("bob-uuid", "charlie-uuid", 4902);
assertion($f->getFactionId("charlie-uuid") === null, "co-lider expulsa miembro");
try{
    $f->disband("bob-uuid");
    throw new RuntimeException("Un no-lider disolvio la faccion");
}catch(DomainException){
    assertion(true, "solo lider disuelve");
}
$f->observe("bob-uuid", "BobRenamed");
assertion($f->findUuid("BobRenamed") === "bob-uuid", "renombre vinculado a UUID");
$dump = $f->snapshot();
$restored = new FactionState($dump);
assertion($restored->getFactionId("bob-uuid") === "testfaction", "persistencia/restauracion");
$restored->disband("alice-uuid");
assertion($restored->getFactionId("alice-uuid") === null, "disolucion libera miembros");
$capped = new FactionState();
for($i=0; $i<9; ++$i){$capped->observe("u".$i, "Player".$i);}
$capped->create("u0", "Capped", 1000);
for($i=1; $i<8; ++$i){$capped->invite("u0", "u".$i, 1000); $capped->join("u".$i, "Capped", 1000);}
$capped->invite("u0", "u8", 1000);
try{$capped->join("u8", "Capped", 1000); throw new LogicException("Se permitio un noveno miembro");}
catch(DomainException){assertion($capped->getFactionId("u8") === null && count($capped->info("Capped",1000)["members"]) === 8, "limite de ocho miembros se revalida al aceptar invitacion");}
echo "Todas las pruebas de facciones superadas." . PHP_EOL;

