<?php

declare(strict_types=1);
require_once __DIR__ . "/support/FlowBootstrap.php";
require_once __DIR__ . "/support/EventDoubles.php";
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\event\player\PlayerDeathEvent;
use pocketmine\item\Item;
use pocketmine\player\GameMode;
use RyzeMCBE\HardCoreFactions\item\ItemCodec;
function eventCheck(bool $ok,string $label) : void{if(!$ok){throw new RuntimeException($label);}echo "OK: ".$label.PHP_EOL;}
function eventExpire($store,string $name) : void{$events=$store->collection("events");$events[$name]["until"]=time()-1;$store->replace("events",$events);}
function eventKeys($p,string $id) : int{$n=0;foreach($p->getInventory()->getContents() as $item){if($item->getNamedTag()->getString("HCF_Crate")===$id){$n+=$item->getCount();}}return $n;}
$db=tempnam(sys_get_temp_dir(),"hcf-events-");$folder=sys_get_temp_dir()."/hcf-events-".bin2hex(random_bytes(5));mkdir($folder);
[$core,$sql,$store,$server,$world]=flowCore($db,$folder);$a=new EventPlayer("Alice",$world);$b=new EventPlayer("Bob",$world);$server->players=["Alice"=>$a,"Bob"=>$b];$server->ops=["Alice"=>true];$a->permission=true;
foreach($server->players as $p){$core->getFactionManager()->observe($p);$core->getCombatManager()->connect($p);}$sql->drain();
$game=$core->getGameplayManager();$game->execute($b,"sotw",["on","1m"]);eventCheck(!$game->sotw(),"SOTW rechaza inicio por usuario sin OP");
$game->execute($a,"sotw",["on","1m"]);$damage=new EntityDamageEvent($a);$game->onDamage($damage);eventCheck($damage->isCancelled() && $game->eventRemaining("sotw")===60,"SOTW iniciado protege daño y conserva plazo");
$game->execute($a,"sotw",["on","5m"]);eventCheck($game->eventRemaining("sotw")===60,"segundo inicio no reemplaza evento activo");
$game->execute($a,"sotw",["off"]);$damage=new EntityDamageEvent($a);$game->onDamage($damage);eventCheck(!$damage->isCancelled(),"detener SOTW retira su proteccion");
$game->execute($a,"eotw",["on","1m"]);$game->onDeath(new PlayerDeathEvent($b));eventCheck($b->mode===GameMode::SPECTATOR,"EOTW cambia al fallecido a espectador nativo");
eventExpire($store,"eotw");$game->tick();$game->onDeath(new PlayerDeathEvent($a));eventCheck($a->mode===GameMode::SURVIVAL && $b->mode===GameMode::SURVIVAL && !isset($store->collection("events")["eotw"]),"EOTW expirado restaura fallecidos y no cambia nuevas muertes");
$game->execute($a,"keyall",["on","1m"]);eventCheck($game->eventRemaining("keyall")===0,"KeyAll valida existencia de todas sus crates antes de iniciar");
$crates=$core->getCrateManager();$records=[];foreach(["Silver","Hades","Hermes","Zeus","Swox","Summer","KOTH"] as $name){$records[strtolower($name)]=["name"=>$name,"key"=>ItemCodec::encode(new Item("key")),"keyFormat"=>$name];}(new ReflectionProperty($crates,"crates"))->setValue($crates,$records);
$game->execute($a,"keyall",["on","30s"]);$before=count($server->broadcasts);$game->tick();$game->tick();eventCheck(count($server->broadcasts)===$before+1,"KeyAll anuncia reserva de espacio una vez al llegar a treinta segundos");
$sql->drain();eventExpire($store,"keyall");$game->tick();eventCheck(eventKeys($a,"silver")===0,"KeyAll no entrega antes de confirmar revision SQL");$sql->drain();
eventCheck(eventKeys($a,"silver")===15 && eventKeys($b,"hades")===8 && eventKeys($a,"hermes")===5 && eventKeys($a,"zeus")===4 && eventKeys($a,"swox")===2 && eventKeys($a,"summer")===2,"KeyAll entrega cantidades configuradas a todos sin vidas ni comandos externos");
$game->tick();$sql->drain();eventCheck(eventKeys($a,"silver")===15 && !isset($store->collection("events")["keyall"]),"KeyAll completado no repite entrega en ticks siguientes");
$state=$core->getFactionManager()->state();$state->create("alice","Alpha",time());$koth=$core->getKothManager();
(new ReflectionProperty($koth,"arenas"))->setValue($koth,["hill"=>["name"=>"Hill","world"=>"world","x1"=>490,"x2"=>510,"y1"=>60,"y2"=>70,"z1"=>490,"z2"=>510]]);
$koth->execute($a,["start","Hill","1s"]);$sql->drain();$koth->tick();$capture=(new ReflectionProperty($koth,"state"))->getValue($koth);
eventCheck($capture->active()["capturer"]==="alice","KOTH asigna primer jugador elegible aunque haya rivales dentro");
$record=$capture->active();$record["since"]=time()-2;(new ReflectionProperty($capture,"active"))->setValue($capture,$record);$koth->tick();$sql->drain();$info=$state->info("Alpha",time());
eventCheck($info["points"]===5 && $info["kothCaptures"]===1 && eventKeys($a,"koth")>=1 && eventKeys($a,"koth")<=3,"captura KOTH confirma cinco puntos, una captura y una a tres llaves");
$keys=eventKeys($a,"koth");$koth->tick();$sql->drain();eventCheck(eventKeys($a,"koth")===$keys && $koth->display()===null,"KOTH resuelto no vuelve a premiar al ganador");
eventCheck($sql->waitCalls===0,"eventos y premios no bloquean esperando SQL");
$server->players=[];$sql->drain();$store->close();unlink($db);foreach(glob($folder."/*") as $f){unlink($f);}rmdir($folder);
echo "Flujos de eventos verificados con SQLite y NBT reales y servidor simulado.".PHP_EOL;
