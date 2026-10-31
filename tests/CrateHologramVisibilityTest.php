<?php

declare(strict_types=1);

require_once __DIR__ . "/support/FlowBootstrap.php";
require_once __DIR__ . "/support/HologramDoubles.php";

use pocketmine\event\entity\EntityTeleportEvent;
use pocketmine\event\player\PlayerPostChunkSendEvent;
use pocketmine\event\player\PlayerQuitEvent;
use pocketmine\world\Position;
use RyzeMCBE\HardCoreFactions\crate\CrateListener;

function crateVisibilityCheck(bool $ok, string $label) : void{
    if(!$ok){throw new RuntimeException($label);} echo "OK: " . $label . PHP_EOL;
}
function crateIds(HologramPlayer $player) : array{$ids = array_keys($player->actors); sort($ids); return $ids;}
function crateChunk(HologramPlayer $player, bool $received, string $chunk = "31:31") : void{
    $player->received[$chunk] = $received; $player->using[$chunk] = $received;
}
$db = tempnam(sys_get_temp_dir(), "hcf-crate-visible-");
$folder = sys_get_temp_dir() . "/hcf-crate-visible-" . bin2hex(random_bytes(5)); mkdir($folder);
[$core, $sql, $store, $server] = flowCore($db, $folder);
$world = new HologramWorld("world"); $nether = new HologramWorld("Nether");
$a = new HologramPlayer("Alice", $world); $b = new HologramPlayer("Bob", $world);
$server->players = ["Alice" => $a, "Bob" => $b]; $server->ops = ["Alice" => true];
$manager = $core->getCrateManager(); $service = $core->getHologramService();
(new ReflectionProperty($manager, "settings"))->setValue($manager, ["hologram-lines" => ["&6{format}", "&ePremios"]]);
(new ReflectionProperty($manager, "crates"))->setValue($manager, ["silver" => ["name" => "Silver", "format" => "Silver",
    "position" => ["world" => "world", "x" => 500, "y" => 64, "z" => 500], "version" => "initial"]]);
$manager->tick(); $service->onChunk(new PlayerPostChunkSendEvent($a,31,31)); $service->onChunk(new PlayerPostChunkSendEvent($b,31,31));
crateVisibilityCheck(count($a->actors) === 2 && count($b->actors) === 2, "cada espectador recibe las filas configuradas de la crate");
$bobIds = crateIds($b);
// Existing public quit path must retire client actors, even while the session can still send packets.
$manager->quit($a); $service->onQuit(new PlayerQuitEvent($a));
crateVisibilityCheck($a->actors === [] && crateIds($b) === $bobIds, "salir retira los actores de crate solo de esa sesion");
$service->onChunk(new PlayerPostChunkSendEvent($a,31,31)); $aliceIds = crateIds($a);
crateVisibilityCheck(array_intersect($aliceIds, $bobIds) === [], "cada sesion conserva sus propios IDs de crate");
crateChunk($a, false); $service->syncVisibility();
crateVisibilityCheck($a->actors === [] && crateIds($b) === $bobIds, "descarga de chunk retira directamente las filas sin filtrar al destinatario");
$sent = count($a->getNetworkSession()->sent); $service->syncVisibility();
crateVisibilityCheck(count($a->getNetworkSession()->sent) === $sent, "una crate oculta no reenvia retiradas cada tick");
for($i = 0; $i < 50; ++$i){
    crateChunk($a, true); $service->onChunk(new PlayerPostChunkSendEvent($a,31,31)); $service->onChunk(new PlayerPostChunkSendEvent($a,31,31));
    if(crateIds($a) !== $aliceIds || crateIds($b) !== $bobIds){throw new RuntimeException("IDs duplicados al recargar crate " . $i);}
    crateChunk($a, false); $service->syncVisibility();
    if($a->actors !== []){throw new RuntimeException("Actores retenidos al descargar crate " . $i);}
}
crateVisibilityCheck(true, "cincuenta ciclos de chunk conservan una sola copia por fila de crate");
crateChunk($a, true); $service->onChunk(new PlayerPostChunkSendEvent($a,31,31));
$cancelled = new EntityTeleportEvent($a, $a->getPosition(), new Position(0, 64, 0, $nether)); $cancelled->cancel();
$service->onTeleport($cancelled);
crateVisibilityCheck(crateIds($a) === $aliceIds, "teleport cancelado conserva las filas de crate");
$service->onTeleport(new EntityTeleportEvent($a, $a->getPosition(), new Position(0, 64, 0, $nether)));
crateVisibilityCheck($a->actors === [] && crateIds($b) === $bobIds, "teleport aceptado limpia las crates antes de cambiar de mundo");
$a->world = $nether; $service->onChunk(new PlayerPostChunkSendEvent($a,31,31));
crateVisibilityCheck($a->actors === [] && $nether->particles === [], "coordenadas iguales en otro mundo no muestran la crate");
$a->world = $world; $service->onChunk(new PlayerPostChunkSendEvent($a,31,31));
crateVisibilityCheck(crateIds($a) === $aliceIds, "volver al mundo conserva los IDs de la misma sesion");
$a->world = $nether; $service->syncVisibility();
crateVisibilityCheck($a->actors === [], "limpieza tambien funciona cuando el mundo ya cambio");
$a->world = $world; $service->onChunk(new PlayerPostChunkSendEvent($a,31,31));
crateChunk($a, false, "-2:-1"); crateChunk($b, false, "-2:-1");
$manager->execute($a, "crate", ["place", "silver"]); $manager->breakBlock($a, new Position(-17, 64, -1, $world));
crateVisibilityCheck($manager->at(new Position(500,64,500,$world)) === 'silver' && $manager->at(new Position(-17,64,-1,$world)) === null, 'una crate colocada rechaza otra ubicacion antes de retirarla');
$manager->execute($a, "crate", ["remove", "silver"]);
crateVisibilityCheck($manager->at(new Position(500,64,500,$world))===null && $a->actors===[] && $b->actors===[], "retirar por nombre limpia ubicacion y hologramas sin tocar bloques");
$manager->execute($a, "crate", ["place", "silver"]); $manager->breakBlock($a, new Position(-17, 64, -1, $world));
crateVisibilityCheck($a->actors === [] && $b->actors === [], "mover crate retira su posicion anterior y espera el chunk destino");
crateChunk($a, true, "-2:-1"); $service->onChunk(new PlayerPostChunkSendEvent($a,-2,-1));
crateVisibilityCheck(crateIds($a) === $aliceIds && $b->actors === [], "coordenadas negativas restauran IDs sin cargar chunks de otros jugadores");
$manager->execute($a, "crate", ["edit", "silver", "format", "&bSilver+"]);
crateVisibilityCheck(crateIds($a) === $aliceIds && in_array("§6§bSilver+", $a->actors, true), "editar formato actualiza texto conservando IDs");
$a->connected = false; $service->syncVisibility();
crateVisibilityCheck(!isset((new ReflectionProperty($service->get("crate:silver"), "views"))->getValue($service->get("crate:silver"))[spl_object_id($a)]), "desconexion elimina referencias a la sesion de crates");
$new = new HologramPlayer("Alice", $world); $server->players["Alice"] = $new;
$service->onChunk(new PlayerPostChunkSendEvent($new,-2,-1));
crateVisibilityCheck(count($new->actors) === 2 && array_intersect(crateIds($new), $aliceIds) === [], "reconexion crea IDs de una nueva sesion");
$manager->execute($new, "crate", ["delete", "silver"]);
crateVisibilityCheck($new->actors === [] && $b->actors === [], "borrar crate retira todos sus actores");
$manager->shutdown();
crateVisibilityCheck($service->get("crate:silver") === null, "apagado libera vistas de crates visibles y ocultas");
$server->players = []; $sql->drain(); $store->close(); unlink($db);
foreach(glob($folder . "/*") as $file){unlink($file);} rmdir($folder);
