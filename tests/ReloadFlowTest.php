<?php
declare(strict_types=1);
require_once __DIR__.'/support/FlowBootstrap.php';
require_once __DIR__.'/support/ClassDoubles.php';
use RyzeMCBE\HardCoreFactions\player\HcfPlayer;
use RyzeMCBE\HardCoreFactions\item\ItemCodec;
use RyzeMCBE\HardCoreFactions\combat\LoggerState;
use pocketmine\item\Item;
function reloadCheck(bool $ok,string $label) : void{if(!$ok){throw new RuntimeException($label);}echo 'OK: '.$label.PHP_EOL;}
function reloadProperty(object $o,string $key) : mixed{return (new ReflectionProperty($o,$key))->getValue($o);}
$db=tempnam(sys_get_temp_dir(),'hcf-reload-');$folder=sys_get_temp_dir().'/hcf-reload-'.bin2hex(random_bytes(4));mkdir($folder);
[$core,$sql,$store,$server,$world]=flowCore($db,$folder);$a=new HcfPlayer('Alice',$world);$b=new HcfPlayer('Bob',$world);$server->players=['Alice'=>$a,'Bob'=>$b];$server->ops=['Alice'=>true];
foreach($server->players as $p){$core->getFactionManager()->observe($p);$core->getCombatManager()->connect($p);$core->getRankManager()->attach($p);}
$f=$core->getFactionManager()->state();$f->create('alice','Alpha',time());$f->adjustBalance('alice',1234);$f->death('alice',time());$core->getFactionManager()->flush();
$core->getRankManager()->setRank('Bob','booster');$sql->drain();
$core->getGameplayManager()->setCooldown($b,'EnderPearl',15);$core->getGameplayManager()->execute($a,'sotw',['on','2m']);$sql->drain();
$beforeFaction=$f->snapshot();$beforeProfiles=$store->collection('profiles');$beforeEvents=$store->collection('events');$beforeCombat=$store->collection('combat');
$logger=new LoggerState();$logger->create('offline','Offline',['world'=>'world','x'=>500,'y'=>64,'z'=>500],[],microtime(true));(new ReflectionProperty($core->getLoggerManager(),'state'))->setValue($core->getLoggerManager(),$logger);$loggerBefore=$logger->snapshot();
$listeners=count($server->listeners);$ids=[];foreach(['hologramService','prefixManager','factionManager','classManager','gameplayManager','combatManager','loggerManager','deliveryManager','rankManager','specialItemManager','worldRules'] as $key){$ids[$key]=spl_object_id(reloadProperty($core,$key));}
$config=[];foreach(\RyzeMCBE\HardCoreFactions\config\ConfigSnapshot::FILES as $name){$config[$name]=yaml_parse_file($folder.'/'.$name);}
$config['messages.yml']['command_no_permission']='&cRELOADED';
$config['hcf.yml']['combat-tag-seconds']=17;$config['hcf.yml']['logout-seconds']=9;$config['hcf.yml']['maximum-faction-members']=6;
$config['classes.yml']['classes']['bard']['max-energy']=80;
$config['gameplay.yml']['border-limit']=1500;
$config['crates.yml']['rewards-per-key']=2;
$config['enchants.yml']['implants']['interval-seconds']=3;
$config['conquest.yml']['capture-seconds']=45;
$config['airdrops.yml']['fall-ticks']=20;
$config['presentation.yml']['welcome-hologram']=['&aNEW HOLOGRAM'];
$config['ranks.yml']['booster']['prefix']='BOOSTER RELOADED ';
$config['prefixes.yml']['prefixes']=['reloaded'=>['text'=>'&c[Reloaded]','price'=>123]];
$config['prefixes.yml']['menu']['store']='reload.example';
$config['prefixes.yml']['menu']['lore']['locked']=['{prefix} {status} {price} {store}'];
$config['special-items.yml']['items']['stormbreaker']['lore']=['&bCharges {uses}'];
$config['special-items.yml']['menu']['title']='&dNEW MENU';$config['special-items.yml']['npc']['hologram']['lines']=['&dNEW NPC'];
$config['special-items.yml']['npc']['effects']=['emote'=>['interval-ticks'=>80],'particle'=>['interval-ticks'=>8]];
foreach($config as $name=>$data){file_put_contents($folder.'/'.$name,yaml_emit($data));}
$receipt=$core->getDeliveryManager()->queue('bob',[new Item('diamond')]);
$core->reloadConfiguration();
reloadCheck($core->isReady(),'recarga valida mantiene el nucleo disponible');
foreach($ids as $key=>$id){reloadCheck(spl_object_id(reloadProperty($core,$key))===$id,'recarga conserva manager y sesiones de '.$key);}
reloadCheck($core->getMessages()->get('command_no_permission')==='§cRELOADED','mensajes cambian en el mismo objeto compartido');
reloadCheck($f->snapshot()===$beforeFaction,'facciones, saldos y plazo DTR no se reinicializan');
reloadCheck($core->getRankManager()->getRank('Bob')==='booster' && $store->collection('profiles')===$beforeProfiles && $core->getRankManager()->getPrefix('Bob')==='BOOSTER RELOADED ','rangos actualizan definiciones sin perder asignaciones de jugadores');
reloadCheck($store->collection('events')===$beforeEvents && $store->collection('combat')===$beforeCombat,'eventos y plazos de combate activos permanecen intactos');
reloadCheck($logger->snapshot()===$loggerBefore,'Combat Loggers pendientes conservan su identidad y estado');
reloadCheck(isset($store->collection('deliveries')[$receipt]) && $core->getDeliveryManager()->pending($b),'outbox pendiente sobrevive a la recarga');
reloadCheck(reloadProperty($core->getClassManager(),'settings')['classes']['bard']['max-energy']===80,'ajustes de clases se recargan');
reloadCheck(reloadProperty(reloadProperty($core,'worldRules'),'settings')['border-limit']===1500 && reloadProperty($core->getGameplayManager(),'settings')['border-limit']===1500,'reglas del mundo y gameplay se actualizan juntos');
reloadCheck(reloadProperty($core->getCrateManager(),'settings')['rewards-per-key']===2,'crates recargan sus parametros sin reemplazar premios SQL');
reloadCheck(reloadProperty($core->getCustomEnchantmentManager(),'settings')['implants']['interval-seconds']===3,'encantamientos recargan sus parametros');
reloadCheck(reloadProperty($core->getConquestManager(),'rules')['capture-seconds']===45,'Conquest carga reglas para proximos eventos');
reloadCheck(reloadProperty($core->getAirDropManager(),'settings')['fall-ticks']===20,'AirDrop recarga configuracion para proximos despliegues');
reloadCheck(reloadProperty($core->getPrefixManager(),'definitions')['reloaded']['price']===123,'catalogo de prefijos se recarga en el gestor existente');
reloadCheck(array_keys(reloadProperty($core->getPrefixManager(),'definitions'))===['reloaded'],'recarga respeta el catalogo configurado sin restaurar prefijos predeterminados eliminados');
reloadCheck(reloadProperty($core->getPrefixManager(),'menu')['store']==='reload.example' &&
    reloadProperty($core->getPrefixManager(),'menu')['lore']['locked']===['{prefix} {status} {price} {store}'],'recarga aplica tienda y plantilla de lore en el mismo gestor');
reloadCheck(reloadProperty($core->getHologramManager(),'lines')===['&aNEW HOLOGRAM'],'holograma de bienvenida recarga sus lineas');
reloadCheck(reloadProperty($core->getAbilityManager(),'settings')['menu']['title']==='&dNEW MENU' && reloadProperty($core->getAbilityManager(),'settings')['hologram']['lines']===['&dNEW NPC'],'menu y holograma NPC se recargan juntos');
reloadCheck(reloadProperty($core->getAbilityManager(),'settings')['effects']['emote']['interval-ticks']===80&&reloadProperty($core->getAbilityManager(),'settings')['effects']['particle']['interval-ticks']===8,'hcf reload aplica intervalos nuevos del NPC');
reloadCheck($core->getSpecialItemManager()->create('stormbreaker')[0]->getLore()===['§bCharges 5'],'lores nuevos se aplican sin reiniciar');
$sql->drain();reloadCheck(!$core->getDeliveryManager()->pending($b) && count($b->getInventory()->getContents())===1,'confirmacion pendiente termina una vez tras recargar');
$config['messages.yml']['command_no_permission']='SHOULD NOT APPLY';file_put_contents($folder.'/messages.yml',yaml_emit($config['messages.yml']));
$tests=[['classes.yml',"classes: [\n",'classes.yml'],['hcf.yml',array_replace($config['hcf.yml'],['maximum-faction-members'=>0]),'DTR'],['special-items.yml',array_replace_recursive($config['special-items.yml'],['items'=>['stormbreaker'=>['item'=>'invalid_item']]]),'items.stormbreaker.item'],['ranks.yml',['default'=>['prefix'=>'','suffix'=>'','inherits'=>['default'],'permissions'=>[]]],'circular']];
$tests[]=['airdrops.yml',array_replace($config['airdrops.yml'],['clearance-blocks'=>1]),'airdrops.yml'];
$tests[]=['crates.yml',array_replace_recursive($config['crates.yml'],['effects'=>['interval-ticks'=>1]]),'effects.interval-ticks'];
$tests[]=['crates.yml',array_replace_recursive($config['crates.yml'],['effects'=>['max-points-per-tick'=>0]]),'effects.max-points-per-tick'];
$tests[]=['prefixes.yml',['prefixes'=>['invalid'=>['text'=>'[Invalid]','price'=>0]]],'prefixes.yml'];
$tests[]=['prefixes.yml',['menu'=>['states'=>['locked'=>"bad\nstate"]]],'menu.states.locked'];
$tests[]=['prefixes.yml',['menu'=>['confirmation'=>['equip'=>[123]]]],'menu.confirmation.equip'];
foreach([['emote',0],['emote',72001],['particle',1],['particle',1201],['particle',2.5]] as [$kind,$interval]){
    $tests[]=['special-items.yml',array_replace_recursive($config['special-items.yml'],['npc'=>['effects'=>[$kind=>['interval-ticks'=>$interval]]]]),'npc.effects.'.$kind.'.interval-ticks'];
}
foreach($tests as [$file,$data,$error]){
    file_put_contents($folder.'/'.$file,is_array($data)?yaml_emit($data):$data);$caught=false;
    try{$core->reloadConfiguration();}catch(Throwable $e){$caught=str_contains($e->getMessage(),$error);}
    reloadCheck($caught && $core->getMessages()->get('command_no_permission')==='§cRELOADED' && $core->isReady(),'error en '.$file.' rechaza toda la recarga y conserva configuracion previa');
    file_put_contents($folder.'/'.$file,yaml_emit($config[$file]));
}
$config['messages.yml']['command_no_permission']='&cRELOADED';file_put_contents($folder.'/messages.yml',yaml_emit($config['messages.yml']));
$core->dispatchHcfCommand($b,'hcf',['reload']);reloadCheck(str_contains(end($b->messages),'RELOADED'),'hcf reload rechaza jugadores sin permiso');
$core->dispatchHcfCommand($a,'hcf',['reload']);$sql->drain();reloadCheck(str_contains(end($a->messages),'13 archivos'),'hcf reload confirma la recarga completa al administrador');
reloadCheck(count($server->listeners)===$listeners,'recargar no duplica listeners');
$config['prefixes.yml']['prefixes']=['vip'=>['text'=>'[Permission]','price'=>null]];
file_put_contents($folder.'/prefixes.yml',yaml_emit($config['prefixes.yml']));$core->reloadConfiguration();
reloadCheck(array_keys(reloadProperty($core->getPrefixManager(),'definitions'))===['vip'] &&
    reloadProperty($core->getPrefixManager(),'definitions')['vip']['price']===null,'precio null sigue admitido y el catalogo no hereda los otros productos por defecto');
reloadCheck($sql->waitCalls===0,'recarga no espera transacciones SQLite');$server->players=[];$store->close();unlink($db);foreach(glob($folder.'/*') as $file){unlink($file);}rmdir($folder);
