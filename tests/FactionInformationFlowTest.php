<?php
declare(strict_types=1);
require_once __DIR__ . '/support/FlowBootstrap.php';

use pocketmine\command\CommandSender;
use pocketmine\player\Player;
use RyzeMCBE\HardCoreFactions\Messages;

function whoCheck(bool $ok, string $label) : void{
    if(!$ok){throw new RuntimeException($label);} echo 'OK: '.$label.PHP_EOL;
}
function whoPlain(string $text) : string{return preg_replace('/§./u', '', $text);}

$db=tempnam(sys_get_temp_dir(),'hcf-who-');
$folder=sys_get_temp_dir().'/hcf-who-'.bin2hex(random_bytes(5));mkdir($folder);
$legacy='&r&7-----------------------------------%n%&9{factionName} &7[{players}&e/&7{maxPlayers}]&r &3- &eHQ: &7{home}%n% &6Leader&f: &a{leader}%n% &6Co-Leader&f: &7{co_leader}%n% &6Faction Members&f:&r &7{onlinePlayers}%n% &6Balance&f: &9{balance}$%n% &6Points&f: &c{points}%n% &6Koth Captures&f: &9{kothCaptures}%n% &6Time Until Regen&f: &a{timeRegen}%n% &6Deaths until Raidable&f: &a{dtr}%n%&r&7-----------------------------------';
$oldConfig=yaml_emit(["faction_information"=>$legacy,"player_join_server"=>"CUSTOM JOIN"]);
file_put_contents($folder."/messages.yml",$oldConfig);
[$core,$sql,$store,$server,$world]=flowCore($db,$folder);
whoCheck(file_get_contents($folder."/messages.yml")===$oldConfig && $core->getMessages()->get("player_join_server")==="CUSTOM JOIN","formato antiguo se actualiza en memoria sin reescribir el archivo ni otros mensajes");
$players=[];
foreach(['Mykoss','Alex','Dani','Steve','Luna','Other'] as $name){
    $p=new Player($name,$world);$players[strtolower($name)]=$p;$core->getFactionManager()->observe($p);
}
$server->players=$players;$state=$core->getFactionManager()->state();
$state->create('mykoss','Ryze',time());
foreach(['alex','dani','steve','luna'] as $id){$state->invite('mykoss',$id,time());$state->join($id,'Ryze',time());}
$state->setCoLeader('mykoss','alex',true);
foreach(['mykoss'=>5,'alex'=>2,'dani'=>3,'steve'=>2] as $id=>$kills){
    for($i=0;$i<$kills;++$i){$core->getStatsManager()->recordDeath('other',$id);}
}
$state->addPoints('mykoss',0,true);$state->addPoints('mykoss',0,true);$state->setPoints('Ryze',150);
$state->setFactionBalance('Ryze',5000);
$state->claim('mykoss',['world'=>'world','x'=>500,'y'=>64,'z'=>500],['world'=>'world','x'=>510,'y'=>64,'z'=>510]);
$state->setHome('mykoss',['world'=>'world','x'=>505,'y'=>64,'z'=>505]);
$state->setFactionBalance('Ryze',2500);$state->setDtr('Ryze',3.5);
$players['alex']->connected=false;$players['luna']->connected=false;$sql->drain();
$commands=(new ReflectionProperty($core,'factionCommands'))->getValue($core);
$show=function(array $args=['who']) use($commands,$players) : string{
    $commands->execute($players['mykoss'],$args);return end($players['mykoss']->messages);
};
$raw=$show();$text=whoPlain($raw);
whoCheck(str_starts_with($text,'Ryze [3/5] | Home: 505, 64, 505'),'cabecera muestra conectados, miembros totales y Home real');
whoCheck(str_contains($text,'Leader: [+] Mykoss [5]'),'lider conserva sus kills y estado online');
whoCheck(str_contains($text,'Co-Leader: [-] Alex [2]'),'co-lider desconectado se identifica sin perder kills');
whoCheck(str_contains($text,'Members: [+] Dani [3], [+] Steve [2], [-] Luna [0]'),'fila de miembros excluye rangos superiores');
foreach(['Mykoss','Alex','Dani','Steve','Luna'] as $name){whoCheck(substr_count($text,$name)===1,'cada jugador aparece una vez: '.$name);}
whoCheck(!str_contains($text,'Other'),'jugadores externos no aparecen en la ficha');
whoCheck(str_contains($text,'Kills: 12 | KOTHs: 2 | Points: 150'),'estadisticas agrupadas usan datos reales');
whoCheck(str_contains($text,'Balance: $2,500'),'balance usa separador de miles');
whoCheck(str_contains($text,'DTR: 3.50/5.00 [■■■■■■■□□□] | Raidable: No'),'DTR parcial muestra proporcion y estado raidable');
whoCheck(str_contains($raw,'§9Ryze') && str_contains($raw,'§6Leader§f:') && str_contains($raw,'§a[+] Mykoss') && str_contains($raw,'§7[-] Alex'),'se conservan los colores del nucleo');
whoCheck(!str_contains($text,'Regen:') && preg_match('/\{[A-Za-z_]+\}/',$text)===0,'sin recuperacion no aparece Regen ni placeholders');
foreach(['info','show','i','who'] as $alias){whoCheck(whoPlain($show([$alias,'Ryze']))===$text,'alias '.$alias.' comparte la ficha');}
whoCheck(whoPlain($show(['who','Dani']))===$text,'busqueda por jugador resuelve su faccion');
$console=new class implements CommandSender{
    public array $messages=[];
    public function sendMessage(string $text) : void{$this->messages[]=$text;}
    public function hasPermission(string $permission) : bool{return true;}
};
$commands->execute($console,['who','Ryze']);
whoCheck(whoPlain(end($console->messages))===$text,'consola puede consultar la misma ficha');
foreach([5.0=>'■■■■■■■■■■',0.0=>'□□□□□□□□□□',-1.0=>'□□□□□□□□□□'] as $dtr=>$bar){
    $state->setDtr('Ryze',(float)$dtr);$result=whoPlain($show());
    whoCheck(str_contains($result,'['.$bar.']') && str_contains($result,'Raidable: '.($dtr<=0?'Yes':'No')),'barra limitada y raidable correctos con DTR '.$dtr);
}
$state->setDtr('Ryze',5);$state->death('mykoss',time());$active=whoPlain($show());
whoCheck(preg_match('/\nRegen: (29|30):[0-5][0-9]/',$active)===1,'muerte activa la linea Regen con el plazo restante');
$state->resetDtr(true,time());
whoCheck(!str_contains(whoPlain($show()),'Regen:'),'DTR completo retira la linea Regen');
$state->setDtr('Ryze',3);$state->resetDtr(false,time());
whoCheck(!str_contains(whoPlain($show()),'Regen:'),'DTR congelado tampoco muestra un contador falso');

// Long lists wrap at whole player boundaries, including several co-leaders.
foreach(['alex','dani','steve','luna'] as $id){$state->observe($id,'LongMember'.ucfirst($id));}
$state->setCoLeader('mykoss','dani',true);$state->setCoLeader('mykoss','steve',true);
$long=whoPlain($show());
whoCheck(str_contains($long,"\n  ") && str_contains($long,'LongMemberSteve'),'listas largas continuan en otra linea');
foreach(explode("\n",$long) as $line){
    if(str_starts_with($line,'Co-Leader:') || str_starts_with($line,'Members:') || str_starts_with($line,'  ')){
        whoCheck(mb_strlen($line,'UTF-8')<=60,'fila de integrantes respeta el ancho visible sin cortar nombres');
    }
}
foreach(['LongMemberAlex','LongMemberDani','LongMemberSteve','LongMemberLuna'] as $name){whoCheck(substr_count($long,$name)===1,'ajuste de linea conserva completo y unico a '.$name);}
$state->create('other','Solo',time());$solo=whoPlain($show(['who','Solo']));
whoCheck(str_contains($solo,'Co-Leader: None') && str_contains($solo,'Members: None') && str_contains($solo,'Home: '.whoPlain($core->getMessages()->get('faction_home_unset'))),'faccion de un integrante muestra filas vacias y Home ausente');

// User overrides and old placeholders remain usable, including custom member colours.
$custom=['faction_information'=>'CUSTOM {home} | {balance} | {onlinePlayers} | {co_leader} | {dtr}/{maxDtr} | {homeWorld}',
    'faction_information_member_online'=>'&dON {playerName} ({kills})',
    'faction_information_co_leaders'=>'&bTeam: {members} END'];
file_put_contents($folder.'/messages.yml',yaml_emit($custom));
$messages=new Messages($core);(new ReflectionProperty($commands,'messages'))->setValue($commands,$messages);
$customResult=$show();
whoCheck(str_starts_with($customResult,'CUSTOM X: 505 Y: 64 Z: 505 | 2500 |') && str_contains($customResult,'§dON Mykoss (5)') && str_contains($customResult,'world'),'plantilla personalizada y placeholders anteriores se conservan');
whoCheck(preg_match('/\{[A-Za-z_]+\}/',$customResult)===0,'campos anteriores siguen resolviendose en plantillas personalizadas');
$custom['faction_information']='{coLeaderRows}';file_put_contents($folder.'/messages.yml',yaml_emit($custom));
(new ReflectionProperty($commands,'messages'))->setValue($commands,new Messages($core));
whoCheck(str_starts_with($show(),'§bTeam: ') && str_contains($show(),' END'),'filas personalizadas conservan su prefijo y sufijo al ajustar lineas');
whoCheck($sql->waitCalls===0,'consultar la ficha no espera SQLite');
$server->players=[];$sql->drain();$store->close();unlink($db);
foreach(glob($folder.'/*') as $file){unlink($file);}rmdir($folder);
