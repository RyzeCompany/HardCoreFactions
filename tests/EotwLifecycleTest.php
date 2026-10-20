<?php
declare(strict_types=1);
require_once __DIR__.'/support/FlowBootstrap.php';
require_once __DIR__.'/support/EventDoubles.php';
use pocketmine\event\player\PlayerDeathEvent;
use pocketmine\event\player\PlayerLoginEvent;
use pocketmine\player\GameMode;
use RyzeMCBE\HardCoreFactions\player\HcfPlayer;
function endCheck(bool $ok,string $label) : void{if(!$ok){throw new RuntimeException($label);}echo 'OK: '.$label.PHP_EOL;}
$db=tempnam(sys_get_temp_dir(),'hcf-eotw-');$folder=sys_get_temp_dir().'/hcf-eotw-'.bin2hex(random_bytes(5));mkdir($folder);
[$core,$sql,$store,$server,$world]=flowCore($db,$folder);$admin=new HcfPlayer('Admin',$world);$server->ops=['Admin'=>true];$server->players=['Admin'=>$admin];
$game=$core->getGameplayManager();
foreach([GameMode::SURVIVAL,GameMode::ADVENTURE,GameMode::CREATIVE] as $mode){
    $p=new HcfPlayer('Alice',$world);$p->setGamemode($mode);$server->players['Alice']=$p;
    $game->execute($admin,'eotw',['on','1m']);$game->onDeath(new PlayerDeathEvent($p));
    endCheck($p->getGamemode()===GameMode::SPECTATOR && $p->eotwReceipt()['previous']===$mode->name,'EOTW conserva modo anterior '.$mode->name);
    $game->execute($admin,'eotw',['off']);$game->tick();
    endCheck($p->getGamemode()===GameMode::SPECTATOR,'off espera COMMIT antes de restaurar '.$mode->name);$sql->drain();
    endCheck($p->getGamemode()===$mode && $p->eotwReceipt()===null,'off restaura '.$mode->name.' y limpia recibo');
}
$pre=new HcfPlayer('Preexisting',$world);$pre->setGamemode(GameMode::SPECTATOR);$server->players['Preexisting']=$pre;
$game->execute($admin,'eotw',['on','1m']);$game->onDeath(new PlayerDeathEvent($pre));$game->execute($admin,'eotw',['off']);$sql->drain();
endCheck($pre->getGamemode()===GameMode::SPECTATOR && $pre->eotwReceipt()===null,'no cambia espectadores anteriores al evento');
$p=new HcfPlayer('Alice',$world);$p->cancelGamemode=true;$server->players['Alice']=$p;$game->execute($admin,'eotw',['on','1m']);$game->onDeath(new PlayerDeathEvent($p));
endCheck($p->getGamemode()===GameMode::SURVIVAL && $p->eotwReceipt()===null,'un cambio a espectador cancelado no deja propiedad EOTW');$p->cancelGamemode=false;
$game->onDeath(new PlayerDeathEvent($p));$p->setGamemode(GameMode::CREATIVE);$game->tick();$game->execute($admin,'eotw',['off']);$sql->drain();
endCheck($p->getGamemode()===GameMode::CREATIVE && $p->eotwReceipt()===null,'conserva un cambio administrativo posterior');
$p->setGamemode(GameMode::ADVENTURE);$game->execute($admin,'eotw',['on','1m']);$game->onDeath(new PlayerDeathEvent($p));$p->saveConfirmed();$native=clone $server->savedPlayers['alice'];$sql->drain();
$server->players=[];$store->close();
[$core,$sql,$store,$server,$world]=flowCore($db,$folder);$game=$core->getGameplayManager();$p=new HcfPlayer('Alice',$world);(new ReflectionMethod($p,'initEntity'))->invoke($p,$native);$server->players=['Alice'=>$p];
$game->onLogin(new PlayerLoginEvent($p));
endCheck($p->getGamemode()===GameMode::SPECTATOR && $p->eotwReceipt()!==null,'reiniciar con EOTW vigente conserva espectador y recibo');
$events=$store->collection('events');$events['eotw']['until']=time()-1;$store->replace('events',$events);$store->flush();$sql->drain();$server->players=[];$store->close();
[$core,$sql,$store,$server,$world]=flowCore($db,$folder);$game=$core->getGameplayManager();$p=new HcfPlayer('Alice',$world);(new ReflectionMethod($p,'initEntity'))->invoke($p,$native);$server->players=['Alice'=>$p];
$game->onLogin(new PlayerLoginEvent($p));
endCheck($p->getGamemode()===GameMode::ADVENTURE && $p->eotwReceipt()===null && $p->saves===1,'login tras expirar offline restaura y confirma el modo original');
$game->tick();$sql->drain();$game->tick();endCheck($p->saves===1,'restauracion terminada no vuelve a guardar cada segundo');
$server->players=[];$store->close();unlink($db);foreach(glob($folder.'/*') as $file){unlink($file);}rmdir($folder);
