<?php

declare(strict_types=1);

require_once __DIR__ . "/../src/RyzeMCBE/HardCoreFactions/combat/CombatState.php";
use RyzeMCBE\HardCoreFactions\combat\CombatState;

function verifyCombat(bool $ok, string $label) : void{
    if(!$ok){throw new RuntimeException($label);}
    echo "OK: " . $label . PHP_EOL;
}

$s = new CombatState();
$s->connect("new", true, 1000, true);
verifyCombat($s->pvpRemaining("new", 1000) === 3600, "primera conexion da una hora de PvP Timer");
verifyCombat($s->pvpRemaining("new", 5000) === 3600, "el tiempo se pausa en una zona segura");
$s->location("new", 5000, false);
verifyCombat($s->pvpRemaining("new", 5060) === 3540, "fuera de Spawn consume solo tiempo conectado");
$s->location("new", 5070, true);
verifyCombat($s->pvpRemaining("new", 6000) === 3530, "entrar en Spawn cobra el tramo anterior y pausa");
$s->location("new", 6000, false);
$s->disconnect("new", 6030);
verifyCombat($s->pvpRemaining("new", 9000) === 3500, "desconexion conserva el restante sin consumir offline");
$restored = new CombatState($s->snapshot());
$restored->connect("new", false, 9000, false);
verifyCombat($restored->pvpRemaining("new", 9030) === 3470, "reinicio restaura el tiempo sin regalar otra hora");
$restored->connect("new", true, 9030, false);
verifyCombat($restored->pvpRemaining("new", 9030) === 3470, "evento de conexion repetido no reinicia proteccion");
verifyCombat($restored->enablePvp("new", 9030) && $restored->pvpRemaining("new", 9030) === 0,
    "pvp enable desactiva el timer");
verifyCombat(!$restored->enablePvp("new", 9030), "desactivar dos veces informa que ya esta desactivado");
$restored->disconnect("new", 9030);
$restored = new CombatState($restored->snapshot()); $restored->connect("new", false, 9500, false);
verifyCombat($restored->pvpRemaining("new", 9500) === 0, "la desactivacion sobrevive desconexion y reinicio");
$restored->connect("old", false, 9500, false);
verifyCombat($restored->pvpRemaining("old", 9500) === 0, "jugador existente sin registro no recibe timer nuevo");
$restored->tag("new", "old", 9500);
verifyCombat($restored->tagRemaining("new", 9500) === 25 && $restored->tagRemaining("old", 9500) === 25,
    "un golpe valido etiqueta a ambos durante 25 segundos");
$restored->connect("third", false, 9510, false);
$restored->tag("third", "old", 9510);
verifyCombat($restored->tagRemaining("old", 9510) === 25 && $restored->tagRemaining("third", 9510) === 25,
    "victima ya etiquetada tambien etiqueta a un atacante nuevo");
$restored->tag("new", "old", 9520);
verifyCombat($restored->tagRemaining("new", 9520) === 25 && $restored->tagRemaining("old", 9520) === 25,
    "golpes sucesivos renuevan ambos plazos");
$restored->disconnect("new", 9521);
$copy = new CombatState($restored->snapshot()); $copy->connect("new", false, 9530, true);
verifyCombat($copy->tagRemaining("new", 9530) === 15, "reconectar o reiniciar no borra el tag vigente");
verifyCombat($copy->tagRemaining("new", 9545) === 0, "el tag vence incluso sin conexion");
$restored->connect("protected", true, 9520, false); $restored->tag("protected", "old", 9521);
verifyCombat($restored->tagRemaining("protected", 9521) === 0 && $restored->tagRemaining("old", 9521) === 24,
    "el timer impide iniciar o renovar combate");
$restored->tag("new", "new", 9521);
verifyCombat($restored->tagRemaining("new", 9521) === 24, "autolesion no renueva tag");
$restored->death("old");
verifyCombat($restored->tagRemaining("old", 9521) === 0 && $restored->pvpRemaining("old", 9521) === 0,
    "morir limpia combate antes de reaparecer sin DeathBan");
$restored->respawn("old", 9522, true);
verifyCombat($restored->pvpRemaining("old", 10000) === 3600, "respawn concede otra hora y pausa en Spawn");
$restored->location("old", 10000, false);
verifyCombat($restored->pvpRemaining("old", 14000) === 0, "expiracion natural no deja valores negativos");
$restored->disconnect("old", 14000); $restored->connect("old", false, 15000, false);
verifyCombat($restored->pvpRemaining("old", 15000) === 0, "reconexion despues de expirar no renueva proteccion");
$clock = new CombatState([], 60, 7); $clock->connect("x", true, 100, false);
verifyCombat($clock->pvpRemaining("x", 110) === 50 && $clock->pvpRemaining("x", 105) === 50 &&
    $clock->pvpRemaining("x", 111) === 49, "retraso del reloj no aumenta ni cobra dos veces el timer");
verifyCombat($clock->consumeDirty() && !$clock->consumeDirty(), "solo marca datos modificados para SQL");
foreach([["pvpRemaining" => "3600", "tagUntil" => 0], ["pvpRemaining" => -1, "tagUntil" => 0],
    ["pvpRemaining" => 0, "tagUntil" => -1]] as $bad){
    try{new CombatState(["x" => $bad]); throw new LogicException("Se acepto registro corrupto");}
    catch(RuntimeException $e){verifyCombat(!$e instanceof LogicException, "rechaza registro de combate corrupto sin resetearlo");}
}
try{new CombatState([], 0, 25); throw new LogicException("Duracion invalida aceptada");}
catch(InvalidArgumentException){verifyCombat(true, "configuracion con duracion invalida se rechaza");}
echo "Estado de combate verificado." . PHP_EOL;
