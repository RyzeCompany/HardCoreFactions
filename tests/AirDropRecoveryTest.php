<?php
declare(strict_types=1);
require_once __DIR__.'/support/FlowBootstrap.php';
require_once __DIR__.'/support/AirDropDoubles.php';
use RyzeMCBE\HardCoreFactions\airdrop\AirDropLoot;
use RyzeMCBE\HardCoreFactions\player\HcfPlayer;
use pocketmine\item\Item;
use pocketmine\world\Position;
function recoveryDropCheck(bool $ok,string $label):void{if(!$ok){throw new RuntimeException($label);}echo 'OK: '.$label.PHP_EOL;}
function recoveryLoot($core,$store):void{
    $item=(new Item('gold'))->setCount(3);$item->getNamedTag()->setInt(AirDropLoot::CHANCE,100)->setString(AirDropLoot::COMMANDS,'["say landed"]');
    $loot=['version'=>'test','entries'=>AirDropLoot::entries([$item])];
    (new ReflectionProperty($core->getAirDropManager(),'loot'))->setValue($core->getAirDropManager(),$loot);$store->replace('airdrop-loot',['default'=>$loot]);$store->flush();
}
function recoveryAge($manager,$store,string $id):void{
    $property=new ReflectionProperty($manager,'drops');$drops=$property->getValue($manager);$drops[$id]['started']=microtime(true)-30;$property->setValue($manager,$drops);$store->replace('airdrops',$drops);
}
function recoveryCleanup($core,$sql,$store,$server,string $db,string $folder):void{
    $core->getAirDropManager()->shutdown();$server->players=[];$sql->drain();$store->close();unlink($db);foreach(glob($folder.'/*') as $f){unlink($f);}rmdir($folder);
}
foreach(['activation','withdrawal'] as $operation){foreach(['before-native','after-native','applied'] as $crash){
    $db=tempnam(sys_get_temp_dir(),'hcf-drop-recover-');$folder=sys_get_temp_dir().'/hcf-drop-recover-'.bin2hex(random_bytes(5));mkdir($folder);
    [$core,$sql,$store,$server,$world]=flowCore($db,$folder,world:new AirDropTestWorld('world'));
    $p=new HcfPlayer('Alice',$world);$server->players=['Alice'=>$p];$core->getFactionManager()->observe($p);$sql->drain();
    recoveryLoot($core,$store);$sql->drain();$m=$core->getAirDropManager();$p->getInventory()->setItem(0,$m->token(2));$p->save();
    $clicked=new Position(500,64,500,$world);$target=new Position(500,65,500,$world);
    $m->activate($p,$clicked);$id=$m->at($target);
    if($operation==='withdrawal'){
        $sql->drain();recoveryAge($m,$store,$id);$m->tickEffects();$sql->drain();
        recoveryDropCheck($server->dispatched===['say landed'],'comando se ejecuta al aterrizar antes de exponer el loot');
        $m->onTransaction(airDropEvent($p,$world->getTile($target)->getInventory(),[0=>new Item('air')]));
    }
    if($crash==='before-native'){
        // Commit SQLite while discarding the server callback, as a process death would.
        [$run]=array_shift($sql->queue);$run();
    }else{$sql->drainOne();if($crash==='applied'){$sql->drainOne();}}
    $native=clone $server->savedPlayers['alice'];$sql->db->close();$server->players=[];$m->shutdown();
    [$restored,$sql2,$store2,$server2,$world2]=flowCore($db,$folder,world:new AirDropTestWorld('world'));
    $p2=new HcfPlayer('Alice',$world2);(new ReflectionMethod($p2,'initEntity'))->invoke($p2,$native);$server2->players=['Alice'=>$p2];
    $restored->getDeliveryManager()->tick();$sql2->drain();$restored->getAirDropManager()->tick();$sql2->drain();
    $drop=$store2->collection('airdrops')[$id];
    recoveryDropCheck($p2->getInventory()->getItem(0)->getCount()===1&&$store2->collection('deliveries')===[],
        $operation.' '.$crash.': reinicio termina outbox sin volver a consumir el token');
    if($operation==='activation'){
        recoveryDropCheck($drop['phase']==='descending'&&$server2->dispatched===[],$crash.': activacion recuperada no ejecuta premios antes del aterrizaje');
    }else{
        recoveryDropCheck($p2->getInventory()->contains((new Item('gold'))->setCount(3))&&$drop['contents']===[]&&$drop['busy']===null,
            $crash.': retiro recuperado entrega tres premios una sola vez y vacia SQL');
        $restored->getAirDropManager()->tick();$sql2->drain();
        recoveryDropCheck($server2->dispatched===[],$crash.': comando ya reclamado no se repite al reiniciar');
    }
    recoveryCleanup($restored,$sql2,$store2,$server2,$db,$folder);
}}
// A late obstacle must not be overwritten or consume the deployment permanently.
$db=tempnam(sys_get_temp_dir(),'hcf-drop-blocked-');$folder=sys_get_temp_dir().'/hcf-drop-blocked-'.bin2hex(random_bytes(5));mkdir($folder);
[$core,$sql,$store,$server,$world]=flowCore($db,$folder,world:new AirDropTestWorld('world'));
$p=new HcfPlayer('Alice',$world);$server->players=['Alice'=>$p];$core->getFactionManager()->observe($p);$sql->drain();recoveryLoot($core,$store);$sql->drain();
$m=$core->getAirDropManager();$p->getInventory()->setItem(0,$m->token());$clicked=new Position(500,64,500,$world);$target=new Position(500,65,500,$world);
$m->activate($p,$clicked);$id=$m->at($target);$sql->drain();$world->setBlock($target,new AirDropTestBlock($target));recoveryAge($m,$store,$id);$m->tickEffects();
recoveryDropCheck($m->at($target)===$id,'cancelacion conserva reserva hasta confirmar eliminacion SQL');$sql->drain();
recoveryDropCheck($world->getBlock($target)->getTypeId()!==\pocketmine\block\VanillaBlocks::AIR()->getTypeId()&&$world->getTile($target)===null&&$m->at($target)===null&&$p->getInventory()->contains($m->token())&&$server->dispatched===[],
    'obstaculo tardio se conserva y reembolsa un token sin ejecutar comandos');
$sql->failNextWrite=true;$m->activate($p,new Position(504,64,504,$world));$caught=false;try{$sql->drain();}catch(Throwable){$caught=true;}
recoveryDropCheck($caught&&!$store->isReady()&&$p->getInventory()->contains($m->token()),'rollback inicial SQL deja el token intacto');
// Failed storage cannot be drained normally at shutdown.
$server->players=[];$m->shutdown();$sql->db->close();unlink($db);foreach(glob($folder.'/*') as $f){unlink($f);}rmdir($folder);
