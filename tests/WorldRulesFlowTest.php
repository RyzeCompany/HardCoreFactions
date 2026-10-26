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
use pocketmine\world\dimension\portal\block\EndPortal;

function worldCheck(bool $ok, string $label) : void{if(!$ok){throw new RuntimeException($label);} echo "OK: " . $label . PHP_EOL;}
function walkOver($core, Player $player, Block $block) : array{
    $position = $block->getPosition(); $position->getWorld()->setBlock($position, $block);
    $event = new PlayerMoveEvent($player, $player->getPosition(), $position);
    $before = count($core->getScheduler()->tasks);
    foreach($core->getServer()->listeners as $listener){if(method_exists($listener, "onMove")){$listener->onMove($event);}}
    foreach($core->getServer()->listeners as $listener){if(method_exists($listener, "onMoved")){$listener->onMoved($event);}}
    return array_slice($core->getScheduler()->tasks, $before);
}
$db = tempnam(sys_get_temp_dir(), "hcf-world-"); $folder = sys_get_temp_dir() . "/hcf-world-" . bin2hex(random_bytes(5)); mkdir($folder);
// A beta.10 configuration must not reactivate the removed transport code.
$legacy = yaml_parse_file(__DIR__ . "/../resources/gameplay.yml");
$legacy["portal-frames-transfer"] = true; $legacy["end-world"] = "OldEnd"; $legacy["end-exit"] = [250,68,0];
file_put_contents($folder . "/gameplay.yml", yaml_emit($legacy));
[$core, $sql, $store, $server, $world] = flowCore($db, $folder);
$player = new Player("Alice", $world); $server->players = ["Alice" => $player];
$core->getFactionManager()->observe($player); $sql->drain(); $position = $player->getPosition();
worldCheck(walkOver($core, $player, new Block($position)) === [] && $core->isReady(), "caminar sobre bloques normales no falla ni programa traslado");
worldCheck(walkOver($core, $player, new EndPortal($position, 900001)) === [], "portal real conserva el transporte nativo de RyzeMP");
$frameTasks = walkOver($core, $player, new EndPortalFrame($position));
worldCheck($frameTasks === [] && $player->getWorld() === $world && $player->getPosition()->distanceSquared($position) === 0.0,
    "pisar marcos no teletransporta ni programa tareas incluso con configuracion antigua activada");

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
