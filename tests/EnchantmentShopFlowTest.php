<?php
declare(strict_types=1);
require_once __DIR__.'/support/FlowBootstrap.php';
require_once __DIR__.'/support/EnchantmentDoubles.php';
require_once __DIR__.'/support/HologramDoubles.php';
require_once __DIR__.'/support/AbilityNpcDoubles.php';
require_once __DIR__.'/support/MenuDoubles.php';

use RyzeMCBE\HardCoreFactions\item\ArmorEnchantment;
use RyzeMCBE\HardCoreFactions\item\CustomEnchantment;
use RyzeMCBE\HardCoreFactions\item\EnchantmentBook;
use RyzeMCBE\HardCoreFactions\item\EnchantmentShopManager;
use RyzeMCBE\HardCoreFactions\player\HcfPlayer;

function shopEnchantCheck(bool $ok, string $label) : void{if(!$ok){throw new RuntimeException($label);}echo 'OK: '.$label.PHP_EOL;}
function shopEnchantField(object $o, string $name) : mixed{return (new ReflectionProperty($o, $name))->getValue($o);}
ArmorEnchantment::register(); CustomEnchantment::register();
$db = tempnam(sys_get_temp_dir(), 'hcf-ce-shop-'); $folder = sys_get_temp_dir().'/hcf-ce-shop-'.bin2hex(random_bytes(5)); mkdir($folder);
[$core, $sql, $store, $server] = flowCore($db, $folder);
$world = new HologramWorld('ce-shop'); (new ReflectionProperty($server, 'world'))->setValue($server, $world);
$buyer = new HcfPlayer('Buyer', $world); $buyer->permissionOverrides['hardcorefactions.ceshop'] = true;
$admin = new NpcTestPlayer('Admin', $world); $admin->permission = true; $server->ops = ['Admin' => true];
$server->players = ['Buyer' => $buyer, 'Admin' => $admin];
$core->getFactionManager()->observe($buyer); $core->getFactionManager()->observe($admin); $core->getFactionManager()->flush(); $sql->drain();
$manager = $core->getEnchantmentShopManager(); $state = $core->getFactionManager()->state();
$state->adjustBalance('buyer', 100); $core->getFactionManager()->flush(); $sql->drain();
$manager->buy($buyer, 'speed', 0); $sql->drain();
shopEnchantCheck($state->balance('buyer') === 100 && $buyer->getInventory()->getContents() === [], 'precio null no regala libros ni descuenta saldo');
foreach([['speed' => 0], ['speed' => -1], ['speed' => 2.5], ['speed' => '10'], ['unknown' => 10]] as $prices){
    $rejected = false;
    try{EnchantmentShopManager::prepare(['shop' => ['prices' => $prices]]);}catch(DomainException){$rejected = true;}
    shopEnchantCheck($rejected, 'configuracion rechaza precio o enchant invalido');
}
$manager->applyConfiguration(EnchantmentShopManager::prepare(['shop' => ['prices' => ['speed' => 10, 'gears' => 20]]]));
$manager->buy($buyer, 'speed', 1); $manager->buy($buyer, 'speed', 1);
shopEnchantCheck($state->balance('buyer') === 90 && $buyer->getInventory()->getContents() === [], 'compra repetida pendiente descuenta una vez y espera SQL');
$sql->drain(); $book = $buyer->getInventory()->getItem(0);
shopEnchantCheck(EnchantmentBook::read($book) === ['key' => 'speed', 'level' => 1] && !$core->getDeliveryManager()->pending($buyer), 'compra entrega libro real de nivel I con recibo nativo');
$manager->buy($buyer, 'gears', 1); $sql->drain();
shopEnchantCheck(EnchantmentBook::read($buyer->getInventory()->getItem(1)) === ['key' => 'gears', 'level' => 1], 'Gears se compra siempre en I aunque admita III');
$before = $state->balance('buyer');
$manager->applyConfiguration(['speed' => 5]); $manager->buy($buyer, 'speed', 1); $sql->drain();
shopEnchantCheck($state->balance('buyer') === $before, 'menu anterior no compra tras recargar precios');
$buyer->permissionOverrides['hardcorefactions.ceshop'] = false; $manager->buy($buyer, 'speed', 2); $sql->drain();
shopEnchantCheck($state->balance('buyer') === $before, 'retirar permiso impide comprar desde menu abierto');
$buyer->permissionOverrides['hardcorefactions.ceshop'] = true;
$manager->applyConfiguration(['speed' => 1000]); $manager->buy($buyer, 'speed', 3); $sql->drain();
shopEnchantCheck($state->balance('buyer') === $before && !$core->getDeliveryManager()->pending($buyer), 'saldo insuficiente no crea entrega');
$pending = new ReflectionProperty($core->getLoggerManager(), 'pending'); $pending->setValue($core->getLoggerManager(), ['buyer' => true]);
$manager->applyConfiguration(['speed' => 1]); $manager->buy($buyer, 'speed', 4); $sql->drain();
shopEnchantCheck($state->balance('buyer') === $before, 'estado de combat logger pendiente bloquea compras'); $pending->setValue($core->getLoggerManager(), []);

$viewer = new MenuPlayer('Viewer', $world, $core->getMenuManager()); $viewer->permission = true;
$server->players['Viewer'] = $viewer; $core->getFactionManager()->observe($viewer); $sql->drain();
$manager->open($viewer);
$session = \RyzeMCBE\HardCoreFactions\libs\invmenu\InvMenuHandler::getPlayerManager()->get($viewer); $session->dispatcher?->finish();
$menu = $session->current->menu;
shopEnchantCheck(count($menu->getInventory()->getContents()) === 16, 'GUI incluye catorce libros, balance y cerrar');
$server->players = ['Admin' => $admin];
$manager->execute($admin, ['npc', 'spawn']); $manager->execute($admin, ['npc', 'spawn']);
shopEnchantCheck($core->getNpcService()->get('enchants:shop') === null && str_contains(end($admin->messages), 'confirme'), 'spawn espera COMMIT y bloquea solicitudes simultaneas');
$sql->drain(); $npc = $core->getNpcService()->get('enchants:shop');
shopEnchantCheck($npc !== null && $store->collection('enchant-shop-npc')['npc']['skin']['id'] === $admin->getSkin()->getSkinId(), 'NPC unico usa skin del administrador y posicion SQL');
$manager->execute($admin, ['npc', 'spawn']); $sql->drain();
shopEnchantCheck($core->getNpcService()->get('enchants:shop') === $npc && str_contains(end($admin->messages), 'Ya existe'), 'segundo spawn no duplica NPC');
$manager->execute($admin, ['npc', 'setemote', 'wave']);
shopEnchantCheck(shopEnchantField($manager, 'record')['emote'] === 'none', 'seleccion del emote espera confirmacion SQL'); $sql->drain();
$manager->execute($admin, ['npc', 'setparticle', 'heart']); $sql->drain();
$core->getNpcService()->tickEffects();
shopEnchantCheck(shopEnchantField($manager, 'record')['emote'] === 'wave' && shopEnchantField($manager, 'record')['particle'] === 'heart' && $npc->emotes !== [] && $world->effects !== [], 'particulas y emote funcionan con API compartida');
$beforeRecord = shopEnchantField($manager, 'record'); $writes = $sql->writes;
$manager->execute($admin, ['npc', 'setparticle', 'invalid']); $sql->drain();
shopEnchantCheck(shopEnchantField($manager, 'record') === $beforeRecord && $sql->writes === $writes, 'efecto invalido conserva registro y entidad');
$admin->messages = []; $manager->execute($admin, ['npc', 'list', 'particles']);
shopEnchantCheck(str_contains(implode('\n', $admin->messages), 'rainbow') && !str_contains(implode('\n', $admin->messages), 'breakdance'), 'list particles muestra catalogo correcto');
$admin->x = 510; $manager->execute($admin, ['npc', 'tp']); $sql->drain();
shopEnchantCheck($npc->getPosition()->x === 510 && shopEnchantField($manager, 'record')['x'] === 510, 'mover NPC conserva efectos y skin');
$manager->shutdown(); $restored = new EnchantmentShopManager($core, $store); $restored->tick();
shopEnchantCheck($core->getNpcService()->get('enchants:shop') !== null && shopEnchantField($restored, 'record')['emote'] === 'wave', 'recrear manager restaura un NPC y sus efectos guardados');
$restored->execute($admin, ['npc', 'despawn']); $sql->drain();
shopEnchantCheck($core->getNpcService()->get('enchants:shop') === null && $store->collection('enchant-shop-npc') === [], 'eliminar NPC limpia entidad y registro SQL');
shopEnchantCheck($sql->waitCalls === 0, 'tienda y NPC no bloquean el worker SQL durante juego');
$restored->shutdown(); $server->players = []; $sql->drain(); $store->close(); unlink($db);
foreach(glob($folder.'/*') as $file){unlink($file);}rmdir($folder);
