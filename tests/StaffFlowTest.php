<?php
declare(strict_types=1);
require_once __DIR__.'/support/FlowBootstrap.php';require_once __DIR__.'/support/ClassDoubles.php';require_once __DIR__.'/support/MenuDoubles.php';require_once __DIR__.'/support/StaffDoubles.php';
use pocketmine\item\Item;
use pocketmine\player\Player;
use pocketmine\player\GameMode;
use pocketmine\entity\effect\VanillaEffects;
use pocketmine\entity\effect\EffectInstance;
use RyzeMCBE\HardCoreFactions\item\ItemCodec;
function staffCheck(bool $ok,string $label):void{if(!$ok){throw new RuntimeException($label);}echo 'OK: '.$label.PHP_EOL;}
function reloadStaffPlayer($world,$native):StaffPlayer{$p=new StaffPlayer('Alice',$world);(new ReflectionMethod($p,'initEntity'))->invoke($p,$native);$p->permission=true;return $p;}
$db=tempnam(sys_get_temp_dir(),'hcf-staff-');$folder=sys_get_temp_dir().'/hcf-staff-'.bin2hex(random_bytes(5));mkdir($folder);
[$core,$sql,$store,$server,$world]=flowCore($db,$folder);$p=new StaffPlayer('Alice',$world);$p->permission=true;$viewer=new Player('Bob',$world);$server->players=['Alice'=>$p,'Bob'=>$viewer];
$core->getFactionManager()->observe($p);$core->getLoggerManager()->joined($p);$sql->drain();
$sword=(new Item('diamond_sword'))->setLore(['original lore']);$sword->getNamedTag()->setInt('Unique',7);$p->getInventory()->setItem(3,$sword);$p->getArmorInventory()->setItem(1,new Item('diamond_chestplate'));$p->getOffHandInventory()->setItem(0,new Item('shield'));
$p->getEffects()->add(new EffectInstance(VanillaEffects::SPEED(),800,2));$snapshot=ItemCodec::encodeAll($p->getInventory()->getContents());
$staff=$core->getStaffManager();$p->getCursorInventory()->setItem(0,new Item('cursor_item'));$staff->enter($p);staffCheck(!$staff->active($p)&&$p->getCursorInventory()->getItem(0)->kind==='cursor_item','entrada con cursor ocupado se rechaza sin evacuar ni duplicar objetos transitorios');$p->getCursorInventory()->clearAll();$staff->enter($p);
staffCheck($staff->pending($p)&&ItemCodec::encodeAll($p->getInventory()->getContents())===$snapshot,'activacion conserva equipo hasta confirmar la copia SQL');$sql->drain();
staffCheck($staff->active($p)&&!$staff->pending($p)&&$p->getGamemode()===GameMode::CREATIVE&&$p->staffReceipt()['phase']==='active','staff se activa solo con copia persistida y recibo nativo confirmado');
staffCheck(!$viewer->canSee($p)&&$p->getInventory()->getItem(0)->getNamedTag()->getString('HCF_Staff')==='random','vanish y herramientas se activan con el modo');
$late=new Player('Carol',$world);$staff->join($late);staffCheck(!$late->canSee($p),'jugadores nuevos tampoco ven al staff en vanish');
$staff->enter($p);$sql->drain();staffCheck($store->collection('staff-sessions')['alice']['snapshot']['items']===$snapshot,'segunda activacion no reemplaza el inventario original');
$staff->execute($p,'staffbuild',[]);staffCheck($staff->canBuild($p),'staffbuild se activa de forma explicita');$staff->execute($p,'staffbuild',[]);
$viewer->permissionOverrides['hardcorefactions.staff.freeze.bypass']=false;$staff->freeze($p,$viewer);staffCheck($staff->frozen($viewer),'freeze activa estado sin modificar efectos ni hambre');$staff->freeze($p,$viewer);staffCheck(!$staff->frozen($viewer),'freeze vuelve a liberar al jugador');
$staff->leave($p);$sql->drain();
staffCheck(!$staff->active($p)&&$p->staffReceipt()===null&&ItemCodec::encodeAll($p->getInventory()->getContents())===$snapshot&&$p->getArmorInventory()->getItem(1)->kind==='diamond_chestplate'&&$p->getOffHandInventory()->getItem(0)->kind==='shield','salir restaura inventario armadura y mano secundaria y retira recibo');
staffCheck($p->getGamemode()===GameMode::SURVIVAL&&$p->getEffects()->get(VanillaEffects::SPEED())?->getDuration()===800&&$viewer->canSee($p),'salir restaura modo efectos y visibilidad');
$staff->enter($p);$sql->drain();$staff->leave($p);$quickNative=$p->saveNBT();$p->connected=false;$staff->quit($p);
$quick=reloadStaffPlayer($world,$quickNative);$server->players['Alice']=$quick;$staff->join($quick);
staffCheck($staff->pending($quick)&&$quick->staffReceipt()['phase']==='restored','reconexion antes de COMMIT conserva recibo restored y bloquea interacciones');
$sql->drain();staffCheck(!$staff->pending($quick)&&$quick->staffReceipt()===null,'reconexion rapida libera el estado solo despues de confirmar borrado SQL');$p=$quick;
$p->getInventory()->setItem(9,new Item('fresh_reward'));$staff->leave($p);$sql->drain();staffCheck($p->getInventory()->getItem(9)->kind==='fresh_reward','salida repetida no pisa equipo adquirido despues de restaurar');
$p->setGamemode(GameMode::SPECTATOR);$p->setEotwReceipt(['run'=>'past-event','previous'=>'SURVIVAL']);$staff->enter($p);$sql->drain();
$reconcile=new ReflectionMethod($core->getGameplayManager(),'reconcileEotw');$reconcile->invoke($core->getGameplayManager(),$p);
staffCheck($p->eotwReceipt()!==null&&$p->getGamemode()===GameMode::CREATIVE,'staff no pierde el recibo EOTW al usar un modo temporal');
$staff->leave($p);$sql->drain();$reconcile->invoke($core->getGameplayManager(),$p);staffCheck($p->getGamemode()===GameMode::SURVIVAL&&$p->eotwReceipt()===null,'EOTW terminado restaura su modo despues de salir de staff');
$staff->enter($p);$sql->drain();$native=$p->saveNBT();$p->connected=false;$core->getLoggerManager()->quit($p);$staff->quit($p);
staffCheck($store->collection('loggers')===[],'desconectarse en staff no crea un combat logger con herramientas');$server->players=[];$store->close();
[$c2,$q2,$st2,$sv2,$w2]=flowCore($db,$folder);$p2=reloadStaffPlayer($w2,$native);$sv2->players=['Alice'=>$p2];$c2->getStaffManager()->join($p2);$q2->drain();
staffCheck(!$c2->isStaff($p2)&&$p2->getInventory()->getItem(9)->kind==='fresh_reward'&&$p2->staffReceipt()===null,'reinicio recupera copia SQLite y elimina herramientas staff');
// Crash after native restoration but before SQL deletion: preserve fresh native gear.
$c2->getStaffManager()->enter($p2);$q2->drain();$durable=$st2->collection('staff-sessions');
$c2->getStaffManager()->leave($p2);$restored=$p2->saveNBT();staffCheck($p2->staffReceipt()['phase']==='restored','restauracion nativa queda marcada antes de borrar la copia SQL');
$p2->getInventory()->setItem(12,new Item('after_restore'));$restored=$p2->saveNBT();$sv2->players=[];$st2->close();
[$c3,$q3,$st3,$sv3,$w3]=flowCore($db,$folder);$st3->replace('staff-sessions',$durable);$st3->flush();$q3->drain();$m3=new \RyzeMCBE\HardCoreFactions\staff\StaffManager($c3,$st3);$p3=reloadStaffPlayer($w3,$restored);$sv3->players=['Alice'=>$p3];$m3->join($p3);$q3->drain();
staffCheck($p3->getInventory()->getItem(12)->kind==='after_restore'&&$p3->staffReceipt()===null&&$st3->collection('staff-sessions')===[],'recibo restored evita una segunda restauracion tras caer entre los dos guardados');
$orphan=new StaffPlayer('Orphan',$w3);$orphan->setStaffReceipt(['token'=>'missing-snapshot','phase'=>'active']);$c3->getLoggerManager()->joined($orphan);$m3->join($orphan);
// Use the same manager in the core guard, as in production.
(new ReflectionProperty($c3,'staffManager'))->setValue($c3,$m3);$c3->getLoggerManager()->quit($orphan);
staffCheck(!$orphan->isConnected()&&$st3->collection('loggers')===[],'recibo sin copia SQL rechaza ingreso sin crear loot de herramientas staff');
staffCheck($q3->waitCalls===0,'staff mode no bloquea esperando SQLite durante el juego');$sv3->players=[];$st3->close();unlink($db);foreach(glob($folder.'/*') as $f){unlink($f);}rmdir($folder);
