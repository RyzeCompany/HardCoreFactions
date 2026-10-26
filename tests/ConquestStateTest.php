<?php

declare(strict_types=1);

require_once __DIR__ . "/../src/RyzeMCBE/HardCoreFactions/conquest/ConquestState.php";
use RyzeMCBE\HardCoreFactions\conquest\ConquestState;

function cqCheck(bool $ok, string $label) : void{
    if(!$ok){throw new RuntimeException($label);} echo "OK: " . $label . PHP_EOL;
}
function cqReject(callable $run, string $label) : void{
    try{$run();}catch(DomainException|RuntimeException $e){cqCheck(true, $label); return;}
    throw new RuntimeException("Se permitio: " . $label);
}
$rules = ConquestState::rules([]);
cqCheck($rules["capture-seconds"] === 30 && $rules["points-to-win"] === 250 && $rules["death-penalty"] === 20,
    "defaults explicitos: 30 segundos, 250 puntos y penalizacion 20");
foreach([["capture-seconds" => 0], ["points-per-capture" => -1], ["points-to-win" => 1.5],
    ["death-penalty" => -1], ["winner-keys" => 65], ["winner-crate" => "KOTH"]] as $invalid){
    cqReject(fn() => ConquestState::rules($invalid), "configuracion invalida se rechaza antes de jugar");
}
$teams = ["alpha" => ["token" => "alpha-old", "name" => "Alpha"], "bravo" => ["token" => "bravo", "name" => "Bravo"]];
$s = new ConquestState(); $s->start("arena", $rules);
cqReject(fn() => $s->start("other", $rules), "solo un Conquest activo");
$players = ["red" => ["alice" => "alpha", "bob" => "bravo"], "blue" => ["carol" => "alpha"], "green" => ["dave" => "bravo"]];
$s->step($players, $teams, 1000);
cqCheck($s->active()["captures"]["red"]["player"] === "alice" && $s->active()["scores"]["alpha"]["points"] === 0,
    "entrar inicia captura sin dar puntos de inmediato");
$players["red"] = ["bob" => "bravo", "alice" => "alpha"];
$s->step($players, $teams, 1010);
cqCheck($s->active()["captures"]["red"]["player"] === "alice" && $s->remaining("red", 1010) === 20,
    "un rival no pausa la captura del jugador que sigue dentro");
$s->step($players, $teams, 1029);
cqCheck($s->active()["scores"]["alpha"]["points"] === 0, "no puntua antes del intervalo completo");
$s->step($players, $teams, 1030);
cqCheck($s->active()["scores"]["alpha"]["points"] === 2 && $s->active()["scores"]["bravo"]["points"] === 1,
    "dos zonas de una faccion suman en paralelo y otra faccion conserva su zona");
$s->step($players, $teams, 1030);
cqCheck($s->active()["scores"]["alpha"]["points"] === 2, "tick repetido no duplica puntos");
unset($players["red"]["alice"]); $s->step($players, $teams, 1035);
cqCheck($s->active()["captures"]["red"]["player"] === "bob" && $s->remaining("red", 1035) === 30,
    "sacar al capturador entrega el control al rival con un intervalo nuevo");
$players["blue"]["carol"] = "bravo"; $s->step($players, $teams, 1036);
cqCheck($s->active()["captures"]["blue"]["team"] === "bravo" && $s->remaining("blue", 1036) === 30,
    "cambiar de faccion no transfiere el tiempo ya capturado");
$s->release("bob");
cqCheck($s->active()["captures"]["red"] === null, "salida inmediata libera la zona antes del siguiente tick");
$s->step([], $teams, 1100);
cqCheck($s->active()["scores"]["alpha"]["points"] === 2 && $s->remaining("yellow", 1100) === 30,
    "zonas vacias no puntuan ni consumen intervalos");
cqCheck($s->penalize("alpha", "wrong") === 0 && $s->active()["scores"]["alpha"]["points"] === 2,
    "una identidad de faccion distinta no toca puntuaciones antiguas");
cqCheck($s->penalize("alpha", "alpha-old") === 2 && $s->active()["scores"]["alpha"]["points"] === 0,
    "penalizacion por muerte nunca baja de cero");
cqCheck($s->penalize("alpha", "alpha-old") === 0 && $s->penalize("unknown", "none") === 0,
    "morir con cero o sin participar no crea puntos negativos");
$s->step(["red" => ["alice" => "alpha"]], $teams, 2000);
$s->step(["red" => ["alice" => "alpha"]], $teams, 2030);
$restored = new ConquestState($s->active()); $restored->resetCaptures();
cqCheck($restored->active()["scores"]["alpha"]["points"] === 1 && $restored->remaining("red", 5000) === 30,
    "reinicio conserva puntos pero no regala captura durante tiempo desconectado");
$teams["alpha"]["token"] = "alpha-new"; $restored->step([], $teams, 5000);
cqCheck(!isset($restored->active()["scores"]["alpha"]), "disolver y recrear el mismo nombre no hereda puntos");
$lag = new ConquestState(); $lag->start("lag", $rules); $lag->step(["red" => ["alice" => "alpha"]], $teams, 1);
$lag->step(["red" => ["alice" => "alpha"]], $teams, 100000);
cqCheck($lag->active()["scores"]["alpha"]["points"] === 1, "tick retrasado no inventa cientos de capturas no observadas");
$win = new ConquestState(); $fast = ConquestState::rules(["capture-seconds" => 1, "points-per-capture" => 5, "points-to-win" => 10]);
$win->start("final", $fast); $win->step(["red" => ["alice" => "alpha"], "blue" => ["carol" => "alpha"]], $teams, 1);
$result = $win->step(["red" => ["alice" => "alpha"], "blue" => ["carol" => "alpha"]], $teams, 2);
cqCheck($result["winner"]["winner"] === "alpha" && $result["winner"]["scores"]["alpha"]["points"] === 10 && $win->active() === null,
    "objetivo configurable produce una sola victoria de faccion");
cqCheck($win->step($players, $teams, 3) === [], "evento resuelto no vuelve a generar premios");
$win->start("cancel", $rules); $win->stop(); cqCheck($win->active() === null, "stop no declara un ganador");
$bad = $s->active(); $bad["scores"]["alpha"]["points"] = -1;
cqReject(fn() => new ConquestState($bad), "carga SQL rechaza puntuaciones negativas");
$bad = $s->active(); unset($bad["captures"]["red"]);
cqReject(fn() => new ConquestState($bad), "carga SQL rechaza una zona ausente");
