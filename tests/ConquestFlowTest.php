<?php

declare(strict_types=1);

require_once __DIR__ . "/support/FlowBootstrap.php";
require_once __DIR__ . "/support/EventDoubles.php";
require_once __DIR__ . "/support/PresentationDoubles.php";
use pocketmine\event\entity\EntityTeleportEvent;
use pocketmine\event\player\PlayerQuitEvent;
use pocketmine\event\player\PlayerMoveEvent;
use pocketmine\item\Item;
use pocketmine\world\Position;
use pocketmine\world\World;
use RyzeMCBE\HardCoreFactions\conquest\ConquestListener;
use RyzeMCBE\HardCoreFactions\conquest\ConquestManager;
use RyzeMCBE\HardCoreFactions\conquest\ConquestState;
use RyzeMCBE\HardCoreFactions\item\ItemCodec;
use RyzeMCBE\HardCoreFactions\player\HcfPlayer;

function cqFlow(bool $ok, string $label) : void{if(!$ok){throw new RuntimeException($label);} echo "OK: " . $label . PHP_EOL;}
function cqDue(ConquestManager $manager) : void{
    $state = (new ReflectionProperty($manager, "state"))->getValue($manager); $active = $state->active();
    foreach($active["captures"] as &$capture){if($capture !== null){$capture["since"] = time() - $active["rules"]["capture-seconds"] - 1;}}
    unset($capture); (new ReflectionProperty($state, "active"))->setValue($state, $active);
}
function cqState(ConquestManager $manager) : ?array{return (new ReflectionProperty($manager, "state"))->getValue($manager)->active();}
function cqZone($core, $admin, string $zone, int $x) : void{
    $manager = $core->getConquestManager(); $world = $admin->getWorld();
    $manager->execute($admin, ["setzone", "Arena", $zone]);
    $core->getClaimManager()->select($admin, new Position($x, 64, 500, $world), 1);
    $core->getClaimManager()->select($admin, new Position($x + 4, 64, 504, $world), 2);
    $manager->execute($admin, ["setzone", "Arena", $zone]);
}
function cqKeys($player) : int{
    $count = 0; foreach($player->getInventory()->getContents() as $item){if($item->getNamedTag()->getString("HCF_Crate") === "conquest"){$count += $item->getCount();}}
    return $count;
}
$db = tempnam(sys_get_temp_dir(), "hcf-conquest-"); $folder = sys_get_temp_dir() . "/hcf-conquest-" . bin2hex(random_bytes(5)); mkdir($folder);
$config = ["capture-seconds" => 60, "points-to-win" => 6, "death-penalty" => 2,
    "winner-faction-points" => 7, "winner-crate" => "Conquest", "winner-keys" => 2];
file_put_contents($folder . "/conquest.yml", yaml_emit($config));
[$core, $sql, $store, $server, $world] = flowCore($db, $folder);
$a = new HcfPlayer("Alice", $world); $b = new HcfPlayer("Bob", $world); $c = new HcfPlayer("Carol", $world); $observer = new HcfPlayer("Observer", $world);
$server->players = ["Alice" => $a, "Bob" => $b, "Carol" => $c, "Observer" => $observer]; $server->ops = ["Alice" => true];
$a->permission = $b->permission = true;
foreach($server->players as $player){$core->getFactionManager()->observe($player); $core->getCombatManager()->connect($player);}
$factions = $core->getFactionManager()->state(); $factions->create("alice", "Alpha", time()); $factions->create("bob", "Bravo", time());
$factions->invite("alice", "carol", time()); $factions->join("carol", "Alpha", time()); $core->getFactionManager()->flush(); $sql->drain();
$manager = $core->getConquestManager(); $claims = $core->getClaimManager();
$manager->execute($b, ["create", "Forbidden"]);
cqFlow($store->collection("conquests") === [], "administracion Conquest exige OP aunque el usuario tenga permiso general");
$manager->execute($a, ["create", "Arena"]); $manager->execute($a, ["start", "Arena"]);
cqFlow($manager->display() === null && str_contains(end($a->messages), "Configura"), "arena incompleta no inicia el evento");
cqZone($core, $a, "red", 500);
$manager->execute($a, ["setzone", "Arena", "blue"]);
$claims->select($a, new Position(501, 64, 500, $world), 1); $claims->select($a, new Position(505, 64, 504, $world), 2);
$manager->execute($a, ["setzone", "Arena", "blue"]);
cqFlow(count($store->collection("conquests")["arena"]["zones"]) === 1 && $claims->active($a), "solapamiento se rechaza conservando la seleccion para corregirla");
$claims->chat($a, "accept"); cqFlow($factions->claimFor("alpha") === null, "accept de seleccion Conquest no compra un claim de faccion");
try{$claims->finishKoth($a); throw new RuntimeException("KOTH consumio seleccion Conquest");}catch(DomainException){cqFlow($claims->active($a), "KOTH no consume una seleccion de Conquest");}
$claims->chat($a, "cancel");
$a->world = new World("Nether"); $manager->execute($a, ["setzone", "Arena", "blue"]);
$claims->select($a, new Position(520, 64, 500, $a->world), 1); $claims->select($a, new Position(524, 64, 504, $a->world), 2);
$manager->execute($a, ["setzone", "Arena", "blue"]);
cqFlow(str_contains(end($a->messages), "mismo mundo") && $claims->active($a), "zonas de distintos mundos se rechazan sin borrar esquinas");
$claims->chat($a, "cancel"); $a->world = $world;
foreach(["blue" => 520, "green" => 540, "yellow" => 560] as $zone => $x){cqZone($core, $a, $zone, $x);}
$arena = $store->collection("conquests")["arena"];
cqFlow(count($arena["zones"]) === 4 && !$claims->active($a) && $factions->factionBalance("alpha") === 200,
    "cuatro zonas se guardan sin cobrar, exigir god o crear claims de faccion");
cqFlow(ConquestManager::contains($arena["zones"]["red"], new Position(504.9, 65.5, 504.9, $world)) &&
    !ConquestManager::contains($arena["zones"]["red"], new Position(505, 65, 504, $world)), "zona incluye el bloque completo y su superficie, con borde exterior exacto");
$manager->execute($a, ["start", "Arena"]); cqFlow($manager->display() === null, "premio configurado valida existencia de crate antes de iniciar");
$crates = $core->getCrateManager();
(new ReflectionProperty($crates, "crates"))->setValue($crates, ["conquest" => ["name" => "Conquest", "key" => ItemCodec::encode(new Item("key")), "keyFormat" => "Conquest Key"]]);
$core->getGameplayManager()->execute($a, "sotw", ["on", "1m"]); $manager->execute($a, ["start", "Arena"]);
cqFlow($manager->display() === null, "SOTW no permite iniciar una captura protegida"); $core->getGameplayManager()->execute($a, "sotw", ["off"]); $sql->drain();
$before = count($server->broadcasts); $manager->execute($a, ["start", "Arena"]);
cqFlow($manager->display() !== null && count($server->broadcasts) === $before, "inicio se guarda antes del anuncio global"); $sql->drain();
$run = cqState($manager)["run"]; $manager->execute($a, ["start", "Arena"]);
cqFlow(cqState($manager)["run"] === $run, "segundo inicio no reemplaza puntuaciones ni identidad del evento");
$manager->execute($a, ["delete", "Arena"]); cqFlow(isset($store->collection("conquests")["arena"]), "no se elimina la arena activa");
$c->x = 520; $observer->x = 540; $manager->tick();
cqFlow(cqState($manager)["captures"]["red"]["player"] === "alice" && cqState($manager)["captures"]["blue"]["player"] === "carol" &&
    cqState($manager)["captures"]["green"] === null, "miembros capturan zonas distintas y jugadores sin faccion no capturan");
$server->players = ["Bob" => $b, "Alice" => $a, "Carol" => $c, "Observer" => $observer]; $manager->tick();
cqFlow(cqState($manager)["captures"]["red"]["player"] === "alice", "rival dentro y cambio de orden no quitan al capturador");
cqDue($manager); $manager->tick(); $sql->drain();
cqFlow($manager->display()["scores"]["alpha"]["points"] === 2 && ($factions->info("alpha", time())["points"] ?? 0) === 0 && cqKeys($a) === 0,
    "capturar dos zonas suma puntos del evento, sin tocar F Top ni adelantar premios");
$presentation=(new ReflectionProperty($core,"presentationManager"))->getValue($core);
$settingsProperty=new ReflectionProperty($presentation,"settings");$oldSettings=$settingsProperty->getValue($presentation);
foreach(["Conquest","ConquestOwn","ConquestLeader","ConquestZone"] as $key){unset($oldSettings["scoreboard"][$key]);}
$settingsProperty->setValue($presentation,$oldSettings);$rows=(new ReflectionMethod($presentation,"content"))->invoke($presentation,$a);
$text=implode("\n",$rows);
cqFlow(str_contains($text,"Conquest")&&str_contains($text,"Tu faccion")&&str_contains($text,"Roja")&&str_contains($text,"Amarilla")&&!str_contains($text,"ConquestOwn"),
    "scoreboard muestra puntos propios y cuatro zonas con presentation.yml de una beta anterior");
cqFlow(count(\RyzeMCBE\HardCoreFactions\presentation\ScoreRows::layout($rows,["header"],["blank","site","footer"]))<=15,"scoreboard Conquest respeta limite de quince filas");
$b->x = 540; $b->spectator = true; $manager->tick(); cqFlow(cqState($manager)["captures"]["green"] === null, "espectador no captura");
$b->spectator = false; $b->creative = true; $manager->tick(); cqFlow(cqState($manager)["captures"]["green"] === null, "creativo no captura"); $b->creative = false;
$core->getClaimManager()->toggleGod($a);$manager->tick();cqFlow(cqState($manager)["captures"]["red"]===null,"OP con god no controla zonas del evento");$core->getClaimManager()->toggleGod($a);$manager->tick();
$core->getGameplayManager()->execute($a,"sotw",["on","1m"]);$manager->tick();
cqFlow(cqState($manager)["captures"]===array_fill_keys(ConquestState::ZONES,null)&&$manager->display()["scores"]["alpha"]["points"]===2,"SOTW activado durante Conquest suspende capturas y conserva puntos");
$core->getGameplayManager()->execute($a,"sotw",["off"]);$manager->tick();
$timed = new HcfPlayer("Timed", $world); $timed->playedBefore = false; $timed->x = 560;
$core->getFactionManager()->observe($timed); $factions->invite("bob", "timed", time()); $factions->join("timed", "Bravo", time()); $core->getCombatManager()->connect($timed); $server->players["Timed"] = $timed;
$manager->tick(); cqFlow(cqState($manager)["captures"]["yellow"] === null, "PvP Timer bloquea la captura de Conquest"); unset($server->players["Timed"]);
$listener = new ConquestListener($core); $to = new Position(900, 64, 900, $world);
$cancelled = new EntityTeleportEvent($a, $a->getPosition(), $to); $cancelled->cancel(); $listener->onTeleport($cancelled);
cqFlow(cqState($manager)["captures"]["red"]["player"] === "alice", "teleport cancelado no interrumpe captura");
$listener->onTeleport(new EntityTeleportEvent($a, $a->getPosition(), $to));
cqFlow(cqState($manager)["captures"]["red"] === null, "teleport fuera corta captura en el mismo evento de movimiento");
$manager->tick();$listener->onMove(new PlayerMoveEvent($a,$a->getPosition(),$to));cqFlow(cqState($manager)["captures"]["red"]===null,"salir caminando tambien reinicia captura sin esperar tick");
$manager->tick(); $listener->onQuit(new PlayerQuitEvent($a)); cqFlow(cqState($manager)["captures"]["red"] === null, "desconexion libera la zona inmediatamente");
$sql->drain(); $a->alive = false; $core->getStatsManager()->recordDeath("alice", null, enqueue: false);
cqFlow($manager->display()["scores"]["alpha"]["points"] === 0 && $sql->queue === [], "muerte normal aplica penalizacion sin abrir una transaccion prematura");
$store->flush(); $sql->drain();
$row = $sql->db->querySingle("SELECT payload FROM hcf_records WHERE collection='events' AND record_id='conquest'");
cqFlow(json_decode($row, true)["scores"]["alpha"]["points"] === 0 && $core->getStatsManager()->data("alice")["deaths"] === 1,
    "SQLite confirma penalizacion y estadistica de muerte juntas");
$a->alive = true; $b->creative = true; $manager->tick(); cqDue($manager); $manager->tick(); $sql->drain();
$a->connected = false; $listener->onQuit(new PlayerQuitEvent($a)); $sql->drain(); $core->getStatsManager()->recordDeath("alice", null, enqueue: false, logger: true);
cqFlow($manager->display()["scores"]["alpha"]["points"] === 0 && $sql->queue === [], "muerte del Combat Logger penaliza una vez desde el mismo registro de muertes"); $store->flush(); $sql->drain();
$a->connected = true; $manager->tick(); cqDue($manager); $manager->tick(); $sql->drain();
$oldIdentity = $factions->identity("alpha");
cqFlow($manager->display()["scores"]["alpha"]["points"] === 2 && $sql->waitCalls === 0, "puntos activos se guardan sin esperar SQL en el hilo de juego");
$server->players = []; $manager->shutdown(); $store->close();
$config["points-to-win"] = 999; file_put_contents($folder . "/conquest.yml", yaml_emit($config));
[$core, $sql, $store, $server, $world] = flowCore($db, $folder); $manager = $core->getConquestManager(); $factions = $core->getFactionManager()->state();
cqFlow($manager->display()["target"] === 6 && $manager->display()["scores"]["alpha"]["points"] === 2 &&
    cqState($manager)["captures"] === array_fill_keys(ConquestState::ZONES, null) && $factions->identity("alpha") === $oldIdentity,
    "reinicio real SQLite conserva arena, puntos y reglas del evento pero reinicia capturas");
$a = new HcfPlayer("Alice", $world); $server->players = ["Alice" => $a]; $core->getFactionManager()->observe($a); $core->getCombatManager()->connect($a); $manager->tick();
cqFlow($manager->display()["scores"]["alpha"]["points"] === 2, "reconexion despues del reinicio no suma tiempo offline");
$factions->disband("alice"); $factions->create("alice", "Alpha", time()); $manager->tick();
cqFlow($factions->identity("alpha") !== $oldIdentity && $manager->display()["scores"]["alpha"]["points"] === 0,
    "recrear faccion con el mismo nombre y lider no hereda puntuacion anterior");
$factions->invite("alice", "carol", time()); $factions->join("carol", "Alpha", time());
$c = new HcfPlayer("Carol", $world); $c->x = 520; $server->players = ["Carol" => $c]; $core->getFactionManager()->observe($c); $core->getCombatManager()->connect($c); $manager->tick(); $sql->drain();
for($i = 0; $i < 6; ++$i){cqDue($manager); $manager->tick(); if($manager->display() !== null){$sql->drain();}}
$deliveries = $store->collection("deliveries");
cqFlow($manager->display() === null && count($deliveries) === 1 && reset($deliveries)["owner"] === "alice" && cqKeys($c) === 0,
    "victoria reserva premio para lider offline, sin entregarlo al capturador ni duplicarlo");
cqFlow(($factions->info("alpha", time())["points"] ?? 0) === 7 && ($factions->info("alpha", time())["kothCaptures"] ?? 0) === 0,
    "premio F Top configurable no aumenta capturas KOTH");
cqFlow($sql->db->querySingle("SELECT COUNT(*) FROM hcf_records WHERE collection='events' AND record_id='conquest'") === 1,
    "victoria y premio aun esperan el COMMIT antes de efectos externos");
$sql->drain(); $manager->tick(); $sql->drain();
cqFlow(!isset($store->collection("events")["conquest"]) && $store->collection("events")["conquest-last-result"]["faction"] === "Alpha" &&
    count($store->collection("deliveries")) === 1 && $sql->waitCalls === 0, "victoria, resultado y premio quedan persistidos una sola vez");
$server->players = []; $store->close();
[$core, $sql, $store, $server, $world] = flowCore($db, $folder); $a = new HcfPlayer("Alice", $world); $server->players = ["Alice" => $a];
$core->getFactionManager()->observe($a); $core->getCombatManager()->connect($a); $core->getDeliveryManager()->tick(); $sql->drain();
cqFlow($core->getConquestManager()->display() === null && cqKeys($a) === 2, "reinicio tras ganar entrega las llaves pendientes al lider sin reiniciar evento");
$core->getConquestManager()->execute($a,["status"]);cqFlow(str_contains(end($a->messages),"Alpha")&&str_contains(end($a->messages),"Arena"),"status publico conserva ultimo ganador despues del reinicio");
$core->getDeliveryManager()->tick(); $core->getConquestManager()->tick(); $sql->drain();
cqFlow(cqKeys($a) === 2 && $sql->waitCalls === 0, "ticks posteriores conservan premio unico y no bloquean SQL");
$server->players = []; $store->close(); unlink($db); foreach(glob($folder . "/*") as $file){unlink($file);} rmdir($folder);
