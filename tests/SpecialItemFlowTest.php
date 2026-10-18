<?php

declare(strict_types=1);

require_once __DIR__ . "/support/FlowBootstrap.php";
require_once __DIR__ . "/support/ClassDoubles.php";
require_once __DIR__ . "/support/ClassInteractionDoubles.php";
use pocketmine\item\Item;
use pocketmine\player\Player;
use pocketmine\event\player\PlayerItemUseEvent;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\entity\effect\VanillaEffects;
function specialCheck(bool $ok,string $label) : void{if(!$ok){throw new RuntimeException($label);}echo "OK: ".$label.PHP_EOL;}
function specialHand(Player $p,string $id,int $uses=0,int $count=1) : Item{$item=(new Item($id))->setCount($count);$item->getNamedTag()->setString("HCF_Special",$id)->setInt("HCF_Uses",$uses);$p->getInventory()->setItemInHand($item);return $item;}
$db=tempnam(sys_get_temp_dir(),"hcf-special-");$folder=sys_get_temp_dir()."/hcf-special-".bin2hex(random_bytes(5));mkdir($folder);
[$core,$sql,$store,$server,$world]=flowCore($db,$folder);$a=new Player("Alice",$world);$b=new Player("Bob",$world);$server->players=["Alice"=>$a,"Bob"=>$b];foreach($server->players as $p){$core->getFactionManager()->observe($p);$core->getCombatManager()->connect($p);}$sql->drain();
$manager=(new ReflectionProperty($core,"specialItemManager"))->getValue($core);
$item=specialHand($a,"strength");$use=new PlayerItemUseEvent($a,$item);$manager->onUse($use);
specialCheck($use->isCancelled() && $a->getEffects()->get(VanillaEffects::STRENGTH())?->getAmplifier()===1 && $a->getInventory()->getItemInHand()->isNull(),"Strength consume una unidad y aplica fuerza II mediante el evento de uso");
++$server->tick;$item=specialHand($a,"resistance");$manager->onUse(new PlayerItemUseEvent($a,$item));specialCheck(!$a->getInventory()->getItemInHand()->isNull() && $a->getEffects()->get(VanillaEffects::RESISTANCE())===null,"cooldown global bloquea otra habilidad sin consumirla");
++$server->tick;$core->getGameplayManager()->setCooldown($a,"SpecialItem",0);$item=specialHand($a,"guardian");$manager->onUse(new PlayerItemUseEvent($a,$item));
$a->health=4;$hit=new EntityDamageByEntityEvent($b,$a);$manager->onDamage($hit);specialCheck($hit->isCancelled() && $a->health===20.0,"Guardian protege el umbral anunciado de un corazon y medio y restaura salud maxima");
$a->health=4;$hit2=new EntityDamageByEntityEvent($b,$a);$manager->onDamage($hit2);specialCheck(!$hit2->isCancelled(),"Guardian se consume en su primera activacion");
$core->getGameplayManager()->setCooldown($b,"SpecialItem",0);specialHand($b,"antitrapper",5,2);$hit=new EntityDamageByEntityEvent($b,$a);$manager->onDamage($hit);$manager->onHit($hit);
specialCheck($core->getGameplayManager()->cooldown($a,"AntiTrapperTarget")===20 && $b->getInventory()->getItemInHand()->getNamedTag()->getInt("HCF_Uses")===4,"AntiTrapper bloquea veinte segundos y reduce una carga");
$remaining=array_values(array_filter($b->getInventory()->getContents(),static fn(Item $i)=>$i->getNamedTag()->getInt("HCF_Uses")===5));specialCheck(count($remaining)===1 && $remaining[0]->getCount()===1,"pila de herramientas separa la unidad usada y conserva cargas de las demas");
$blocked=new EntityDamageByEntityEvent($b,$a);$manager->onDamage($blocked);specialCheck($blocked->isCancelled(),"cooldown de herramienta bloquea usos consecutivos");
$game=$core->getGameplayManager();$game->setCooldown($a,"SpecialItem",0);$sql->drain();
++$server->tick; $item=specialHand($a,"secondchance");$manager->onUse(new PlayerItemUseEvent($a,$item));
specialCheck(!$a->getInventory()->getItemInHand()->isNull() && $game->cooldown($a,"Special:secondchance")===0 && str_contains(end($a->messages),"cooldown"),"SecondChance sin cooldown de perla informa y no consume ni inicia temporizadores");
$game->setCooldown($a,"EnderPearl",15);++$server->tick;$manager->onUse(new PlayerItemUseEvent($a,$item));
specialCheck($a->getInventory()->getItemInHand()->isNull() && $game->cooldown($a,"EnderPearl")===0 && count($a->cooldownResets)===1,"SecondChance elimina cooldown HCF y nativo y consume una unidad");
$game->setCooldown($a,"SpecialItem",0);++$server->tick;$item=specialHand($a,"cocaina");
$event=new \pocketmine\event\player\PlayerInteractEvent($a,$item,new \pocketmine\block\Block($a->getPosition()));$event->cancel();$manager->onInteract($event);
specialCheck($event->isCancelled() && $a->getInventory()->getItemInHand()->isNull(),"habilidad especial funciona al pulsar bloque protegido y conserva la cancelacion");
$game->setCooldown($a,"SpecialItem",0);++$server->tick;$item=specialHand($a,"invisible");$a->spectator=true;$manager->onUse(new PlayerItemUseEvent($a,$item));
specialCheck(!$a->getInventory()->getItemInHand()->isNull(),"espectador no consume ni activa items especiales");$a->spectator=false;
$game->setCooldown($a,"SpecialItem",0);++$server->tick;$item=specialHand($a,"invisible");$manager->onUse(new PlayerItemUseEvent($a,$item));
specialCheck($a->getInventory()->getItemInHand()->isNull() && $a->getEffects()->get(VanillaEffects::INVISIBILITY())!==null,"invisibilidad consume y registra su efecto");
$manager->onHurt(new EntityDamageByEntityEvent($b,$a));specialCheck($a->getEffects()->get(VanillaEffects::INVISIBILITY())===null,"daño aceptado revela al jugador invisible");
$game->setCooldown($a,"SpecialItem",0);++$server->tick;$item=specialHand($a,"stormbreaker",5);$a->getArmorInventory()->setHelmet(new Item("own helmet"));$b->getArmorInventory()->setHelmet(new Item("target helmet"));
$hit=new EntityDamageByEntityEvent($a,$b);$manager->onDamage($hit);$manager->onHit($hit);$tasks=$core->getScheduler()->delayed;[$delay,$task]=end($tasks);
specialCheck($delay===40 && $b->getArmorInventory()->getHelmet()->kind==="target helmet","StormBreaker programa retiro a cuarenta ticks sin retirarlo antes");($task->closure)();
specialCheck($b->getArmorInventory()->getHelmet()->isNull() && $b->getInventory()->contains(new Item("target helmet")) && $a->getArmorInventory()->getHelmet()->kind==="own helmet","StormBreaker conserva casco en inventario de su propietario y no toca al atacante");
$game->setCooldown($a,"SpecialItem",0);++$server->tick;$item=specialHand($a,"ninjashear",5);$a->x=550;$a->z=550;$manager->onUse(new PlayerItemUseEvent($a,$item));$tasks=$core->getScheduler()->delayed;[$delay,$task]=end($tasks);($task->closure)();
specialCheck($delay===20 && $a->x===$b->x && $a->z===$b->z,"NinjaShear vuelve a posicion registrada del ultimo atacante tras veinte ticks");
$game->setCooldown($a,"SpecialItem",0);++$server->tick;$item=specialHand($a,"timewarp");$manager->onUse(new PlayerItemUseEvent($a,$item));
specialCheck(!$a->getInventory()->getItemInHand()->isNull(),"TimeWarp sin perla reciente informa sin consumir");
$manager->onLaunch(new \pocketmine\event\entity\ProjectileLaunchEvent(new \pocketmine\entity\projectile\EnderPearl($a)));$origin=$a->getPosition();++$server->tick;$manager->onUse(new PlayerItemUseEvent($a,$item));$a->x=700;$tasks=$core->getScheduler()->delayed;[$delay,$task]=end($tasks);($task->closure)();
specialCheck($delay===100 && $a->x===(int)$origin->x,"TimeWarp devuelve al origen de la perla a los cinco segundos");
$game->setCooldown($a,"SpecialItem",0);++$server->tick;$a->x=600;$b->x=700;$item=specialHand($a,"eggports");$egg=new \pocketmine\entity\projectile\Egg($a);$manager->onLaunch(new \pocketmine\event\entity\ProjectileLaunchEvent($egg));specialHand($a,"strength");
$hit=new \pocketmine\event\entity\EntityDamageByChildEntityEvent($a,$b,\pocketmine\event\entity\EntityDamageEvent::CAUSE_PROJECTILE);$hit->child=$egg;$manager->onHit($hit);
specialCheck($a->x===700 && $b->x===600,"EggPorts identifica el proyectil y permuta posiciones aunque el lanzador cambie de mano");
$event=new \pocketmine\event\player\PlayerInteractEvent($a,$a->getInventory()->getItemInHand(),new \pocketmine\block\Door($a->getPosition()));$manager->onInteract($event);
$remaining=$game->cooldown($a,"AntiTrapperTarget");
specialCheck($event->isCancelled() && $remaining>0 && preg_match('/([0-9]{2})s/',end($a->messages),$shown)===1 && abs((int)$shown[1]-$remaining)<=1,
    "AntiTrapper bloquea puerta e informa tiempo restante");
$server->players=[];$store->close();unlink($db);foreach(glob($folder."/*") as $f){unlink($f);}rmdir($folder);
echo "Flujos de items especiales verificados.".PHP_EOL;
