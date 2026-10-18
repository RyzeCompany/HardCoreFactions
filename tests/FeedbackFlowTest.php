<?php

declare(strict_types=1);

require_once __DIR__ . "/support/FlowBootstrap.php";
require_once __DIR__ . "/support/ClassDoubles.php";
require_once __DIR__ . "/support/FeedbackDoubles.php";

use pocketmine\event\entity\EntityDamageEvent as Damage;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\event\player\PlayerJoinEvent;
use pocketmine\event\player\PlayerQuitEvent;
use pocketmine\event\player\PlayerDeathEvent;
use pocketmine\item\Armor;
use pocketmine\item\Item;
use RyzeMCBE\HardCoreFactions\faction\FactionListener;
use RyzeMCBE\HardCoreFactions\presentation\SessionMessages;

function feedbackCheck(bool $ok, string $label) : void{if(!$ok){throw new RuntimeException($label);} echo "OK: " . $label . PHP_EOL;}
function feedbackHas(array $messages, string $text) : bool{return str_contains(implode("\n", $messages), $text);}
$db=tempnam(sys_get_temp_dir(),"hcf-feedback-");$folder=sys_get_temp_dir()."/hcf-feedback-".bin2hex(random_bytes(5));mkdir($folder);
// An old, partial file must retain overrides and inherit all missing defaults.
file_put_contents($folder."/messages.yml",yaml_emit(["player_join_server"=>"&aWELCOME {playerName}","command_no_permission"=>"&cCUSTOM DENIED"]));
[$core,$sql,$store,$server]=$base=flowCore($db,$folder);$world=new FeedbackWorld("world");
$a=new FeedbackPlayer("Alice",$world);$b=new FeedbackPlayer("Bob",$world);$c=new FeedbackPlayer("Carol",$world);$outsider=new FeedbackPlayer("Other",$world);
$server->players=["Alice"=>$a,"Bob"=>$b,"Carol"=>$c,"Other"=>$outsider];
foreach($server->players as $p){$core->getFactionManager()->observe($p);}
$state=$core->getFactionManager()->state();$state->create("alice","Alpha",time());
foreach(["bob","carol"] as $id){$state->invite("alice",$id,time());$state->join($id,"Alpha",time());}
$state->setCoLeader("alice","bob",true);$state->setFactionBalance("Alpha",20000);
$state->claim("alice",["world"=>"world","x"=>500,"y"=>64,"z"=>500],["world"=>"world","x"=>510,"y"=>64,"z"=>510]);
$state->setHome("alice",["world"=>"world","x"=>505,"y"=>64,"z"=>505]);
$core->getStatsManager()->recordDeath("other","bob");$state->death("alice",time());$c->connected=false;$sql->drain();
$commands=(new ReflectionProperty($core,"factionCommands"))->getValue($core);$commands->execute($a,["who"]);$who=end($a->messages);
feedbackCheck(str_contains($who,"Alpha") && str_contains($who,"X: 505 Y: 64 Z: 505") && str_contains($who,"2§e/§73"),"f who muestra home real y dos miembros conectados de tres");
feedbackCheck(str_contains($who,"§aBob§e[§a1§e]") && str_contains($who,"§7Carol§e[§a0§e]"),"f who conserva co-lideres, kills y colores de conexion");
feedbackCheck(str_contains($who,"Time Until Regen") && !str_contains($who,"{timeRegen}") && !str_contains($who,"00:00\n"),"f who calcula recuperacion DTR activa y sustituye todos los campos");
feedbackCheck(preg_match('/\{[A-Za-z_]+\}/',$who)===0,"ficha completa no deja placeholders sin resolver");
$commands->execute($outsider,["leave"]);feedbackCheck(end($outsider->messages)===$core->getMessages()->get("sender_not_in_faction"),"leave sin faccion conserva su error especifico");
feedbackCheck($core->getMessages()->get("You have not permissions to use this command")==="§cCUSTOM DENIED","errores existentes resuelven mensaje configurable sin perder overrides antiguos");
$session=new SessionMessages($core);$join=new PlayerJoinEvent($a);$session->onJoin($join);
feedbackCheck($join->getJoinMessage()==="native join" && $b->messages===[],"no anuncia conexion antes de terminar Join nativo");
$core->getLoggerManager()->joined($a);$session->onJoin($join);
feedbackCheck($join->getJoinMessage()==="§aWELCOME Alice" && feedbackHas($b->messages,"Member Online") && !feedbackHas($outsider->messages,"Member Online") && $c->messages===[],"Join configura anuncio nativo y notifica solo miembros conectados");
$n=count($b->messages);$session->onJoin($join);feedbackCheck(count($b->messages)===$n,"Join repetido no duplica avisos");
$quit=new PlayerQuitEvent($a);$session->onQuit($quit);feedbackCheck(str_contains($quit->getQuitMessage(),"Alice") && feedbackHas($b->messages,"Member Offline"),"salida usa anuncio nativo y aviso privado de faccion");
$n=count($b->messages);$session->onQuit($quit);feedbackCheck(count($b->messages)===$n,"salida repetida no duplica avisos");
$rejected=new PlayerQuitEvent($outsider);$session->onQuit($rejected);feedbackCheck($rejected->getQuitMessage()==="native quit","sesion que nunca completo Join no produce aviso falso");
$listener=new FactionListener($core->getFactionManager(),$core->getStatsManager(),$core);$a->lastDamage=new EntityDamageByEntityEvent($outsider,$a);$outsider->getInventory()->setItemInHand(new Item("diamond sword"));
$before=$core->getStatsManager()->data("alice")["deaths"];$death=new PlayerDeathEvent($a);$listener->onDeath($death);
feedbackCheck(str_contains($death->getDeathMessage(),"Alice") && str_contains($death->getDeathMessage(),"Other") && str_contains($death->getDeathMessage(),"diamond sword"),"muerte PvP incluye asesino, kills, salud y arma");
feedbackCheck($core->getStatsManager()->data("alice")["deaths"]===$before+1 && $core->getStatsManager()->data("other")["kills"]===1 && feedbackHas($b->messages,"just died"),"estadisticas se contabilizan una vez y la faccion recibe DTR perdido");
$cases=[Damage::CAUSE_FALL=>"high place",Damage::CAUSE_DROWNING=>"drowned",Damage::CAUSE_FIRE=>"burned",Damage::CAUSE_FIRE_TICK=>"burned",Damage::CAUSE_LAVA=>"lava",Damage::CAUSE_BLOCK_EXPLOSION=>"explode",Damage::CAUSE_ENTITY_EXPLOSION=>"explode",Damage::CAUSE_SUICIDE=>"suicide",Damage::CAUSE_SUFFOCATION=>"suffocated",Damage::CAUSE_VOID=>"world",Damage::CAUSE_CUSTOM=>"died"];
foreach($cases as $cause=>$text){$a->lastDamage=new Damage($a,$cause);$event=new PlayerDeathEvent($a);$core->getStatsManager()->playerDeath($a,$event);feedbackCheck(str_contains($event->getDeathMessage(),$text),"mensaje ambiental para causa ".$cause);}
$a->lastDamage=new EntityDamageByEntityEvent(new stdClass(),$a);$event=new PlayerDeathEvent($a);$core->getStatsManager()->playerDeath($a,$event);
feedbackCheck($event->getDeathMessage()==="native death","muerte por mob conserva informacion nativa del servidor");
feedbackCheck(count($world->sounds)===13 && $world->sounds[0][0]->event==="thunder" && $world->sounds[0][0]->position->getWorld()===$world,"cada muerte reproduce THUNDER con el protocolo del fork en su mundo");
$hit=new EntityDamageByEntityEvent($b,$a);$listener->onDamage($hit);feedbackCheck($hit->isCancelled() && feedbackHas($b->messages,"Alice"),"golpe aliado cancelado comunica el motivo");
$utility=(new ReflectionProperty($core,"utilityManager"))->getValue($core);$a->permission=true;
$utility->execute($a,"feed",[]);feedbackCheck($a->food===20 && $a->saturation===20,"feed llena comida y saturacion con respuesta configurable");
$armor=new Armor("helmet");$a->getInventory()->setItemInHand($armor);$utility->execute($a,"rename",["&aHelmet"]);
feedbackCheck($a->getInventory()->getItemInHand()->getName()==="§aHelmet","rename admite Armor separado de Tool en RyzeMP sin OP");
$utility->execute($a,"fix",[]);feedbackCheck($a->getInventory()->getItemInHand()->damage===0,"fix repara armadura nativa durable");
$b->x=650;$b->z=650;$c->connected=true;$c->x=701;$c->z=500;$outsider->world=new FeedbackWorld("Nether");$world->entities=[$a,$b,$c,$outsider];$a->messages=[];
$utility->execute($a,"near",[]);feedbackCheck(feedbackHas($a->messages,"Bob") && !feedbackHas($a->messages,"Carol") && !feedbackHas($a->messages,"Other") && !feedbackHas($a->messages,"Alice"),"near usa area de 200 por eje, excluye propio jugador y otros mundos");
feedbackCheck($sql->waitCalls===0,"presentacion y mensajes no bloquean esperando SQLite");
$server->players=[];$sql->drain();$store->close();unlink($db);foreach(glob($folder."/*") as $f){unlink($f);}rmdir($folder);
echo "Mensajes y utilidades verificados con SQLite real y eventos simulados.".PHP_EOL;
