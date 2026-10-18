<?php

declare(strict_types=1);
require_once __DIR__ . "/../src/RyzeMCBE/HardCoreFactions/koth/KothState.php";
use RyzeMCBE\HardCoreFactions\koth\KothState;
function checkKoth(bool $ok, string $label) : void{
    if(!$ok){throw new RuntimeException($label);} echo "OK: " . $label . PHP_EOL;
}
$s = new KothState(); $s->start("arena", 301);
checkKoth($s->remaining(1000) === 301, "sin capturador se conserva duracion completa configurada");
checkKoth($s->step(["alice", "bob"], 1000) === ["capturer" => "alice"], "primer jugador elegible comienza captura");
checkKoth($s->step(["bob", "alice"], 1010) === [] && $s->remaining(1010) === 291, "oponentes no detienen al capturador que sigue dentro");
checkKoth($s->step(["bob"], 1011) === ["capturer" => "bob"] && $s->remaining(1011) === 301,
    "salir o morir pierde progreso y otro jugador comienza de cero");
$s->step([], 1020);
checkKoth($s->active()["capturer"] === null && $s->remaining(5000) === 301, "cerro vacio no consume el contador");
$s->step(["bob"], 5000);
checkKoth($s->step(["bob"], 5300) === [] && $s->remaining(5300) === 1, "no entrega premio antes de completar el tiempo");
checkKoth($s->step(["bob"], 5301) === ["winner" => "bob"] && $s->active() === null, "captura completada finaliza el evento una sola vez");
checkKoth($s->step(["bob"], 5302) === [], "tick repetido no concede otro premio");
$s->start("arena", 30); $s->step(["alice"], 6000);
$reloaded = new KothState($s->active()); $reloaded->resetCapture();
checkKoth($reloaded->active()["arena"] === "arena" && $reloaded->remaining(9000) === 30,
    "reinicio conserva evento sin regalar tiempo de captura desconectado");
echo "KOTH verificado." . PHP_EOL;
