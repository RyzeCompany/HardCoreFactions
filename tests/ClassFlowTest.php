<?php

declare(strict_types=1);

require_once __DIR__ . "/support/FlowBootstrap.php";
require_once __DIR__ . "/support/ClassDoubles.php";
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
$server->players=[];$store->close();unlink($db);foreach(glob($folder."/*") as $f){unlink($f);}rmdir($folder);
echo "Flujos de clases verificados con SQLite real y efectos simulados.".PHP_EOL;
