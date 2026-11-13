<?php

declare(strict_types=1);

namespace pocketmine\inventory\transaction{class InventoryTransaction{}}
namespace pocketmine\inventory\transaction\action{class SlotChangeAction{public function __construct(private int $slot){}public function getSlot() : int{return $this->slot;}}}
namespace pocketmine\network\mcpe{
    class NetworkSession{public function sendDataPacket(object $packet) : bool{return true;}}
}
namespace pocketmine\network\mcpe\protocol{
    class NetworkStackLatencyPacket{public static function create(int $timestamp, bool $needsResponse) : self{return new self();}}
}
namespace {
require_once __DIR__ . '/support/FlowBootstrap.php';
require_once __DIR__ . '/support/MenuDoubles.php';

use RyzeMCBE\HardCoreFactions\libs\invmenu\InvMenuHandler;
use RyzeMCBE\HardCoreFactions\libs\invmenu\session\network\PlayerNetwork;
use RyzeMCBE\HardCoreFactions\libs\invmenu\session\network\NetworkStackLatencyEntry;
use RyzeMCBE\HardCoreFactions\libs\invmenu\session\network\handler\ClosurePlayerNetworkHandler;
use RyzeMCBE\HardCoreFactions\prefix\PrefixManager;

function networkCheck(bool $ok, string $label) : void{if(!$ok){throw new RuntimeException($label);} echo 'OK: ' . $label . PHP_EOL;}
function networkAckAll(PlayerNetwork $network) : void{
    $property = new ReflectionProperty($network, 'current');
    for($i = 0; ($entry = $property->getValue($network)) !== null; ++$i){
        if($i >= 20){throw new RuntimeException('La red no termino de procesar sus confirmaciones.');}
        // InvMenu measures elapsed time for the whole operation, not each ACK.
        usleep(2000);
        $network->notify($entry->timestamp);
    }
}
function networkClick(MenuPlayer $player, PlayerNetwork $network, int $slot) : void{
    $menu = InvMenuHandler::getPlayerManager()->get($player)->current->menu;
    $result = $menu->handleInventoryTransaction($player, $menu->getInventory()->getItem($slot), new \pocketmine\item\Item('air'),
        new \pocketmine\inventory\transaction\action\SlotChangeAction($slot), new \pocketmine\inventory\transaction\InventoryTransaction());
    // Same deferred callback route as InvMenuEventHandler::onInventoryTransaction.
    $network->wait(PlayerNetwork::DELAY_TYPE_ANIMATION_WAIT, static function(bool $success) use($result, $player) : bool{
        if($success && $result->post_transaction_callback !== null){($result->post_transaction_callback)($player);}
        return false;
    });
    networkAckAll($network);
}

$db = tempnam(sys_get_temp_dir(), 'hcf-prefix-network-');
$folder = sys_get_temp_dir() . '/hcf-prefix-network-' . bin2hex(random_bytes(5)); mkdir($folder);
[$core, $sql, $store, $server, $world] = flowCore($db, $folder);
$player = new MenuPlayer('Buyer', $world, $core->getMenuManager());
$player->permissionOverrides['hardcorefactions.prefix.use'] = true;
$server->players = ['Buyer' => $player]; $core->getFactionManager()->observe($player); $sql->drain();
$manager = $core->getPrefixManager();
$manager->applyConfiguration(PrefixManager::prepare(['prefixes' => ['test' => ['text' => '&d[Test]', 'price' => 100]]]));
$sequence = 0;
$network = new PlayerNetwork(new \pocketmine\network\mcpe\NetworkSession(), new ClosurePlayerNetworkHandler(
    static function(Closure $then) use(&$sequence) : NetworkStackLatencyEntry{return new NetworkStackLatencyEntry(++$sequence, $then);}));
$session = InvMenuHandler::getPlayerManager()->get($player); $session->network = $network;
$manager->open($player); networkAckAll($network);
$firstWindow = $player->getCurrentWindow(); $firstOpens = $player->opens;
networkClick($player, $network, 10); runMenuTasks($core); networkAckAll($network);
networkCheck($session->current !== null && str_contains($core->getMenuManager()->dynamic($player)?->getPage()?->title ?? '', 'compra') &&
    !$session->current->menu->getInventory()->getItem(22)->isNull(), 'clic con ACKs cambia contenido en la misma ventana');
networkCheck($player->getCurrentWindow() === $firstWindow && $player->opens === $firstOpens,
    'la transicion no cierra ni abre un segundo inventario');
networkClick($player, $network, 32); runMenuTasks($core); networkAckAll($network);
networkCheck($session->current !== null && str_contains($core->getMenuManager()->dynamic($player)?->getPage()?->title ?? '', 'PREFIJOS'), 'cancelar vuelve al catalogo usando la cola real de red');
networkClick($player, $network, 10); networkClick($player, $network, 10);
runMenuTasks($core); networkAckAll($network);
networkCheck($session->current !== null && str_contains($core->getMenuManager()->dynamic($player)?->getPage()?->title ?? '', 'compra'), 'doble clic pendiente mantiene una sola transicion valida');
networkCheck($player->getCurrentWindow() === $firstWindow && $player->opens === $firstOpens,
    'la transicion no cierra ni abre un segundo inventario');
networkClick($player, $network, 32); runMenuTasks($core); networkAckAll($network);
networkClick($player, $network, 10); $player->removeCurrentWindow();
runMenuTasks($core); networkAckAll($network);
networkCheck($player->getCurrentWindow() === null && $session->current === null && $session->dispatcher === null,
    'cerrar antes de ejecutar la transicion no reabre ninguna GUI');
networkCheck(!$manager->owns($player, 'test') && $core->getFactionManager()->state()->balance('buyer') === 0,
    'navegar y cancelar nunca compra un prefijo ni modifica el saldo');
$server->players = []; $store->close(); unlink($db);
foreach(glob($folder . '/*') as $file){unlink($file);} rmdir($folder);
}
