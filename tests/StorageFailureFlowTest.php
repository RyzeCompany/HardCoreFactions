<?php

declare(strict_types=1);

require_once __DIR__ . "/support/FlowBootstrap.php";
use pocketmine\entity\projectile\EnderPearl;
use pocketmine\event\entity\ProjectileLaunchEvent;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\player\Player;
use RyzeMCBE\HardCoreFactions\claim\TerritoryListener;
function failureCheck(bool $ok,string $label) : void{if(!$ok){throw new RuntimeException($label);}echo "OK: ".$label.PHP_EOL;}
$db=tempnam(sys_get_temp_dir(),"hcf-fail-");$folder=sys_get_temp_dir()."/hcf-fail-".bin2hex(random_bytes(5));mkdir($folder);$active=null;
[$core,$sql,$store,$server,$world]=flowCore($db,$folder,static function(Throwable $e) use (&$active) : void{(new ReflectionMethod($active,"storageError"))->invoke($active,$e);});$active=$core;
$listeners=count($server->listeners);$tasks=count($core->getScheduler()->tasks);$sql->failNextWrite=true;
$store->replace("profiles",["a"=>["rank"=>"default"],"b"=>["rank"=>"default"]]);$store->flush();$sql->drain();
failureCheck(!$core->isReady() && !$store->isReady(),"error SQL invalida el nucleo y ejecuta rollback");
failureCheck(count($server->listeners)===$listeners && count($core->getScheduler()->tasks)===$tasks,"fallo conserva listeners de proteccion y no programa deshabilitarlos en servidor vivo");
$p=new Player("Alice",$world);$damage=new EntityDamageEvent($p);(new TerritoryListener($core))->onDamage($damage);
failureCheck($damage->isCancelled(),"proteccion sigue cancelando daño despues del fallo");
$launch=new ProjectileLaunchEvent(new EnderPearl($p));$core->getGameplayManager()->onLaunch($launch);
failureCheck($launch->isCancelled(),"eventos tardios se cancelan sin volver a consultar SQL fallido");
foreach($core->getScheduler()->tasks as $task){($task->closure)();}
failureCheck(!$core->isReady(),"ciclo programado queda inactivo y no reactiva datos parciales");
$store->close();unlink($db);foreach(glob($folder."/*") as $f){unlink($f);}rmdir($folder);
echo "Estado de fallo protegido verificado.".PHP_EOL;
