<?php
declare(strict_types=1);
require_once __DIR__.'/support/FlowBootstrap.php';
require_once __DIR__.'/support/EventDoubles.php';
use pocketmine\item\Item;
use pocketmine\player\GameMode;
use RyzeMCBE\HardCoreFactions\player\HcfPlayer;
use RyzeMCBE\HardCoreFactions\koth\KothState;
use RyzeMCBE\HardCoreFactions\item\ItemCodec;
function hillCheck(bool $ok,string $label) : void{if(!$ok){throw new RuntimeException($label);}echo 'OK: '.$label.PHP_EOL;}
$db=tempnam(sys_get_temp_dir(),'hcf-hill-');$folder=sys_get_temp_dir().'/hcf-hill-'.bin2hex(random_bytes(5));mkdir($folder);
[$core,$sql,$store,$server,$world]=flowCore($db,$folder);$p=new HcfPlayer('Alice',$world);$server->players=['Alice'=>$p];$server->ops=['Alice'=>true];
$core->getFactionManager()->observe($p);$core->getCombatManager()->connect($p);$core->getFactionManager()->state()->create('alice','Alpha',time());$core->getFactionManager()->flush();$sql->drain();
$hill=$core->getKothManager();(new ReflectionProperty($hill,'arenas'))->setValue($hill,['hill'=>['name'=>'Hill','world'=>'world','x1'=>490,'x2'=>510,'y1'=>60,'y2'=>70,'z1'=>490,'z2'=>510]]);
$loggerPending=new ReflectionProperty($core->getLoggerManager(),'pending');
foreach(['spectator','creative','god','sotw','logger','delivery','pvp','spawn'] as $case){
    if($case==='spectator'){$p->setGamemode(GameMode::SPECTATOR);}if($case==='creative'){$p->setGamemode(GameMode::CREATIVE);}
    if($case==='god'){$core->getClaimManager()->toggleGod($p);}
    if($case==='sotw'){$core->getGameplayManager()->execute($p,'sotw',['on','1m']);}
    if($case==='logger'){$loggerPending->setValue($core->getLoggerManager(),['alice'=>true]);}
    if($case==='delivery'){$core->getDeliveryManager()->queue('alice',[new Item('diamond')]);}
    if($case==='pvp'){$core->getCombatManager()->state()->respawn('alice',time(),false);}
    if($case==='spawn'){$core->getFactionManager()->state()->administrativeClaim('Spawn',['world'=>'world','x'=>490,'y'=>64,'z'=>490],['world'=>'world','x'=>510,'y'=>64,'z'=>510],true);}
    $state=new KothState();$state->start('hill',1);(new ReflectionProperty($hill,'state'))->setValue($hill,$state);$hill->tick();
    hillCheck($state->active()['capturer']===null,$case.' no puede iniciar captura KOTH');
    $p->setGamemode(GameMode::SURVIVAL);
    if($case==='god'){$core->getClaimManager()->toggleGod($p);}if($case==='sotw'){$core->getGameplayManager()->execute($p,'sotw',['off']);}
    $loggerPending->setValue($core->getLoggerManager(),[]);$core->getCombatManager()->state()->enablePvp('alice',time());
    if($case==='spawn'){$core->getFactionManager()->state()->administrativeUnclaim('Spawn');}
    $sql->drain();
}
(new ReflectionProperty($core->getCrateManager(),'crates'))->setValue($core->getCrateManager(),['koth'=>['name'=>'KOTH','key'=>ItemCodec::encode(new Item('key')),'keyFormat'=>'KOTH']]);
$state=new KothState();$state->start('hill',1);(new ReflectionProperty($hill,'state'))->setValue($hill,$state);$hill->tick();
hillCheck($state->active()['capturer']==='alice','supervivencia sin protecciones inicia captura');
$record=$state->active();$record['since']=time()-2;(new ReflectionProperty($state,'active'))->setValue($state,$record);$p->setGamemode(GameMode::SPECTATOR);$hill->tick();$sql->drain();
hillCheck($state->active()['capturer']===null && ($core->getFactionManager()->state()->info('Alpha',time())['points']??0)===0,
    'perder elegibilidad al vencer el contador reinicia captura y no premia');
$p->setGamemode(GameMode::SURVIVAL);$hill->tick();$record=$state->active();
hillCheck($record['since']>=time()-1,'volver a ser elegible comienza un contador nuevo');
$record['since']=time()-2;(new ReflectionProperty($state,'active'))->setValue($state,$record);$hill->tick();$sql->drain();
hillCheck($state->active()===null && $core->getFactionManager()->state()->info('Alpha',time())['points']===5,
    'ganador elegible conserva cinco puntos y resolucion unica');
$server->players=[];$store->close();unlink($db);foreach(glob($folder.'/*') as $file){unlink($file);}rmdir($folder);
