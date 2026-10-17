<?php

declare(strict_types=1);

require_once __DIR__ . "/../src/RyzeMCBE/HardCoreFactions/combat/LoggerState.php";
use RyzeMCBE\HardCoreFactions\combat\LoggerState;

function checkLogger(bool $ok, string $label) : void{
    if(!$ok){throw new RuntimeException($label);}
    echo "OK: " . $label . PHP_EOL;
}
$s = new LoggerState();
$p = ["world" => "world", "x" => 500.5, "y" => 64.0, "z" => 600.5];
$r = $s->create("owner", "Owner", $p, ["encoded-item"], 1000.0);
checkLogger($r["health"] === 60.0 && $r["expires"] === 1027.5, "logger conserva 60 de vida y 550 ticks de Vital");
checkLogger($s->active("owner", $r["token"], 1027.49) && !$s->active("owner", $r["token"], 1027.5), "expiracion exacta no permite muerte posterior al plazo");
$s->checkpoint("owner", $r["token"], $p, 17.5);
$copy = new LoggerState($s->snapshot());
checkLogger($copy->get("owner")["health"] === 17.5 && $copy->get("owner")["expires"] === 1027.5,
    "reinicio conserva vida y vencimiento sin volver a 60 ni reiniciar tiempo");
$s->retire("owner", $r["token"]);
checkLogger($s->get("owner") === null, "reconexion o expiracion de logger vivo no marca muerte ni consume inventario");
$new = $s->create("owner", "NewName", $p, ["fresh-item"], 1001.0);
checkLogger($new["token"] !== $r["token"], "cada desconexion tiene identidad unica aunque el UUID sea igual");
checkLogger($s->die("owner", $r["token"], 1002.0) === null, "aldeano obsoleto no puede matar otra sesion");
$dead = $s->die("owner", $new["token"], 1002.0);
checkLogger($dead["status"] === "dead" && $dead["drops"] === ["fresh-item"], "muerte conserva loot y crea pendiente para el propietario");
checkLogger($s->die("owner", $new["token"], 1002.0) === null, "muerte duplicada no cobra DTR ni emite loot de nuevo");
$copy = new LoggerState($s->snapshot());
checkLogger($copy->get("owner")["status"] === "dead", "muerte pendiente sobrevive reinicio");
$copy->retire("owner", $new["token"]);
checkLogger($copy->get("owner")["status"] === "dead", "expiracion nunca borra una muerte sin resolver");
try{$copy->create("owner", "Owner", $p, [], 2000.0); throw new LogicException("Se piso una muerte pendiente");}
catch(RuntimeException){checkLogger(true, "desconexion no pisa una muerte pendiente");}
$copy->resolveDeath("owner", "obsolete-token");
checkLogger($copy->get("owner")["status"] === "dead", "confirmacion vieja no resuelve otra muerte");
$copy->resolveDeath("owner", $new["token"]);
checkLogger($copy->get("owner")["status"] === "resolved" && $copy->get("owner")["drops"] === [],
    "resolver mantiene recibo de muerte sin guardar loot reutilizable");
$copy = new LoggerState($copy->snapshot());
checkLogger($copy->get("owner")["token"] === $new["token"], "recibo SQL conserva token para no borrar equipo nuevo tras reiniciar");
echo "Estado de Combat Logger verificado." . PHP_EOL;
