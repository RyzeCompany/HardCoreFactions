<?php
declare(strict_types=1);

// This parser double only creates inventory fixtures; it does not validate RyzeMP's registry.
namespace pocketmine\item{
    final class StringToItemParser{
        public static function getInstance() : self{return new self();}
        public function parse(string $name) : ?Item{return $name === 'gold_block' ? new ItemBlock($name) : new Item($name);}
    }
}
namespace{
require_once __DIR__.'/support/FlowBootstrap.php';
require_once __DIR__.'/support/ClassDoubles.php';
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\event\player\PlayerItemUseEvent;
use RyzeMCBE\HardCoreFactions\item\ItemCodec;
use RyzeMCBE\HardCoreFactions\item\SpecialItemManager;
use RyzeMCBE\HardCoreFactions\player\HcfPlayer;
function loreCheck(bool $ok,string $label) : void{if(!$ok){throw new RuntimeException($label);}echo 'OK: '.$label.PHP_EOL;}
function loreItems(HcfPlayer $p) : array{
    $items=[];foreach($p->getInventory()->getContents() as $item){$items[$item->getNamedTag()->getString('HCF_Special', $item->getNamedTag()->getString('HCF_RewardAbility'))]=clone $item;}return $items;
}
$db=tempnam(sys_get_temp_dir(),'hcf-lore-');$folder=sys_get_temp_dir().'/hcf-lore-'.bin2hex(random_bytes(5));mkdir($folder);
$config=yaml_parse_file(__DIR__.'/../resources/special-items.yml');
foreach($config['items'] as $id=>$data){loreCheck(isset($data['lore']) && is_array($data['lore']),'lore editable incluido para '.$id);}
$config['global-cooldown-seconds']=17;$config['items']['stormbreaker']['cooldown']=121;
$config['items']['stormbreaker']['lore']=['&aHEADER','','&7{name}','&eUsos: {uses}','&bCD: {cooldown}s / Global: {global_cooldown}s'];
$config['items']['antitrapper']['lore']=[];
$config['items']['strength']['lore']=['&dConsumible','&7{name}'];
unset($config['items']['ninjashear']['lore']);
$original=yaml_emit($config);file_put_contents($folder.'/special-items.yml',$original);
[$core,$sql,$store,$server,$world]=flowCore($db,$folder);
$a=new HcfPlayer('Alice',$world);$b=new HcfPlayer('Bob',$world);$server->players=['Alice'=>$a,'Bob'=>$b];$server->ops['Alice']=true;
foreach($server->players as $p){$core->getFactionManager()->observe($p);$core->getCombatManager()->connect($p);}$sql->drain();
$manager=(new ReflectionProperty($core,'specialItemManager'))->getValue($core);
$manager->execute($a);$sql->drain();$items=loreItems($a);
loreCheck(count($items)===36 && !$core->getDeliveryManager()->pending($a),'items entrega los 36 partner items por el outbox confirmado');
$expected=['§aHEADER','','§7§r§6StormBreaker','§eUsos: 5','§bCD: 121s / Global: 17s'];
loreCheck($items['stormbreaker']->getLore()===$expected,'lore conserva colores, lineas vacias y los cuatro campos reales');
loreCheck($items['antitrapper']->getLore()===[],'lore vacio se respeta sin reponer texto');
loreCheck($items['strength']->getLore()===['§dConsumible','§7§r§6Strength 2'],'consumibles admiten su propia descripcion sin cargas');
loreCheck($items['ninjashear']->getLore()===['§a§lRARE ITEM§r','§7§r§6NinjaShear','§eUses Left: §65'],'YML sin lore recibe el predeterminado sin perder nombre ni cargas');
loreCheck(file_get_contents($folder.'/special-items.yml')===$original,'cargar lores faltantes no reescribe la configuracion');
$encoded=ItemCodec::encode($items['stormbreaker']);$restored=ItemCodec::decode($encoded);
loreCheck($restored->getLore()===$expected && $restored->getNamedTag()->getString('HCF_Special')==='stormbreaker' && $restored->getNamedTag()->getInt('HCF_Uses')===5,'persistencia de item conserva texto, identidad y cargas');
$a->getInventory()->clearAll();$a->getInventory()->setItemInHand((clone $restored)->setCount(2));
$hit=new EntityDamageByEntityEvent($a,$b);$manager->onDamage($hit);$manager->onHit($hit);
$spent=$a->getInventory()->getItemInHand();$expected[3]='§eUsos: 4';
loreCheck($spent->getLore()===$expected && $spent->getNamedTag()->getInt('HCF_Uses')===4,'gastar una carga actualiza solo el valor dinamico y conserva la descripcion');
$remainder=array_values(array_filter($a->getInventory()->getContents(),static fn($i)=>$i->getNamedTag()->getInt('HCF_Uses')===5));
loreCheck($spent->getCount()===1 && count($remainder)===1 && $remainder[0]->getCount()===1 && $remainder[0]->getLore()[3]==='§eUsos: 5','pila separada conserva cargas y lore de la unidad sin usar');
loreCheck($core->getGameplayManager()->cooldown($a,'Special:stormbreaker')===121 && $core->getGameplayManager()->cooldown($a,'SpecialItem')===17,'cooldowns efectivos conservan los valores del YML');
$again=new EntityDamageByEntityEvent($a,$b);$manager->onDamage($again);$manager->onHit($again);
loreCheck($again->isCancelled() && $a->getInventory()->getItemInHand()->getLore()===$expected,'uso bloqueado no consume ni modifica el lore');
$game=$core->getGameplayManager();$game->setCooldown($a,'SpecialItem',0);
$a->getInventory()->setItemInHand($items['antitrapper']);$hit=new EntityDamageByEntityEvent($a,$b);$manager->onDamage($hit);$manager->onHit($hit);
loreCheck($a->getInventory()->getItemInHand()->getLore()===[] && $a->getInventory()->getItemInHand()->getNamedTag()->getInt('HCF_Uses')===4,'herramienta sin lore permanece sin texto tras gastar cargas');
$game->setCooldown($a,'SpecialItem',0);$old=clone $items['ninjashear'];$old->setLore(['OLD DESCRIPTION']);$a->getInventory()->setItemInHand($old);
$incoming=new EntityDamageByEntityEvent($b,$a);$manager->onHit($incoming);++$server->tick;$manager->onUse(new PlayerItemUseEvent($a,$old));
loreCheck($a->getInventory()->getItemInHand()->getLore()===['§a§lRARE ITEM§r','§7§r§6NinjaShear','§eUses Left: §64'],'herramienta anterior toma la plantilla vigente al usarla');
$game->setCooldown($a,'SpecialItem',0);$consumable=(clone $items['strength'])->setCount(2);$a->getInventory()->setItemInHand($consumable);++$server->tick;
$manager->onUse(new PlayerItemUseEvent($a,$consumable));$one=$a->getInventory()->getItemInHand();
loreCheck($one->getCount()===1 && $one->getLore()===['§dConsumible','§7§r§6Strength 2'] && $one->getNamedTag()->getInt('HCF_Uses')===0,'consumible gasta una unidad y mantiene su lore sin crear cargas');
$game->setCooldown($a,'SpecialItem',0);$game->setCooldown($a,'Special:stormbreaker',0);
$last=clone $restored;$last->getNamedTag()->setInt('HCF_Uses',1);$a->getInventory()->setItemInHand($last);$hit=new EntityDamageByEntityEvent($a,$b);$manager->onHit($hit);
loreCheck($a->getInventory()->getItemInHand()->isNull(),'ultima carga consume el objeto sin reponerlo al renderizar');

// Reload from a fully old-format file: only lore defaults are inherited.
foreach($config['items'] as &$data){unset($data['lore']);}unset($data);
unset($config['items']['guardian']);$legacy=yaml_emit($config);file_put_contents($folder.'/special-items.yml',$legacy);
$oldManager=new SpecialItemManager($core);$loaded=(new ReflectionProperty($oldManager,'settings'))->getValue($oldManager);
loreCheck(count($loaded['items'])===21 && !isset($loaded['items']['guardian']) && $loaded['items']['stormbreaker']['cooldown']===121 && $loaded['global-cooldown-seconds']===17,'fallback no restaura items retirados ni cambia ajustes de juego');
loreCheck(file_get_contents($folder.'/special-items.yml')===$legacy && $loaded['items']['stormbreaker']['lore']!==[],'archivo antiguo funciona sin borrarlo ni sobrescribirlo');
foreach(['texto',null,[123],['named'=>'texto']] as $invalid){
    $bad=$config;$bad['items']['stormbreaker']['lore']=$invalid;file_put_contents($folder.'/special-items.yml',yaml_emit($bad));$caught=false;
    try{new SpecialItemManager($core);}catch(RuntimeException $e){$caught=str_contains($e->getMessage(),'items.stormbreaker.lore');}
    loreCheck($caught,'lore invalido informa la ruta de configuracion');
}
loreCheck($sql->waitCalls===0,'renderizar y gastar lores no espera SQLite');
$server->players=[];$sql->drain();$store->close();unlink($db);foreach(glob($folder.'/*') as $file){unlink($file);}rmdir($folder);
}
