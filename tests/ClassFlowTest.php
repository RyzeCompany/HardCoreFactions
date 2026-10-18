<?php

declare(strict_types=1);

require_once __DIR__ . "/support/FlowBootstrap.php";
require_once __DIR__ . "/support/ClassDoubles.php";
require_once __DIR__ . "/support/ClassInteractionDoubles.php";
use pocketmine\item\Item;
use pocketmine\item\VanillaItems;
use pocketmine\player\Player;
use pocketmine\entity\effect\VanillaEffects;
use pocketmine\entity\effect\EffectInstance;
function classFlowCheck(bool $ok,string $label) : void{if(!$ok){throw new RuntimeException($label);}echo "OK: ".$label.PHP_EOL;}
function armorClass(Player $p,array $materials) : void{foreach($materials as $slot=>$name){$p->getArmorInventory()->setItem($slot,new Item($name));}}
$db=tempnam(sys_get_temp_dir(),"hcf-class-");$folder=sys_get_temp_dir()."/hcf-class-".bin2hex(random_bytes(5));mkdir($folder);
[$core,$sql,$store,$server,$world]=flowCore($db,$folder);
$a=new Player("Alice",$world);$b=new Player("Bob",$world);$c=new Player("Carol",$world);$server->players=["Alice"=>$a,"Bob"=>$b,"Carol"=>$c];
foreach($server->players as $p){$core->getFactionManager()->observe($p);$core->getCombatManager()->connect($p);}
$s=$core->getFactionManager()->state();$s->create("alice","Alpha",time());$s->invite("alice","carol",time());$s->join("carol","Alpha",time());$sql->drain();
$classes=$core->getClassManager();
foreach(yaml_parse_file(__DIR__."/../resources/classes.yml")["classes"] as $name=>$definition){
    armorClass($a,$definition["armor"]);
    classFlowCheck($classes->classOf($a)===$name,"armadura completa detecta ".$name." con factories nativas de RyzeMP");
}
armorClass($a,["golden_helmet","chainmail_chestplate","chainmail_leggings","golden_boots"]);
foreach(range(1,40) as $_){$classes->tick();}
classFlowCheck($classes->classOf($a)==="mage" && $classes->energy($a)===40,"armadura Mage acumula energia en ciclos compartidos");
$classes->useItem($a,VanillaItems::SPIDER_EYE());
classFlowCheck($b->getEffects()->get(VanillaEffects::WITHER())?->getAmplifier()===2 && $c->getEffects()->get(VanillaEffects::WITHER())===null && $a->getEffects()->get(VanillaEffects::WITHER())===null,"Mage afecta enemigos y preserva aliado y lanzador");
classFlowCheck($classes->energy($a)===0,"una habilidad valida descuenta energia una sola vez");
$classes->useItem($a,VanillaItems::SPIDER_EYE());classFlowCheck($classes->energy($a)===0,"evento duplicado del mismo tick no vuelve a cobrar ni aplica sin energia");
armorClass($a,["iron_helmet","iron_chestplate","iron_leggings","iron_boots"]);$a->y=20;$classes->tick();
classFlowCheck($a->getEffects()->get(VanillaEffects::INVISIBILITY())!==null,"Miner adquiere invisibilidad bajo Y40");
$a->y=64;$classes->tick();classFlowCheck($a->getEffects()->get(VanillaEffects::INVISIBILITY())===null,"Miner pierde su invisibilidad al subir, conservando otros pasivos");
$external=new EffectInstance(VanillaEffects::SPEED(),10000,5);$a->getEffects()->add($external);
armorClass($a,["leather_helmet","leather_chestplate","leather_leggings","leather_boots"]);$classes->tick();$a->getArmorInventory()->contents=[];$classes->tick();
classFlowCheck($a->getEffects()->get(VanillaEffects::SPEED())===$external,"cambiar y quitar clase no elimina una pocion externa mas fuerte");
$a->getEffects()->remove(VanillaEffects::SPEED());$ordinary=new EffectInstance(VanillaEffects::SPEED(),10000,0);$a->getEffects()->add($ordinary);
armorClass($a,["leather_helmet","leather_chestplate","leather_leggings","leather_boots"]);foreach(range(1,20) as $_){$classes->tick();}++$server->tick;
$classes->useItem($a,VanillaItems::SUGAR());$classes->tick();
classFlowCheck($a->getEffects()->get(VanillaEffects::SPEED())?->getAmplifier()===3,"pasivo no borra la habilidad activa en el siguiente ciclo");
$a->getArmorInventory()->contents=[];$classes->tick();classFlowCheck($a->getEffects()->get(VanillaEffects::SPEED())?->getAmplifier()===0,"quitar clase restaura el efecto previo con su duracion restante");
armorClass($a,["golden_helmet","chainmail_chestplate","chainmail_leggings","golden_boots"]);foreach(range(1,50) as $_){$classes->tick();}++$server->tick;
$events=$store->collection("events");$events["sotw"]=["until"=>time()+60];$store->replace("events",$events);
$before=$classes->energy($a);$classes->useItem($a,VanillaItems::SPIDER_EYE());classFlowCheck($classes->energy($a)===$before,"SOTW impide habilidades negativas sin consumir energia");
$special=VanillaItems::SUGAR();$special->getNamedTag()->setString("HCF_Special","cocaina");classFlowCheck(!$classes->useItem($a,$special),"clases no capturan items especiales que comparten material");

// Exercise the listeners as RyzeMP does: cancelled events are skipped unless
// their handler explicitly opts in. This was absent from the old direct calls.
$listener = new \RyzeMCBE\HardCoreFactions\classes\ClassListener($core);
function dispatchClass($listener, string $method, $event) : void{
    $doc = (new ReflectionMethod($listener, $method))->getDocComment();
    if(!$event->isCancelled() || str_contains((string) $doc, "@handleCancelled")){$listener->$method($event);}
}
function resetClassNotices($classes) : void{(new ReflectionProperty($classes,"noticeAt"))->setValue($classes,[]);}
function drainClassTasks($core, int $offset) : void{
    foreach(array_slice($core->getScheduler()->tasks,$offset) as $task){($task->closure)();}
}
$events["sotw"] = []; $store->replace("events",$events); $sql->drain();
$classes->clear($a,true); $a->getArmorInventory()->contents=[];
foreach(yaml_parse_file(__DIR__."/../resources/classes.yml")["classes"] as $name=>$definition){
    $before=count($a->messages); armorClass($a,$definition["armor"]); $classes->tick(); $classes->tick();
    classFlowCheck(array_slice($a->messages,$before)===[$core->getMessages()->get("class_activated",["class"=>ucfirst($name)])],"equipar ".$name." anuncia activacion una sola vez");
    $before=count($a->messages);$a->getArmorInventory()->setItem(0,VanillaItems::AIR());$classes->tick();$classes->tick();
    classFlowCheck(array_slice($a->messages,$before)===[$core->getMessages()->get("class_deactivated",["class"=>ucfirst($name)])],"quitar una pieza de ".$name." anuncia desactivacion una sola vez");
}
armorClass($a,["leather_helmet","leather_chestplate","leather_leggings","leather_boots"]);$classes->tick();$before=count($a->messages);
armorClass($a,["chainmail_helmet","chainmail_chestplate","chainmail_leggings","chainmail_boots"]);$classes->tick();
classFlowCheck(array_slice($a->messages,$before)===[$core->getMessages()->get("class_deactivated",["class"=>"Archer"]),$core->getMessages()->get("class_activated",["class"=>"Rogue"])],"cambiar de clase anuncia salida y entrada en orden");
$a->alive=false;$before=count($a->messages);$listener->onDeath(new \pocketmine\event\player\PlayerDeathEvent($a));$classes->tick();
classFlowCheck(count($a->messages)===$before+1 && end($a->messages)===$core->getMessages()->get("class_deactivated",["class"=>"Rogue"]),"morir desactiva la clase sin duplicar el aviso");$a->alive=true;

$s->create("bob","Bravo",time());$s->setFactionBalance("Bravo",10000);
$s->claim("bob",["world"=>"world","x"=>500,"y"=>64,"z"=>500],["world"=>"world","x"=>520,"y"=>64,"z"=>520]);
armorClass($a,["leather_helmet","leather_chestplate","leather_leggings","leather_boots"]);foreach(range(1,60) as $_){$classes->tick();}
$a->getInventory()->setItemInHand(VanillaItems::SUGAR()->setCount(5));++$server->tick;
$block=new \pocketmine\block\Door(new \pocketmine\world\Position(501,64,501,$world));
$click=new \pocketmine\event\player\PlayerInteractEvent($a,$a->getInventory()->getItemInHand(),$block);
(new \RyzeMCBE\HardCoreFactions\claim\TerritoryListener($core))->onInteract($click);
$before=$classes->energy($a);dispatchClass($listener,"onInteract",$click);
classFlowCheck($click->isCancelled() && $classes->energy($a)===$before-20 && $a->getInventory()->getItemInHand()->getCount()===4 && $a->getEffects()->get(VanillaEffects::SPEED())?->getAmplifier()===3,"Archer usa azucar frente a puerta protegida sin abrirla ni cobrar dos veces");
dispatchClass($listener,"onInteract",$click);
classFlowCheck($classes->energy($a)===$before-20 && $a->getInventory()->getItemInHand()->getCount()===4,"evento de bloque duplicado no vuelve a consumir habilidad");
// Re-equip and use before the next one-second tick: the new effect must survive.
$a->getArmorInventory()->contents=[];$classes->tick();armorClass($a,["leather_helmet","leather_chestplate","leather_leggings","leather_boots"]);
$a->getInventory()->setItemInHand(VanillaItems::FEATHER()->setCount(2));++$server->tick;
$use=new \pocketmine\event\player\PlayerItemUseEvent($a,$a->getInventory()->getItemInHand());dispatchClass($listener,"onUse",$use);$classes->tick();
classFlowCheck($use->isCancelled() && $a->getEffects()->get(VanillaEffects::JUMP_BOOST())?->getAmplifier()===3 && $a->getInventory()->getItemInHand()->getCount()===1,"Archer conserva la habilidad lanzada al reequipar antes del ciclo de armadura");

armorClass($a,["golden_helmet","chainmail_chestplate","chainmail_leggings","golden_boots"]);foreach(range(1,120) as $_){$classes->tick();}
$a->getInventory()->setItemInHand(VanillaItems::COAL()->setCount(2));++$server->tick;
$click=new \pocketmine\event\player\PlayerInteractEvent($a,$a->getInventory()->getItemInHand(),$block);
(new \RyzeMCBE\HardCoreFactions\claim\TerritoryListener($core))->onInteract($click);dispatchClass($listener,"onInteract",$click);
classFlowCheck($click->isCancelled() && $b->getEffects()->get(VanillaEffects::WEAKNESS())?->getAmplifier()===2 && $c->getEffects()->get(VanillaEffects::WEAKNESS())===null && $a->getInventory()->getItemInHand()->getCount()===1,"Mage lanza hechizo frente a bloque protegido y solo afecta al enemigo");
$before=$classes->energy($a);$a->spectator=true;++$server->tick;dispatchClass($listener,"onInteract",$click);$a->spectator=false;
classFlowCheck($classes->energy($a)===$before,"manejar clic cancelado no permite habilidades de espectador");
$a->itemCooldown=true;++$server->tick;dispatchClass($listener,"onInteract",$click);$a->itemCooldown=false;
classFlowCheck($classes->energy($a)===$before,"la habilidad respeta el cooldown nativo aunque el bloque haya cancelado el clic");
$pending=new ReflectionProperty($core->getLoggerManager(),"pending");$pending->setValue($core->getLoggerManager(),["alice"=>true]);++$server->tick;dispatchClass($listener,"onInteract",$click);
classFlowCheck($classes->energy($a)===$before,"un clic cancelado no activa habilidades mientras se confirma el login HCF");$pending->setValue($core->getLoggerManager(),[]);
$a->permission=true;$server->ops["Alice"]=true;$core->getClaimManager()->toggleGod($a);resetClassNotices($classes);++$server->tick;dispatchClass($listener,"onInteract",$click);
classFlowCheck($classes->energy($a)===$before && end($a->messages)===$core->getMessages()->get("class_ability_god"),"Mage explica bloqueo por god sin consumir energia");$core->getClaimManager()->toggleGod($a);

armorClass($a,["leather_helmet","leather_chestplate","leather_leggings","leather_boots"]);$classes->tick();$b->getArmorInventory()->contents=[];
$arrow=new \pocketmine\event\entity\EntityDamageByChildEntityEvent($a,$b,\pocketmine\event\entity\EntityDamageEvent::CAUSE_PROJECTILE);$arrow->child=new \pocketmine\entity\projectile\Arrow($a);
$listener->onDamage($arrow);$listener->onHit($arrow);
classFlowCheck($classes->archerRemaining($b)>0 && $arrow->getBaseDamage()===4.0,"flecha aceptada de Archer aplica marca diez segundos y dos puntos extra");
$friendly=new \pocketmine\event\entity\EntityDamageByChildEntityEvent($a,$c,\pocketmine\event\entity\EntityDamageEvent::CAUSE_PROJECTILE);$friendly->child=new \pocketmine\entity\projectile\Arrow($a);$listener->onDamage($friendly);$listener->onHit($friendly);
classFlowCheck($classes->archerRemaining($c)===0 && $friendly->getBaseDamage()===2.0,"Archer no marca ni aumenta daño contra aliados");
$classes->clear($b,true);$blocked=new \pocketmine\event\entity\EntityDamageByChildEntityEvent($a,$b,\pocketmine\event\entity\EntityDamageEvent::CAUSE_PROJECTILE);$blocked->child=new \pocketmine\entity\projectile\Arrow($a);$blocked->cancel();$listener->onDamage($blocked);$listener->onHit($blocked);
classFlowCheck($classes->archerRemaining($b)===0,"un impacto cancelado no aplica ArcherTag");
armorClass($b,["leather_helmet","leather_chestplate","leather_leggings","leather_boots"]);resetClassNotices($classes);$listener->onHit($arrow);
classFlowCheck($classes->archerRemaining($b)===0 && end($a->messages)===$core->getMessages()->get("archer_cannot_mark_archer"),"intentar marcar otro Archer explica la restriccion de Vital");$b->getArmorInventory()->contents=[];

armorClass($a,["chainmail_helmet","chainmail_chestplate","chainmail_leggings","chainmail_boots"]);$classes->tick();$a->getInventory()->setItemInHand(VanillaItems::GOLDEN_SWORD());$a->yaw=$b->yaw=0;$b->health=20;
$hit=new \pocketmine\event\entity\EntityDamageByEntityEvent($a,$b);$offset=count($core->getScheduler()->tasks);$listener->onDamage($hit);$listener->onHit($hit);
classFlowCheck($classes->rogueRemaining($a)>0 && $a->getInventory()->getItemInHand()->isNull() && $b->getHealth()===20.0,"Rogue reserva cooldown y consume espada en golpe valido antes del daño diferido");
$b->setHealth($b->getHealth()-$hit->getFinalDamage());drainClassTasks($core,$offset);
classFlowCheck($b->getHealth()===10.0 && $b->lastDamage===$hit && end($a->messages)===$core->getMessages()->get("rogue_made_backstab_target",["playerName"=>"Bob","playerHealth"=>10]),"backstab suma ocho puntos al golpe y anuncia salud real despues de aplicarlo");
$a->getInventory()->setItemInHand(VanillaItems::GOLDEN_SWORD());resetClassNotices($classes);$before=count($core->getScheduler()->tasks);$listener->onHit(new \pocketmine\event\entity\EntityDamageByEntityEvent($a,$b));
classFlowCheck(count($core->getScheduler()->tasks)===$before && !$a->getInventory()->getItemInHand()->isNull() && str_contains(end($a->messages),"cooldown"),"Rogue explica cooldown sin consumir otra espada ni repetir daño");
(new ReflectionProperty($classes,"rogueUntil"))->setValue($classes,[]);$b->yaw=180;resetClassNotices($classes);$listener->onHit(new \pocketmine\event\entity\EntityDamageByEntityEvent($a,$b));
classFlowCheck(!$a->getInventory()->getItemInHand()->isNull() && end($a->messages)===$core->getMessages()->get("rogue_ability_direction"),"Rogue explica cuando las orientaciones no permiten backstab");
$b->yaw=0;$hit=new \pocketmine\event\entity\EntityDamageByEntityEvent($a,$b);$offset=count($core->getScheduler()->tasks);$listener->onHit($hit);$hit->cancel();$before=$b->getHealth();drainClassTasks($core,$offset);
classFlowCheck($b->getHealth()===$before,"una cancelacion posterior no ejecuta daño Rogue diferido");
$a->getInventory()->setItemInHand(VanillaItems::GOLDEN_SWORD());$core->getClaimManager()->toggleGod($a);resetClassNotices($classes);$offset=count($core->getScheduler()->tasks);
$blocked=new \pocketmine\event\entity\EntityDamageByEntityEvent($a,$b);$blocked->cancel();dispatchClass($listener,"onHit",$blocked);dispatchClass($listener,"onHit",$blocked);
classFlowCheck(count($core->getScheduler()->tasks)===$offset && !$a->getInventory()->getItemInHand()->isNull() && end($a->messages)===$core->getMessages()->get("class_ability_god"),"Rogue informa bloqueo por god incluso con golpe cancelado sin aplicar la habilidad");$core->getClaimManager()->toggleGod($a);
$server->players=[];$store->close();unlink($db);foreach(glob($folder."/*") as $f){unlink($f);}rmdir($folder);
echo "Flujos de clases verificados con SQLite real y efectos simulados.".PHP_EOL;
