<?php

declare(strict_types=1);

require_once __DIR__ . "/support/TerritoryDoubles.php";
require_once __DIR__ . "/support/CombatDoubles.php";
spl_autoload_register(static function(string $class) : void{
    $path = __DIR__ . "/../src/" . str_replace("\\", "/", $class) . ".php";
    if(is_file($path)){require_once $path;}
});

use pocketmine\entity\object\ItemEntity;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\event\entity\EntityDamageByChildEntityEvent;
use pocketmine\event\entity\EntityItemPickupEvent;
use pocketmine\event\entity\EntityTeleportEvent;
use pocketmine\event\player\PlayerMoveEvent;
use pocketmine\event\player\PlayerJoinEvent;
use pocketmine\event\player\PlayerQuitEvent;
use pocketmine\event\player\PlayerDeathEvent;
use pocketmine\event\player\PlayerRespawnEvent;
use pocketmine\player\Player;
use pocketmine\plugin\PluginBase;
use pocketmine\Server;
use pocketmine\world\Position;
use pocketmine\world\World;
use RyzeMCBE\HardCoreFactions\claim\ClaimManager;
use RyzeMCBE\HardCoreFactions\claim\TerritoryListener;
use RyzeMCBE\HardCoreFactions\combat\CombatManager;
use RyzeMCBE\HardCoreFactions\combat\CombatListener;
use RyzeMCBE\HardCoreFactions\faction\FactionManager;
use RyzeMCBE\HardCoreFactions\faction\FactionListener;
use RyzeMCBE\HardCoreFactions\Messages;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;
use RyzeMCBE\HardCoreFactions\storage\StateStore;
use RyzeMCBE\HardCoreFactions\storage\SqlExecutor;

function checkCombatFlow(bool $ok, string $label) : void{
    if(!$ok){throw new RuntimeException($label);}
    echo "OK: " . $label . PHP_EOL;
}

$sql = new class implements SqlExecutor{
    public int $waits = 0;
    public function generic(string $name, callable $ok, callable $error) : void{$ok();}
    public function select(string $name, callable $ok, callable $error) : void{$ok($name === "hcf.version" ? [["schema_version" => 1]] : []);}
    public function batch(array $queries, array $parameters, callable $ok, callable $error) : void{$ok();}
    public function waitAll() : void{++$this->waits;}
    public function close() : void{}
};
$store = new StateStore($sql, static function(Throwable $e) : void{throw $e;}); $store->open(static function() : void{});
$folder = sys_get_temp_dir() . "/hcf-combat-" . bin2hex(random_bytes(5)); mkdir($folder);
$plugin = new PluginBase($folder); $factions = new FactionManager($plugin, $store); $messages = new Messages($plugin);
$world = new World("world"); $nether = new World("Nether"); $server = new Server($world);
$claims = new ClaimManager($factions, $server, $messages);
$now = 1000;
$combat = new CombatManager($store, $factions, $claims, $server, $messages, 3600, 25, static function() use (&$now) : int{return $now;});
$listener = new CombatListener($combat);
$a = new Player("Alice", $world); $b = new Player("Bob", $world); $c = new Player("Carol", $world);
$new = new Player("New", $world); $new->playedBefore = false;
$server->players = ["Alice" => $a, "Bob" => $b, "Carol" => $c, "New" => $new];
foreach($server->players as $p){$factions->observe($p); $listener->onJoin(new PlayerJoinEvent($p));}
$s = $factions->state();
$s->create("alice", "Alpha", $now); $s->invite("alice", "carol", $now); $s->join("carol", "Alpha", $now);
$s->setFactionBalance("Alpha", 10000);
$s->claim("alice", ["world" => "world", "x" => 500, "y" => 64, "z" => 500], ["world" => "world", "x" => 510, "y" => 64, "z" => 510]);
foreach([["Spawn", $world], ["Nether_Spawn", $nether]] as [$name, $w]){
    $s->administrativeClaim($name, ["world" => $w->getFolderName(), "x" => -20, "y" => 64, "z" => -20],
        ["world" => $w->getFolderName(), "x" => 20, "y" => 64, "z" => 20], true);
}
$s->administrativeClaim("SouthRoad", ["world" => "world", "x" => 600, "y" => 64, "z" => 500],
    ["world" => "world", "x" => 610, "y" => 64, "z" => 510], true);
$factions->flush();
$core = new HardCoreFactions($folder);
foreach(["ready" => true, "storage" => $store, "claimManager" => $claims, "factionManager" => $factions,
    "combatManager" => $combat, "messages" => $messages] as $key => $value){
    (new ReflectionProperty($core, $key))->setValue($core, $value);
}
$territory = new TerritoryListener($core); $ally = new FactionListener($factions);
// Real handler order: territory NORMAL, allies NORMAL, protection HIGHEST, tag MONITOR.
$hit = static function(object $event) use ($territory, $ally, $listener) : void{
    $territory->onDamage($event);
    if($event instanceof EntityDamageByEntityEvent){$ally->onDamage($event);}
    $listener->onDamage($event);
    if($event instanceof EntityDamageByEntityEvent){$listener->onAcceptedHit($event);}
};

$incoming = new EntityDamageByEntityEvent($a, $new); $hit($incoming);
checkCombatFlow($incoming->isCancelled() && $combat->tagRemaining($a) === 0, "timer cancela ataque recibido sin etiquetar al atacante");
$outgoing = new EntityDamageByEntityEvent($new, $b); $hit($outgoing);
checkCombatFlow($outgoing->isCancelled() && $combat->tagRemaining($b) === 0, "jugador protegido no ataca ni inicia tag");
$notices = count($new->messages); $hit(new EntityDamageByEntityEvent($new, $b));
checkCombatFlow(count($new->messages) === $notices, "avisos de combate respetan cooldown sin permitir el ataque");
$fall = new EntityDamageEvent($new); $hit($fall);
checkCombatFlow($fall->isCancelled(), "timer conserva inmunidad a dano ambiental de Vital");
$fire = new \pocketmine\event\entity\EntityCombustByEntityEvent(new \pocketmine\entity\projectile\Projectile($new), $b);
$listener->onCombust($fire);
checkCombatFlow($fire->isCancelled(), "flecha en llamas de atacante protegido no elude cancelacion de dano");
$fire = new \pocketmine\event\entity\EntityCombustByEntityEvent(new \pocketmine\entity\projectile\Projectile($a), $new);
$listener->onCombust($fire);
checkCombatFlow($fire->isCancelled(), "proyectil no incendia jugador con timer");
$new->x = 700; $new->z = 700;
$pickup = new EntityItemPickupEvent($new, new ItemEntity()); $listener->onPickup($pickup);
checkCombatFlow($pickup->isCancelled(), "timer bloquea recoger objetos fuera de Spawn");
$new->x = $new->z = 0;
$pickup = new EntityItemPickupEvent($new, new ItemEntity()); $listener->onPickup($pickup);
checkCombatFlow(!$pickup->isCancelled(), "permite recoger objetos dentro de Spawn");
$new->world = $nether;
$pickup = new EntityItemPickupEvent($new, new ItemEntity()); $listener->onPickup($pickup);
checkCombatFlow(!$pickup->isCancelled(), "Nether_Spawn tiene la misma excepcion para objetos");
$listener->onTeleported(new EntityTeleportEvent($new, new Position(0, 64, 0, $world), $new->getPosition()));
$now += 10; $combat->tick();
checkCombatFlow($combat->pvpRemaining($new) === 3600, "Nether_Spawn pausa el timer igual que Spawn");
$new->world = $world; $new->x = $new->z = 700;
$listener->onTeleported(new EntityTeleportEvent($new, new Position(0, 64, 0, $nether), $new->getPosition()));
$now += 10; $combat->tick();
checkCombatFlow($combat->pvpRemaining($new) === 3590, "salir de la zona segura reanuda el timer");
$outside = new Position(499, 64, 500, $world); $inside = new Position(500, 64, 500, $world);
$move = new PlayerMoveEvent($new, $outside, $inside); $listener->onMove($move);
checkCombatFlow($move->isCancelled(), "el limite inclusivo del claim protegido impide entrar con timer");
$teleport = new EntityTeleportEvent($new, $outside, $inside); $listener->onTeleport($teleport);
checkCombatFlow($teleport->isCancelled(), "teleport y perlas no eluden entrada a un claim con timer");
$road = new PlayerMoveEvent($new, $outside, new Position(605, 64, 505, $world)); $listener->onMove($road);
checkCombatFlow(!$road->isCancelled(), "timer permite entrar en roads administrativas");
$s->death("alice", $now); $s->death("carol", $now);
$raid = new PlayerMoveEvent($new, $outside, $inside); $listener->onMove($raid);
checkCombatFlow(!$raid->isCancelled(), "un claim raidable no impone entrada protegida al timer");
$s->death("alice", $now); // Does not change the timer or lives; only existing DTR behavior.
$new->alive = false;
$respawn = new EntityTeleportEvent($new, $outside, $inside); $listener->onTeleport($respawn);
checkCombatFlow(!$respawn->isCancelled(), "respawn de RyzeMP no se bloquea antes de restaurar salud"); $new->alive = true;
$combat->execute($new, []);
checkCombatFlow(str_contains(end($new->messages), "/pvp enable") && !str_contains(end($new->messages), "lives"), "ayuda solo ofrece pvp enable sin vidas ni revivir");
$combat->execute($new, ["lives", "give", "Alice", "2"]);
checkCombatFlow($combat->pvpRemaining($new) === 3590, "subcomandos de DeathBan no se implementan ni alteran el timer");
$combat->execute($new, ["enable"]);
checkCombatFlow($combat->pvpRemaining($new) === 0 && str_contains(end($new->messages), "successfully disabled"), "pvp enable elimina la proteccion usando el mensaje de Vital");
$combat->execute($new, ["enable"]);
checkCombatFlow(str_contains(end($new->messages), "already been deactivated"), "segunda desactivacion usa el mensaje de Vital");
$console = new class implements \pocketmine\command\CommandSender{
    public array $messages = [];
    public function sendMessage(string $message) : void{$this->messages[] = $message;}
    public function hasPermission(string $permission) : bool{return true;}
};
$combat->execute($console, ["enable"]);
checkCombatFlow(str_contains(end($console->messages), "requiere un jugador"), "consola no provoca acceso a metodos de Player");
$a->x = $a->z = $b->x = $b->z = $c->x = $c->z = 700;
$cancelled = new EntityDamageByEntityEvent($a, $b); $cancelled->cancel(); $hit($cancelled);
checkCombatFlow($combat->tagRemaining($a) === 0 && $combat->tagRemaining($b) === 0, "ataque cancelado no activa tags");
$friendly = new EntityDamageByEntityEvent($a, $c); $hit($friendly);
checkCombatFlow($friendly->isCancelled() && $combat->tagRemaining($a) === 0, "aliados no se etiquetan");
$magic = new EntityDamageByEntityEvent($a, $b, EntityDamageEvent::CAUSE_MAGIC); $hit($magic);
checkCombatFlow($combat->tagRemaining($a) === 0, "causas distintas de golpe o proyectil no activan tag");
$mob = new EntityDamageByEntityEvent(new stdClass(), $a); $hit($mob);
checkCombatFlow($combat->tagRemaining($a) === 0, "ataques de mobs no activan tag de PvP");
$melee = new EntityDamageByEntityEvent($a, $b); $hit($melee);
checkCombatFlow(!$melee->isCancelled() && $combat->tagRemaining($a) === 25 && $combat->tagRemaining($b) === 25,
    "golpe valido etiqueta a ambos jugadores");
$now += 10;
$arrow = new EntityDamageByChildEntityEvent($c, $b, EntityDamageEvent::CAUSE_PROJECTILE); $hit($arrow);
checkCombatFlow($combat->tagRemaining($b) === 25 && $combat->tagRemaining($c) === 25, "proyectil de RyzeMP renueva victima y atacante nuevo");
$now += 2; $hit(new EntityDamageByEntityEvent($a, $b));
checkCombatFlow($combat->tagRemaining($a) === 25 && $combat->tagRemaining($b) === 25, "combate sucesivo renueva ambos tags");
foreach([[$world, "Spawn"], [$nether, "Nether_Spawn"]] as [$w, $name]){
    $entry = new PlayerMoveEvent($a, $a->getPosition(), new Position(20, 64, 0, $w)); $listener->onMove($entry);
    $tp = new EntityTeleportEvent($a, $a->getPosition(), new Position(0, 64, 0, $w)); $listener->onTeleport($tp);
    checkCombatFlow($entry->isCancelled() && $tp->isCancelled(), "tag bloquea movimiento y teleport a " . $name);
}
$insideSpawn = new PlayerMoveEvent($a, new Position(0, 64, 0, $world), new Position(1, 64, 0, $world));
$listener->onMove($insideSpawn);
checkCombatFlow(!$insideSpawn->isCancelled() && $combat->canEnter($a, new Position(0, 64, 0, $world), $outside),
    "zona creada alrededor del jugador no lo congela y permite salir");
$a->x = $a->z = 0;
$fire = new \pocketmine\event\entity\EntityCombustByEntityEvent(new \pocketmine\entity\projectile\Projectile($a), $b);
$listener->onCombust($fire);
checkCombatFlow($fire->isCancelled(), "flecha en llamas desde Spawn tampoco elude la proteccion");
$safeAttack = new EntityDamageByChildEntityEvent($a, $b, EntityDamageEvent::CAUSE_PROJECTILE); $now += 1; $hit($safeAttack);
checkCombatFlow($safeAttack->isCancelled() && $combat->tagRemaining($b) === 24, "disparar desde Spawn no renueva el tag");
$a->x = $a->z = 700;
$fire = new \pocketmine\event\entity\EntityCombustByEntityEvent(new \pocketmine\entity\projectile\Projectile($a), $b);
$listener->onCombust($fire);
checkCombatFlow(!$fire->isCancelled(), "combate valido conserva el efecto de fuego del proyectil");
$listener->onQuit(new PlayerQuitEvent($a)); $now += 5; $listener->onJoin(new PlayerJoinEvent($a));
checkCombatFlow($combat->tagRemaining($a) === 19, "reconexion conserva el plazo de combate");
$listener->onDeath(new PlayerDeathEvent($a));
checkCombatFlow($combat->tagRemaining($a) === 0, "muerte limpia tag sin imponer ban");
$listener->onRespawn(new PlayerRespawnEvent($a, new Position(0, 64, 0, $world)));
checkCombatFlow($combat->pvpRemaining($a) === 3600, "respawn otorga una hora de timer");
$listener->onQuit(new PlayerQuitEvent($a));
$again = new CombatManager($store, $factions, $claims, $server, $messages, 3600, 25, static function() use (&$now) : int{return $now;});
$again->connect($a);
checkCombatFlow($again->pvpRemaining($a) === 3600 && $again->pvpRemaining($new) === 0, "estado cargado conserva respawn y desactivacion independiente por UUID");
checkCombatFlow($sql->waits === 0, "eventos y comandos no esperan al trabajador SQL");
$now += 30;
checkCombatFlow($combat->tagRemaining($b) === 0 && $combat->canEnter($b, $outside, new Position(0, 64, 0, $nether)),
    "al expirar el tag se permite entrar a Nether_Spawn");
foreach(["hcf.yml", "messages.yml"] as $file){unlink($folder . "/" . $file);} rmdir($folder);
echo "Flujo de combate verificado con dobles de eventos." . PHP_EOL;
