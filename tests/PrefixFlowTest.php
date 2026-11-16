<?php

declare(strict_types=1);

namespace pocketmine\inventory\transaction{class InventoryTransaction{}}
namespace pocketmine\inventory\transaction\action{class SlotChangeAction{public function __construct(private int $slot){}public function getSlot() : int{return $this->slot;}}}
namespace {require_once __DIR__ . '/support/FlowBootstrap.php'; require_once __DIR__ . '/support/MenuDoubles.php'; require_once __DIR__ . '/support/PresentationDoubles.php';}
namespace pocketmine\event\player{
    class PlayerChatEvent{
        public ?\pocketmine\player\chat\ChatFormatter $formatter = null;
        public function __construct(private \pocketmine\player\Player $player, private string $message, private array $recipients){}
        public function getPlayer() : \pocketmine\player\Player{return $this->player;}
        public function getMessage() : string{return $this->message;}
        public function setMessage(string $message) : void{$this->message = $message;}
        public function getRecipients() : array{return $this->recipients;}
        public function setRecipients(array $recipients) : void{$this->recipients = $recipients;}
        public function setFormatter(\pocketmine\player\chat\ChatFormatter $formatter) : void{$this->formatter = $formatter;}
    }
}
namespace {
use pocketmine\event\player\PlayerChatEvent;
use RyzeMCBE\HardCoreFactions\prefix\PrefixManager;
use RyzeMCBE\HardCoreFactions\libs\invmenu\InvMenuHandler;
use RyzeMCBE\HardCoreFactions\storage\StateStore;

function prefixCheck(bool $ok, string $label) : void{if(!$ok){throw new RuntimeException($label);} echo 'OK: ' . $label . PHP_EOL;}
function prefixRevision(PrefixManager $manager) : int{return (new ReflectionProperty($manager, 'revision'))->getValue($manager);}
function prefixMenu(MenuPlayer $player) : object{
    $session = InvMenuHandler::getPlayerManager()->get($player); $session->dispatcher?->finish();
    return $session->current->menu;
}


function prefixClick(\RyzeMCBE\HardCoreFactions\HardCoreFactions $core, MenuPlayer $player, int $slot) : void{
    $menu = prefixMenu($player);
    $result = $menu->handleInventoryTransaction($player, $menu->getInventory()->getItem($slot), new \pocketmine\item\Item('air'),
        new \pocketmine\inventory\transaction\action\SlotChangeAction($slot), new \pocketmine\inventory\transaction\InventoryTransaction());
    prefixCheck($result->cancelled, 'transaccion real de InvMenu descarta la extraccion del icono');
    if($result->post_transaction_callback !== null){($result->post_transaction_callback)($player);}
    runMenuTasks($core);
}

$db = tempnam(sys_get_temp_dir(), 'hcf-prefix-'); $folder = sys_get_temp_dir() . '/hcf-prefix-' . bin2hex(random_bytes(5)); mkdir($folder);
[$core, $sql, $store, $server, $world] = flowCore($db, $folder);
$buyer = new MenuPlayer('Buyer', $world, $core->getMenuManager());
$other = new MenuPlayer('Other', $world, $core->getMenuManager());
foreach([$buyer, $other] as $player){$player->permissionOverrides['hardcorefactions.prefix.use'] = true; $core->getFactionManager()->observe($player);}
$server->players = ['Buyer' => $buyer, 'Other' => $other]; $sql->drain();
$manager = $core->getPrefixManager(); $state = $core->getFactionManager()->state();
$menuDefaults = yaml_parse_file(__DIR__ . '/../resources/prefixes.yml');
$menuSettings = PrefixManager::prepareMenu($menuDefaults);
$partial = PrefixManager::prepareMenu(['menu' => ['lore' => ['locked' => ['{prefix} {status} ${price} {store}']]]], $menuDefaults);
prefixCheck(count($partial['lore']['locked']) === 1 && $partial['lore']['unlocked'] === $menuSettings['lore']['unlocked'],
    'configuracion parcial reemplaza el lore completo y conserva las otras plantillas');
foreach([['menu' => null], ['menu' => ['store' => false]], ['menu' => ['states' => ['locked' => "bad\nstate"]]],
    ['menu' => ['lore' => ['locked' => 'invalid']]], ['menu' => ['confirmation' => ['equip' => [123]]]],
    ['menu' => ['lore' => ['unlocked' => ['line' => 'not a list']]]]] as $invalid){
    $caught = false; try{PrefixManager::prepareMenu($invalid, $menuDefaults);}catch(DomainException){$caught = true;}
    prefixCheck($caught, 'configuracion de lore invalida se rechaza antes de aplicarla');
}
$definitions = PrefixManager::prepare(['prefixes' => [
    'dragon' => ['text' => '&c[Dragon]', 'price' => 100],
    'star' => ['text' => '&e[Star]', 'price' => 75],
    'exclusive' => ['text' => '&d[Exclusive]', 'price' => null],
    'expensive' => ['text' => '&6[Expensive]', 'price' => 10000],
    'disabled' => ['text' => '&8[Disabled]', 'price' => 1, 'enabled' => false]
]]);
$manager->applyConfiguration($definitions); $revision = prefixRevision($manager);
$state->adjustBalance('buyer', 1000); $state->adjustBalance('other', 300); $core->getFactionManager()->flush(); $sql->drain();
prefixCheck($manager->chatText($buyer) === '' && !$manager->canUse($buyer, 'dragon'), 'un jugador nuevo no tiene prefijos comprados ni equipados');
foreach([
    ['text' => '&c[Bad]', 'price' => 0], ['text' => '&c[Bad]', 'price' => -1], ['text' => '&c[Bad]', 'price' => 2.5],
    ['text' => '&c[Bad]', 'price' => '10'], ['text' => '&c[Bad]', 'permission' => ''],
    ['text' => "first\nsecond"], ['text' => ''], ['text' => '[Bad]', 'icon' => 'invalid_item']
] as $entry){
    $caught = false; try{PrefixManager::prepare(['prefixes' => ['bad' => $entry]]);}catch(DomainException){$caught = true;}
    prefixCheck($caught, 'catalogo rechaza definiciones invalidas antes de aplicarlas');
}
$manager->buy($buyer, 'expensive', $revision); $manager->buy($buyer, 'exclusive', $revision); $manager->buy($buyer, 'disabled', $revision);
prefixCheck($state->balance('buyer') === 1000 && !$manager->owns($buyer, 'expensive'), 'sin saldo, sin permiso o deshabilitado no cobra ni desbloquea');

$manager->buy($buyer, 'dragon', $revision); $manager->buy($buyer, 'dragon', $revision);
prefixCheck($state->balance('buyer') === 900 && !$manager->owns($buyer, 'dragon') && $manager->chatText($buyer) === '', 'doble pulsacion cobra una vez y no concede acceso antes del COMMIT');
$sql->drain();
prefixCheck($manager->owns($buyer, 'dragon') && $manager->chatText($buyer) === '' && $store->collection('prefixes')['buyer']['owned'] === ['dragon'], 'compra permanente confirmada queda disponible para equipar');
$manager->buy($buyer, 'dragon', $revision); $buyer->removeCurrentWindow(); $sql->drain();
prefixCheck($state->balance('buyer') === 900, 'un prefijo ya comprado no se vuelve a cobrar');
$beforeRanks = $store->collection('profiles'); $beforePermissions = $buyer->permissionOverrides;
$manager->equip($buyer, 'dragon', $revision);
prefixCheck($manager->chatText($buyer) === '', 'seleccion espera confirmacion del guardado'); $sql->drain();
prefixCheck(str_contains($manager->chatText($buyer), '§c[Dragon]') && !str_contains($manager->chatText($buyer), '&c'), 'prefijo equipado respeta colores configurados');
prefixCheck($store->collection('profiles') === $beforeRanks && $buyer->permissionOverrides === $beforePermissions, 'equipar no cambia rango ni concede permisos o mejoras');
$manager->equip($buyer, null, $revision); $sql->drain();
prefixCheck($manager->chatText($buyer) === '' && $manager->owns($buyer, 'dragon'), 'quitar prefijo conserva la compra');

$buyer->permissionOverrides['hardcorefactions.prefix.exclusive'] = true;
$manager->equip($buyer, 'exclusive', $revision); $sql->drain();
prefixCheck($state->balance('buyer') === 900 && str_contains($manager->chatText($buyer), '[Exclusive]') && !$manager->owns($buyer, 'exclusive'), 'permiso desbloquea y equipa sin compra ni cobro');
$buyer->permissionOverrides['hardcorefactions.prefix.exclusive'] = false;
prefixCheck($manager->chatText($buyer) === '', 'revocar permiso oculta inmediatamente el prefijo que no fue comprado');
$buyer->permissionOverrides['hardcorefactions.prefix.dragon'] = false;
$manager->equip($buyer, 'dragon', $revision); $sql->drain();
prefixCheck(str_contains($manager->chatText($buyer), '[Dragon]'), 'compra sigue autorizando aunque el permiso individual sea falso');
$buyer->permissionOverrides['hardcorefactions.prefix.star'] = true;
$manager->buy($buyer, 'star', $revision); $buyer->removeCurrentWindow(); $sql->drain();
prefixCheck($state->balance('buyer') === 900 && !$manager->owns($buyer, 'star'), 'permiso concedido despues de ver el precio evita el cobro');
$buyer->permissionOverrides['hardcorefactions.prefix.star'] = false;

// Two buyers staged while a previous transaction is still in flight must both survive.
$manager->buy($buyer, 'star', $revision); $manager->buy($other, 'dragon', $revision); $sql->drain();
prefixCheck($state->balance('buyer') === 825 && $state->balance('other') === 200 && $manager->owns($buyer, 'star') && $manager->owns($other, 'dragon'), 'compras concurrentes de jugadores distintos conservan ambos registros y saldos');
$loaded = new PrefixManager($core, $store); $loaded->applyConfiguration($definitions);
prefixCheck($loaded->owns($buyer, 'dragon') && $loaded->owns($buyer, 'star') && str_contains($loaded->chatText($buyer), '[Dragon]'), 'recrear gestor restaura compras y seleccion por UUID');

$core->dispatchHcfCommand($buyer, 'prefix', []); $menu = prefixMenu($buyer);
prefixCheck($menu->getInventory()->getSize() === 54 && str_contains($menu->getInventory()->getItem(10)->getLore()[0], '§c[Dragon]') &&
    $menu->getInventory()->getItem(14)->isNull() && !$menu->getInventory()->getItem(46)->isNull() &&
    $menu->getInventory()->getItem(0)->kind === 'magenta_stained_glass_pane', 'InvMenu real muestra catalogo centrado con bordes, colores y balance, omitiendo productos deshabilitados');
$manager->open($other); prefixMenu($other); $moneyBeforeGui = $state->balance('other');
$locked = implode(' ', prefixMenu($other)->getInventory()->getItem(11)->getLore());
prefixCheck(str_contains($locked, '§cLOCK') && str_contains($locked, '$75') && str_contains($locked, 'store.legendsmc.site'),
    'prefijo bloqueado muestra precio, LOCK rojo y tienda');
foreach(prefixMenu($other)->getInventory()->getItem(11)->getLore() as $line){prefixCheck(str_starts_with($line, '§r'), 'cada linea del lore restablece el formato para evitar cursiva');}
prefixClick($core, $other, 11); $confirmation = prefixMenu($other);
prefixCheck(!$confirmation->getInventory()->getItem(30)->isNull() && $state->balance('other') === $moneyBeforeGui, 'seleccionar producto abre confirmacion en cofre sin cobrar');
prefixClick($core, $other, 30); prefixClick($core, $other, 30);
prefixCheck($state->balance('other') === $moneyBeforeGui - 75 && !$manager->owns($other, 'star'), 'confirmacion GUI repetida espera COMMIT y cobra una vez'); $sql->drain(); prefixMenu($other);
prefixClick($core, $other, 11); prefixMenu($other);
prefixCheck($manager->chatText($other) === '', 'prefijo comprado espera confirmacion GUI para equiparse');
prefixClick($core, $other, 30); $sql->drain(); prefixMenu($other);
prefixCheck(str_contains($manager->chatText($other), '[Star]'), 'GUI permite equipar prefijo comprado sin un segundo cobro');
$equippedLore = implode(' ', prefixMenu($other)->getInventory()->getItem(11)->getLore());
prefixCheck(str_contains($equippedLore, '§aUNLOCK') && str_contains($equippedLore, 'Actualmente equipado') && !str_contains($equippedLore, 'Precio:'),
    'prefijo equipado conserva UNLOCK y oculta el precio');
prefixClick($core, $other, 48); $sql->drain(); prefixMenu($other);
prefixCheck($manager->chatText($other) === '' && $manager->owns($other, 'star'), 'boton de retirar en GUI conserva la compra');
$other->removeCurrentWindow();
$previousWindow = $buyer->getCurrentWindow(); $opens = $buyer->opens;
$manager->equip($buyer, 'star', $revision); $buyer->removeCurrentWindow(); $sql->drain();
prefixCheck($buyer->getCurrentWindow() === null && $buyer->opens === $opens, 'confirmacion SQL tardia no vuelve a abrir un menu cerrado');

$settings = (new ReflectionProperty($core, 'presentationManager'))->getValue($core);
$core->getRankManager()->setRank('Buyer', 'booster'); $sql->drain();
$event = new PlayerChatEvent($buyer, 'Hola', [$buyer, $other]); $settings->onChat($event); $chat = $event->formatter->format('Buyer', 'Hola');
prefixCheck(strpos($chat, '[Boost]') < strpos($chat, '[Star]') && strpos($chat, '[Star]') < strpos($chat, 'Buyer'), 'chat conserva el rango y coloca el prefijo cosmetico a su costado');
prefixCheck(str_contains($chat, '§7Buyer') && !str_contains($chat, '{{custom_prefix}}'), 'prefijo cosmetico no cambia el color del nombre que establece el rango');
$variables = (new ReflectionMethod($settings, 'variables'))->invoke($settings, $buyer);
$nametag = strtr('{{factionLine}}{{prefix}}{{player}}{{suffix}}', $variables);
prefixCheck(!str_contains($nametag, '[Star]') && !isset($variables['{{custom_prefix}}']) && $buyer->nameTag === '', 'prefijo solo se inyecta en chat y nunca en variables de nametags o scoreboard');
$oldSettings = (new ReflectionProperty($settings, 'settings'))->getValue($settings);
$oldSettings['chat-format'] = '{{prefix}}{{player}}: {{msg}}'; $settings->applyConfiguration($oldSettings);
$legacy = new PlayerChatEvent($buyer, 'Hola', [$buyer]); $settings->onChat($legacy);
prefixCheck(str_contains($legacy->formatter->format('Buyer', 'Hola'), '[Star]'), 'instalaciones existentes reciben prefijo junto al rango sin reescribir presentation.yml');

$before = $state->balance('other'); $manager->applyConfiguration($definitions);
$manager->buy($other, 'expensive', $revision); $sql->drain();
prefixCheck($state->balance('other') === $before && !$manager->owns($other, 'expensive'), 'confirmacion de compra anterior a recarga no utiliza precios obsoletos');
$disabled = $definitions; $disabled['star']['enabled'] = false; $manager->applyConfiguration($disabled);
prefixCheck($manager->chatText($buyer) === '' && $manager->owns($buyer, 'star'), 'deshabilitar prefijo lo oculta sin eliminar la propiedad comprada');
$manager->applyConfiguration($definitions); $revision = prefixRevision($manager);
$buyer->permissionOverrides['hardcorefactions.prefix.use'] = false;
$manager->equip($buyer, null, $revision); $sql->drain();
prefixCheck(str_contains($manager->chatText($buyer), '[Star]'), 'retirar permiso del comando bloquea acciones desde un menu que ya estaba abierto');
$buyer->permissionOverrides['hardcorefactions.prefix.use'] = true;

// Permission access and OP access reuse the same confirmation without a purchase.
$manager->open($buyer); prefixMenu($buyer); $before = $state->balance('buyer');
$buyer->permissionOverrides['hardcorefactions.prefix.exclusive'] = true;
prefixClick($core, $buyer, 12); $equipMenu = prefixMenu($buyer);
prefixCheck(str_contains(implode(' ', $equipMenu->getInventory()->getItem(22)->getLore()), 'equipar') &&
    !str_contains(implode(' ', $equipMenu->getInventory()->getItem(22)->getLore()), 'Precio:'), 'permiso muestra confirmacion de equipamiento sin precio');
prefixClick($core, $buyer, 32); prefixMenu($buyer);
prefixCheck(str_contains($manager->chatText($buyer), '[Star]') && $state->balance('buyer') === $before, 'cancelar equipamiento vuelve al catalogo sin cambiar seleccion ni saldo');
prefixClick($core, $buyer, 12); prefixMenu($buyer); prefixClick($core, $buyer, 30); $sql->drain(); prefixMenu($buyer);
prefixCheck(str_contains($manager->chatText($buyer), '[Exclusive]') && !$manager->owns($buyer, 'exclusive') && $state->balance('buyer') === $before, 'confirmar prefijo con permiso equipa sin registrar compra');

$server->ops['Other'] = true; $other->permissionOverrides['hardcorefactions.prefix.use'] = false;
$other->permissionOverrides['hardcorefactions.prefix.exclusive'] = false; $other->permissionOverrides['hardcorefactions.prefix.expensive'] = false;
$before = $state->balance('other'); $manager->open($other); $opMenu = prefixMenu($other);
prefixCheck($manager->canUse($other, 'expensive') && !$manager->canUse($other, 'disabled') &&
    str_contains(implode(' ', $opMenu->getInventory()->getItem(13)->getLore()), 'UNLOCK') &&
    !str_contains(implode(' ', $opMenu->getInventory()->getItem(13)->getLore()), 'OP') &&
    !str_contains(implode(' ', $opMenu->getInventory()->getItem(13)->getLore()), 'Precio:'), 'OP ve UNLOCK sin mencionar OP ni precio y respeta productos deshabilitados');
prefixClick($core, $other, 13); $opConfirm = prefixMenu($other);
prefixCheck(str_contains(implode(' ', $opConfirm->getInventory()->getItem(22)->getLore()), 'equipar') &&
    !str_contains(implode(' ', $opConfirm->getInventory()->getItem(22)->getLore()), 'Precio:'), 'OP recibe la misma confirmacion de equipar y ninguna de compra');
prefixClick($core, $other, 30); $sql->drain(); prefixMenu($other);
prefixCheck(str_contains($manager->chatText($other), '[Expensive]') && !$manager->owns($other, 'expensive') && $state->balance('other') === $before, 'equipar como OP no cobra ni crea propiedad permanente');
unset($server->ops['Other']);
prefixCheck($manager->chatText($other) === '', 'perder OP vuelve a exigir compra o permiso para mostrar el prefijo');
$other->permissionOverrides['hardcorefactions.prefix.use'] = true;

// If access changes while the confirmation is open, refresh the intent before accepting.
$buyer->permissionOverrides['hardcorefactions.prefix.expensive'] = true;
$manager->open($buyer); prefixMenu($buyer); prefixClick($core, $buyer, 13); prefixMenu($buyer);
$buyer->permissionOverrides['hardcorefactions.prefix.expensive'] = false; $before = $state->balance('buyer');
prefixClick($core, $buyer, 30); $changed = prefixMenu($buyer);
prefixCheck($state->balance('buyer') === $before && !$manager->owns($buyer, 'expensive') &&
    str_contains(implode(' ', $changed->getInventory()->getItem(22)->getLore()), 'comprar'), 'revocar permiso cambia a confirmacion de compra sin cobrar automaticamente');
$server->ops['Buyer'] = true; prefixClick($core, $buyer, 30); $changed = prefixMenu($buyer);
prefixCheck($state->balance('buyer') === $before && str_contains(implode(' ', $changed->getInventory()->getItem(22)->getLore()), 'equipar'), 'recibir OP durante confirmacion de compra refresca equipamiento sin cobrar');
unset($server->ops['Buyer']); $buyer->removeCurrentWindow();

$paged = []; for($i = 0; $i < 29; ++$i){$paged['tag_' . $i] = ['text' => '[Tag' . $i . ']', 'price' => 1];}
$manager->applyConfiguration(PrefixManager::prepare(['prefixes' => $paged])); $manager->open($other); prefixMenu($other);
prefixClick($core, $other, 53); $pageTwo = prefixMenu($other);
prefixCheck(str_contains($pageTwo->getInventory()->getItem(10)->getLore()[0], '[Tag28]') && $pageTwo->getInventory()->getItem(11)->isNull(), 'paginacion del catalogo con bordes muestra productos restantes sin duplicados');
prefixClick($core, $other, 10); $pageConfirm = prefixMenu($other);
prefixCheck(str_contains($pageConfirm->getInventory()->getItem(22)->getLore()[0], '[Tag28]'), 'seleccion de segunda pagina confirma el producto correcto');
prefixClick($core, $other, 32); prefixMenu($other); prefixClick($core, $other, 45); $firstPage = prefixMenu($other);
prefixCheck(str_contains($firstPage->getInventory()->getItem(10)->getLore()[0], '[Tag0]'), 'cancelar conserva pagina y boton anterior regresa al comienzo');
$manager->applyConfiguration($definitions); $other->removeCurrentWindow();
$custom = $menuDefaults;
$custom['menu']['store'] = 'example.test'; $custom['menu']['states']['locked'] = '&4BLOQUEADO';
$custom['menu']['lore']['locked'] = ['&b{prefix} | {status} | ${price} | {store}'];
$custom['menu']['confirmation']['buy'] = ['Comprar {prefix} por {price} en {store}'];
$custom['menu']['confirmation']['equip'] = ['Equipar {prefix} en {store}'];
$manager->applyConfiguration($definitions, PrefixManager::prepareMenu($custom)); $manager->open($other); $customMenu = prefixMenu($other);
$customLore = $customMenu->getInventory()->getItem(13)->getLore();
prefixCheck(count($customLore) === 1 && str_contains($customLore[0], '§4BLOQUEADO | $10000 | example.test') && !str_contains($customLore[0], '{'),
    'lore personalizado sustituye prefijo, estado, precio y tienda con colores');
prefixClick($core, $other, 13); $customConfirm = prefixMenu($other);
prefixCheck($customConfirm->getInventory()->getItem(22)->getLore() === ['§rComprar §6[Expensive] por 10000 en example.test'],
    'confirmacion de compra usa su plantilla configurable');
$other->permissionOverrides['hardcorefactions.prefix.expensive'] = true;
$manager->open($other); prefixMenu($other); prefixClick($core, $other, 13); $customConfirm = prefixMenu($other);
prefixCheck($customConfirm->getInventory()->getItem(22)->getLore() === ['§rEquipar §6[Expensive] en example.test'],
    'confirmacion de equipamiento usa su plantilla configurable');
$other->permissionOverrides['hardcorefactions.prefix.expensive'] = false; $other->removeCurrentWindow();
$manager->applyConfiguration($definitions, $menuSettings);
file_put_contents($folder . '/prefixes.yml', yaml_emit(['prefixes' => ['legacy' => ['text' => '[Legacy]', 'price' => 5]]]));
$legacyManager = new PrefixManager($core, $store); $legacyManager->open($other); $legacyMenu = prefixMenu($other);
prefixCheck(str_contains(implode(' ', $legacyMenu->getInventory()->getItem(10)->getLore()), 'store.legendsmc.site') && $legacyMenu->getInventory()->getItem(11)->isNull(),
    'configuracion existente sin menu usa el nuevo lore sin agregar productos ni sobrescribir el archivo');
$other->removeCurrentWindow();
prefixCheck($sql->waitCalls === 0, 'compras y seleccion no bloquean el hilo esperando SQLite');

// The real SQLite transaction rolls back both ownership and debit on a partial failure.
$server->players = []; $store->close();
$errors = []; $failureSql = new DeferredSql($db); $failureStore = new StateStore($failureSql, function(Throwable $e) use (&$errors) : void{$errors[] = $e;});
$failureStore->open(static function() : void{}); $failureSql->drain();
(new ReflectionProperty($core, 'storage'))->setValue($core, $failureStore);
$factions = new \RyzeMCBE\HardCoreFactions\faction\FactionManager($core, $failureStore);
(new ReflectionProperty($core, 'factionManager'))->setValue($core, $factions);
$failureDefinitions = $definitions; $failureDefinitions['expensive']['price'] = 10;
$failedManager = new PrefixManager($core, $failureStore); $failedManager->applyConfiguration($failureDefinitions);
$before = $factions->state()->balance('other'); $failureSql->failNextWrite = true;
$failedManager->buy($other, 'expensive', prefixRevision($failedManager)); $failureSql->drain();
prefixCheck(count($errors) === 1 && !$failureStore->isReady() && !$failedManager->owns($other, 'expensive') && $failedManager->chatText($other) === '', 'fallo SQL no concede prefijo ni anuncia exito');
$row = $failureSql->db->querySingle("SELECT payload FROM hcf_records WHERE collection='users' AND record_id='other'");
$owned = $failureSql->db->querySingle("SELECT payload FROM hcf_records WHERE collection='prefixes' AND record_id='other'");
prefixCheck(json_decode($row, true, 512, JSON_THROW_ON_ERROR)['balance'] === $before &&
    json_decode($owned, true, 512, JSON_THROW_ON_ERROR)['owned'] === ['dragon', 'star'], 'rollback real conserva saldo anterior y no guarda una compra parcial');
$failureStore->close(); unlink($db); foreach(glob($folder . '/*') as $file){unlink($file);} rmdir($folder);
}
