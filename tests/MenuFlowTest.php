<?php

declare(strict_types=1);

require_once __DIR__ . "/support/FlowBootstrap.php";
require_once __DIR__ . "/support/MenuDoubles.php";

use pocketmine\block\inventory\CraftingTableInventory;
use pocketmine\event\entity\EntityTeleportEvent;
use pocketmine\event\player\PlayerQuitEvent;
use pocketmine\inventory\SimpleInventory;
use pocketmine\item\Item;
use pocketmine\world\Position;
use pocketmine\world\World;
use RyzeMCBE\HardCoreFactions\libs\invmenu\InvMenuHandler;

function menuCheck(bool $ok, string $label) : void{if(!$ok){throw new RuntimeException($label);} echo "OK: " . $label . PHP_EOL;}
function delayedMenus($core, int $ticks) : void{
    $run = []; $keep = [];
    foreach($core->getScheduler()->delayed as [$delay,$task]){if($delay === $ticks){$run[] = $task;}else{$keep[] = [$delay,$task];}}
    $core->getScheduler()->delayed = $keep;
    foreach($run as $task){($task->closure)();}
}
function enderSession(MenuPlayer $player) : object{return InvMenuHandler::getPlayerManager()->get($player);}
$db = tempnam(sys_get_temp_dir(), "hcf-menu-"); $folder = sys_get_temp_dir() . "/hcf-menu-" . bin2hex(random_bytes(5)); mkdir($folder);
[$core,$sql,$store,$server,$world] = flowCore($db,$folder); $menus = $core->getMenuManager();
$player = new MenuPlayer("Alice", $world, $menus); $player->permission = true; $server->players = ["Alice"=>$player];
$core->getFactionManager()->observe($player); $sql->drain(); $network = $player->menuNetwork;
$graphic = new \RyzeMCBE\HardCoreFactions\libs\invmenu\type\graphic\BlockInvMenuGraphic(new \pocketmine\block\Block(), new \pocketmine\math\Vector3(0,64,0));
$graphic->send($player, null); $graphic->remove($player);
menuCheck(count($network->sent) === 1 && count($world->restored) === 1, "el grafico InvMenu empaquetado usa el conversor de sesion y la firma real de RyzeMP");
$utility = (new ReflectionProperty($core, "utilityManager"))->getValue($core);
$utility->execute($player, "craft", []);
menuCheck($player->opens === 0 && count($network->receipts) === 1, "/craft envia primero el bloque virtual sin abrir en el mismo lote");
$network->receipts[0]->complete();
menuCheck($player->window === null, "la confirmacion de transporte no se confunde con renderizado del cliente");
delayedMenus($core, 5);
menuCheck($player->window instanceof CraftingTableInventory && $player->window->getSize() === 9, "despues de entrega y espera se abre la cuadrícula nativa 3x3");
$old = $player->window;
$utility->execute($player, "enderchest", []);
menuCheck(!$menus->owns($old) && $player->window === null && $world->restored !== [], "/ec cierra la ventana anterior y restaura el bloque mostrado al cliente");
enderSession($player)->dispatcher->finish();
menuCheck($player->window instanceof SimpleInventory && $player->window->getSize() === 27 && $menus->owns($player->window), "/ec abre InvMenu de 27 huecos vinculado al Ender personal");
$player->window->setItem(2, new Item("stored"));
menuCheck($player->getEnderInventory()->getItem(2)->kind === "stored", "el sincronizador real de InvMenu escribe cada cambio en el Ender nativo");
menuCheck(str_starts_with((new ReflectionClass(\RyzeMCBE\HardCoreFactions\libs\invmenu\InvMenu::class))->getFileName(), "phar://") && str_starts_with((new ReflectionClass(\RyzeMCBE\HardCoreFactions\libs\invmenu\inventory\SharedInventoryNotifier::class))->getFileName(), "phar://"), "la prueba ejecuta InvMenu y su sincronizacion reales incluidos en el PHAR");
$player->getEnderInventory()->setItem(3, new Item("native-change"));
menuCheck($player->window->getItem(3)->kind === "native-change", "los cambios nativos tambien se reflejan en el menu abierto");
$closedInventory = $player->window;
$player->removeCurrentWindow();
$closedInventory->setItem(2, new Item("stale-edit"));
menuCheck($player->getEnderInventory()->getItem(2)->kind === "stored" && count($player->getEnderInventory()->getListeners()->all) === 0, "cerrar desconecta los listeners y un menu antiguo no sobrescribe el Ender");
$utility->execute($player, "enderchest", []); enderSession($player)->dispatcher->finish();
menuCheck($player->window->getItem(2)->kind === "stored", "cerrar y reabrir conserva el contenido Ender");

$utility->execute($player, "craft", []); $stale = end($network->receipts);
$utility->execute($player, "enderchest", []); $latest = enderSession($player)->dispatcher;
$stale->complete(); delayedMenus($core, 5);
menuCheck($player->window === null, "una confirmacion antigua no abre una solicitud reemplazada");
$latest->finish();
menuCheck($player->window instanceof SimpleInventory && $player->window->getSize() === 27, "solo la solicitud mas reciente abre su ventana");
$utility->execute($player, "enderchest", []); $oldEc = enderSession($player)->dispatcher;
$utility->execute($player, "enderchest", []); $newEc = enderSession($player)->dispatcher;
$oldEc->finish();
menuCheck($player->window === null, "repetir /ec cancela la apertura InvMenu anterior");
$newEc->finish(false);
menuCheck($player->window === null && count($player->getEnderInventory()->getListeners()->all) === 0, "el rechazo de InvMenu libera los listeners sin alterar contenido");
$utility->execute($player, "enderchest", []); $travelEc = enderSession($player)->dispatcher;
$menus->onTeleport(new EntityTeleportEvent($player, $player->getPosition(), new Position(0,64,0,new World("Nether"))));
$travelEc->finish();
menuCheck($player->window === null && count($player->getEnderInventory()->getListeners()->all) === 0, "cambiar de mundo cancela /ec pendiente y evita aperturas tardias");
$utility->execute($player, "enderchest", []); $quitEc = enderSession($player)->dispatcher;
$menus->onQuit(new PlayerQuitEvent($player)); $quitEc->finish();
menuCheck($player->window === null && $player->getEnderInventory()->getItem(2)->kind === "stored", "salir durante /ec pendiente conserva datos y cancela apertura");
$otherPlayer = new MenuPlayer("Bob", $world, $menus);
$menus->portable($otherPlayer); enderSession($otherPlayer)->dispatcher->finish();
menuCheck($otherPlayer->window->getItem(2)->isNull(), "InvMenu usa un Ender independiente para cada jugador");
$otherPlayer->removeCurrentWindow();
$utility->execute($player, "craft", []); $quit = end($network->receipts); $menus->onQuit(new PlayerQuitEvent($player));
$quit->complete(); delayedMenus($core,5);
menuCheck($player->window === null, "desconectarse mientras carga invalida la apertura pendiente");
$utility->execute($player, "craft", []); $travel = end($network->receipts); $other = new World("Nether");
$menus->onTeleport(new EntityTeleportEvent($player, $player->getPosition(), new Position(0,64,0,$other)));
$player->world = $other; $travel->complete(); delayedMenus($core,5);
menuCheck($player->window === null, "cambiar de mundo durante la preparacion no abre la ventana anterior");
$player->world = $world;
$utility->execute($player, "craft", []); $timedOut = end($network->receipts); delayedMenus($core,200);
$timedOut->complete(); delayedMenus($core,5);
menuCheck($player->window === null, "una respuesta posterior al timeout no recupera una ventana caducada");
$utility->execute($player, "craft", []); end($network->receipts)->complete(false); delayedMenus($core,5);
menuCheck($player->window === null, "fallo de entrega restaura el bloque y cancela la apertura");
$utility->execute($player, "craft", []); end($network->receipts)->complete();
$external = new SimpleInventory(27); $player->window = $external; delayedMenus($core,5);
menuCheck($player->window === $external, "una confirmacion no reemplaza otra ventana abierta mientras esperaba");
$player->removeCurrentWindow(); $player->allowOpen = false;
$utility->execute($player, "craft", []); end($network->receipts)->complete(); delayedMenus($core,5);
menuCheck($player->window === null, "InventoryOpen cancelado descarta la sesion virtual");
$player->allowOpen = true; $saved = 0; $server->ops["Alice"] = true;
$menus->show($player, "Editor", [new Item("original")], save: function() use (&$saved) : void{++$saved;});
$editor = end($network->receipts); unset($server->ops["Alice"]); $editor->complete(); delayedMenus($core,5);
menuCheck($player->window === null && $saved === 0, "perder OP durante la espera impide abrir o guardar el editor");
$menus->show($player, "Preview", [new Item("preview")]); end($network->receipts)->complete(); delayedMenus($core,5);
menuCheck($player->window !== null, "un preview de solo lectura no requiere OP");
$menus->shutdown(); delayedMenus($core,200);
menuCheck($player->window === null && $sql->waitCalls === 0, "apagado limpia menus sin bloquear SQL");
$utility->execute($player, "enderchest", []); $shutdownEc = enderSession($player)->dispatcher;
$menus->shutdown(); $shutdownEc->finish();
menuCheck($player->window === null && count($player->getEnderInventory()->getListeners()->all) === 0, "apagado cancela tambien /ec pendiente sin listeners residuales");
$server->players = []; $sql->drain(); $store->close(); unlink($db); foreach(glob($folder . "/*") as $file){unlink($file);} rmdir($folder);
echo "Secuencia de entrega/apertura, reemplazos e inventario Ender verificados con red simulada y SQLite real." . PHP_EOL;
