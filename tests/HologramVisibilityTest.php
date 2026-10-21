<?php

declare(strict_types=1);

require_once __DIR__ . "/support/FlowBootstrap.php";
require_once __DIR__ . "/support/HologramDoubles.php";

use pocketmine\event\entity\EntityTeleportEvent;
use pocketmine\event\player\PlayerPostChunkSendEvent;
use pocketmine\event\player\PlayerQuitEvent;
use pocketmine\world\Position;

$checks = 0;
function visibilityCheck(bool $ok, string $label) : void{
    global $checks;
    if(!$ok){throw new RuntimeException($label);}
    ++$checks; echo "OK: " . $label . PHP_EOL;
}
function actorIds(HologramPlayer $player) : array{$ids=array_keys($player->actors);sort($ids);return $ids;}
function receive(HologramPlayer $player, bool $value, string $chunk = "31:31") : void{
    $player->received[$chunk]=$value; $player->using[$chunk]=$value;
}
$db=tempnam(sys_get_temp_dir(),"hcf-visible-");$folder=sys_get_temp_dir()."/hcf-visible-".bin2hex(random_bytes(5));mkdir($folder);
[$core,$sql,$store,$server]=flowCore($db,$folder);
$world=new HologramWorld("world");$nether=new HologramWorld("Nether");
$a=new HologramPlayer("Alice",$world);$b=new HologramPlayer("Bob",$world);
$server->players=["Alice"=>$a,"Bob"=>$b];$server->ops=["Alice"=>true];
foreach($server->players as $p){$core->getFactionManager()->observe($p);}$sql->drain();
$manager=$core->getHologramManager();$service=$core->getHologramService();$manager->execute($a,["tphere"]);
$aliceIds=actorIds($a);$bobIds=actorIds($b);
visibilityCheck(count($aliceIds)===6 && count($bobIds)===6 && array_intersect($aliceIds,$bobIds)===[],"cada sesion recibe seis IDs propios");
// This assertion fails against beta.22: the world filters out the removal recipient.
receive($a,false);$manager->tick();
visibilityCheck($a->actors===[] && actorIds($b)===$bobIds,"retirada llega despues de perder el chunk sin afectar a otro espectador");
$start=count($a->getNetworkSession()->sent);$service->syncVisibility();$service->syncVisibility();
visibilityCheck(count($a->getNetworkSession()->sent)===$start,"una vista ya oculta no reenvia retiradas");
receive($a,true);$service->onChunk(new PlayerPostChunkSendEvent($a,31,31));
visibilityCheck(actorIds($a)===$aliceIds,"volver al chunk restaura exactamente los mismos IDs");
for($i=0;$i<50;++$i){
    receive($a,false);$service->syncVisibility();
    if($a->actors!==[]){throw new RuntimeException("Quedan actores al descargar, ciclo ".$i);}
    receive($a,true);$service->onChunk(new PlayerPostChunkSendEvent($a,31,31));
    $service->onChunk(new PlayerPostChunkSendEvent($a,31,31));$manager->tick();
    if(actorIds($a)!==$aliceIds || actorIds($b)!==$bobIds){throw new RuntimeException("IDs duplicados, ciclo ".$i);}
}
visibilityCheck(true,"cincuenta ciclos y reenvios de chunk mantienen una sola copia por fila");
receive($a,false);$service->syncVisibility();$start=count($a->getNetworkSession()->sent);
$events=$store->collection("events");$events["sotw"]=["until"=>time()+3661];$store->replace("events",$events);$manager->tick();
visibilityCheck(count($a->getNetworkSession()->sent)===$start && $a->actors===[],"contadores no crean actores mientras el chunk esta ausente");
receive($a,true);$service->onChunk(new PlayerPostChunkSendEvent($a,31,31));
visibilityCheck(actorIds($a)===$aliceIds && count(array_filter($a->actors,static fn($text)=>str_contains($text,"SOTW") && str_contains($text,"h")))===1,"regresar recupera los IDs con el contador actualizado");
$a->received["31:31"]=false;$a->using["31:31"]=true;$service->syncVisibility();
visibilityCheck($a->actors===[],"chunk pendiente de reenvio tampoco conserva filas visibles");
receive($a,true);$service->onChunk(new PlayerPostChunkSendEvent($a,31,31));
$event=new EntityTeleportEvent($a,$a->getPosition(),new Position(0,64,0,$nether));$event->cancel();$service->onTeleport($event);
visibilityCheck(actorIds($a)===$aliceIds,"teleport cancelado mantiene los actores");
$service->onTeleport(new EntityTeleportEvent($a,$a->getPosition(),new Position(0,64,0,$nether)));$a->world=$nether;$service->syncVisibility();
visibilityCheck($a->actors===[] && $nether->particles===[],"teleport retira filas sin anunciarlas en otro mundo");
$a->world=$world;$service->onChunk(new PlayerPostChunkSendEvent($a,31,31));
visibilityCheck(actorIds($a)===$aliceIds,"cambiar de mundo y regresar conserva identidades de la sesion");
// Also clean up when the current world has already changed before reconciliation.
$a->world=$nether;$service->syncVisibility();
visibilityCheck($a->actors===[],"retirada directa funciona aunque el jugador ya este en otro mundo");
$a->world=$world;$service->onChunk(new PlayerPostChunkSendEvent($a,31,31));
$a->x=-17;$a->z=-1;receive($a,false,"-2:-1");receive($b,false,"-2:-1");
$manager->execute($a,["tphere"]);$sql->drain();
visibilityCheck($a->actors===[] && $b->actors===[],"mover el holograma retira las filas y espera al chunk nuevo");
receive($a,true,"-2:-1");$service->onChunk(new PlayerPostChunkSendEvent($a,-2,-1));
visibilityCheck(actorIds($a)===$aliceIds && $b->actors===[],"tphere reutiliza IDs sin forzar el chunk de otros jugadores");
$a->connected=false;$service->syncVisibility();
$views=(new ReflectionProperty($service->get("welcome"),"views"))->getValue($service->get("welcome"));
visibilityCheck(!isset($views[spl_object_id($a)]),"desconexion descarta el estado de la sesion");
$new=new HologramPlayer("Alice",$world);$server->players["Alice"]=$new;$service->onChunk(new PlayerPostChunkSendEvent($new,-2,-1));
visibilityCheck(count($new->actors)===6 && array_intersect(actorIds($new),$aliceIds)===[],"reconexion usa IDs nuevos sin reutilizar una sesion terminada");
$service->onQuit(new PlayerQuitEvent($new));
visibilityCheck($new->actors===[],"salida conectada recibe retirada directa");
$manager->shutdown();
visibilityCheck($service->get("welcome")===null && $b->actors===[],"apagado libera todas las vistas visibles y ocultas");
$server->players=[];$sql->drain();$store->close();unlink($db);foreach(glob($folder."/*") as $file){unlink($file);}rmdir($folder);
echo "$checks comprobaciones de visibilidad con SQLite real, filtro de chunks e IDs de actores simulados.\n";
