<?php
declare(strict_types=1);
require_once __DIR__.'/support/FlowBootstrap.php';
require_once __DIR__.'/support/HologramDoubles.php';
require_once __DIR__.'/support/AbilityNpcDoubles.php';
require_once __DIR__.'/support/LeaderboardDoubles.php';

use pocketmine\entity\Skin;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use RyzeMCBE\HardCoreFactions\leaderboard\LeaderboardManager;
use RyzeMCBE\HardCoreFactions\leaderboard\TopSkin;

function topCheck(bool $ok, string $label) : void{if(!$ok){throw new RuntimeException($label);}echo 'OK: '.$label.PHP_EOL;}
function topField(object $o, string $name) : mixed{return (new ReflectionProperty($o,$name))->getValue($o);}
class RankingPlayer extends NpcTestPlayer{
    public ?Skin $selected = null;
    public function getSkin() : Skin{return $this->selected ??= new Skin($this->getName(),str_repeat("\x80",8192));}
}
$db=tempnam(sys_get_temp_dir(),'hcf-tops-');$folder=sys_get_temp_dir().'/hcf-tops-'.bin2hex(random_bytes(4));mkdir($folder);
[$core,$sql,$store,$server]=flowCore($db,$folder);
$world=new HologramWorld('world');(new ReflectionProperty($server,'world'))->setValue($server,$world);
$a=new RankingPlayer('Alice',$world);$b=new RankingPlayer('Bob',$world);
$server->players=['Alice'=>$a,'Bob'=>$b];$server->ops=['Alice'=>true];
foreach($server->players as $p){$core->getFactionManager()->observe($p);}
$state=$core->getFactionManager()->state();$state->create('alice','Alpha',time());
$state->adjustBalance('alice',100);$state->adjustBalance('bob',500);
for($i=0;$i<5;++$i){$core->getStatsManager()->recordDeath('bob','alice');}
$core->getFactionManager()->flush();$sql->drain();
$manager=$core->getLeaderboardManager();
$core->dispatchHcfCommand($b,'leaderboard',['balance']);
topCheck(str_contains(implode('\n',$b->messages),'Bob: §c$500'), 'clasificacion publica muestra saldo real sin exigir OP');
$manager->execute($b,'tops',['spawn','balance']);$sql->drain();
topCheck($store->collection('top-npcs')===[], 'administracion de tops rechaza usuarios sin OP');
$manager->execute($a,'tops',['spawn','kills']);
topCheck(topField($manager,'entities')===[], 'NPC no aparece antes de confirmar su ubicacion en SQLite');
$manager->execute($a,'tops',['spawn','kills']);
topCheck(str_contains(end($a->messages),'confirmando'), 'doble spawn durante escritura no duplica registros');
$sql->drain();
foreach(['kdr','ftop','balance'] as $type){$manager->execute($a,'tops',['spawn',$type]);$sql->drain();}
$entities=topField($manager,'entities');$records=$store->collection('top-npcs');$ids=[];
foreach($records as $id=>$r){$ids[$r['type']]=$id;}
topCheck(count($entities)===4 && count($a->actors)===13 && count($b->actors)===13, 'las cuatro categorias muestran un NPC y sus lineas sin duplicados');
topCheck($entities[$ids['kills']]->getSkin()->getSkinId()==='Alice' && $entities[$ids['balance']]->getSkin()->getSkinId()==='Bob', 'cada NPC usa la skin del ganador de su categoria');
topCheck($entities[$ids['ftop']]->getSkin()->getSkinId()==='Alice', 'NPC de faccion usa la skin del lider');
$packets=count($a->getNetworkSession()->sent);$manager->tick();$core->getHologramService()->syncVisibility();
topCheck(count($a->getNetworkSession()->sent)===$packets, 'sin cambios no reenvia hologramas ni recrea actores');
$a->messages=[];$entities[$ids['balance']]->attack(new EntityDamageByEntityEvent($a,$entities[$ids['balance']]));
topCheck(str_contains(implode('\n',$a->messages),'Bob: §c$500'), 'golpear NPC de balance abre su ranking por chat');
$a->messages=[];$entities[$ids['ftop']]->attack(new EntityDamageByEntityEvent($a,$entities[$ids['ftop']]));
topCheck(str_contains(implode('\n',$a->messages),'Alpha'), 'golpear NPC de faccion ejecuta el f top existente');
$state->pay('bob','alice',450);$core->getFactionManager()->flush();$sql->drain();$server->tick+=200;$manager->tick();
topCheck($entities[$ids['balance']]->getSkin()->getSkinId()==='Alice' && $entities[$ids['balance']]->skinUpdates===1, 'pagos reales cambian el ganador y actualizan la skin del mismo NPC');
topCheck(str_contains(implode('\n',$a->actors),'$550'), 'holograma de balance muestra el saldo nuevo');
$newSkin=new Skin('Alice-new',str_repeat("\x42",8192),str_repeat("\x30",8192),'geometry.humanoid.custom','{"format_version":"1.12.0"}');
$change=new \pocketmine\event\player\PlayerChangeSkinEvent($a,$a->getSkin(),$newSkin);$change->cancel();
$manager->onSkin($change);$sql->drain();$manager->tick();
topCheck($entities[$ids['balance']]->getSkin()->getSkinId()==='Alice', 'un cambio de skin cancelado no altera el NPC ni el registro');
$change=new \pocketmine\event\player\PlayerChangeSkinEvent($a,$a->getSkin(),$newSkin);
$manager->onSkin($change);$sql->drain();$manager->tick();
topCheck(TopSkin::encode($entities[$ids['balance']]->getSkin())===TopSkin::encode($newSkin), 'cambiar skin del mismo ganador conserva capa y geometria');
$server->players=['Alice'=>$a];$a->messages=[];$manager->show($a,'balance');
topCheck(str_contains(implode('\n',$a->messages),'Bob: §c$50'), 'ranking incluye saldo de un jugador desconectado');
$a->received['31:31']=false;$core->getHologramService()->syncVisibility();$manager->tick();
topCheck($a->actors===[] && topField($manager,'entities')===[], 'sin espectadores del chunk retira entidades y hologramas, conservando SQL');
$a->received['31:31']=true;$manager->tick();$again=topField($manager,'entities');
topCheck(count($again)===4 && count($a->actors)===13, 'volver a cargar el chunk restaura exactamente cuatro NPC');
topCheck($again[$ids['balance']]->getId()!==$entities[$ids['balance']]->getId(), 'reaparicion reemplaza la entidad cerrada sin guardarla en chunks');
$world->loaded=false;$manager->tick();topCheck(topField($manager,'entities')===[], 'descargar mundo cierra las entidades administradas');$world->loaded=true;$manager->tick();
$nether=new HologramWorld('Nether');$a->world=$nether;
$manager->execute($a,'tops',['spawn','balance']);$sql->drain();
$manager->execute($a,'tops',['remove']);$sql->drain();
topCheck(count($store->collection('top-npcs'))===4 && count(array_filter($store->collection('top-npcs'),static fn($r)=>$r['world']==='world'))===4, 'remove elimina solo los tops del mundo actual');
$a->world=$world;$manager->tick();$manager->shutdown();
topCheck($a->actors===[] && topField($manager,'entities')===[], 'shutdown limpia todos los NPC y hologramas');
$server->players=[];$sql->drain();$store->close();
[$core2,$sql2,$store2,$server2]=flowCore($db,$folder,null,$world);
$server2->players=['Alice'=>$a];$server2->ops=['Alice'=>true];$a->selected=$newSkin;$restored=$core2->getLeaderboardManager();$restored->tick();
topCheck(count(topField($restored,'entities'))===4 && count($a->actors)===13, 'reinicio restaura categorias, posiciones y skins desde SQLite');
$restored->execute($a,'tops',['kill']);$sql2->drain();
topCheck($store2->collection('top-npcs')===[] && $a->actors===[] && topField($restored,'entities')===[], 'kill elimina los registros persistentes y todas sus entidades');
topCheck($sql->waitCalls===1 && $sql2->waitCalls===0, 'durante juego no espera SQLite: solo el cierre anterior dreno el worker');
$restored->shutdown();$server2->players=[];$sql2->drain();$store2->close();unlink($db);
foreach(glob($folder.'/*') as $f){unlink($f);}rmdir($folder);
