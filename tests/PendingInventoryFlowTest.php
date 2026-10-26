<?php
declare(strict_types=1);
require_once __DIR__.'/support/FlowBootstrap.php';
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\event\entity\ProjectileLaunchEvent;
use pocketmine\event\player\PlayerItemConsumeEvent;
use pocketmine\entity\projectile\EnderPearl;
use pocketmine\item\Item;
use RyzeMCBE\HardCoreFactions\combat\LoggerListener;
use RyzeMCBE\HardCoreFactions\player\HcfPlayer;
function pendingCheck(bool $ok,string $label):void{if(!$ok){throw new RuntimeException($label);}echo 'OK: '.$label.PHP_EOL;}
$db=tempnam(sys_get_temp_dir(),'hcf-pending-');$folder=sys_get_temp_dir().'/hcf-pending-'.bin2hex(random_bytes(5));mkdir($folder);
[$core,$sql,$store,$server,$world]=flowCore($db,$folder);
$a=new HcfPlayer('Alice',$world);$b=new HcfPlayer('Bob',$world);$server->players=['Alice'=>$a,'Bob'=>$b];
foreach($server->players as $p){$core->getFactionManager()->observe($p);$core->getCombatManager()->connect($p);}$sql->drain();
$listener=new LoggerListener($core);$bread=(new Item('bread'))->setCount(2);$a->getInventory()->setItem(0,$bread);
$damage=new EntityDamageByEntityEvent($b,$a);$offset=count($core->getScheduler()->tasks);
(new ReflectionMethod($core->getClassManager(),'trueDamage'))->invoke($core->getClassManager(),$b,$a,8.0,$damage);
$id=$core->getDeliveryManager()->queue('alice',[new Item('diamond')]);
$eat=new PlayerItemConsumeEvent($a,$bread);$listener->onConsume($eat);
$shot=new ProjectileLaunchEvent(new EnderPearl($a));$listener->onLaunch($shot);
pendingCheck($eat->isCancelled()&&$shot->isCancelled(),'SQL pendiente bloquea finalizar un consumo y soltar un proyectil iniciado antes');
$sql->drainOne();
pendingCheck($a->deliveryReceipt($id)!==null&&$a->deliveryMatchesInventory($id),'COMMIT de outbox guarda recibo e inventario antes de confirmar applied');
foreach(array_slice($core->getScheduler()->tasks,$offset) as $task){($task->closure)();}
pendingCheck($a->getHealth()===20.0,'backstab ya programado no aplica dano directo durante una entrega');
$eat=new PlayerItemConsumeEvent($a,$bread);$listener->onConsume($eat);$core->getGameplayManager()->onEat($eat);
$shot=new ProjectileLaunchEvent(new EnderPearl($a));$listener->onLaunch($shot);
pendingCheck($eat->isCancelled()&&$shot->isCancelled(),'bloqueo permanece tras guardado nativo y antes del acuse SQL');
pendingCheck(!$core->getClassManager()->validPvp($a,$b)&&!$core->getClassManager()->validPvp($b,$a),'ningun extremo pendiente participa en habilidades ofensivas');
$a->save();$native=clone $server->savedPlayers['alice'];
// Crash before the acknowledgement is written; a normal autosave kept the evidence intact.
$sql->db->close();$server->players=[];
[$restored,$sql2,$store2,$server2,$world2]=flowCore($db,$folder);
$a2=new HcfPlayer('Alice',$world2);(new ReflectionMethod($a2,'initEntity'))->invoke($a2,$native);$server2->players=['Alice'=>$a2];
$restored->getDeliveryManager()->tick();$sql2->drain();
pendingCheck($restored->isReady()&&$store2->collection('deliveries')===[],'reinicio tras autosave recupera la entrega sin detener el nucleo');
pendingCheck($a2->getInventory()->getItem(0)->getCount()===2&&count($a2->getInventory()->getContents())===2,'recuperacion conserva comida y entrega un unico premio');
$l2=new LoggerListener($restored);$eat=new PlayerItemConsumeEvent($a2,$bread);$l2->onConsume($eat);$shot=new ProjectileLaunchEvent(new EnderPearl($a2));$l2->onLaunch($shot);
pendingCheck(!$eat->isCancelled()&&!$shot->isCancelled(),'confirmar la entrega libera consumo y proyectiles normales');
$property=new ReflectionProperty($restored->getLoggerManager(),'pending');$property->setValue($restored->getLoggerManager(),['alice'=>true]);
$eat=new PlayerItemConsumeEvent($a2,$bread);$l2->onConsume($eat);$shot=new ProjectileLaunchEvent(new EnderPearl($a2));$l2->onLaunch($shot);
pendingCheck($eat->isCancelled()&&$shot->isCancelled(),'confirmacion de Combat Logger comparte el bloqueo de inventario');
$property->setValue($restored->getLoggerManager(),[]);
$shot=new ProjectileLaunchEvent(new EnderPearl(null));$l2->onLaunch($shot);
pendingCheck(!$shot->isCancelled(),'el bloqueo personal no cancela proyectiles sin jugador propietario');
pendingCheck($sql2->waitCalls===0,'confirmar y recuperar no espera al worker SQL durante juego');
$server2->players=[];$store2->close();unlink($db);foreach(glob($folder.'/*') as $f){unlink($f);}rmdir($folder);
