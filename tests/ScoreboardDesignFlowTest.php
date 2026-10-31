<?php
declare(strict_types=1);
require __DIR__.'/support/FlowBootstrap.php';
require __DIR__.'/support/ClassDoubles.php';
require __DIR__.'/support/PresentationDoubles.php';

use pocketmine\player\Player;
use pocketmine\world\Position;
use pocketmine\world\World;
use RyzeMCBE\HardCoreFactions\presentation\ScoreboardConfig;
use RyzeMCBE\HardCoreFactions\presentation\ScoreRows;

function boardCheck(bool $ok,string $label):void{if(!$ok){throw new RuntimeException($label);}echo 'OK: '.$label.PHP_EOL;}
$defaults=yaml_parse_file(__DIR__.'/../resources/presentation.yml')['scoreboard'];
$legacy=['title'=>'&l&6HCF&r &7[8-Man]','header'=>['&7&7 '],'footer'=>['&7&o ','&7 greekmc.net','&7 '],
    'CombatTag'=>'&c&lCombatTag&r&7: &c{time} ','Claim'=>'&aMi territorio: {claim}'];
$upgraded=ScoreboardConfig::prepare($legacy,$defaults,true);
boardCheck($upgraded['title']==='&l&5LegendsMC&r &7[&cEvil&7]' && $upgraded['header']===[''] && $upgraded['footer']===['&7','&7play.legendsmc.site'],'los defaults antiguos reciben titulo, marco y pie de HCF Java');
boardCheck($upgraded['Claim']==='&aMi territorio: {claim}' && $upgraded['CombatTag']==='&cCombat: &f{time}','la migracion conserva textos personalizados y actualiza solo los defaults reconocidos');
boardCheck(ScoreboardConfig::prepare($upgraded,$defaults,true)===$upgraded,'la migracion de scoreboard es idempotente');
$custom=[...$legacy,'title'=>'&bMi servidor','header'=>[],'footer'=>['&aexample.test']];
$custom=ScoreboardConfig::prepare($custom,$defaults,true);
boardCheck($custom['title']==='&bMi servidor' && $custom['header']===[] && $custom['footer']===['&aexample.test'],'titulo, pie y marco personalizados se conservan incluso si estan vacios');
foreach([[0,'00:00'],[0.1,'00:01'],[59,'00:59'],[60,'01:00'],[3600,'1:00:00'],[90061,'25:01:01']] as [$seconds,$expected]){boardCheck(ScoreRows::timer($seconds)===$expected,'reloj Java '.$seconds.' = '.$expected);}
foreach(['&6| &6Claim: §cEnemy','§6│ &6Claim: §cEnemy','&6Claim: §cEnemy'] as $line){
    $styled=ScoreRows::styled($line,'b','&5','{accent}&l|&r ');
    boardCheck(substr_count($styled,'|')===1 && str_contains($styled,'§bClaim') && str_contains($styled,'§cEnemy'),'prefijo unico y color personal conservan el color del territorio');
}
boardCheck(ScoreRows::styled('&7  ','default','&5','{accent}&l|&r ')==='','una linea vacia no crea un separador de contenido');
$sections=[['id'=>'conquest','lines'=>['Conquest','Red','Blue','Green','Yellow'],'minimum'=>5,'compact'=>['Conquest']],['id'=>'combat','lines'=>['Combat']],['id'=>'class','lines'=>['Class','Energy'],'minimum'=>2,'compact'=>['Class compact']]];
$selected=ScoreRows::sections($sections,$defaults['sections'],3);
boardCheck($selected===['Combat','Class','Energy'],'las prioridades reservan combate y clase antes que los detalles del evento');
$selected=ScoreRows::sections($sections,$defaults['sections'],4);
boardCheck($selected===['Combat','Class','Energy','Conquest'],'Conquest se compacta sin mostrar solo algunas zonas');

$db=tempnam(sys_get_temp_dir(),'hcf-board-design-');$folder=sys_get_temp_dir().'/hcf-board-design-'.bin2hex(random_bytes(5));mkdir($folder);
[$core,$sql,$store,$server,$world]=flowCore($db,$folder);
$a=new Player('Alice',$world);$b=new Player('Bob',$world);$server->players=['Alice'=>$a,'Bob'=>$b];$server->ops=['Alice'=>true];
foreach([$a,$b] as $p){$core->getFactionManager()->observe($p);$core->getCombatManager()->connect($p);$core->getLoggerManager()->joined($p);}
$board=(new ReflectionProperty($core,'presentationManager'))->getValue($core);$content=new ReflectionMethod($board,'content');$boards=new ReflectionProperty($board,'boards');
$board->scheduledTick(1);boardCheck($boards->getValue($board)===[],'el actualizador no ejecuta la scoreboard antes de su intervalo');
$board->scheduledTick(5);$idle=$boards->getValue($board)['alice'];
boardCheck($board->updatePeriod()===5 && count($idle['lines'])===4 && str_contains($idle['lines'][1],'|') && str_contains($idle['lines'][1],'Claim') && !str_contains($idle['lines'][0],'|') && !str_contains($idle['lines'][3],'|'),'sidebar inactiva conserva solo Claim y marco sin prefijos en decoracion o pie');
$sent=count($a->getNetworkSession()->sent);$board->scheduledTick(10);
boardCheck(count($a->getNetworkSession()->sent)===$sent,'refrescar a cinco ticks no reenvia filas que no cambiaron');
$state=$core->getFactionManager()->state();$state->adjustBalance('alice',12345);$core->getStatsManager()->recordDeath('bob','alice');$core->getStatsManager()->recordDeath('alice',null);
$point=static fn(string $world,int $x,int $z):array=>['world'=>$world,'x'=>$x,'y'=>64,'z'=>$z];
$state->administrativeClaim('Spawn',$point('world',0,0),$point('world',10,10),true);$a->teleport(new Position(5,64,5,$world));
$rows=$content->invoke($board,$a);$text=implode('\n',$rows);
boardCheck(count($rows)===4 && str_contains($text,'$12,345') && str_contains($text,'Kills: §f1') && str_contains($text,'Muertes: §f1'),'Spawn muestra saldo, kills y muertes reales junto al Claim');
$a->world=new World('Nether');$text=implode('\n',$content->invoke($board,$a));
boardCheck(!str_contains($text,'Balance') && !str_contains($text,'Kills'),'coordenadas iguales en otro mundo no heredan las estadisticas de Spawn');
$a->world=$world;$a->teleport(new Position(500,64,500,$world));$state->administrativeClaim('Outpost',$point('world',495,495),$point('world',505,505),true);
boardCheck(!str_contains(implode('\n',$content->invoke($board,$a)),'Balance'),'otras zonas administrativas no muestran las estadisticas exclusivas de Spawn');
$state->create('alice','Alpha',time());$state->administrativeUnclaim('Outpost');
boardCheck(!str_contains(implode('\n',$content->invoke($board,$a)),'DTR'),'la faccion propia no agrega un bloque permanente');
$game=$core->getGameplayManager();$core->getCombatManager()->state()->tag('alice','bob',time());$game->setCooldown($a,'EnderPearl',15);
foreach(['Apple','Gapple','SpecialItem','AntiTrapperTarget'] as $key){$game->setCooldown($a,$key,30);}
foreach(['stormbreaker','ninjashear','potioncounter','eggports'] as $key){$game->setCooldown($a,'Special:'.$key,30);}
$rows=$content->invoke($board,$a);
boardCheck(str_contains($rows[0],'Claim') && str_contains($rows[1],'Combat') && str_contains($rows[2],'Ender Pearl') && count($rows)<=12,'Claim, combate y perla conservan prioridad con muchos temporizadores activos');
$core->getPreferenceManager()->set($a,'cooldown:SpecialItem',false);$rows=$content->invoke($board,$a);
boardCheck(!str_contains(implode('\n',$rows),'Ability Global') && $game->cooldown($a,'SpecialItem')>0,'ocultar un contador libera su fila sin borrar el cooldown');
$settings=yaml_parse_file($folder.'/presentation.yml');$settings['scoreboard']['update-period']=2;$settings['scoreboard']['title']='&dRecargado';file_put_contents($folder.'/presentation.yml',yaml_emit($settings));
$tasks=count($core->getScheduler()->tasks);$core->dispatchHcfCommand($a,'scoreboard',['reload']);$sql->drain();
boardCheck($board->updatePeriod()===2 && count($core->getScheduler()->tasks)===$tasks,'scoreboard reload cambia el intervalo sin crear actualizadores duplicados');
$active=(new ReflectionProperty($board,'settings'))->getValue($board);
foreach([['update-period',0],['title',"una\ndos"],['sections',['combat'=>['enabled'=>true,'priority'=>10,'max-lines'=>0]]]] as [$key,$value]){
    $invalid=$settings;$invalid['scoreboard'][$key]=$value;file_put_contents($folder.'/presentation.yml',yaml_emit($invalid));$caught=false;
    try{$core->reloadConfiguration();}catch(Throwable $e){$caught=true;}
    boardCheck($caught && (new ReflectionProperty($board,'settings'))->getValue($board)===$active && $core->isReady(),'una configuracion de scoreboard invalida conserva la presentacion activa');
}
$core->getPreferenceManager()->set($a,'scoreboard',false);$board->tick();
boardCheck(!isset($boards->getValue($board)['alice']) && isset($boards->getValue($board)['bob']),'ocultar la scoreboard retira solo el objetivo del jugador');
$server->players=[];$sql->drain();$store->close();unlink($db);foreach(glob($folder.'/*') as $f){unlink($f);}rmdir($folder);
