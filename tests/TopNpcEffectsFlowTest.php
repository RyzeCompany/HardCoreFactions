<?php
declare(strict_types=1);
require_once __DIR__.'/support/FlowBootstrap.php';
require_once __DIR__.'/support/HologramDoubles.php';
require_once __DIR__.'/support/AbilityNpcDoubles.php';
require_once __DIR__.'/support/LeaderboardDoubles.php';

use pocketmine\entity\Skin;
use RyzeMCBE\HardCoreFactions\leaderboard\LeaderboardManager;
use RyzeMCBE\HardCoreFactions\npc\NpcEffectRegistry as Effects;
use RyzeMCBE\HardCoreFactions\npc\NpcEntity;

function topEffectCheck(bool $ok, string $label) : void{if(!$ok){throw new RuntimeException($label);}echo 'OK: '.$label.PHP_EOL;}
function topEffectField(object $o, string $name) : mixed{return (new ReflectionProperty($o,$name))->getValue($o);}
function topEffectSetup(?callable $error = null) : array{
    $db=tempnam(sys_get_temp_dir(),'hcf-top-effects-');$folder=sys_get_temp_dir().'/hcf-top-effects-'.bin2hex(random_bytes(4));mkdir($folder);
    [$core,$sql,$store,$server]=flowCore($db,$folder,$error);$world=new HologramWorld('world');
    (new ReflectionProperty($server,'world'))->setValue($server,$world);
    $admin=new NpcTestPlayer('Admin',$world);$other=new NpcTestPlayer('Other',$world);$admin->permission=true;
    $server->players=['Admin'=>$admin,'Other'=>$other];$server->ops=['Admin'=>true];
    return [$core,$sql,$store,$server,$world,$admin,$other,$db,$folder];
}
function topEffectCleanup(array $env) : void{
    [$core,$sql,$store,$server,,,,$db,$folder]=$env;
    $core->getLeaderboardManager()->shutdown();$core->getAbilityManager()->shutdown();$core->getNpcService()->shutdown();
    $server->players=[];$sql->drain();$store->close();unlink($db);foreach(glob($folder.'/*') as $f){unlink($f);}rmdir($folder);
}
$env=topEffectSetup();[$core,$sql,$store,$server,$world,$admin,$other]=$env;$m=$core->getLeaderboardManager();$api=$core->getNpcService();
$foreign=$core->getHologramService()->createAt('foreign-hologram',$admin->getPosition(),['Other consumer']);
$api->remove('foreign-hologram');topEffectCheck(!$foreign->isRemoved(),'remove de ID ajeno conserva hologramas de otros consumidores');
$probe=$api->create('probe',$admin->getLocation(),$admin->getSkin(),static function($p):void{});
$duplicate=false;try{$api->create('probe',$admin->getLocation(),$admin->getSkin(),static function($p):void{});}catch(InvalidArgumentException){$duplicate=true;}
topEffectCheck($duplicate&&$api->get('probe')===$probe&&!$probe->isClosed(),'API rechaza ID repetido sin cerrar entidad existente');
$probeHologram=$api->setHologram('probe',['Probe']);$api->remove('probe');$api->remove('probe');
topEffectCheck($probe->isClosed()&&$probeHologram->isRemoved(),'remove compartido es idempotente y limpia entidad y holograma');$foreign->remove();
$m->execute($other,'tops',['list','emotes']);
topEffectCheck(!str_contains(implode('\n',$other->messages),'wave'),'catalogo de tops conserva restriccion OP');
$m->execute($admin,'tops',['list']);$listed=implode('\n',$admin->messages);
topEffectCheck(str_contains($listed,'wave')&&str_contains($listed,'villager')&&str_contains($listed,'Sin crear'),'catalogo compartido funciona antes de crear tops');
$m->execute($admin,'tops',['setemote','kills','wave']);topEffectCheck($store->collection('top-npcs')===[]&&str_contains(end($admin->messages),'No existe'),'editar un top ausente no crea registros');
$m->execute($admin,'tops',['spawn','kills']);$m->execute($admin,'tops',['spawn','kills']);
topEffectCheck($api->get('tops:kills')===null&&str_contains(end($admin->messages),'confirmando'),'spawn concurrente espera COMMIT y bloquea duplicados');$sql->drain();
$npc=$api->get('tops:kills');$before=$store->collection('top-npcs');$writes=$sql->writes;
$m->execute($admin,'tops',['spawn','kills']);$sql->drain();
topEffectCheck($store->collection('top-npcs')===$before&&$sql->writes===$writes&&str_contains(end($admin->messages),'Ya existe'),'segundo spawn confirmado no modifica SQL ni entidad');
$nether=new HologramWorld('Nether');$admin->world=$nether;$m->execute($admin,'tops',['spawn','kills']);$sql->drain();
topEffectCheck(count($store->collection('top-npcs'))===1&&$store->collection('top-npcs')['kills']['world']==='world','unicidad de categoria es global entre mundos');$admin->world=$world;
$admin->x=510;$m->execute($admin,'tops',['spawn','balance']);$sql->drain();$balance=$api->get('tops:balance');
topEffectCheck($npc instanceof NpcEntity&&$balance instanceof NpcEntity&&$npc!==$balance,'tops usa entidades de la API compartida con IDs independientes');
$admin->x=500;$core->getAbilityManager()->execute($admin,['npc','spawn']);$sql->drain();$ability=$api->get('abilities:npc');
topEffectCheck($ability instanceof NpcEntity&&$ability!==$npc,'abilities utiliza la misma entidad compartida');
$server->tick=100;$m->execute($admin,'tops',['setemote','kills','WAVE']);
topEffectCheck($npc->emotes===[]&&topEffectField($m,'records')['kills']['emote']==='none','emote y seleccion de tops esperan confirmacion SQL');
$m->execute($admin,'tops',['setparticle','balance','heart']);topEffectCheck(str_contains(end($admin->messages),'confirmando'),'ediciones concurrentes no pisan registros de otros tops');$sql->drain();
topEffectCheck(count($npc->emotes)===1&&$npc->emotes[0]['id']===Effects::emoteId('wave')&&$balance->emotes===[]&&$ability->emotes===[],'emote normalizado solo se aplica a kills');
$m->execute($admin,'tops',['setemote','balance','breakdance']);$sql->drain();
$m->execute($admin,'tops',['setparticle','kills','heart']);$sql->drain();$world->effects=[];
$m->execute($admin,'tops',['setparticle','balance','flame']);$sql->drain();
topEffectCheck(count($world->effects)===6&&abs($world->effects[0]['position']->x-510)<=0.7,'particulas de balance nacen en su propio NPC');
$world->effects=[];$server->tick=104;$api->tickEffects();
topEffectCheck(count($world->effects)===11&&count($npc->emotes)===1&&count($balance->emotes)===1,'particulas y emotes de dos tops coexisten con temporizadores propios');
$server->tick=259;$api->tickEffects();topEffectCheck(count($npc->emotes)===1&&count($balance->emotes)===1,'ningun top repite emote antes de su intervalo');
$server->tick=260;$api->tickEffects();topEffectCheck(count($npc->emotes)===2&&count($balance->emotes)===2,'ambos tops repiten su propio emote al vencer 160 ticks');
$before=$store->collection('top-npcs');$writes=$sql->writes;
foreach([['setemote','kills','invalid'],['setparticle','balance','invalid_particle'],['setemote','invalid','wave'],['setparticle','kills','heart','extra'],['list','invalid']] as $args){$m->execute($admin,'tops',$args);}
topEffectCheck($store->collection('top-npcs')===$before&&$sql->writes===$writes,'categorias, efectos y argumentos invalidos no escriben SQL');
$admin->messages=[];$m->execute($admin,'tops',['setemote','kills']);$listed=implode('\n',$admin->messages);
topEffectCheck(str_contains($listed,'kills: §awave')&&str_contains($listed,'balance: §abreakdance')&&$sql->writes===$writes,'consulta sin valor muestra cada seleccion confirmada');
$npcId=$npc->getId();$skin=$npc->getSkin();$npc->setSkin(new Skin('winner-new',str_repeat("\x42",8192)));$npc->sendSkin();
topEffectCheck($api->get('tops:kills')->getId()===$npcId&&topEffectField($m,'records')['kills']['emote']==='wave','actualizacion de skin conserva identidad y seleccion');$npc->setSkin($skin);
$admin->received['31:31']=false;$world->effects=[];$server->tick+=4;$api->tickEffects();
topEffectCheck(count($world->effects)===11&&count(array_filter($world->effects,static fn($e)=>$e['players']===[$other]))===11,'descarga del chunk excluye al observador de todos los disenos');
$other->received['31:31']=false;$world->effects=[];$server->tick+=200;$api->tickEffects();
topEffectCheck($world->effects===[],'sin espectadores no transmite efectos');$m->tick();
topEffectCheck($api->get('tops:kills')===null&&$api->get('tops:balance')===null&&count($store->collection('top-npcs'))===2,'sin espectadores retira entidades y conserva configuracion SQL');
$other->received['31:31']=true;$m->tick();$world->effects=[];$api->tickEffects();$npc=$api->get('tops:kills');$balance=$api->get('tops:balance');
topEffectCheck($npc->getId()!==$npcId&&count($world->effects)===11&&count($npc->emotes)===1&&count($balance->emotes)===1,'recargar chunk restaura una entidad por top con sus efectos');
$m->execute($admin,'tops',['setemote','kills','none']);$sql->drain();$m->execute($admin,'tops',['setparticle','kills','none']);$sql->drain();$world->effects=[];$count=count($npc->emotes);$server->tick+=200;$api->tickEffects();
topEffectCheck(count($world->effects)===6&&count($npc->emotes)===$count&&count($balance->emotes)===2,'none desactiva kills y mantiene efectos de balance');
$closed=$npc; $npc->close();$api->tickEffects();topEffectCheck($api->get('tops:kills')===null,'API limpia referencias de entidades cerradas externamente');$m->tick();
$m->shutdown();$restored=new LeaderboardManager($core,$store);$restored->tick();$world->effects=[];$api->tickEffects();
topEffectCheck($api->get('tops:balance')!==null&&count($api->get('tops:balance')->emotes)===1&&count($world->effects)===6,'recrear manager conserva efectos y una entidad por categoria');$restored->shutdown();
$sql->drain();$server->players=[];$store->close();[$core2,$sql2,$store2,$server2]=flowCore($env[7],$env[8]);$world2=new HologramWorld('world');(new ReflectionProperty($server2,'world'))->setValue($server2,$world2);$a2=new NpcTestPlayer('Admin',$world2);$server2->players=['Admin'=>$a2];$server2->ops=['Admin'=>true];$m2=$core2->getLeaderboardManager();$m2->tick();$core2->getNpcService()->tickEffects();
topEffectCheck($store2->collection('top-npcs')['balance']['emote']==='breakdance'&&$store2->collection('top-npcs')['balance']['particle']==='flame'&&count(topEffectField($m2,'entities'))===2&&count($world2->effects)===6,'reinicio real de SQLite restaura selecciones y unicidad');
$old=count($core2->getScheduler()->tasks);$m2->execute($a2,'tops',['kill']);$m2->shutdown();$sql2->drain();$core2->getNpcService()->tickEffects();
topEffectCheck($core2->getNpcService()->get('tops:balance')===null&&$store2->collection('top-npcs')===[],'confirmacion tardia de borrado no recrea NPC durante apagado');
topEffectCheck($old===2&&$sql2->waitCalls===0,'sistema compartido conserva dos tareas y nunca espera SQL durante juego');
topEffectCleanup([$core2,$sql2,$store2,$server2,$world2,$a2,null,$env[7],$env[8]]);

// Legacy duplicate placements remain stored but never render multiple NPCs of one category.
$env=topEffectSetup();[$core,$sql,$store,$server,$world,$admin]=$env;$m=$core->getLeaderboardManager();$m->execute($admin,'tops',['spawn','kills']);$sql->drain();$m->shutdown();$rows=$store->collection('top-npcs');$legacy=$rows['kills'];unset($legacy['emote'],$legacy['particle']);$rows=['old-b'=>$legacy,'old-a'=>$legacy];$rows['old-b']['x']=510;$store->replace('top-npcs',$rows);$store->flush();$sql->drain();$legacyManager=new LeaderboardManager($core,$store);$legacyManager->tick();$api=$core->getNpcService();
topEffectCheck(count(topEffectField($legacyManager,'entities'))===1&&$api->get('tops:old-a')!==null&&$store->collection('top-npcs')===$rows,'duplicados antiguos muestran un unico NPC estable sin borrar datos');
$legacyManager->execute($admin,'tops',['setparticle','kills','portal']);$sql->drain();
topEffectCheck(($store->collection('top-npcs')['old-a']['particle']??null)==='portal'&&!isset($store->collection('top-npcs')['old-b']['particle']),'comando por categoria edita unicamente la colocacion activa anterior');
$legacyManager->shutdown();topEffectCleanup($env);

foreach(['setemote'=>'wave','setparticle'=>'heart','kill'=>null] as $action=>$value){
    $error=null;$env=topEffectSetup(static function(Throwable $e) use(&$error):void{$error=$e;});[$core,$sql,$store,$server,$world,$admin]=$env;$m=$core->getLeaderboardManager();$m->execute($admin,'tops',['spawn','kills']);$sql->drain();$npc=$core->getNpcService()->get('tops:kills');$before=topEffectField($m,'records');$sql->failNextWrite=true;
    $m->execute($admin,'tops',$value===null?[$action]:[$action,'kills',$value]);$sql->drain();
    $payload=json_decode($sql->db->querySingle("SELECT payload FROM hcf_records WHERE collection='top-npcs' AND record_id='kills'"),true);
    topEffectCheck($error!==null&&!$core->isReady()&&topEffectField($m,'records')===$before&&$payload===$before['kills']&&!$npc->isClosed()&&$npc->emotes===[]&&$world->effects===[],'fallo SQL de '.$action.' conserva NPC y datos confirmados sin aplicar efectos');
    topEffectCleanup($env);
}
