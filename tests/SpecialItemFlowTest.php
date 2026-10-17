<?php

declare(strict_types=1);

require_once __DIR__ . "/support/FlowBootstrap.php";
require_once __DIR__ . "/support/ClassDoubles.php";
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
$server->players=[];$store->close();unlink($db);foreach(glob($folder."/*") as $f){unlink($f);}rmdir($folder);
echo "Flujos de items especiales verificados.".PHP_EOL;
