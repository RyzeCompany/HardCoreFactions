<?php
declare(strict_types=1);
require_once __DIR__.'/support/FlowBootstrap.php';
require_once __DIR__.'/support/HologramDoubles.php';
require_once __DIR__.'/support/AbilityNpcDoubles.php';
require_once __DIR__.'/support/LeaderboardDoubles.php';

use RyzeMCBE\HardCoreFactions\ability\AbilityManager;
use RyzeMCBE\HardCoreFactions\npc\NpcEffectRegistry as Effects;
use RyzeMCBE\HardCoreFactions\npc\NpcParticleDesign as Design;

function particleOptionCheck(bool $ok,string $label):void{if(!$ok){throw new RuntimeException($label);}echo 'OK: '.$label.PHP_EOL;}
$db=tempnam(sys_get_temp_dir(),'hcf-particle-options-');$folder=sys_get_temp_dir().'/hcf-particle-options-'.bin2hex(random_bytes(4));mkdir($folder);
[$core,$sql,$store,$server]=flowCore($db,$folder);$world=new HologramWorld('world');
(new ReflectionProperty($server,'world'))->setValue($server,$world);
$admin=new NpcTestPlayer('Admin',$world);$admin->permission=true;$server->players=['Admin'=>$admin];$server->ops=['Admin'=>true];
$abilities=$core->getAbilityManager();$tops=$core->getLeaderboardManager();$api=$core->getNpcService();
$abilities->execute($admin,['npc','spawn']);$sql->drain();$tops->execute($admin,'tops',['spawn','balance']);$sql->drain();
foreach(array_slice(Effects::particles(),1) as $name){
    $world->effects=[];$tops->execute($admin,'tops',['setparticle','balance',$name]);
    particleOptionCheck($world->effects===[],$name.' espera COMMIT en el top');$sql->drain();
    particleOptionCheck($store->collection('top-npcs')['balance']['particle']===$name&&$world->effects!==[],$name.' se guarda y representa en el top');
}
$tops->execute($admin,'tops',['setparticle','balance','none']);$sql->drain();
$abilities->execute($admin,['npc','setparticle','dust']);$sql->drain();$world->effects=[];$server->tick+=4;$api->tickEffects();
$cached=$world->effects[0]['particle'];$server->tick+=4;$api->tickEffects();
particleOptionCheck($cached===$world->effects[6]['particle'],'el servicio reutiliza particulas nativas entre emisiones');
$config=$core->getSpecialItemManager()->settings();
$config['npc']['effects']['particle']=['interval-ticks'=>4,'colors'=>['dust'=>[10,20,30]],'block-break'=>'diamond_block','item-break'=>'emerald'];
$prepared=AbilityManager::prepare($core,$config);$abilities->configure($prepared);$world->effects=[];$api->tickEffects();
particleOptionCheck($world->effects[0]['particle']!==$cached&&$world->effects[0]['particle']->color->toARGB()===0xff0a141e,'recarga invalida cache y aplica RGB al NPC existente');
$writes=$sql->writes;
foreach([
    ['colors'=>['dust'=>[256,0,0]]],['colors'=>['spell'=>[1,2]]],
    ['colors'=>['instant_spell'=>[1.0,2,3]]],['colors'=>'invalid'],
    ['block-break'=>'diamond'],['block-break'=>'invalid_item'],['item-break'=>'air']
] as $invalid){
    $bad=$config;$bad['npc']['effects']['particle']=array_replace($config['npc']['effects']['particle'],$invalid);
    $rejected=false;try{AbilityManager::prepare($core,$bad);}catch(DomainException){$rejected=true;}
    particleOptionCheck($rejected,'configuracion de particulas invalida se rechaza antes de aplicarla');
}
$world->effects=[];$server->tick+=4;$api->tickEffects();
particleOptionCheck($world->effects[0]['particle']->color->toARGB()===0xff0a141e&&$sql->writes===$writes,'rechazar configuracion conserva RGB activo y no escribe SQL');
$abilities->execute($admin,['npc','setparticle','block_break']);$sql->drain();
$world->effects=[];$server->tick+=4;$api->tickEffects();
particleOptionCheck($world->effects[0]['particle']->block->kind==='diamond_block','fragmentos de bloque utilizan material configurado');
$abilities->execute($admin,['npc','setparticle','item_break']);$sql->drain();
$world->effects=[];$server->tick+=4;$api->tickEffects();
particleOptionCheck($world->effects[0]['particle']->item->kind==='emerald','fragmentos de objeto utilizan material configurado');
$abilities->execute($admin,['npc','setparticle','rainbow']);$sql->drain();$writes=$sql->writes;
$world->effects=[];$server->tick=0;$api->configureEffects($prepared['effects']);$api->tickEffects();$first=$world->effects[0]['particle']->color->toARGB();
$world->effects=[];$server->tick=20;$api->tickEffects();
particleOptionCheck($world->effects[0]['particle']->color->toARGB()!==$first&&$sql->writes===$writes,'rainbow cambia de color por tick sin escrituras SQL');
$legacy=$config;unset($legacy['npc']['effects']);$old=AbilityManager::prepare($core,$legacy);
particleOptionCheck($old['effects']['particle']['colors']['dust']===[170,0,255]&&$old['effects']['particle']['block-break']==='gold_block','configuracion anterior recibe colores y materiales predeterminados');
$admin->messages=[];$tops->execute($admin,'tops',['list','particles']);$listed=implode('\n',$admin->messages);
particleOptionCheck(count(array_filter(array_slice(Effects::particles(),1),static fn($name)=>str_contains($listed,$name)))===26,'listado de tops incluye los 26 efectos');
$tops->shutdown();$abilities->shutdown();$api->shutdown();$server->players=[];$sql->drain();$store->close();unlink($db);
foreach(glob($folder.'/*') as $f){unlink($f);}rmdir($folder);
