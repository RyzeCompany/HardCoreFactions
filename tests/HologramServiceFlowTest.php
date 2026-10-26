<?php
declare(strict_types=1);
require_once __DIR__ . '/support/FlowBootstrap.php';
require_once __DIR__ . '/support/ClassDoubles.php';
require_once __DIR__ . '/support/HologramDoubles.php';
require_once __DIR__ . '/support/AbilityNpcDoubles.php';

use pocketmine\entity\Human;
use pocketmine\entity\Location;
use pocketmine\event\entity\EntityTeleportEvent;
use pocketmine\event\player\PlayerPostChunkSendEvent;
use pocketmine\event\player\PlayerQuitEvent;
use pocketmine\world\Position;

function apiHoloCheck(bool $ok, string $label) : void{
    if(!$ok){throw new RuntimeException($label);} echo 'OK: ' . $label . PHP_EOL;
}
function apiHoloIds(HologramPlayer $player) : array{$ids = array_keys($player->actors); sort($ids); return $ids;}
$db = tempnam(sys_get_temp_dir(), 'hcf-holo-api-'); $folder = sys_get_temp_dir() . '/hcf-holo-api-' . bin2hex(random_bytes(5)); mkdir($folder);
[$core, $sql, $store, $server] = flowCore($db, $folder);
$world = new HologramWorld('world'); $nether = new HologramWorld('Nether');
$a = new NpcTestPlayer('Alice', $world); $b = new NpcTestPlayer('Bob', $world);
$server->players = ['Alice' => $a, 'Bob' => $b];
$service = $core->getHologramService();
$fixed = $service->createAt('api:fixed', new Position(500, 65, 500, $world), ['&aHello {player}', '', 'Score {score}']);
$score = '1'; $calls = 0;
$fixed->setRenderer(function($player, string $line) use (&$score, &$calls) : string{
    ++$calls; return strtr($line, ['{player}' => $player->getName(), '{score}' => $score]);
});
$service->tick();
apiHoloCheck(count($a->actors) === 2 && count($b->actors) === 2 && in_array('§aHello Alice', $a->actors, true) && in_array('§aHello Bob', $b->actors, true), 'API publica mantiene texto personalizado y blancos por sesion');
$aIds = apiHoloIds($a); $bIds = apiHoloIds($b); $packets = count($a->getNetworkSession()->sent); $beforeCalls = $calls;
for($i = 0; $i < 30; ++$i){$service->syncVisibility();}
apiHoloCheck($calls === $beforeCalls && count($a->getNetworkSession()->sent) === $packets, 'ticks de visibilidad no recalculan variables ni reenvian texto sin cambios');
$score = '2'; $service->tick();
apiHoloCheck(in_array('Score 2', $a->actors, true) && apiHoloIds($a) === $aIds && count($a->getNetworkSession()->sent) === $packets + 2, 'actualizar datos dinamicos cambia solo una fila y conserva su actor');
$failed = false; try{$service->createAt('api:fixed', new Position(0, 0, 0, $world), []);}catch(InvalidArgumentException){$failed = true;}
apiHoloCheck($failed && $service->get('api:fixed') === $fixed, 'un ID repetido no sustituye ni duplica un holograma existente');
$fixed->setLines(['Only one']); $service->syncVisibility();
apiHoloCheck(count($a->actors) === 1 && count($b->actors) === 1 && in_array('Only one', $a->actors, true), 'reducir lineas retira las filas sobrantes de todos los clientes');
$fixed->setLines(['', 'Middle', 'Last']); $service->syncVisibility();
apiHoloCheck(count($a->actors) === 2 && !in_array('Only one', $a->actors, true), 'convertir la primera fila en blanco retira su actor sin quitar el espacio');
$fixed->setLines(['Again', '', 'Last']); $service->syncVisibility();
apiHoloCheck(apiHoloIds($a) === $aIds && apiHoloIds($b) === $bIds, 'restaurar filas reutiliza sus IDs dentro de cada sesion');
$start = count($world->particles); $fixed->setSpacing(0.5)->setHeight(1); $service->syncVisibility();
$rows = array_values(array_filter(array_slice($world->particles, $start), fn($row) => $row['players'] === [$a]));
apiHoloCheck($rows[0]['position']->y === 67.0 && $rows[1]['position']->y === 66.0, 'altura y separacion actualizan posiciones conservando los blancos');
$failed = 0;
foreach([fn() => $fixed->setSpacing(0), fn() => $fixed->setHeight(INF), fn() => $fixed->setLines([1]), fn() => $fixed->setAlignment('other')] as $invalid){try{$invalid();}catch(InvalidArgumentException){++$failed;}}
apiHoloCheck($failed === 4 && $service->get('api:fixed') === $fixed, 'configuraciones invalidas se rechazan sin eliminar el holograma valido');
$a->received['-2:-1'] = false; $b->received['-2:-1'] = false;
$fixed->moveTo(new Position(-17, 70, -1, $world)); $service->syncVisibility();
apiHoloCheck($a->actors === [] && $b->actors === [], 'mover un holograma fijo limpia el chunk anterior y espera el destino');
$a->received['-2:-1'] = true; $service->onChunk(new PlayerPostChunkSendEvent($a, -2, -1));
apiHoloCheck(apiHoloIds($a) === $aIds && $b->actors === [], 'recibir el chunk restaura solo al destinatario con las mismas identidades');
$a->using['-2:-1'] = false; $a->received['-2:-1'] = false; $service->syncVisibility();
apiHoloCheck($a->actors === [], 'la retirada directa llega aunque el mundo ya filtre al destinatario');
$a->using['-2:-1'] = true; $a->received['-2:-1'] = true; $service->onChunk(new PlayerPostChunkSendEvent($a, -2, -1));
$cancelled = new EntityTeleportEvent($a, $a->getPosition(), new Position(500, 64, 500, $nether)); $cancelled->cancel(); $service->onTeleport($cancelled);
apiHoloCheck(apiHoloIds($a) === $aIds, 'el servicio conserva vistas en teletransportes cancelados');
$service->onTeleport(new EntityTeleportEvent($a, $a->getPosition(), new Position(500, 64, 500, $nether))); $a->world = $nether;
$fixed->moveTo(new Position(500, 65, 500, $nether)); $service->syncVisibility();
apiHoloCheck(count($a->actors) === 2 && $b->actors === [] && apiHoloIds($a) === $aIds, 'cambiar de mundo mueve las filas y conserva IDs sin mostrarlas en el origen');
$nether->loaded = false; $service->syncVisibility();
apiHoloCheck($a->actors === [], 'descargar el mundo retira el holograma sin forzar su carga');
$nether->loaded = true; $service->syncVisibility();
apiHoloCheck(apiHoloIds($a) === $aIds, 'volver a cargar el mundo permite recuperar la vista');
$entity = new Human(new Location(500, 64, 500, $world), $b->getSkin());
$attached = $service->attachTo('api:entity', $entity, ['Attached'], height: 3);
$service->tick();
apiHoloCheck(in_array('Attached', $b->actors, true) && !in_array('Attached', $a->actors, true), 'attachTo acepta una entidad distinta del NPC de abilities y respeta sus espectadores');
$entityId = array_search('Attached', $b->actors, true); $start = count($world->particles);
$entity->teleport(new Position(550, 70, 550, $world)); $service->syncVisibility();
$rows = array_slice($world->particles, $start);
apiHoloCheck($rows[0]['position']->x === 550 && $rows[0]['position']->y === 73.0 && isset($b->actors[$entityId]), 'el holograma sigue movimientos de la entidad manteniendo el mismo actor');
$failed = false; try{$attached->moveTo(new Position(0, 0, 0, $world));}catch(LogicException){$failed = true;}
apiHoloCheck($failed, 'una llamada moveTo no desvincula accidentalmente un holograma de entidad');
$core->reloadConfiguration(); $service->tick();
apiHoloCheck($core->getHologramService() === $service && $service->get('api:fixed') === $fixed && $service->get('api:entity') === $attached, 'hcf reload conserva el servicio y los hologramas registrados por otros consumidores');
$entity->close(); $service->syncVisibility();
apiHoloCheck($service->get('api:entity') === null && !isset($b->actors[$entityId]) && $attached->isRemoved(), 'cerrar una entidad elimina automaticamente sus lineas y su registro');
$fixed->setLines([]); $service->tick();
apiHoloCheck($a->actors === [] && $fixed->getViewers() === [], 'una lista vacia elimina todas las filas sin textos fantasma');
$fixed->setLines(['Final']); $service->tick(); $service->onQuit(new PlayerQuitEvent($a));
apiHoloCheck($a->actors === [] && !isset((new ReflectionProperty($fixed, 'views'))->getValue($fixed)[spl_object_id($a)]), 'salir libera tambien las referencias a vistas ocultas de la sesion');
$fixed->remove(); $fixed->remove();
$replacement = $service->createAt('api:fixed', new Position(500, 65, 500, $nether), ['Replacement']); $service->tick(); $fixed->remove();
apiHoloCheck($service->get('api:fixed') === $replacement && count($a->actors) === 1, 'eliminar es idempotente y un handle antiguo no borra su reemplazo');
$replacement->remove(); $a->world = $world; $server->ops = ['Alice' => true]; $a->permission = true;
$core->getHologramManager()->execute($a, ['tphere']);
$core->getAbilityManager()->execute($a, ['npc', 'spawn']); $sql->drain();
$crates = $core->getCrateManager();
(new ReflectionProperty($crates, 'crates'))->setValue($crates, ['test' => ['name' => 'Test', 'format' => 'Crate Test',
    'position' => ['world' => 'world', 'x' => 500, 'y' => 64, 'z' => 500], 'version' => 'test']]);
$crates->applyConfiguration(['hologram-lines' => ['{format}']]); $service->tick();
apiHoloCheck(count($a->actors) === 10 && count($b->actors) === 10 && $service->get('welcome') !== null &&
    $service->get('abilities:npc') !== null && $service->get('crate:test') !== null, 'welcome, crate y NPC conviven como consumidores de la misma API');
$welcome = $service->get('welcome'); $crateHologram = $service->get('crate:test'); $npcHologram = $service->get('abilities:npc');
$core->reloadConfiguration(); $service->tick();
apiHoloCheck($service->get('welcome') === $welcome && $service->get('crate:test') === $crateHologram && $service->get('abilities:npc') === $npcHologram,
    'recargar actualiza las tres definiciones mediante la API sin recrear sus hologramas');
$crates->execute($a, 'crate', ['delete', 'test']);
apiHoloCheck(count($a->actors) === 9 && count($b->actors) === 9 && $service->get('crate:test') === null, 'borrar una crate conserva las lineas del NPC y de bienvenida');
$core->getAbilityManager()->execute($a, ['npc', 'despawn']); $sql->drain();
apiHoloCheck(count($a->actors) === 6 && count($b->actors) === 6 && $service->get('abilities:npc') === null, 'borrar el NPC conserva el holograma de bienvenida');
$service->shutdown();
apiHoloCheck($a->actors === [] && $b->actors === [] && $service->get('api:fixed') === null, 'shutdown retira todos los actores y registros de la API');
apiHoloCheck($sql->waitCalls === 0, 'la API de presentacion no espera consultas SQLite');
$server->players = []; $store->close(); unlink($db);
foreach(glob($folder . '/*') as $file){unlink($file);} rmdir($folder);
