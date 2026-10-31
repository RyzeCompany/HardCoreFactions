<?php
declare(strict_types=1);
require_once __DIR__.'/support/FlowBootstrap.php';
use RyzeMCBE\HardCoreFactions\player\HcfPlayer;
use RyzeMCBE\HardCoreFactions\faction\FactionManager;
function abilityCheck(bool $ok,string $label) : void{if(!$ok){throw new RuntimeException($label);}echo 'OK: '.$label.PHP_EOL;}
function abilityCounts(HcfPlayer $p) : array{$result=[];foreach($p->getInventory()->getContents() as $i){$id=$i->getNamedTag()->getString('HCF_Special', $i->getNamedTag()->getString('HCF_RewardAbility'));$result[$id]=($result[$id]??0)+$i->getCount();}return $result;}
$db=tempnam(sys_get_temp_dir(),'hcf-ability-');$folder=sys_get_temp_dir().'/hcf-ability-'.bin2hex(random_bytes(4));mkdir($folder);
[$core,$sql,$store,$server,$world]=flowCore($db,$folder);$a=new HcfPlayer('Alice',$world);$b=new HcfPlayer('Bob',$world);$c=new HcfPlayer('Space Name',$world);$server->players=['Alice'=>$a,'Bob'=>$b,'Space Name'=>$c];$server->ops=['Alice'=>true];
foreach($server->players as $p){$core->getFactionManager()->observe($p);}$sql->drain();$manager=$core->getAbilityManager();
$manager->execute($b,['giveall','Bob','3']);$sql->drain();abilityCheck(abilityCounts($b)===[],'entregas administrativas rechazan al jugador sin permiso');
$manager->execute($a,['giveall','Bob','3']);abilityCheck(abilityCounts($b)===[],'giveall no toca inventario antes de COMMIT');$sql->drain();
abilityCheck(count(abilityCounts($b))===36 && array_unique(array_values(abilityCounts($b)))===[3],'giveall entrega count de cada una de las 36 abilities');
foreach($b->getInventory()->getContents() as $i){if($i->getNamedTag()->getString('HCF_Special', $i->getNamedTag()->getString('HCF_RewardAbility'))==='stormbreaker'){abilityCheck($i->getNamedTag()->getInt('HCF_Uses')===5 && in_array('§eUses Left: §65',$i->getLore(),true),'cantidad de objetos no altera las cargas ni el lore');}}
$manager->execute($a,['give','STORMBREAKER','Space Name','2']);$sql->drain();abilityCheck(abilityCounts($c)===['stormbreaker'=>2],'give resuelve ability sin distinguir mayusculas y nombre de jugador con espacios');
$manager->execute($a,['giveall']);$sql->drain();abilityCheck(count(abilityCounts($a))===36 && array_unique(array_values(abilityCounts($a)))===[1],'giveall sin argumentos entrega una unidad al emisor');
$before=abilityCounts($b);foreach([['give','unknown','Bob','1'],['give','strength','Bob','0'],['giveall','Bob','-1'],['giveall','Bob','2305'],['giveall','Bob','1.5'],['giveall','Missing','1']] as $args){$manager->execute($a,$args);$sql->drain();abilityCheck(abilityCounts($b)===$before,'argumentos invalidos no entregan: '.implode(' ',$args));}
$manager->execute($a,['giveall','all','2']);$sql->drain();abilityCheck(abilityCounts($b)['strength']===5 && abilityCounts($a)['strength']===3 && abilityCounts($c)['strength']===2,'giveall all entrega la cantidad a cada jugador conectado');
$console=new class implements \pocketmine\command\CommandSender{public array $messages=[];public function sendMessage(string $m):void{$this->messages[]=$m;}public function hasPermission(string $node):bool{return true;}};
$manager->execute($console,['give','strength','Bob']);$sql->drain();abilityCheck(abilityCounts($b)['strength']===6,'consola administrativa entrega la cantidad predeterminada');
$b->getInventory()->full=true;$drops=count($world->drops);$manager->execute($a,['give','strength','Bob','2']);$sql->drain();abilityCheck(count($world->drops)===$drops+1 && end($world->drops)->getCount()===2,'entrega con inventario lleno conserva el overflow del outbox');
abilityCheck(in_array('stormbreaker',$core->getCommandNames('ability'),true) && in_array('Space Name',$core->getCommandNames('online'),true),'nombres de abilities y conectados estan disponibles para autocompletado');
abilityCheck(!isset(yaml_parse_file(__DIR__.'/../plugin.yml')['commands']['items']),'items se retira del manifiesto');
abilityCheck($sql->waitCalls===0,'las entregas no esperan SQLite');$server->players=[];$store->close();unlink($db);foreach(glob($folder.'/*') as $f){unlink($f);}rmdir($folder);
