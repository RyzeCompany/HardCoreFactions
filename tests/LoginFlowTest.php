<?php

declare(strict_types=1);

require_once __DIR__ . "/support/FlowBootstrap.php";
require_once __DIR__ . "/support/ClassDoubles.php";
require_once __DIR__ . "/support/PresentationDoubles.php";
require_once __DIR__ . "/support/WorldDoubles.php";

use pocketmine\event\player\PlayerJoinEvent;
use pocketmine\event\player\PlayerLoginEvent;
use pocketmine\event\player\PlayerMoveEvent;
use pocketmine\world\Position;
use RyzeMCBE\HardCoreFactions\combat\LoggerListener;
use RyzeMCBE\HardCoreFactions\faction\FactionListener;
use RyzeMCBE\HardCoreFactions\faction\FactionManager;
use RyzeMCBE\HardCoreFactions\player\HcfPlayer;

function loginCheck(bool $ok, string $label) : void{
    if(!$ok){throw new RuntimeException($label);} echo "OK: " . $label . PHP_EOL;
}
function loginTick($core, $sql) : void{
    foreach($core->getScheduler()->tasks as $task){($task->closure)();}
    $sql->drain();
}

$db = tempnam(sys_get_temp_dir(), "hcf-login-");
$folder = sys_get_temp_dir() . "/hcf-login-" . bin2hex(random_bytes(5)); mkdir($folder);
[$core, $sql, $store, $server, $world] = flowCore($db, $folder);
$logger = new LoggerListener($core);
$factions = new FactionListener($core->getFactionManager());
$player = new HcfPlayer("FirstLogin", $world); $player->playedBefore = false;
$uuid = FactionManager::uuid($player);

// RyzeMP calls PlayerLoginEvent before adding the player to getOnlinePlayers(),
// then waits for chunks/client acknowledgement before PlayerJoinEvent.
$login = new PlayerLoginEvent($player); $logger->onLogin($login);
if(method_exists($factions, "onLogin")){$factions->onLogin($login);}
$server->players = ["FirstLogin" => $player];
foreach(range(1, 5) as $_){loginTick($core, $sql);}
loginCheck($core->isReady(), "cinco ticks con el jugador online antes de Join no detienen el nucleo");
loginCheck(!$login->isCancelled() && $core->getFactionManager()->state()->balance($uuid) === 0,
    "primer login aceptado registra al usuario y su saldo antes de las tareas");
loginCheck($player->getNetworkSession()->sent === [], "no se envia sidebar antes de terminar el ingreso");

$join = new PlayerJoinEvent($player); $logger->onJoin($join);
foreach($server->listeners as $listener){if(method_exists($listener, "onJoin")){$listener->onJoin($join);}}
loginTick($core, $sql);
loginCheck($core->isReady() && $player->getNetworkSession()->sent !== [], "tras Join la presentacion funciona y el nucleo sigue disponible: " . implode("; ", $core->testLog));
$move = new PlayerMoveEvent($player, $player->getPosition(), new Position(501, 64, 500, $world));
$logger->onMove($move);
foreach($server->listeners as $listener){if(method_exists($listener, "onMove")){$listener->onMove($move);}}
foreach($server->listeners as $listener){if(method_exists($listener, "onMoved")){$listener->onMoved($move);}}
loginCheck(!$move->isCancelled(), "el primer ingreso permite caminar sin activar el bloqueo protector");

$core->getFactionManager()->state()->adjustBalance($uuid, 125); $core->getFactionManager()->flush(); $sql->drain();
$logger->onQuit(new \pocketmine\event\player\PlayerQuitEvent($player));
$server->players = [];
$returning = new HcfPlayer("FirstLogin", $world);
$reconnect = new PlayerLoginEvent($returning); $logger->onLogin($reconnect); $factions->onLogin($reconnect);
$server->players = ["FirstLogin" => $returning]; loginTick($core, $sql);
loginCheck($core->isReady() && $core->getFactionManager()->state()->balance($uuid) === 125,
    "reconectar durante pre-spawn conserva el saldo existente");

$rejected = new HcfPlayer("Rejected", $world); $denied = new PlayerLoginEvent($rejected); $denied->cancel(); $factions->onLogin($denied);
loginCheck(!isset($core->getFactionManager()->state()->snapshot()["users"][FactionManager::uuid($rejected)]),
    "un login cancelado no registra un usuario nuevo");
loginCheck($sql->waitCalls === 0, "registro y ciclos de ingreso no bloquean esperando SQL");
$server->players = []; $sql->drain(); $store->close(); unlink($db);
foreach(glob($folder . "/*") as $file){unlink($file);} rmdir($folder);
echo "Orden Login/online/ticks/Join y movimiento verificados con SQLite real y servidor simulado." . PHP_EOL;
