<?php

declare(strict_types=1);

require_once __DIR__ . '/support/FlowBootstrap.php';
require_once __DIR__ . '/support/HologramDoubles.php';
require_once __DIR__ . '/support/AbilityNpcDoubles.php';
require_once __DIR__ . '/support/MenuDoubles.php';

use pocketmine\math\Vector3;
use RyzeMCBE\HardCoreFactions\libs\invmenu\InvMenuHandler;
use RyzeMCBE\HardCoreFactions\prefix\PrefixManager;

function prefixNpcCheck(bool $ok, string $label) : void{if(!$ok){throw new RuntimeException($label);} echo 'OK: ' . $label . PHP_EOL;}
function prefixNpcMenu(MenuPlayer $player) : object{
    $session = InvMenuHandler::getPlayerManager()->get($player); $session->dispatcher?->finish();
    return $session->current->menu;
}

$db = tempnam(sys_get_temp_dir(), 'hcf-prefix-npc-'); $folder = sys_get_temp_dir() . '/hcf-prefix-npc-' . bin2hex(random_bytes(5)); mkdir($folder);
[$core, $sql, $store, $server] = flowCore($db, $folder);
$world = new HologramWorld('prefix-shop'); (new ReflectionProperty($server, 'world'))->setValue($server, $world);
$admin = new NpcTestPlayer('Admin', $world); $admin->permission = true;
$buyer = new class('Buyer', $world, $core->getMenuManager()) extends MenuPlayer{
    public function hasReceivedChunk(int $x, int $z) : bool{return true;}
    public function isUsingChunk(int $x, int $z) : bool{return true;}
};
$buyer->permissionOverrides['hardcorefactions.prefix.use'] = true;
$server->players = ['Admin' => $admin, 'Buyer' => $buyer];
foreach($server->players as $player){$core->getFactionManager()->observe($player);} $sql->drain();
$manager = $core->getPrefixManager(); $npcs = $core->getNpcService(); $state = $core->getFactionManager()->state();
$manager->applyConfiguration(PrefixManager::prepare(['prefixes' => ['star' => ['text' => '&e[Star]', 'price' => 25]]]));
$state->adjustBalance('buyer', 100); $core->getFactionManager()->flush(); $sql->drain();
$manager->execute($buyer, ['npc', 'spawn']); $sql->drain();
prefixNpcCheck($store->collection('prefix-npc') === [] && $npcs->get('prefixes:shop') === null, 'jugador sin permiso administrativo no coloca el NPC');
$buyer->permissionOverrides['hardcorefactions.prefix.admin'] = true;
$manager->execute($buyer, ['npc', 'spawn']); $sql->drain();
prefixNpcCheck($store->collection('prefix-npc') === [], 'permiso cosmetico del prefijo admin no concede administracion de NPC');
$manager->execute($admin, ['npc', 'spawn']); $manager->execute($admin, ['npc', 'spawn']);
prefixNpcCheck($npcs->get('prefixes:shop') === null && str_contains(end($admin->messages), 'confirme'), 'spawn espera COMMIT y bloquea doble solicitud');
$sql->drain(); $npc = $npcs->get('prefixes:shop'); $record = $store->collection('prefix-npc')['npc'];
prefixNpcCheck($npc !== null && $record['skin']['id'] === $admin->getSkin()->getSkinId() && $record['world'] === 'prefix-shop', 'NPC comparte API y guarda posicion y skin completa');
$manager->execute($admin, ['npc', 'spawn']); $sql->drain();
prefixNpcCheck($npcs->get('prefixes:shop') === $npc && str_contains(end($admin->messages), 'Ya existe'), 'solo hay una colocacion global del NPC de prefijos');
$buyer->x = $admin->x; $buyer->y = $admin->y; $buyer->z = $admin->z;
$npc->onInteract($buyer, new Vector3(0, 0, 0)); $menu = prefixNpcMenu($buyer);
prefixNpcCheck($menu->getInventory()->getSize() === 54 && str_contains($menu->getInventory()->getItem(10)->getLore()[0], '[Star]'), 'tocar NPC abre el catalogo real de prefijos en InvMenu');
prefixNpcCheck($state->balance('buyer') === 100 && !$manager->owns($buyer, 'star') && $manager->chatText($buyer) === '', 'abrir por NPC no compra, equipa ni descuenta dinero');
$opens = $buyer->opens; $buyer->removeCurrentWindow(); $buyer->permissionOverrides['hardcorefactions.prefix.use'] = false;
$npc->onInteract($buyer, new Vector3(0, 0, 0));
prefixNpcCheck($buyer->opens === $opens && $buyer->getCurrentWindow() === null, 'NPC aplica el permiso general de la tienda');
$buyer->permissionOverrides['hardcorefactions.prefix.use'] = true; $buyer->x += 7;
$npc->onInteract($buyer, new Vector3(0, 0, 0));
prefixNpcCheck($buyer->opens === $opens, 'interaccion fuera de alcance no abre el menu');
$buyer->x -= 7; $otherWorld = new HologramWorld('other-world'); $buyer->world = $otherWorld;
$npc->onInteract($buyer, new Vector3(0, 0, 0));
prefixNpcCheck($buyer->opens === $opens, 'interaccion desde otro mundo no abre el menu'); $buyer->world = $world;

$manager->execute($admin, ['npc', 'setemote', 'wave']);
prefixNpcCheck($npc->emotes === [], 'efecto no se aplica a la entidad antes del COMMIT');
$sql->drain(); $manager->execute($admin, ['npc', 'setparticle', 'heart']); $sql->drain(); $npcs->tickEffects();
prefixNpcCheck($npc->emotes !== [] && $world->effects !== [] && $store->collection('prefix-npc')['npc']['particle'] === 'heart', 'emotes y particulas usan el servicio y catalogo compartidos');
$before = $store->collection('prefix-npc'); $writes = $sql->writes;
$manager->execute($admin, ['npc', 'setparticle', 'invalid']); $manager->execute($admin, ['npc', 'spawn', 'extra']); $sql->drain();
prefixNpcCheck($store->collection('prefix-npc') === $before && $sql->writes === $writes, 'efectos y argumentos invalidos no alteran el NPC');
$admin->messages = []; $manager->execute($admin, ['npc', 'list', 'particles']);
prefixNpcCheck(str_contains(implode('\n', $admin->messages), 'rainbow') && !str_contains(implode('\n', $admin->messages), 'breakdance'), 'list filtra los efectos por categoria');

$oldX = $npc->getPosition()->x; $admin->x += 40;
$manager->execute($admin, ['npc', 'teleport']);
prefixNpcCheck($npc->getPosition()->x === $oldX && !$npc->isClosed(), 'mover conserva la entidad anterior mientras SQLite confirma');
$sql->drain(); $moved = $npcs->get('prefixes:shop');
prefixNpcCheck($npc->isClosed() && $moved !== null && $moved->getPosition()->x === $admin->x &&
    $store->collection('prefix-npc')['npc']['emote'] === 'wave', 'movimiento confirmado conserva skin y efectos');
$manager->shutdown();
prefixNpcCheck($moved->isClosed() && $npcs->get('prefixes:shop') === null, 'shutdown elimina la entidad sin borrar la colocacion');
$store->close();
// Reopen the actual SQLite file; restoration must not depend on the previous manager cache.
[$core, $sql, $store, $server] = flowCore($db, $folder); (new ReflectionProperty($server, 'world'))->setValue($server, $world);
$manager = $core->getPrefixManager(); $npcs = $core->getNpcService(); $manager->tick();
prefixNpcCheck($npcs->get('prefixes:shop') === null, 'restauracion espera espectadores con el chunk recibido');
$server->players = ['Admin' => $admin]; $manager->tick();
$restored = $npcs->get('prefixes:shop');
prefixNpcCheck($restored !== null && $restored->getPosition()->x === $admin->x && $store->collection('prefix-npc')['npc']['emote'] === 'wave', 'reinicio desde SQLite restaura posicion, skin y efectos');
$manager->execute($admin, ['npc', 'despawn']);
prefixNpcCheck(!$restored->isClosed(), 'despawn conserva la entidad hasta confirmar SQL'); $sql->drain();
prefixNpcCheck($restored->isClosed() && $npcs->get('prefixes:shop') === null && $store->collection('prefix-npc') === [], 'despawn confirmado borra colocacion y entidad');

$manager->execute($admin, ['npc', 'spawn']); $manager->shutdown(); $sql->drain();
prefixNpcCheck($npcs->get('prefixes:shop') === null && isset($store->collection('prefix-npc')['npc']), 'COMMIT tardio tras shutdown guarda sin resucitar el NPC');
prefixNpcCheck($sql->waitCalls === 0, 'administracion e interaccion no esperan al worker de SQLite');
$server->players = []; $store->close();

$errors = [];
[$core, $sql, $store, $server] = flowCore($db, $folder, function(Throwable $e) use (&$errors) : void{$errors[] = $e;});
$server->players = ['Admin' => $admin]; $manager = $core->getPrefixManager(); $manager->tick();
$npcs = $core->getNpcService(); $persisted = $npcs->get('prefixes:shop'); $oldX = $persisted->getPosition()->x;
$admin->x += 10; $sql->failNextWrite = true; $manager->execute($admin, ['npc', 'tp']); $sql->drain();
$payload = json_decode($sql->db->querySingle("SELECT payload FROM hcf_records WHERE collection='prefix-npc' AND record_id='npc'"), true, 512, JSON_THROW_ON_ERROR);
prefixNpcCheck(count($errors) === 1 && !$store->isReady() && !$persisted->isClosed() && $persisted->getPosition()->x === $oldX && $payload['x'] === $oldX,
    'fallo SQL revierte movimiento persistido y conserva la entidad anterior');
$manager->shutdown(); $server->players = []; $store->close(); unlink($db); foreach(glob($folder . '/*') as $file){unlink($file);} rmdir($folder);
