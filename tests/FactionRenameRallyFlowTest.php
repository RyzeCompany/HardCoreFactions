<?php
declare(strict_types=1);

require_once __DIR__ . "/support/FlowBootstrap.php";

use pocketmine\player\Player;
use RyzeMCBE\HardCoreFactions\faction\FactionState;
use RyzeMCBE\HardCoreFactions\conquest\ConquestState;

function renameRallyCheck(bool $ok, string $label) : void{
    if(!$ok){throw new RuntimeException($label);}
    echo "OK: " . $label . PHP_EOL;
}
function renameRallyFails(callable $call, string $label) : void{
    try{$call();}catch(DomainException){renameRallyCheck(true, $label);return;}
    throw new RuntimeException("Accepted invalid operation: " . $label);
}
function renameRallySet(object $target, string $key, mixed $value) : void{
    (new ReflectionProperty($target, $key))->setValue($target, $value);
}
function renameRallyGet(object $target, string $key) : mixed{
    return (new ReflectionProperty($target, $key))->getValue($target);
}

$db = tempnam(sys_get_temp_dir(), "hcf-rally-rename-");
$folder = sys_get_temp_dir() . "/hcf-rally-rename-" . bin2hex(random_bytes(5)); mkdir($folder);
[$core, $sql, $store, $server, $world] = flowCore($db, $folder);
$alice = new Player("Alice", $world);
$bob = new Player("Bob", $world);
$charlie = new Player("Charlie", $world);
$dana = new Player("Dana", $world);
$server->players = ["Alice" => $alice, "Bob" => $bob, "Charlie" => $charlie, "Dana" => $dana];
$manager = $core->getFactionManager(); $state = $manager->state();
foreach($server->players as $player){$manager->observe($player);}
$state->create("alice", "OldClan", time());
$state->create("dana", "Existing", time());
$state->setFactionBalance("OldClan", 30000);
$state->claim("alice", ["world"=>"world","x"=>500,"y"=>64,"z"=>500],
    ["world"=>"world","x"=>520,"y"=>64,"z"=>520]);
$state->setHome("alice", ["world"=>"world","x"=>505,"y"=>64,"z"=>505]);
$state->registerSubclaim("alice", "world", 505, 64, 506, time());
$state->invite("alice", "bob", time()); $state->join("bob", "OldClan", time());
$state->invite("alice", "charlie", time());
$manager->focus($bob, "OldClan");
$identity = $state->identity("oldclan");
$before = $state->info("oldclan", time());
$claimManager = $core->getClaimManager();
renameRallySet($claimManager, "sessions", ["alice" => ["faction" => "oldclan", "points" => []]]);
renameRallySet($claimManager, "maps", ["bob" => ["faction" => "oldclan", "claim" => $state->claimFor("oldclan")]]);
$gameplay = $core->getGameplayManager();
renameRallySet($gameplay, "teleports", ["bob" => ["faction" => "oldclan", "kind" => "home", "destination" => $before["home"]]]);
$conquest = $core->getConquestManager();
$cstate = renameRallyGet($conquest, "state");
$cstate->start("arena", ConquestState::rules([]));
$teams = ["oldclan" => ["token" => $identity, "name" => "OldClan"]];
$cstate->step(["red" => ["alice" => "oldclan"]], $teams, 1000);
$cstate->step(["red" => ["alice" => "oldclan"]], $teams, 1030);
renameRallyCheck($cstate->active()["scores"]["oldclan"]["points"] === 1, "active Conquest has points before rename");
$handler = renameRallyGet($core, "factionCommands");
$handler->execute($alice, ["rally"]);
renameRallyCheck($state->rallyOwners() === ["oldclan" => "alice"], "rally follows setter UUID");
$alice->x = 514; $alice->y = 70; $alice->z = 516;
$manager->tick();
renameRallyCheck($state->info("oldclan", time())["rally"]["x"] === 514 &&
    $state->info("oldclan", time())["rally"]["y"] === 70 &&
    $state->info("oldclan", time())["rally"]["z"] === 516,
    "moving setter updates rally coordinates without repeating command");
$bob->x = 800; $manager->tick();
renameRallyCheck($state->info("oldclan", time())["rally"]["x"] === 514, "other member does not move rally");
$alice->connected = false; $alice->x = 700; $manager->tick(); $alice->connected = true;
renameRallyCheck($state->info("oldclan", time())["rally"]["x"] === 514, "offline setter leaves last known coordinates");
renameRallyFails(fn() => $state->rename("bob", "Denied"), "ordinary members cannot rename factions");
$handler->execute($alice, ["rename", "EXISTING"]);
renameRallyCheck($state->getFactionId("alice") === "oldclan", "duplicate faction name rejected case insensitively");
$handler->execute($alice, ["rename", "NewClan"]);
renameRallyCheck($state->getFactionId("alice") === "newclan" && $state->getFactionId("bob") === "newclan", "all current members moved to new ID");
renameRallyCheck($state->info("newclan", time())["name"] === "NewClan" &&
    $state->identity("newclan") === $identity && $state->factionBalance("newclan") === $before["balance"],
    "rename preserves faction generation and economy");
renameRallyCheck($state->info("newclan", time())["home"] === $before["home"] &&
    $state->claimFor("newclan") === $before["claim"] &&
    $state->regionAt("world", 510, 510)["id"] === "newclan", "claim, region cache and home keep working");
renameRallyCheck($state->subclaimAt("world", 505, 64, 506)["faction"] === "newclan" &&
    $state->subclaimActive($state->subclaimAt("world", 505, 64, 506), time()), "owned subclaim remains active");
renameRallyCheck($state->pendingInvites("charlie", time()) === ["NewClan"], "pending invitations migrated");
renameRallyCheck($manager->focused($bob)["id"] === "newclan" &&
    renameRallyGet($claimManager, "sessions")["alice"]["faction"] === "newclan" &&
    renameRallyGet($claimManager, "maps")["bob"]["faction"] === "newclan" &&
    renameRallyGet($gameplay, "teleports")["bob"]["faction"] === "newclan", "focus, claim/map sessions and pending home references migrated");
renameRallyCheck($cstate->active()["scores"]["newclan"]["points"] === 1 &&
    $cstate->active()["scores"]["newclan"]["name"] === "NewClan" &&
    $cstate->active()["captures"]["red"]["team"] === "newclan", "Conquest keeps capture and points on rename");
renameRallyCheck($state->rallyOwners() === ["newclan" => "alice"], "rally tracking survives faction rename");
$alice->x = 605; $manager->tick();
renameRallyCheck($state->info("newclan", time())["rally"]["x"] === 605, "rally still follows renamed faction setter");
$state->join("charlie", "NewClan", time());
renameRallyCheck($state->getFactionId("charlie") === "newclan", "invited player can join renamed faction");
renameRallyFails(fn() => $state->info("OldClan", time()), "old faction ID no longer addresses active team");
$sql->drain();
$restore = new FactionState([
    "factions" => $store->collection("factions"), "users" => $store->collection("users"),
    "invites" => $store->collection("invites"), "system-claims" => $store->collection("system-claims"),
    "subclaims" => $store->collection("subclaims")
]);
renameRallyCheck($restore->getFactionId("alice") === "newclan" &&
    $restore->info("newclan", time())["rally"]["x"] === 605 &&
    $store->collection("events")["conquest"]["scores"]["newclan"]["points"] === 1,
    "SQLite saves renamed faction, tracking owner and Conquest together");
$handler->execute($alice, ["unrally"]);
renameRallyCheck(!isset($state->info("newclan", time())["rally"]), "/f unrally stops following");
$sql->drain();
$server->players = [];
$store->close(); unlink($db);
foreach(glob($folder . "/*") as $file){unlink($file);} rmdir($folder);
echo "Faction rename and dynamic rally flow verified." . PHP_EOL;
