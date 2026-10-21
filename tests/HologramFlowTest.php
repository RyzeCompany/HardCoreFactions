<?php

declare(strict_types=1);

require_once __DIR__ . "/support/FlowBootstrap.php";
require_once __DIR__ . "/support/HologramDoubles.php";

use pocketmine\event\entity\EntityTeleportEvent;
use pocketmine\event\player\PlayerPostChunkSendEvent;
use pocketmine\event\player\PlayerQuitEvent;
use pocketmine\world\Position;
use RyzeMCBE\HardCoreFactions\presentation\HologramManager;

$checks = 0;
function holoCheck(bool $ok, string $label) : void{global $checks;if(!$ok){throw new RuntimeException($label);}++$checks;echo "OK: ".$label.PHP_EOL;}
function visibleRows(HologramWorld $world, HologramPlayer $player, int $from = 0) : array{
    return array_values(array_filter(array_slice($world->particles,$from),static fn(array $p) => !$p["hidden"] && $p["players"]===[$player]));
}
function removals(HologramPlayer $player, int $from = 0) : int{
    return count(array_filter(array_slice($player->getNetworkSession()->sent,$from),static fn($packet) => $packet instanceof HologramPacket && $packet->hidden));
}
$db=tempnam(sys_get_temp_dir(),"hcf-holo-");$folder=sys_get_temp_dir()."/hcf-holo-".bin2hex(random_bytes(5));mkdir($folder);
$settings=yaml_parse_file(__DIR__."/../resources/presentation.yml");
$settings["welcome-hologram"]=["&6&lHCF","&eWelcome!"];$settings["scoreboard"]["title"]="Custom board";
unset($settings["welcome-hologram-line-spacing"]);
file_put_contents($folder."/presentation.yml",yaml_emit($settings));
[$core,$sql,$store,$server]=flowCore($db,$folder);
$world=new HologramWorld("world");$nether=new HologramWorld("Nether");
$a=new HologramPlayer("Alice",$world);$b=new HologramPlayer("Bob",$world);$c=new HologramPlayer("Carol",$nether);
$server->players=["Alice"=>$a,"Bob"=>$b,"Carol"=>$c];$server->ops=["Alice"=>true];
foreach($server->players as $p){$core->getFactionManager()->observe($p);}$sql->drain();
$manager=$core->getHologramManager();$service=$core->getHologramService();
$updated=yaml_parse_file($folder."/presentation.yml");
holoCheck($updated["welcome-hologram"]===yaml_parse_file(__DIR__."/../resources/presentation.yml")["welcome-hologram"] && $updated["scoreboard"]["title"]==="Custom board" && $updated["welcome-hologram-line-spacing"]===0.22,"solo el saludo generico anterior se actualiza a MAP INFO, conservando configuracion ajena");
$store->replace("holograms",["other"=>["custom"=>"preserved"]]);
$manager->execute($b,["tphere"]);
holoCheck(($store->collection("holograms")["welcome"]??null)===null,"jugador sin OP no puede mover el holograma");
$manager->execute($a,["bad"]);
holoCheck(($store->collection("holograms")["welcome"]??null)===null,"uso incorrecto conserva posicion");
$a->received["31:31"]=false;$manager->execute($a,["tphere"]);
holoCheck(visibleRows($world,$a)===[] && count(visibleRows($world,$b))===6 && $nether->particles===[],"solo reciben el holograma quienes tienen su chunk enviado y estan en su mundo");
holoCheck(($store->collection("holograms")["other"]["custom"]??null)==="preserved","mover welcome conserva otros registros de hologramas");
$record=$store->collection("holograms")["welcome"];
holoCheck($record===["world"=>"world","x"=>500.5,"y"=>65.5,"z"=>500.5],"tphere conserva coordenadas persistentes y el punto inferior a altura de ojos");
$bRows=visibleRows($world,$b);
holoCheck($bRows[0]["text"]==="§b§lMAP INFO" && str_contains($bRows[1]["text"],"Bob") && !str_contains($bRows[1]["text"],"Alice"),"cada fila conserva colores y la bienvenida corresponde al destinatario");
holoCheck(abs($bRows[0]["position"]->y-$bRows[1]["position"]->y-0.22)<0.00001 && abs($bRows[1]["position"]->y-$bRows[2]["position"]->y-0.44)<0.00001,"filas centradas comparten X/Z y los blancos reservan el espaciado");
holoCheck(array_unique(array_map(static fn($p)=>$p["position"]->x,$bRows))===[500.5] && array_unique(array_map(static fn($p)=>$p["position"]->z,$bRows))===[500.5],"todas las filas se centran sobre el mismo punto");
holoCheck(str_contains($bRows[2]["text"],"Inactivo") && str_contains($bRows[3]["text"],"Inactivo") && str_contains($bRows[4]["text"],"8"),"SOTW/EOTW inactivos y limite real de miembros aparecen sin fechas inventadas");
$a->received["31:31"]=true;$start=count($world->particles);$service->onChunk(new PlayerPostChunkSendEvent($a,31,31));$aRows=visibleRows($world,$a,$start);
holoCheck(count($aRows)===6 && str_contains($aRows[1]["text"],"Alice") && $aRows[0]["id"]!==$bRows[0]["id"],"envio de chunk crea filas independientes por jugador y no mezcla nombres");
$start=count($world->particles);$manager->tick();
holoCheck(count($world->particles)===$start,"texto sin cambios no reenvia todas las filas cada segundo");
$start=count($world->particles);$service->onChunk(new PlayerPostChunkSendEvent($a,32,31));
holoCheck(count($world->particles)===$start,"otros chunks no recrean el holograma");
$start=count($world->particles);$service->onChunk(new PlayerPostChunkSendEvent($a,31,31));
holoCheck(count(visibleRows($world,$a,$start))===6 && visibleRows($world,$a,$start)[0]["id"]===$aRows[0]["id"],"reenvio del mismo chunk repone sus filas con las mismas identidades");
$events=$store->collection("events");$events["sotw"]=["until"=>time()+3661];$store->replace("events",$events);
$start=count($world->particles);$manager->tick();$change=visibleRows($world,$a,$start);
holoCheck(count($change)===1 && str_contains($change[0]["text"],"SOTW") && str_contains($change[0]["text"],"1h 1m"),"cambio de evento actualiza solo la fila que cambia");
$events["eotw"]=["until"=>time()+2*86400+3*3600+4*60+5];$store->replace("events",$events);$start=count($world->particles);$manager->tick();$change=visibleRows($world,$a,$start);
holoCheck(count($change)===1 && str_contains($change[0]["text"],"2d 3h 4m"),"EOTW conserva los dias sin reiniciar a cero cada veinticuatro horas");
$teleport=new EntityTeleportEvent($a,$a->getPosition(),new Position(0,64,0,$nether));$teleport->cancel();$start=count($world->particles);$service->onTeleport($teleport);
holoCheck(count($world->particles)===$start,"teleport cancelado no retira las filas");
$service->onTeleport(new EntityTeleportEvent($a,$a->getPosition(),new Position(0,64,0,$nether)));$a->world=$nether;$start=count($world->particles);$manager->tick();
holoCheck(count($world->particles)===$start && $nether->particles===[],"cambiar de mundo limpia filas sin anunciarlas en la otra dimension");
$a->world=$world;$start=count($world->particles);$service->onChunk(new PlayerPostChunkSendEvent($a,31,31));
holoCheck(count(visibleRows($world,$a,$start))===6,"volver al mundo y recibir el chunk recupera el holograma");
$a->received["31:31"]=false;$start=count($a->getNetworkSession()->sent);$manager->tick();
holoCheck(removals($a,$start)===6 && $a->actors===[],"descargar el chunk recibe retirada directa de las filas anteriores");
$a->received["31:31"]=true;$service->onChunk(new PlayerPostChunkSendEvent($a,31,31));$a->x=-17;$a->z=-1;$aStart=count($a->getNetworkSession()->sent);$bStart=count($b->getNetworkSession()->sent);$manager->execute($a,["tphere"]);$sql->drain();
$record=$store->collection("holograms")["welcome"];
holoCheck($record["x"]===-16.5 && $record["z"]===-0.5 && removals($a,$aStart)>=6 && removals($b,$bStart)>=6,"mover tphere elimina todas las filas anteriores y conserva coordenadas negativas correctas");
$service->onQuit(new PlayerQuitEvent($b));$b->connected=false;unset($server->players["Bob"]);$manager->tick();
$views=(new ReflectionProperty($service->get("welcome"),"views"))->getValue($service->get("welcome"));
holoCheck(!isset($views[spl_object_id($b)]),"salir retira el estado de la sesion sin referencias antiguas");
$manager->shutdown();holoCheck($service->get("welcome")===null,"apagado retira todas las filas");
$restored=new HologramManager($core,$store);$start=count($world->particles);$restored->tick();
holoCheck(count(visibleRows($world,$a,$start))===6 && $store->collection("holograms")["welcome"]===$record,"recrear el gestor recupera posicion persistente sin repetir tphere");
$restored->shutdown();
$custom=yaml_parse_file($folder."/presentation.yml");$custom["welcome-hologram"]=["&aUno\n&bDos","","&c{{player}}"];$custom["welcome-hologram-line-spacing"]=0.35;file_put_contents($folder."/presentation.yml",yaml_emit($custom));
$customManager=new HologramManager($core,$store);$start=count($world->particles);$customManager->tick();$rows=visibleRows($world,$a,$start);
holoCheck(count($rows)===3 && $rows[0]["text"]==="§aUno" && $rows[1]["text"]==="§bDos" && $rows[2]["text"]==="§cAlice","configuracion personalizada conserva texto y divide saltos de linea en filas individuales");
holoCheck(abs($rows[0]["position"]->y-$rows[1]["position"]->y-0.35)<0.00001 && yaml_parse_file($folder."/presentation.yml")["welcome-hologram"]===$custom["welcome-hologram"],"espaciado configurable no sobreescribe textos personalizados");
$customManager->shutdown();$server->players=[];$sql->drain();$store->close();unlink($db);foreach(glob($folder."/*") as $file){unlink($file);}rmdir($folder);
echo "$checks comprobaciones de holograma con SQLite real y particulas/chunks simulados.\n";
