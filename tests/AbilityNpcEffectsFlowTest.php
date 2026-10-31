<?php
declare(strict_types=1);
require_once __DIR__.'/support/FlowBootstrap.php';
require_once __DIR__.'/support/HologramDoubles.php';
require_once __DIR__.'/support/AbilityNpcDoubles.php';

use RyzeMCBE\HardCoreFactions\ability\AbilityManager;
use RyzeMCBE\HardCoreFactions\ability\NpcEffectRegistry as Effects;
use RyzeMCBE\HardCoreFactions\ability\NpcParticleDesign;

function effectCheck(bool $ok,string $label):void{if(!$ok){throw new RuntimeException($label);}echo 'OK: '.$label.PHP_EOL;}
function effectField(object $o,string $key):mixed{return (new ReflectionProperty($o,$key))->getValue($o);}
function effectSetup(?callable $onError=null):array{
    $db=tempnam(sys_get_temp_dir(),'hcf-effects-');$folder=sys_get_temp_dir().'/hcf-effects-'.bin2hex(random_bytes(4));mkdir($folder);
    [$core,$sql,$store,$server]=flowCore($db,$folder,$onError);$world=new HologramWorld('effects');
    (new ReflectionProperty($server,'world'))->setValue($server,$world);
    $admin=new NpcTestPlayer('Admin',$world);$other=new NpcTestPlayer('Other',$world);$admin->permission=true;$server->ops=['Admin'=>true];$server->players=['Admin'=>$admin,'Other'=>$other];
    return [$core,$sql,$store,$server,$world,$admin,$other,$db,$folder];
}
function effectCleanup(array $env):void{
    [$core,$sql,$store,$server,,,,$db,$folder]=$env;$core->getAbilityManager()->shutdown();$server->players=[];$sql->drain();$store->close();unlink($db);
    foreach(glob($folder.'/*') as $file){unlink($file);}rmdir($folder);
}
$env=effectSetup();[$core,$sql,$store,$server,$world,$admin,$other]=$env;$m=$core->getAbilityManager();
effectCheck(count(Effects::emotes())===22&&count(Effects::particles())===27,'catalogo incluye los 21 emotes y 26 disenos de Java junto con none');
$m->execute($other,['npc','list']);effectCheck(!str_contains(implode('\n',$other->messages),'wave'),'list requiere permiso administrativo');
$m->execute($admin,['npc','list']);$listed=implode('\n',$admin->messages);
effectCheck(str_contains($listed,'wave')&&str_contains($listed,'hooray')&&str_contains($listed,'villager')&&str_contains($listed,'Sin crear'),'list funciona sin NPC y muestra ambas categorias');
$admin->messages=[];$m->execute($admin,['npc','list','particles']);$listed=implode('\n',$admin->messages);
effectCheck(str_contains($listed,'flame')&&!str_contains($listed,'wave'),'list particles muestra solo los disenos de particulas');
$m->execute($admin,['npc','setemote','wave']);effectCheck(str_contains(end($admin->messages),'No existe'),'setemote requiere un NPC existente');
$m->execute($admin,['npc','spawn']);$sql->drain();$npc=effectField($m,'npc');$original=effectField($m,'record');
effectCheck($original['emote']==='none'&&$original['particle']==='none','NPC nuevo comienza sin efectos');
$admin->x=700;$admin->z=700;$server->tick=100;
$m->execute($admin,['npc','setemote','WAVE']);
effectCheck($npc->emotes===[]&&effectField($m,'record')['emote']==='none','emote y seleccion visible esperan COMMIT');
$m->execute($admin,['npc','setparticle','heart']);effectCheck(str_contains(end($admin->messages),'confirmando'),'cambios simultaneos quedan bloqueados durante escritura');
$sql->drain();
effectCheck(count($npc->emotes)===1&&$npc->emotes[0]['id']===Effects::emoteId('wave'),'confirmar seleccion reproduce el emote nativo inmediatamente');
effectCheck($npc->getPosition()->x===$original['x']&&$npc->getSkin()->getSkinId()===$original['skin']['id']&&effectField($m,'npc')===$npc,'setemote conserva entidad, posicion y skin aunque el administrador se mueva');
$m->tickEffects();$server->tick=259;$m->tickEffects();effectCheck(count($npc->emotes)===1,'ciclo frecuente no repite el emote antes de tiempo');
$server->tick=260;$m->tickEffects();effectCheck(count($npc->emotes)===2,'emote se repite cada 160 ticks');
$m->execute($admin,['npc','setparticle','flame']);effectCheck($world->effects===[],'particula espera confirmacion SQL');$sql->drain();
effectCheck(count($world->effects)===6,'flame genera seis puntos y coexiste con el emote');
$server->tick=263;$m->tickEffects();effectCheck(count($world->effects)===6,'particula respeta intervalo de cuatro ticks');
$server->tick=264;$m->tickEffects();effectCheck(count($world->effects)===12,'particula vuelve a emitirse al vencer el intervalo');
$before=effectField($m,'record');$writes=$sql->writes;
$m->execute($admin,['npc','setemote','invalid']);$m->execute($admin,['npc','setparticle','invalid_particle']);$m->execute($admin,['npc','tp','flame']);$m->execute($admin,['npc','list','invalid']);
effectCheck(effectField($m,'record')===$before&&$sql->writes===$writes,'valores y combinaciones invalidos no modifican datos ni posicion');
$admin->messages=[];$m->execute($admin,['npc','setemote']);
effectCheck(str_contains(implode('\n',$admin->messages),'Seleccionado: §awave')&&$sql->writes===$writes,'setemote sin valor muestra catalogo y seleccion sin escribir');
foreach(['smoke'=>6,'redstone'=>8,'dust'=>6,'spell'=>6,'instant_spell'=>6,'snowball'=>8,
    'water_drip'=>6,'lava_drip'=>6,'lava'=>8,'angry_villager'=>6,'spore'=>6,'ink'=>8,
    'entity_flame'=>6,'block_break'=>4,'item_break'=>4,'portal_native'=>8,
    'dust_purple'=>6,'dust_blue'=>6,'dust_red'=>6,'rainbow'=>6,
    'flame'=>6,'heart'=>5,'portal'=>8,'enchant'=>6,'critical'=>8,'villager'=>6] as $name=>$count){
    $world->effects=[];$m->execute($admin,['npc','setparticle',$name]);$sql->drain();
    effectCheck(count($world->effects)===$count&&count(array_filter($world->effects,static fn($e)=>count($e['players'])===2))===$count,'diseno '.$name.' usa sus puntos y solo espectadores del NPC');
}
$admin->received['31:31']=false;$world->effects=[];$server->tick+=4;$m->tickEffects();
effectCheck(count($world->effects)===6&&$world->effects[0]['players']===[$other],'descargar chunk excluye al jugador de las particulas');
$other->received['31:31']=false;$world->effects=[];$emotes=count($npc->emotes);$server->tick+=200;$m->tickEffects();
effectCheck($world->effects===[]&&count($npc->emotes)===$emotes,'sin espectadores no se emiten efectos');
$other->received['31:31']=true;$m->tickEffects();effectCheck(count($world->effects)===6&&count($npc->emotes)===$emotes+1,'volver al chunk restaura los efectos sin crear entidad ni tareas');
$world->loaded=false;$world->effects=[];$server->tick+=200;$m->tickEffects();effectCheck($world->effects===[],'mundo descargado no recibe efectos');$world->loaded=true;
$settings=effectField($m,'settings');$settings['effects']['emote']['interval-ticks']=40;$settings['effects']['particle']['interval-ticks']=10;$m->configure($settings);
effectCheck(effectField($m,'record')['emote']==='wave'&&effectField($m,'record')['particle']==='villager','recargar intervalos conserva las selecciones SQL');
$world->effects=[];$m->tickEffects();$emotes=count($npc->emotes);$server->tick+=9;$m->tickEffects();effectCheck(count($world->effects)===6,'intervalo nuevo de particulas se aplica en el mismo manager');
$server->tick+=31;$m->tickEffects();effectCheck(count($npc->emotes)===$emotes+1,'intervalo nuevo de emote se aplica sin reiniciar');
$admin->received['31:31']=true;$m->execute($admin,['npc','teleport']);$sql->drain();$world->effects=[];$server->tick+=10;$m->tickEffects();
effectCheck($npc->getPosition()->x===700&&abs($world->effects[0]['position']->x-700)<=0.7&&effectField($m,'record')['emote']==='wave','teleport conserva efectos y mueve su origen junto al NPC');
$nether=new HologramWorld('effects-nether');$admin->world=$nether;$m->execute($admin,['npc','tp']);$sql->drain();$world->effects=[];$server->tick+=10;$m->tickEffects();
effectCheck($world->effects===[]&&count($nether->effects)===6&&$nether->effects[0]['players']===[$admin],'efectos siguen al NPC entre mundos y excluyen espectadores anteriores');
$m->execute($admin,['npc','setemote','none']);$sql->drain();$m->execute($admin,['npc','setparticle','none']);$sql->drain();$nether->effects=[];$emotes=count($npc->emotes);$server->tick+=200;$m->tickEffects();
effectCheck($nether->effects===[]&&count($npc->emotes)===$emotes,'none desactiva ambos efectos sin nuevas emisiones');
$m->execute($admin,['npc','setemote','breakdance']);$sql->drain();$m->execute($admin,['npc','setparticle','heart']);$sql->drain();
$m->shutdown();$m->tickEffects();$restored=new AbilityManager($core,$store);$restored->tick();$restored->tickEffects();$restoredNpc=effectField($restored,'npc');
effectCheck(effectField($restored,'record')['emote']==='breakdance'&&count($restoredNpc->emotes)===1,'reconstruir desde SQLite restaura seleccion y emote');
$restored->execute($admin,['npc','despawn']);$sql->drain();$nether->effects=[];$restored->tickEffects();
effectCheck(!isset($store->collection('holograms')['abilities-npc'])&&$restoredNpc->isClosed()&&$nether->effects===[],'despawn elimina seleccion, entidad y emisiones');
$restored->execute($admin,['npc','spawn']);$restored->shutdown();$sql->drain();effectCheck(effectField($restored,'npc')===null,'confirmacion tardia durante apagado no recrea NPC ni efectos');
effectCheck($sql->waitCalls===0&&count($core->getScheduler()->tasks)===2,'efectos no esperan SQLite ni agregan tareas por NPC');
effectCleanup($env);

// Existing beta.30 records have no effect keys and must remain usable as-is.
$env=effectSetup();[$core,$sql,$store,$server,$world,$admin]=$env;$m=$core->getAbilityManager();$m->execute($admin,['npc','spawn']);$sql->drain();$m->shutdown();
$rows=$store->collection('holograms');unset($rows['abilities-npc']['emote'],$rows['abilities-npc']['particle']);$store->replace('holograms',$rows);$store->flush();$sql->drain();
$old=new AbilityManager($core,$store);$old->tick();$old->tickEffects();effectCheck(effectField($old,'npc')->emotes===[]&&$world->effects===[],'registro anterior sin efectos conserva posicion y hereda none');$old->shutdown();effectCleanup($env);

$env=effectSetup();[$core,$sql,$store,$server,$world,$admin,$other,$db,$folder]=$env;$m=$core->getAbilityManager();
$m->execute($admin,['npc','spawn']);$sql->drain();$m->execute($admin,['npc','setemote','victory_cheer']);$sql->drain();$m->execute($admin,['npc','setparticle','enchant']);$sql->drain();$m->shutdown();$server->players=[];$store->close();
[$core,$sql,$store,$server]=flowCore($db,$folder);$world=new HologramWorld('effects');(new ReflectionProperty($server,'world'))->setValue($server,$world);
$admin=new NpcTestPlayer('Admin',$world);$admin->permission=true;$server->players=['Admin'=>$admin];$server->ops=['Admin'=>true];$m=$core->getAbilityManager();$m->tick();$m->tickEffects();$npc=effectField($m,'npc');
effectCheck(effectField($m,'record')['emote']==='victory_cheer'&&effectField($m,'record')['particle']==='enchant'&&count($npc->emotes)===1&&count($world->effects)===6,'cerrar y reabrir SQLite restaura ambos efectos elegidos');
for($i=0;$i<3;++$i){$m->tick();$m->tickEffects();}
effectCheck(effectField($m,'npc')===$npc&&count($npc->emotes)===1&&count($world->effects)===6,'restauracion y ciclos repetidos no duplican NPC ni emisiones');
effectCleanup([$core,$sql,$store,$server,$world,$admin,null,$db,$folder]);

// Real SQLite rollback: failed edits cannot advance live selection or animation.
foreach(['setemote'=>'wave','setparticle'=>'heart','despawn'=>null] as $action=>$value){
    $error=null;$env=effectSetup(static function(Throwable $e) use(&$error):void{$error=$e;});[$core,$sql,$store,$server,$world,$admin]=$env;
    $m=$core->getAbilityManager();$m->execute($admin,['npc','spawn']);$sql->drain();$npc=effectField($m,'npc');$before=effectField($m,'record');$sql->failNextWrite=true;
    $m->execute($admin,$value===null?['npc',$action]:['npc',$action,$value]);$sql->drain();
    $payload=json_decode($sql->db->querySingle("SELECT payload FROM hcf_records WHERE collection='holograms' AND record_id='abilities-npc'"),true);
    effectCheck($error!==null&&!$core->isReady()&&effectField($m,'record')===$before&&!$npc->isClosed()&&$npc->emotes===[]&&$world->effects===[]&&$payload===$before,'fallo SQL de '.$action.' conserva registro confirmado y no aplica cambios visuales');
    effectCleanup($env);
}
