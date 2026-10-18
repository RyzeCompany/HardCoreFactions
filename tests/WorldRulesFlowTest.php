<?php

declare(strict_types=1);

require_once __DIR__ . "/support/FlowBootstrap.php";
require_once __DIR__ . "/support/WorldDoubles.php";

use pocketmine\block\Block;
use pocketmine\block\EndPortalFrame;
use pocketmine\event\player\PlayerInteractEvent;
use pocketmine\event\player\PlayerMoveEvent;
use pocketmine\item\Item;
use pocketmine\player\Player;
use pocketmine\world\Position;
use pocketmine\world\World;
use pocketmine\world\dimension\portal\block\EndPortal;
use RyzeMCBE\HardCoreFactions\gameplay\WorldRules;

function worldCheck(bool $ok, string $label) : void{if(!$ok){throw new RuntimeException($label);} echo "OK: " . $label . PHP_EOL;}
function portalStep($core, WorldRules $rules, Player $player, Block $block, bool $cancel = false) : array{
    $position = $block->getPosition(); $position->getWorld()->setBlock($position, $block);
    $event = new PlayerMoveEvent($player, $player->getPosition(), $position);
    if($cancel){$event->cancel();}
    $before = count($core->getScheduler()->tasks); $rules->onMoved($event);
    return array_slice($core->getScheduler()->tasks, $before);
}
$db = tempnam(sys_get_temp_dir(), "hcf-world-"); $folder = sys_get_temp_dir() . "/hcf-world-" . bin2hex(random_bytes(5)); mkdir($folder);
[$core, $sql, $store, $server, $world] = flowCore($db, $folder);
$rules = new WorldRules($core); $player = new Player("Alice", $world); $server->players = ["Alice" => $player];
$core->getFactionManager()->observe($player); $sql->drain(); $position = $player->getPosition();
worldCheck(portalStep($core, $rules, $player, new Block($position)) === [] && $core->isReady(), "caminar sobre bloques normales no falla ni programa traslado");
worldCheck(portalStep($core, $rules, $player, new EndPortal($position, 900001)) === [], "portal real con ID dinamico conserva el transporte nativo de RyzeMP");
worldCheck(portalStep($core, $rules, $player, new EndPortalFrame($position), true) === [], "movimiento cancelado no activa el traslado por marco");
$end = new World("End"); $server->worlds["End"] = $end;
$tasks = portalStep($core, $rules, $player, new EndPortalFrame($position));
worldCheck(count($tasks) === 1 && portalStep($core, $rules, $player, new EndPortalFrame($position)) === [], "marco programa una sola transferencia diferida por jugador");
($tasks[0]->closure)(); worldCheck($player->getWorld() === $end, "la opcion HCF de marcos conserva el destino End configurado");
$tasks = portalStep($core, $rules, $player, new EndPortalFrame($player->getPosition())); ($tasks[0]->closure)();
worldCheck($player->getWorld() === $world && [$player->x,$player->y,$player->z] === [250,68,0], "marco del End conserva el retorno HCF configurado");
$settings = new ReflectionProperty($rules, "settings"); $config = $settings->getValue($rules); $config["portal-frames-transfer"] = false; $settings->setValue($rules, $config);
worldCheck(portalStep($core, $rules, $player, new EndPortalFrame($player->getPosition())) === [], "desactivar marcos deja de programar transferencias HCF");

$player->teleport($position); $state = $core->getFactionManager()->state(); $state->create("alice", "Alpha", time()); $state->setFactionBalance("Alpha", 20000);
$state->claim("alice", ["world"=>"world","x"=>500,"y"=>64,"z"=>500], ["world"=>"world","x"=>510,"y"=>64,"z"=>510]);
$manager = (new ReflectionProperty($core, "specialItemManager"))->getValue($core);
$crowbar = new Item("crowbar"); $crowbar->getNamedTag()->setString("HCF_Special", "crowbar")->setInt("HCF_Uses", 5); $player->getInventory()->setItemInHand($crowbar);
foreach([new EndPortal($position, 900001), new EndPortalFrame($position)] as $block){
    $world->setBlock($position, $block); $before = $player->getInventory()->getItemInHand()->getNamedTag()->getInt("HCF_Uses");
    $event = new PlayerInteractEvent($player, $player->getInventory()->getItemInHand(), $block); $manager->onInteract($event);
    worldCheck($event->isCancelled() && $world->getBlock($position)->getTypeId() === 10000 && $player->getInventory()->getItemInHand()->getNamedTag()->getInt("HCF_Uses") === $before - 1,
        "Crowbar reconoce " . get_class($block) . " sin constantes inexistentes y consume un uso");
}
$outside = new Position(550,64,550,$world); $portal = new EndPortal($outside, 900001); $world->setBlock($outside, $portal);
$before = $player->getInventory()->getItemInHand()->getNamedTag()->getInt("HCF_Uses"); $manager->onInteract(new PlayerInteractEvent($player, $player->getInventory()->getItemInHand(), $portal));
worldCheck($world->getBlock($outside) === $portal && $player->getInventory()->getItemInHand()->getNamedTag()->getInt("HCF_Uses") === $before, "Crowbar fuera del claim conserva portal y cargas");
$server->players = []; $sql->drain(); $store->close(); unlink($db); foreach(glob($folder . "/*") as $file){unlink($file);} rmdir($folder);
echo "Movimiento MONITOR, portales y Crowbar verificados con mundos simulados y SQLite real." . PHP_EOL;
