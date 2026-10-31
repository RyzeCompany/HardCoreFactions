<?php

declare(strict_types=1);

require_once __DIR__ . "/support/FlowBootstrap.php";
require_once __DIR__ . "/support/ClassDoubles.php";
require_once __DIR__ . "/support/PresentationDoubles.php";

use pocketmine\event\entity\EntityTeleportEvent;
use pocketmine\event\player\PlayerJoinEvent;
use pocketmine\event\player\PlayerMoveEvent;
use pocketmine\network\mcpe\protocol\SetScorePacket;
use pocketmine\player\Player;
use pocketmine\world\Position;
use pocketmine\world\World;

function territoryCheck(bool $ok, string $label) : void{if(!$ok){throw new RuntimeException($label);} echo "OK: " . $label . PHP_EOL;}
function territoryMove($presentation, Player $player, Position $to, bool $cancelled = false) : void{
    $event = new PlayerMoveEvent($player, $player->getPosition(), $to); if($cancelled){$event->cancel();}
    $presentation->onMoved($event); if(!$cancelled){$player->teleport($to);}
}
function lastClaim(Player $player) : string{
    foreach(array_reverse($player->getNetworkSession()->sent) as $packet){
        if($packet instanceof SetScorePacket && $packet->type === SetScorePacket::TYPE_CHANGE){
            foreach($packet->entries as $entry){if(str_contains($entry->customName, "Claim")){return $entry->customName;}}
        }
    }
    return "";
}
function territoryPoint(string $world, int $x, int $z) : array{return ["world"=>$world,"x"=>$x,"y"=>100,"z"=>$z];}
$db = tempnam(sys_get_temp_dir(), "hcf-territory-ui-"); $folder = sys_get_temp_dir() . "/hcf-territory-ui-" . bin2hex(random_bytes(5)); mkdir($folder);
$old = yaml_parse_file(__DIR__ . "/../resources/presentation.yml"); unset($old["scoreboard"]["Claim"]);
file_put_contents($folder . "/presentation.yml", yaml_emit($old));
[$core,$sql,$store,$server,$world] = flowCore($db,$folder);
$player = new Player("Alice", $world); $player->x=0; $player->y=100; $player->z=0; $server->players=["Alice"=>$player];
$core->getFactionManager()->observe($player); $core->getCombatManager()->connect($player); $core->getLoggerManager()->joined($player);
$presentation=(new ReflectionProperty($core,"presentationManager"))->getValue($core); $state=$core->getFactionManager()->state();
$presentation->onJoin(new PlayerJoinEvent($player)); $presentation->tick();
territoryCheck($core->getCombatManager()->pvpRemaining($player) === 0 && str_contains(lastClaim($player), "Warzone"), "Claim mantiene la sidebar visible sin temporizadores y con presentation.yml antiguo");
$core->getGameplayManager()->setCooldown($player,"EnderPearl",15); $presentation->tick();
$allRows = []; foreach($player->getNetworkSession()->sent as $packet){if($packet instanceof SetScorePacket){foreach($packet->entries as $entry){$allRows[] = $entry->customName;}}}
territoryCheck(str_contains(lastClaim($player),"Warzone") && str_contains(implode("\n",$allRows),"Ender Pearl"), "la linea Claim convive con los contadores activos");
territoryCheck(count($player->messages)===1 && str_contains($player->messages[0], "Now Entering:") && str_contains($player->messages[0], "Warzone"), "ingreso anuncia el territorio actual sin Leaving Unknown");
$before=count($player->messages); territoryMove($presentation,$player,new Position(500,100,0,$world)); $presentation->tick();
territoryCheck(count($player->messages)===$before+2 && str_contains($player->messages[$before],"Warzone") && str_contains($player->messages[$before+1],"Wilderness") && str_contains(lastClaim($player),"Wilderness"), "salir de Warzone anuncia salida/entrada y actualiza Claim a Wilderness");
$before=count($player->messages); territoryMove($presentation,$player,new Position(501,100,0,$world)); $presentation->tick();
territoryCheck(count($player->messages)===$before, "moverse dentro del mismo territorio y refrescar no repite mensajes");
territoryMove($presentation,$player,new Position(0,100,0,$world),true); $presentation->tick();
territoryCheck(count($player->messages)===$before && str_contains(lastClaim($player),"Wilderness"), "movimiento cancelado no anuncia ni muestra el territorio bloqueado");
$state->administrativeClaim("Spawn",territoryPoint("world",0,0),territoryPoint("world",10,10),true);
territoryMove($presentation,$player,new Position(5,100,5,$world)); $presentation->tick();
territoryCheck(str_contains(lastClaim($player),"§aSpawn"), "Spawn tiene precedencia sobre Warzone y se muestra seguro");
$nether=new World("Nether"); $state->administrativeClaim("Nether_Spawn",territoryPoint("Nether",0,0),territoryPoint("Nether",10,10),true);
$to=new Position(5,100,5,$nether); $presentation->onTeleport(new EntityTeleportEvent($player,$player->getPosition(),$to)); $player->teleport($to); $presentation->tick();
territoryCheck(str_contains(lastClaim($player),"§aNether_Spawn"), "teleport entre mundos actualiza Claim a Nether_Spawn seguro");
$state->create("alice","Alpha",time()); $state->setFactionBalance("Alpha",20000); $state->claim("alice",territoryPoint("world",500,500),territoryPoint("world",510,510));
territoryMove($presentation,$player,new Position(505,100,505,$world)); $presentation->tick();
territoryCheck(str_contains(lastClaim($player),"§aAlpha"), "claim propio aparece con el nombre de faccion y color aliado");
$state->observe("bob","Bob"); $state->create("bob","Beta",time()); $state->setFactionBalance("Beta",20000); $state->claim("bob",territoryPoint("world",600,600),territoryPoint("world",610,610));
territoryMove($presentation,$player,new Position(605,100,605,$world)); $presentation->tick();
territoryCheck(str_contains(lastClaim($player),"§cBeta"), "claim ajeno aparece con su nombre y color enemigo");
territoryMove($presentation,$player,new Position(800,100,800,$world)); $presentation->tick(); $before=count($player->messages);
$state->administrativeClaim("Outpost",territoryPoint("world",800,800),territoryPoint("world",810,810),true); $presentation->tick();
territoryCheck(str_contains(lastClaim($player),"Outpost") && count($player->messages)===$before+2, "crear un claim alrededor de un jugador quieto refresca nombre y transicion");
$state->administrativeUnclaim("Outpost"); $presentation->tick();
territoryCheck(str_contains(lastClaim($player),"Wilderness"), "quitar el claim devuelve la linea a Wilderness");
territoryCheck(stripos(implode("\n",$player->messages),"deathban")===false, "avisos territoriales no reintroducen DeathBan");
$server->players=[]; $sql->drain(); $store->close(); unlink($db); foreach(glob($folder."/*") as $file){unlink($file);} rmdir($folder);
echo "Claim permanente y cambios de territorio verificados con SQLite y paquetes simulados." . PHP_EOL;
