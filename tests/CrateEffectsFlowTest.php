<?php
declare(strict_types=1);
require __DIR__.'/support/FlowBootstrap.php';require __DIR__.'/support/HologramDoubles.php';
use RyzeMCBE\HardCoreFactions\crate\CrateEffectDesign as Design;
use RyzeMCBE\HardCoreFactions\crate\CrateEffectRenderer;
use pocketmine\world\Position;

function crateFxCheck(bool $ok,string $label):void{if(!$ok){throw new RuntimeException($label);}echo 'OK: '.$label.PHP_EOL;}
$db=tempnam(sys_get_temp_dir(),'hcf-cratefx-');$folder=sys_get_temp_dir().'/hcf-cratefx-'.bin2hex(random_bytes(5));mkdir($folder);
[$core,$sql,$store,$server]=flowCore($db,$folder);$world=new HologramWorld('world');(new ReflectionProperty($server,'world'))->setValue($server,$world);
$admin=new HologramPlayer('Admin',$world);$other=new HologramPlayer('Other',$world);$far=new HologramPlayer('Far',$world);$far->x=700;
$server->players=['Admin'=>$admin,'Other'=>$other,'Far'=>$far];$server->ops=['Admin'=>true];
$manager=$core->getCrateManager();$records=new ReflectionProperty($manager,'crates');
$record=['name'=>'Test','format'=>'Test','color'=>'&6','menu'=>'CHEST','rewards'=>1,'entries'=>[],'position'=>null,'version'=>'initial','effect'=>'FLAME'];$records->setValue($manager,['test'=>$record]);
$manager->execute($admin,'crate',['place','test']);$manager->breakBlock($admin,new Position(500,64,500,$world));$sql->drain();$writes=$sql->writes;
$server->tick=0;$manager->tickEffects();$frame=$world->effects;
crateFxCheck(count($frame)===8 && $frame[0]['players']===[$admin,$other],'efecto Java se muestra solo a espectadores cercanos del mundo y chunk correctos');
$manager->tickEffects();$server->tick=1;$manager->tickEffects();crateFxCheck(count($world->effects)===8,'ni llamadas repetidas ni ticks intermedios duplican la emision');
$server->tick=4;$manager->tickEffects();crateFxCheck(count($world->effects)===16 && $frame[0]['position']!=$world->effects[8]['position'] && $sql->writes===$writes,'las crates animan a cuatro ticks sin escrituras SQL');
$admin->received['31:31']=false;$other->received['31:31']=false;$world->effects=[];$server->tick+=4;$manager->tickEffects();crateFxCheck($world->effects===[],'sin espectadores con el chunk recibido no genera particulas');
$admin->received['31:31']=true;$world->unloadedChunks['31:31']=true;$server->tick+=4;$manager->tickEffects();crateFxCheck($world->effects===[],'no carga chunks para reproducir una animacion');unset($world->unloadedChunks['31:31']);
$admin->world=new HologramWorld('Nether');$server->tick+=4;$manager->tickEffects();crateFxCheck($world->effects===[],'otro mundo en las mismas coordenadas no recibe el efecto');$admin->world=$world;
foreach(array_slice(Design::EFFECTS,1) as $name){
    $manager->execute($admin,'crate',['edit','effect','TEST',strtolower($name)]);$sql->drain();$world->effects=[];$server->tick+=4;$manager->tickEffects();
    crateFxCheck($manager->definitions()['test']['effect']===$name && count($world->effects)>=8 && count($world->effects)<=24,$name.' se selecciona, persiste y representa por el comando de crate');
}
$manager->execute($admin,'crate',['effects']);$listed=implode('\n',$admin->messages);
crateFxCheck(count(array_filter(Design::EFFECTS,static fn($name)=>str_contains($listed,$name)))===57,'crate effects muestra todo el catalogo y NONE');
$before=$manager->definitions();$manager->execute($other,'crate',['edit','effect','test','NONE']);$manager->execute($admin,'crate',['edit','effect','test','INVALID']);
crateFxCheck($manager->definitions()===$before,'permisos y nombres invalidos no modifican el efecto');
$manager->execute($admin,'crate',['edit','effect','test','NONE']);$sql->drain();$world->effects=[];$server->tick+=4;$manager->tickEffects();crateFxCheck($world->effects===[],'NONE detiene la animacion');
$renderer=new CrateEffectRenderer($core);$renderer->configure(['max-points-per-crate'=>8,'max-points-per-tick'=>16,'view-distance'=>128]);$busy=[];
for($i=0;$i<40;++$i){$busy[(string)$i]=[...$record,'effect'=>'RAINBOW_HELIX','position'=>['world'=>'world','x'=>500+$i*3,'y'=>64,'z'=>500]];}
$seen=[];$writes=$sql->writes;
for($frame=0;$frame<20;++$frame){$world->effects=[];$server->tick+=4;$renderer->tick($busy);crateFxCheck(count($world->effects)===16,'el presupuesto global limita la emision cargada '.$frame);
    foreach($world->effects as $e){$seen[(int)floor(($e['position']->x-499)/3)]=true;}
}
crateFxCheck(count($seen)===40 && $sql->writes===$writes,'el presupuesto alterna las cuarenta crates sin hambre ni escrituras SQL');
$renderer->configure(['enabled'=>false]);$world->effects=[];$server->tick+=4;$renderer->tick($busy);crateFxCheck($world->effects===[],'la configuracion permite desactivar todas las animaciones sin borrar selecciones');
$caught=false;try{$renderer->configure('invalid');}catch(DomainException){$caught=true;}crateFxCheck($caught,'un mapa de efectos invalido se rechaza sin sustituir configuracion');
$renderer->configure([]);$ready=new ReflectionProperty($core,'ready');$ready->setValue($core,false);$server->tick+=4;$renderer->tick($busy);crateFxCheck($world->effects===[],'un nucleo no disponible no reproduce efectos');$ready->setValue($core,true);
$renderer->shutdown();$world->effects=[];$server->tick+=4;$renderer->tick($busy);crateFxCheck($world->effects===[],'shutdown detiene las particulas y libera la cache');
$manager->execute($admin,'crate',['edit','effect','test','TORNADO']);$sql->drain();$server->players=[];$store->close();
[$core,$sql,$store,$server]=flowCore($db,$folder);$world=new HologramWorld('world');(new ReflectionProperty($server,'world'))->setValue($server,$world);$admin=new HologramPlayer('Admin',$world);$server->players=['Admin'=>$admin];$server->ops=['Admin'=>true];$manager=$core->getCrateManager();
$manager->tickEffects();crateFxCheck($manager->definitions()['test']['effect']==='TORNADO' && count($world->effects)===20,'reiniciar SQLite restaura la seleccion y la animacion sin volver a colocar');
$manager->execute($admin,'crate',['remove','test']);$world->effects=[];$server->tick+=4;$manager->tickEffects();crateFxCheck($world->effects===[] && $manager->definitions()['test']['position']===null,'remove por nombre detiene inmediatamente la animacion');
$manager->shutdown();$server->players=[];$sql->drain();$store->close();unlink($db);foreach(glob($folder.'/*') as $f){unlink($f);}rmdir($folder);
