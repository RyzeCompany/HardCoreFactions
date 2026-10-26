<?php

declare(strict_types=1);

require_once __DIR__ . "/support/TerritoryDoubles.php";
require_once __DIR__ . "/support/MapSubclaimDoubles.php";
spl_autoload_register(static function(string $class) : void{
    $path = __DIR__ . "/../src/" . str_replace("\\", "/", $class) . ".php";
    if(is_file($path)){require_once $path;}
});

use pocketmine\block\Block;
use pocketmine\block\FloorSign;
use pocketmine\block\tile\Sign;
use pocketmine\block\tile\Chest;
use pocketmine\block\utils\SignText;
use pocketmine\event\block\SignChangeEvent;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\player\Player;
use pocketmine\plugin\PluginBase;
use pocketmine\Server;
use pocketmine\world\Position;
use pocketmine\world\World;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;
use RyzeMCBE\HardCoreFactions\Messages;
use RyzeMCBE\HardCoreFactions\claim\ClaimManager;
use RyzeMCBE\HardCoreFactions\claim\SubclaimManager;
use RyzeMCBE\HardCoreFactions\claim\SubclaimListener;
use RyzeMCBE\HardCoreFactions\claim\TerritoryListener;
use RyzeMCBE\HardCoreFactions\faction\FactionManager;
use RyzeMCBE\HardCoreFactions\faction\FactionCommandHandler;
use RyzeMCBE\HardCoreFactions\storage\StateStore;
use RyzeMCBE\HardCoreFactions\storage\SqlExecutor;

function checkFlow(bool $ok, string $label) : void{
    if(!$ok){throw new RuntimeException($label);}
    echo "OK: " . $label . PHP_EOL;
}

$sql = new class implements SqlExecutor{
    public function generic(string $name, callable $ok, callable $error) : void{$ok();}
    public function select(string $name, callable $ok, callable $error) : void{$ok($name === "hcf.version" ? [["schema_version" => 1]] : []);}
    public function batch(array $queries, array $parameters, callable $ok, callable $error) : void{$ok();}
    public function waitAll() : void{}
    public function close() : void{}
};
$store = new StateStore($sql, static function(Throwable $e) : void{throw $e;});
$store->open(static function() : void{});
$folder = sys_get_temp_dir() . "/hcf-map-" . bin2hex(random_bytes(5)); mkdir($folder);
$plugin = new PluginBase($folder);
$manager = new FactionManager($plugin, $store);
$messages = new Messages($plugin);
file_put_contents($folder . "/messages.yml", "faction_zone_accept: '&aCustom'\n");
$upgradedMessages = new Messages($plugin);
checkFlow($upgradedMessages->get("sender_see_zone") === "§aYou are seeing your zone correctly!" &&
    $upgradedMessages->get("faction_zone_accept") === "§aCustom", "mensajes nuevos usan defaults conservando personalizacion existente");
$world = new World("world"); $nether = new World("Nether");
$server = new Server($world);
$claims = new ClaimManager($manager, $server, $messages);
$subclaims = new SubclaimManager($manager);
$commands = new FactionCommandHandler($manager, $server, $claims, $messages);
$owner = new Player("Owner", $world); $lead = new Player("Leader", $world); $member = new Player("Member", $world);
$server->players = ["Owner" => $owner, "Leader" => $lead, "Member" => $member];
foreach($server->players as $player){$manager->observe($player);}
$state = $manager->state();
$state->create("leader", "Alpha", time());
foreach(["owner", "member"] as $uuid){$state->invite("leader", $uuid, time()); $state->join($uuid, "Alpha", time());}
$state->setFactionBalance("Alpha", 10000);
$state->claim("leader", ["world" => "world", "x" => 500, "y" => 64, "z" => 500],
    ["world" => "world", "x" => 520, "y" => 64, "z" => 520]);
$manager->flush();
$core = new HardCoreFactions($folder);
foreach(["ready" => true, "storage" => $store, "claimManager" => $claims, "subclaimManager" => $subclaims,
    "factionManager" => $manager, "messages" => $messages] as $key => $value){
    $property = new ReflectionProperty($core, $key); $property->setAccessible(true); $property->setValue($core, $value);
}
$listener = new SubclaimListener($core);
$territory = new TerritoryListener($core);

$commands->execute($owner, ["map"]);
checkFlow(count($owner->getNetworkSession()->sent) === 160, "/f map envia cuatro columnas al cliente");
$owner->y = 80;
$commands->execute($owner, ["map"]);
checkFlow(count($world->restored) === 160 && $world->restored[0]->y === 64,
    "desactivar restaura la altura original aun despues de moverse");
$commands->execute($owner, ["map"]);
$count = count($owner->getNetworkSession()->sent);
$claims->resendMarkers($owner, 500 >> 4, 500 >> 4);
checkFlow(count($owner->getNetworkSession()->sent) === $count + 40, "reenvio de chunk restaura solo su columna");
$owner->permission = true;
$claims->start($owner, true);
$claims->select($owner, new Position(700, 64, 700, $world), 1);
$claims->chat($owner, "cancel");
$before = count($world->restored);
$commands->execute($owner, ["map"]);
checkFlow(count($world->restored) === $before + 160, "cancelar seleccion no apaga la capa map");
$commands->execute($owner, ["map"]);
$state->kick("leader", "owner", time());
$claims->reconcileMaps();
$before = count($world->restored); $count = count($owner->getNetworkSession()->sent);
$claims->resendMarkers($owner, 500 >> 4, 500 >> 4);
checkFlow(count($owner->getNetworkSession()->sent) === $count, "expulsion elimina visualizacion sin reenvio residual");
$state->invite("leader", "owner", time()); $state->join("owner", "Alpha", time());
$owner->world = $nether;
$count = count($owner->getNetworkSession()->sent); $commands->execute($owner, ["map"]);
checkFlow(count($owner->getNetworkSession()->sent) === $count, "no dibuja el claim en un mundo distinto");
$owner->world = $world;

// Create a sign one block horizontally from one half of a paired chest.
$signPos = new Position(505, 64, 506, $world);
$block = new FloorSign($signPos);
$world->blocks["505:64:506"] = $block;
$world->tiles["505:64:506"] = new Sign($signPos, new SignText());
$event = new SignChangeEvent($block, $owner, new SignText(["[SuBcLaIm]", "ForgedOwner", "line3", "line4"]));
$listener->onSignChange($event);
checkFlow(!$event->isCancelled() && $event->getNewText()->getLine(0) === "§c[Subclaim]" &&
    $event->getNewText()->getLine(1) === "Owner" && $event->getNewText()->getLine(2) === "line3",
    "cartel se normaliza y asigna al creador sin falsificar propietario");
$listener->onSignAccepted($event);
$world->tiles["505:64:506"]->text = $event->getNewText(); // Simulate engine applying an accepted event.
$chestPos = new Position(505, 64, 505, $world); $pairPos = new Position(506, 64, 505, $world);
$chest = new Chest($chestPos); $pair = new Chest($pairPos); $chest->pair = $pair; $pair->pair = $chest;
$world->tiles["505:64:505"] = $chest; $world->tiles["506:64:505"] = $pair;
checkFlow($subclaims->canAccess($owner, $chestPos) && $subclaims->canAccess($lead, $pairPos), "propietario y lider acceden a ambas mitades");
checkFlow(!$subclaims->canAccess($member, $chestPos) && !$subclaims->canAccess($member, $pairPos), "miembro no evade subclaim usando la otra mitad");
checkFlow(!$subclaims->canAccess(null, $chestPos), "tolva sin propietario no evade privacidad");
$bucket = new \pocketmine\event\player\PlayerBucketEmptyEvent($member,
    new Block(new Position(504, 64, 506, $world)), \pocketmine\math\Facing::EAST);
$territory->onEmpty($bucket);
checkFlow($bucket->isCancelled(), "cubo no reemplaza cartel privado desde bloque adyacente");
checkFlow(!$subclaims->canEditSign($lead, $signPos) && $subclaims->canEditSign($owner, $signPos), "lider no sustituye al propietario del cartel");
$support = new Position(505, 63, 506, $world);
checkFlow(!$subclaims->canModify($member, $support) && $subclaims->canModify($owner, $support), "romper soporte no evade cartel privado");
$edit = new SignChangeEvent($block, $member, new SignText(["unlocked", "", "", ""]));
$listener->onSignChange($edit); $listener->onSignAccepted($edit);
checkFlow($edit->isCancelled() && $state->subclaimAt("world", 505, 64, 506) !== null, "editar cartel ajeno se cancela sin perder SQL");
$otherPos = new Position(507, 64, 505, $world); $other = new FloorSign($otherPos);
$world->blocks["507:64:505"] = $other; $world->tiles["507:64:505"] = new Sign($otherPos, new SignText());
$attempt = new SignChangeEvent($other, $member, new SignText(["[Subclaim]", "", "", ""]));
$listener->onSignChange($attempt); $listener->onSignAccepted($attempt);
checkFlow($attempt->isCancelled() && $state->subclaimAt("world", 507, 64, 505) === null, "no secuestrar cofre ajeno mediante otro cartel");
$cancelled = new SignChangeEvent($other, $owner, new SignText(["§c[Subclaim]", "Owner", "", ""]));
$cancelled->cancel(); $listener->onSignAccepted($cancelled);
checkFlow($state->subclaimAt("world", 507, 64, 505) === null, "evento cancelado no guarda registro");
$back = new SignChangeEvent($other, $owner, new SignText(["[Subclaim]", "", "", ""]), false);
$listener->onSignChange($back);
checkFlow($back->isCancelled(), "cara trasera no crea un segundo mecanismo distinto del ZIP");
$world->tiles["505:64:506"]->text = new SignText(["ordinary", "Owner", "", ""]);
checkFlow($subclaims->canAccess($member, $pairPos), "SQL obsoleto sin cartel real no deja candado invisible");
$world->tiles["505:64:506"]->text = $event->getNewText();
$subclaims->broken($support);
checkFlow($state->subclaimAt("world", 505, 64, 506) === null, "destruir soporte autorizado limpia el registro asociado");

// Both safe region names use the production damage listener.
$state->administrativeClaim("Nether_Spawn", ["world" => "Nether", "x" => -20, "y" => 64, "z" => -20],
    ["world" => "Nether", "x" => 20, "y" => 64, "z" => 20], true);
$victim = new Player("Visitor", $nether); $victim->x = 0; $victim->z = 0;
$attacker = new Player("Attacker", $nether); $attacker->x = 100; $attacker->z = 100;
$damage = new EntityDamageEvent($victim); $territory->onDamage($damage);
checkFlow($damage->isCancelled(), "Nether_Spawn cancela dano ambiental");
$pvp = new EntityDamageByEntityEvent($attacker, $victim); $territory->onDamage($pvp);
checkFlow($pvp->isCancelled(), "no se puede atacar a quien esta en Nether_Spawn");
$pvp = new EntityDamageByEntityEvent($victim, $attacker); $territory->onDamage($pvp);
checkFlow($pvp->isCancelled(), "no se puede golpear desde Nether_Spawn hacia fuera");
$state->administrativeClaim("NorthRoad", ["world" => "Nether", "x" => 90, "y" => 64, "z" => 90],
    ["world" => "Nether", "x" => 110, "y" => 64, "z" => 110], true);
$damage = new EntityDamageEvent($attacker); $territory->onDamage($damage);
checkFlow(!$damage->isCancelled(), "zona protegida road conserva dano y PvP");
$store->close();
foreach(glob($folder . "/*") as $file){unlink($file);} rmdir($folder);
echo "Eventos de mapa, subclaims y PvP verificados con dobles." . PHP_EOL;
