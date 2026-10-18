<?php

declare(strict_types=1);

require_once __DIR__ . "/support/FlowBootstrap.php";
use pocketmine\item\VanillaItems;
use pocketmine\player\Player;
use pocketmine\world\Position;
use pocketmine\event\entity\ProjectileLaunchEvent;
use pocketmine\entity\projectile\EnderPearl;
use pocketmine\event\player\PlayerItemConsumeEvent;
use pocketmine\event\player\PlayerMoveEvent;
function gameplayCheck(bool $ok,string $label) : void{if(!$ok){throw new RuntimeException($label);}echo "OK: ".$label.PHP_EOL;}
$db=tempnam(sys_get_temp_dir(),"hcf-game-");$folder=sys_get_temp_dir()."/hcf-game-".bin2hex(random_bytes(5));mkdir($folder);
[$core,$sql,$store,$server,$world]=flowCore($db,$folder);$a=new Player("Alice",$world);$b=new Player("Bob",$world);$server->players=["Alice"=>$a,"Bob"=>$b];
foreach($server->players as $p){$core->getFactionManager()->observe($p);$core->getCombatManager()->connect($p);}$sql->drain();
$game=$core->getGameplayManager();$cancelled=new ProjectileLaunchEvent(new EnderPearl($a));$cancelled->cancel();$game->onLaunched($cancelled);
gameplayCheck($game->cooldown($a,"EnderPearl")===0,"lanzamiento cancelado no inicia cooldown ni consume perlas desde HCF");
$launch=new ProjectileLaunchEvent(new EnderPearl($a));$game->onLaunched($launch);$blocked=new ProjectileLaunchEvent(new EnderPearl($a));$game->onLaunch($blocked);
gameplayCheck($blocked->isCancelled() && $game->cooldown($a,"EnderPearl")===15,"perla aceptada bloquea el siguiente lanzamiento durante quince segundos");
$eat=new PlayerItemConsumeEvent($a,VanillaItems::ENCHANTED_GOLDEN_APPLE());$game->onEaten($eat);$eat2=new PlayerItemConsumeEvent($a,VanillaItems::ENCHANTED_GOLDEN_APPLE());$game->onEat($eat2);
gameplayCheck($eat2->isCancelled() && $game->cooldown($a,"Gapple")===3600,"manzana encantada conserva la hora de cooldown configurada");
$normal=new PlayerItemConsumeEvent($a,VanillaItems::GOLDEN_APPLE());$game->onEat($normal);$game->onEaten($normal);
gameplayCheck(!$normal->isCancelled() && $game->cooldown($a,"Apple")===30,"manzana normal tiene un contador independiente de treinta segundos");
$s=$core->getFactionManager()->state();$s->create("alice","Alpha",time());$s->setFactionBalance("Alpha",20000);$s->claim("alice",["world"=>"world","x"=>500,"y"=>64,"z"=>500],["world"=>"world","x"=>510,"y"=>64,"z"=>510]);$s->setHome("alice",["world"=>"world","x"=>505,"y"=>64,"z"=>505]);
$game->request($a,"home");gameplayCheck($game->teleportRemaining($a,"home")===25,"home fuera de Spawn inicia espera de veinticinco segundos");
$game->onMove(new PlayerMoveEvent($a,$a->getPosition(),new Position(501,64,500,$world)));gameplayCheck($game->teleportRemaining($a,"home")===0,"moverse solo en un eje cancela el home");
$game->request($a,"home");$property=new ReflectionProperty($game,"teleports");$pending=$property->getValue($game);$pending["alice"]["until"]=time()-1;$property->setValue($game,$pending);$game->tick();
gameplayCheck($a->x===505 && $a->z===505 && $game->teleportRemaining($a,"home")===0,"home confirmado teletransporta y retira el estado de espera");
$s->administrativeClaim("Nether_Spawn",["world"=>"world","x"=>-10,"y"=>64,"z"=>-10],["world"=>"world","x"=>10,"y"=>64,"z"=>10],true);$a->x=$a->z=0;
$events=$store->collection("events");$events["sotw"]=["until"=>time()+60];$store->replace("events",$events);$game->tick();
gameplayCheck(!$a->canSee($b) && !$b->canSee($a),"SOTW oculta enemigos cuando uno esta en zona Spawn");
unset($events["sotw"]);$store->replace("events",$events);$game->tick();gameplayCheck($a->canSee($b) && $b->canSee($a),"terminar SOTW restaura la visibilidad gestionada por HCF");
$core->getFactionManager()->flush();$sql->drain();$server->players=[];$store->close();unlink($db);foreach(glob($folder."/*") as $f){unlink($f);}rmdir($folder);
echo "Flujos de eventos, consumos y teletransportes verificados.".PHP_EOL;
