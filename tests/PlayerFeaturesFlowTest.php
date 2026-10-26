<?php
declare(strict_types=1);
require_once __DIR__.'/support/FlowBootstrap.php';
require_once __DIR__.'/support/ClassDoubles.php';
use pocketmine\player\Player;
use pocketmine\item\Item;
use RyzeMCBE\HardCoreFactions\classes\MiningProgression;
use RyzeMCBE\HardCoreFactions\faction\FactionListOrder;
function featureCheck(bool $ok,string $label):void{if(!$ok){throw new RuntimeException($label);}echo 'OK: '.$label.PHP_EOL;}
$db=tempnam(sys_get_temp_dir(),'hcf-features-');$folder=sys_get_temp_dir().'/hcf-features-'.bin2hex(random_bytes(5));mkdir($folder);
[$core,$sql,$store,$server,$world]=flowCore($db,$folder);$a=new Player('Alice',$world);$b=new Player('Bob',$world);$server->players=['Alice'=>$a,'Bob'=>$b];
foreach($server->players as $p){$core->getFactionManager()->observe($p);}$sql->drain();
$preferences=$core->getPreferenceManager();$preferences->set($a,'chat',false);$preferences->set($a,'color','b');$preferences->set($a,'f-sort','dtr-asc');$sql->drain();
featureCheck($core->preference($a,'chat')===false&&$core->preference($b,'chat')===true,'preferencias aisladas por UUID con valores iniciales compatibles');
$reject=false;try{$preferences->set($a,'color','z');}catch(InvalidArgumentException){$reject=true;}featureCheck($reject,'preferencias rechazan colores ajenos al selector');
$state=$core->getFactionManager()->state();$state->create('alice','Alpha',time());$state->invite('alice','bob',time());$state->join('bob','Alpha',time());
$core->dispatchHcfCommand($b,'f',['rally']);$sql->drain();
featureCheck(($state->info('Alpha',time())['rally']['world']??null)==='world'&&str_contains(end($a->messages),'Rally'),'cualquier miembro fija rally y avisa a su faccion');
$record=$state->snapshot();$restored=new \RyzeMCBE\HardCoreFactions\faction\FactionState($record);
featureCheck($restored->info('Alpha',time())['rally']['x']===500,'rally sobrevive recarga de estado');
$core->dispatchHcfCommand($b,'f',['unrally']);featureCheck(!isset($state->info('Alpha',time())['rally']),'unrally retira el punto');
$state->setRally('alice',['world'=>'world','x'=>20,'y'=>65,'z'=>30]);$state->disband('alice');featureCheck($state->factions()===[],'disolver faccion elimina su rally');
$base=['night_vision'=>1,'haste'=>2,'fire_resistance'=>1];
foreach([0,49,50,100,125,250,400,600,1000,5000] as $count){$effects=MiningProgression::effects($base,$count);
    featureCheck($effects['haste']>=2&&$effects['fire_resistance']===1&&$effects['night_vision']===1,'Miner mantiene todos sus efectos base al total '.$count);
}
featureCheck(MiningProgression::effects($base,100)['speed']===0&&MiningProgression::effects($base,125)['haste']===3&&MiningProgression::effects($base,1000)['resistance']===1,'umbrales desbloquean los amplificadores correctos');
foreach(['iron_helmet','iron_chestplate','iron_leggings','iron_boots'] as $slot=>$name){$a->getArmorInventory()->setItem($slot,new Item($name));}
$records=$core->getStatsManager()->all();$records['alice']=array_merge($records['alice']??['kills'=>0,'deaths'=>0],['diamonds'=>124]);(new ReflectionProperty($core->getStatsManager(),'records'))->setValue($core->getStatsManager(),$records);
$core->getStatsManager()->recordDiamond('alice');$core->getClassManager()->refreshMiner($a);
featureCheck($a->getEffects()->get(\pocketmine\entity\effect\VanillaEffects::HASTE())?->getAmplifier()===3,'diamante del umbral aplica mejora inmediatamente');
$rows=['c'=>['id'=>'c','name'=>'Gamma','online'=>5,'dtr'=>3.0],'b'=>['id'=>'b','name'=>'Beta','online'=>5,'dtr'=>1.0],'a'=>['id'=>'a','name'=>'Alpha','online'=>2,'dtr'=>1.0]];$sorter=new FactionListOrder();
foreach(['online-desc'=>['b','c','a'],'online-asc'=>['a','b','c'],'dtr-desc'=>['c','a','b'],'dtr-asc'=>['a','b','c']] as $mode=>$expected){featureCheck(array_keys($sorter->sort($rows,$mode))===$expected,'F-list ordena '.$mode.' con desempate estable');}
$core->getFactionManager()->flush();$sql->drain();$server->players=[];$store->close();
[$again,$sql2,$store2,$server2,$world2]=flowCore($db,$folder);$a2=new Player('ALICE',$world2);
featureCheck($again->preference($a2,'chat')===false&&$again->preference($a2,'color')==='b'&&$again->preference($a2,'f-sort')==='dtr-asc','preferencias sobreviven reinicio sin depender del nombre visible');
featureCheck($again->getStatsManager()->data('alice')['diamonds']===125,'contador de mineria persiste en SQLite');
$store2->close();unlink($db);foreach(glob($folder.'/*') as $f){unlink($f);}rmdir($folder);
