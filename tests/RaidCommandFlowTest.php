<?php
declare(strict_types=1);
require_once __DIR__ . '/support/FlowBootstrap.php';
use pocketmine\player\Player;
use RyzeMCBE\HardCoreFactions\faction\FactionState;
function raidCheck(bool $ok, string $label) : void{if(!$ok){throw new RuntimeException($label);} echo 'OK: '.$label.PHP_EOL;}
$db=tempnam(sys_get_temp_dir(),'hcf-raid-');$folder=sys_get_temp_dir().'/hcf-raid-'.bin2hex(random_bytes(5));mkdir($folder);
[$core,$sql,$store,$server,$world]=flowCore($db,$folder);
$a=new Player('Alice',$world);$b=new Player('Bob',$world);$server->players=['Alice'=>$a,'Bob'=>$b];
foreach($server->players as $p){$core->getFactionManager()->observe($p);}
$f=$core->getFactionManager()->state();$f->create('alice','Alpha',time());$f->invite('alice','bob',time());$f->join('bob','Alpha',time());
$f->setFactionBalance('Alpha',2000);$f->claim('alice',['world'=>'world','x'=>500,'y'=>64,'z'=>500],['world'=>'world','x'=>510,'y'=>64,'z'=>510]);
$commands=(new ReflectionProperty($core,'factionCommands'))->getValue($core);
foreach([-1.0,-0.0,0.0] as $dtr){
    $f->setDtr('Alpha',$dtr);$claim=$f->claimFor('alpha');
    foreach([[$a,'disband'],[$b,'leave'],[$a,'unclaim']] as [$p,$command]){
        $commands->execute($p,[$command]);
        raidCheck($f->getFactionId('alice')==='alpha' && $f->getFactionId('bob')==='alpha' && $f->claimFor('alpha')===$claim && $f->info('Alpha',time())['raidable'],
            $command.' conserva miembros, DTR y base raidable con DTR '.(string)$dtr);
    }
    $copy=new FactionState($f->snapshot());
    try{$copy->create('alice','NewBase',time());throw new LogicException('Raid bypass');}catch(DomainException){raidCheck(true,'no se puede recrear otra faccion para eludir el raid');}
}
$a->permission=true;$commands->execute($a,['forceleave','Bob']);raidCheck($f->getFactionId('bob')===null,'forceleave administrativo conserva su excepcion');
$commands->execute($a,['forcedisband','Alpha']);raidCheck($f->getFactionId('alice')===null && $f->regionAt('world',505,505)===null,'forcedisband administrativo puede retirar una faccion raidable');
$f->create('alice','Bravo',time());$f->invite('alice','bob',time());$f->join('bob','Bravo',time());$commands->execute($b,['leave']);
raidCheck($f->getFactionId('bob')===null,'abandono normal sigue funcionando con DTR positivo');
$commands->execute($a,['disband']);raidCheck($f->getFactionId('alice')===null,'disolucion normal sigue funcionando con DTR positivo');
$sql->drain();$server->players=[];$store->close();unlink($db);foreach(glob($folder.'/*') as $file){unlink($file);}rmdir($folder);
