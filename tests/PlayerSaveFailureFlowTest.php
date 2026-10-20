<?php
declare(strict_types=1);
require_once __DIR__ . '/support/FlowBootstrap.php';
use pocketmine\item\Item;
use pocketmine\nbt\tag\CompoundTag;
use RyzeMCBE\HardCoreFactions\player\HcfPlayer;
use RyzeMCBE\HardCoreFactions\combat\LoggerState;
use RyzeMCBE\HardCoreFactions\combat\LoggerListener;
use pocketmine\event\entity\EntityDamageByEntityEvent;
function saveCheck(bool $ok,string $label) : void{if(!$ok){throw new RuntimeException($label);}echo 'OK: '.$label.PHP_EOL;}
foreach(['cancel','provider','nonce','inventory'] as $failure){
    foreach(['sale','reward'] as $kind){
        $db=tempnam(sys_get_temp_dir(),'hcf-save-');$folder=sys_get_temp_dir().'/hcf-save-'.bin2hex(random_bytes(5));mkdir($folder);$active=null;
        [$core,$sql,$store,$server,$world]=flowCore($db,$folder,static function(Throwable $e) use (&$active) : void{(new ReflectionMethod($active,'storageError'))->invoke($active,$e);});$active=$core;
        $p=new HcfPlayer('Alice',$world);$server->players=['Alice'=>$p];$core->getFactionManager()->observe($p);$sql->drain();
        $gold=(new Item('gold'))->setCount(3);$p->getInventory()->setItem(0,$gold);$p->save();$old=clone $server->savedPlayers['alice'];
        $server->cancelPlayerSave=$failure==='cancel';$server->failPlayerSave=$failure==='provider';
        if($failure==='nonce'){$server->mutatePlayerSave=static fn(CompoundTag $data)=>$data->removeTag('HardCoreFactionsSaveReceipt');}
        if($failure==='inventory'){$server->mutatePlayerSave=static fn(CompoundTag $data)=>$data->removeTag('Inventory');}
        $id=$kind==='sale' ? $core->getDeliveryManager()->queue('alice',[],[],null,[$gold],90) : $core->getDeliveryManager()->queue('alice',[new Item('diamond')]);
        $sql->drain();
        $stored=json_decode($sql->db->querySingle("SELECT payload FROM hcf_records WHERE collection='deliveries' AND record_id='".$id."'"),true);
        $user=json_decode($sql->db->querySingle("SELECT payload FROM hcf_records WHERE collection='users' AND record_id='alice'"),true);
        saveCheck(!$core->isReady() && !$store->isReady() && ($stored['status']??null)==='pending' && ($user['balance']??0)===0,
            $kind.' '.$failure.': el fallo nativo conserva outbox pendiente y no acredita SQL');
        saveCheck($core->getDeliveryManager()->pending($p) && count($server->listeners)>0 && $core->testLog!==[],
            $kind.' '.$failure.': el estado protegido mantiene bloqueos y registra el motivo');
        $bad=$server->savedPlayers['alice']??null;
        $server->players=[];$store->close();
        if($failure==='inventory'){
            // A provider that persisted a receipt with altered inventory stays quarantined after restart.
            [$badCore,$badSql,$badStore,$badServer,$badWorld]=flowCore($db,$folder,static function(Throwable $e) use (&$active) : void{(new ReflectionMethod($active,'storageError'))->invoke($active,$e);});$active=$badCore;
            $badPlayer=new HcfPlayer('Alice',$badWorld);(new ReflectionMethod($badPlayer,'initEntity'))->invoke($badPlayer,$bad);
            $badServer->players=['Alice'=>$badPlayer];$badCore->getDeliveryManager()->tick();$badSql->drain();
            saveCheck(!$badCore->isReady() && $badCore->getFactionManager()->state()->balance('alice')===0,
                $kind.': recibo con inventario alterado sigue protegido tras reiniciar');
            $badServer->players=[];$badStore->close();
        }
        // Repair the provider; valid inventory evidence can recover even when only the nonce was stripped.
        [$restored,$sql2,$store2,$server2,$world2]=flowCore($db,$folder);
        $p2=new HcfPlayer('Alice',$world2);(new ReflectionMethod($p2,'initEntity'))->invoke($p2,$failure==='nonce'?$bad:$old);$server2->players=['Alice'=>$p2];
        $restored->getDeliveryManager()->tick();$sql2->drain();$restored->getDeliveryManager()->tick();$sql2->drain();
        saveCheck($restored->isReady() && $store2->collection('deliveries')===[] &&
            ($kind==='sale' ? (!$p2->getInventory()->contains($gold) && $restored->getFactionManager()->state()->balance('alice')===90) :
                ($p2->getInventory()->contains(new Item('diamond')) && count($p2->getInventory()->contents)===2)),
            $kind.' '.$failure.': reparar y reconectar completa una sola venta o premio');
        $server2->players=[];$store2->close();unlink($db);foreach(glob($folder.'/*') as $file){unlink($file);}rmdir($folder);
    }
}

// A logger death must not resolve SQL if its cleared character was not saved.
$db=tempnam(sys_get_temp_dir(),'hcf-logger-save-');$folder=sys_get_temp_dir().'/hcf-logger-save-'.bin2hex(random_bytes(5));mkdir($folder);$active=null;
[$core,$sql,$store,$server,$world]=flowCore($db,$folder,static function(Throwable $e) use (&$active) : void{(new ReflectionMethod($active,'storageError'))->invoke($active,$e);});$active=$core;
$p=new HcfPlayer('Alice',$world);$core->getFactionManager()->observe($p);$sql->drain();
$state=new LoggerState();$r=$state->create('alice','Alice',['world'=>'world','x'=>500,'y'=>64,'z'=>500],[],microtime(true));$state->die('alice',$r['token'],microtime(true));
$store->replace('loggers',$state->snapshot());$store->flush();$sql->drain();(new ReflectionProperty($core->getLoggerManager(),'state'))->setValue($core->getLoggerManager(),$state);
$server->cancelPlayerSave=true;
saveCheck(!$core->getLoggerManager()->login($p) && !$core->isReady() && $state->get('alice')['status']==='dead',
    'muerte logger no libera login ni resuelve el tombstone sin guardar personaje');
$store->close();unlink($db);foreach(glob($folder.'/*') as $file){unlink($file);}rmdir($folder);

// Serialize deliveries for one owner so a later native save cannot invalidate
// the evidence of an earlier delivery whose SQL acknowledgement is still pending.
$db=tempnam(sys_get_temp_dir(),'hcf-serial-save-');$folder=sys_get_temp_dir().'/hcf-serial-save-'.bin2hex(random_bytes(5));mkdir($folder);
[$core,$sql,$store,$server,$world]=flowCore($db,$folder);$p=new HcfPlayer('Alice',$world);$other=new HcfPlayer('Bob',$world);$server->players=['Alice'=>$p,'Bob'=>$other];
foreach($server->players as $online){$core->getFactionManager()->observe($online);}$sql->drain();
$id1=$core->getDeliveryManager()->queue('alice',[new Item('diamond')],enqueue:false);
$id2=$core->getDeliveryManager()->queue('alice',[new Item('emerald')],enqueue:false);$core->getDeliveryManager()->commitPending();$sql->drainOne();
saveCheck($p->getInventory()->contains(new Item('diamond')) && !$p->getInventory()->contains(new Item('emerald')) && $core->getDeliveryManager()->pending($p),
    'solo una transicion nativa por jugador queda en vuelo');
$damage=new EntityDamageByEntityEvent($other,$p);(new LoggerListener($core))->onDamage($damage);
saveCheck($damage->isCancelled(),'no se puede morir durante la confirmacion de inventario');
$damage=new EntityDamageByEntityEvent($p,$other);(new LoggerListener($core))->onDamage($damage);
saveCheck($damage->isCancelled(),'jugador pendiente tampoco puede atacar');
$core->getDeliveryManager()->tick();saveCheck($p->saves===1,'un tick adicional no adelanta la segunda entrega');
$saved=clone $server->savedPlayers['alice'];$sql->db->close();$server->players=[];
[$core2,$sql2,$store2,$server2,$world2]=flowCore($db,$folder);$p2=new HcfPlayer('Alice',$world2);(new ReflectionMethod($p2,'initEntity'))->invoke($p2,$saved);$server2->players=['Alice'=>$p2];
$core2->getDeliveryManager()->tick();$sql2->drain();
saveCheck(count($p2->getInventory()->contents)===2 && $p2->getInventory()->contains(new Item('emerald')) && $store2->collection('deliveries')===[],
    'reinicio entre dos entregas seriales conserva ambos premios una sola vez');
saveCheck($p2->saves===1 && $sql2->waitCalls===0,'recibo duradero evita reescribir la primera entrega y SQL no espera en juego');
$server2->players=[];$store2->close();unlink($db);foreach(glob($folder.'/*') as $file){unlink($file);}rmdir($folder);
