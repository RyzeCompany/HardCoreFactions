<?php
declare(strict_types=1);
require_once __DIR__.'/support/FlowBootstrap.php';require_once __DIR__.'/support/HologramDoubles.php';require_once __DIR__.'/support/AbilityNpcDoubles.php';
use RyzeMCBE\HardCoreFactions\ability\AbilityManager;
use pocketmine\event\player\PlayerPostChunkSendEvent;
use pocketmine\event\entity\EntityDamageByEntityEvent;
function npcCheck(bool $ok,string $label):void{if(!$ok){throw new RuntimeException($label);}echo 'OK: '.$label.PHP_EOL;}
function npcField(object $o,string $name):mixed{return (new ReflectionProperty($o,$name))->getValue($o);}
$db=tempnam(sys_get_temp_dir(),'hcf-npc-');$folder=sys_get_temp_dir().'/hcf-npc-'.bin2hex(random_bytes(4));mkdir($folder);
[$core,$sql,$store,$server]=$base=flowCore($db,$folder);$world=new HologramWorld('world');(new ReflectionProperty($server,'world'))->setValue($server,$world);$a=new NpcTestPlayer('Alice',$world);$b=new NpcTestPlayer('Bob',$world);$server->players=['Alice'=>$a,'Bob'=>$b];$server->ops=['Alice'=>true];$a->permission=true;
foreach($server->players as $p){$core->getFactionManager()->observe($p);}$sql->drain();$manager=$core->getAbilityManager();$service=$core->getHologramService();
$manager->execute($b,['npc','spawn']);$sql->drain();npcCheck(npcField($manager,'record')===null,'NPC requiere permiso administrativo');
$manager->execute($a,['npc','spawn']);npcCheck(npcField($manager,'npc')===null,'NPC no aparece antes de confirmar SQL');
$manager->execute($a,['npc','spawn']);npcCheck(str_contains(end($a->messages),'confirmando'),'spawn repetido durante escritura no crea duplicados');$sql->drain();$npc=npcField($manager,'npc');
$manager->execute($a,['npc','spawn']);$sql->drain();npcCheck(npcField($manager,'npc')===$npc && count($store->collection('holograms'))===1,'solo existe un NPC global');
npcCheck($a->getId()!==spl_object_id($a) && $b->getId()!==spl_object_id($b),'IDs de entidad de ambos jugadores difieren de sus IDs de objeto');
npcCheck(($npc->getViewers()[spl_object_id($a)] ?? null)===$a && !isset($npc->getViewers()[$a->getId()]),'espectadores del NPC usan claves de sesion como RyzeMP');
$manager->tick();npcCheck(count($a->actors)===3 && count($b->actors)===3,'holograma muestra tres lineas y respeta el espacio vacio');
$positions=array_slice($world->particles,-3);npcCheck(abs($positions[2]['position']->y-66.3)<0.00001 && abs($positions[0]['position']->y-66.96)<0.00001,'altura y espaciado siguen el anclaje del NPC');
$ids=array_keys($a->actors);$packets=count($a->getNetworkSession()->sent);for($i=0;$i<30;++$i){$service->syncVisibility();}
 npcCheck(array_keys($a->actors)===$ids && count($a->getNetworkSession()->sent)===$packets,'sin cambios se mantienen IDs y no se reenvian actores');
$a->received['31:31']=false;$service->syncVisibility();npcCheck($a->actors===[] && count($b->actors)===3,'descargar chunk retira solo las lineas de ese jugador');
$a->received['31:31']=true;$service->onChunk(new PlayerPostChunkSendEvent($a,31,31));$service->syncVisibility();npcCheck(array_keys($a->actors)===$ids,'volver al chunk reutiliza IDs sin duplicar hologramas');
$npcId=$npc->getId();$a->x=550;$a->z=550;$manager->execute($a,['npc','tp']);$sql->drain();$manager->tick();
 npcCheck(npcField($manager,'npc')->getId()===$npcId && npcField($manager,'npc')->getPosition()->x===550,'tp mueve el mismo NPC a la posicion del administrador');
 npcCheck(count($a->actors)===3 && count($b->actors)===3 && $store->collection('holograms')['abilities-npc']['x']===550,'tp mueve las lineas y persiste la ubicacion nueva');
$nether=new HologramWorld('Nether');$a->world=$nether;(new ReflectionProperty($server,'world'))->setValue($server,$nether);
$manager->execute($a,['npc','tp']);$sql->drain();$manager->tick();npcCheck($npc->getWorld()===$nether && $b->actors===[] && count($a->actors)===3,'mover a otro mundo limpia las lineas en el anterior');
$a->world=$world;(new ReflectionProperty($server,'world'))->setValue($server,$world);$manager->execute($a,['npc','tp']);$sql->drain();$manager->tick();npcCheck(count($a->actors)===3 && count($b->actors)===3,'regresar con el NPC muestra un solo holograma por jugador');
$npc->cancelTeleport=true;$a->x=580;$manager->execute($a,['npc','teleport']);$sql->drain();npcCheck($store->collection('holograms')['abilities-npc']['x']===550 && $npc->getPosition()->x===550,'teleport cancelado conserva ubicacion y registro previos');$npc->cancelTeleport=false;
$manager->execute($a,['npc','teleport']);$sql->drain();npcCheck($npc->getPosition()->x===580,'teleport es alias funcional de tp');
(new ReflectionProperty($core,'ready'))->setValue($core,false);$hit=new EntityDamageByEntityEvent($a,$npc);$npc->attack($hit);npcCheck($hit->isCancelled() && !$npc->saved && !$npc->gravity && !$npc->nameVisible,'NPC protegido y estatico sin nombre superpuesto ni guardado en chunks');(new ReflectionProperty($core,'ready'))->setValue($core,true);
$manager->shutdown();npcCheck($a->actors===[] && $b->actors===[] && $npc->isClosed(),'shutdown limpia NPC y todas las lineas');
$restored=new AbilityManager($core,$store);$restored->tick();npcCheck(npcField($restored,'npc')->getPosition()->x===580 && count($a->actors)===3,'recrear manager restaura un NPC desde SQLite y su holograma');
$record=npcField($restored,'record');$restored->shutdown();$sql->drain();$store->close();
[$core2,$sql2,$store2,$server2]=flowCore($db,$folder);(new ReflectionProperty($server2,'world'))->setValue($server2,$world);$server2->players=['Alice'=>$a];$server2->ops=['Alice'=>true];$restored=$core2->getAbilityManager();$restored->tick();npcCheck(npcField($restored,'record')===$record,'reiniciar conserva posicion y skin guardadas');
$restored->execute($a,['npc','despawn']);$sql2->drain();npcCheck(npcField($restored,'npc')===null && $a->actors===[] && !isset($store2->collection('holograms')['abilities-npc']),'despawn borra NPC, holograma y su registro');
$restored->execute($a,['npc','tp']);npcCheck(str_contains(end($a->messages),'No existe'),'tp sin NPC informa sin crear uno nuevo');
 npcCheck($sql2->waitCalls===0,'acciones de NPC no esperan SQLite');$server2->players=[];$store2->close();unlink($db);foreach(glob($folder.'/*') as $file){unlink($file);}rmdir($folder);
