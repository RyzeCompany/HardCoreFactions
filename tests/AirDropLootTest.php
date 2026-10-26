<?php
declare(strict_types=1);
require_once __DIR__.'/support/FlowBootstrap.php';
use RyzeMCBE\HardCoreFactions\airdrop\AirDropLoot as Loot;
use pocketmine\item\Item;
function lootCheck(bool $ok,string $label):void{if(!$ok){throw new RuntimeException($label);}echo 'OK: '.$label.PHP_EOL;}
foreach(['0'=>0,'100'=>100,'50'=>50] as $raw=>$want){lootCheck(Loot::percentage((string)$raw)===$want,'porcentaje valido '.$raw);}
foreach(['-1','101','1.5','1e2','999999',''] as $raw){$caught=false;try{Loot::percentage($raw);}catch(DomainException){$caught=true;}lootCheck($caught,'porcentaje invalido '.$raw);}
$plain=(new Item('emerald'))->setCount(7)->setLore(['Default chance']);
$plain->getNamedTag()->setString(Loot::COMMANDS,'["say default"]')->setString('private-test','preserved');
$defaults=Loot::entries([12=>$plain]);$restored=Loot::editor($defaults)[12];
lootCheck($defaults[12]['chance']===100&&$restored->getNamedTag()->getInt(Loot::CHANCE)===100,'objeto sin chance se guarda y reabre con 100% en su mismo espacio');
lootCheck($restored->getCount()===7&&$restored->getLore()===$plain->getLore()&&$restored->getNamedTag()->getString('private-test')==='preserved'&&Loot::commands($restored)===['say default'],
    'chance predeterminada conserva cantidad, lore, NBT privado y comandos');
lootCheck($plain->getNamedTag()->getInt(Loot::CHANCE,-1)===-1&&Loot::entries(Loot::editor($defaults))===$defaults,'normalizacion no modifica el objeto original y conserva el valor al volver a guardar');
foreach([0,25,100] as $chance){$configured=clone $plain;$configured->getNamedTag()->setInt(Loot::CHANCE,$chance);
    lootCheck(Loot::entries([$configured])[0]['chance']===$chance,'chance explicita '.$chance.'% no se reemplaza por el valor predeterminado');}
foreach([-1,101] as $chance){$invalid=clone $plain;$invalid->getNamedTag()->setInt(Loot::CHANCE,$chance);$caught=false;
    try{Loot::entries([$invalid]);}catch(DomainException $e){$caught=$e->getMessage()==='airdrop_loot_chance_missing';}
    lootCheck($caught,'chance explicita fuera de rango '.$chance.' se rechaza');}
$item=(new Item('diamond'))->setCount(3);$item->getNamedTag()->setInt(Loot::CHANCE,100)->setString(Loot::COMMANDS,'["say winner"]');
$entries=Loot::entries([$item]);$one=Loot::draw($entries,static fn($a,$b)=>$b);
lootCheck(count($one['items'])===1&&$one['commands']===['say winner'],'un solo premio elegible entrega un objeto y datos de comando sin ejecutar nada');
$prize=\RyzeMCBE\HardCoreFactions\item\ItemCodec::decode($one['items'][0]);
lootCheck($prize->getCount()===3&&$prize->getNamedTag()->getInt(Loot::CHANCE,-1)===-1,'premio conserva cantidad y retira metadatos de edicion');
$none=clone $item;$none->getNamedTag()->setInt(Loot::CHANCE,0);$zero=Loot::entries([$none]);
foreach([[], $zero] as $table){$caught=false;try{Loot::draw($table);}catch(DomainException $e){$caught=$e->getMessage()==='airdrop_loot_empty';}lootCheck($caught,'tabla vacia o 0% termina sin recursion');}
$many=[];for($n=0;$n<54;++$n){$many[$n]=clone $item;}$many=Loot::entries($many);$draw=Loot::draw($many,static fn($a,$b)=>$a);
lootCheck(count($draw['items'])===9,'el sorteo conserva el limite de nueve premios');
$mixed=[0=>$entries[0],1=>$zero[0],2=>['item'=>$entries[0]['item'],'chance'=>25,'commands'=>[]]];
$draw=Loot::draw($mixed,static fn($a,$b)=>$b);lootCheck(count($draw['items'])===1,'umbral compartido alto excluye 0% y entradas inferiores');
$round=Loot::entries(Loot::editor($entries));lootCheck($round===$entries,'editor conserva item, porcentaje y comandos');
[$give,$take]=Loot::movement([(new Item('gold'))->setCount(64),(new Item('gold'))->setCount(64)],[(new Item('diamond'))->setCount(3)]);
lootCheck(count($give)===2&&count($take)===1&&$take[0]->kind==='diamond','movimiento agrega cantidades y separa retiro de deposito');
$cfg=yaml_parse_file(__DIR__.'/../resources/airdrops.yml');\RyzeMCBE\HardCoreFactions\airdrop\AirDropConfig::validate($cfg);lootCheck(true,'configuracion predeterminada valida');
foreach(['fall-height'=>0,'clearance-blocks'=>1,'minimum-spawn-distance'=>-1,'fall-ticks'=>1.2] as $key=>$bad){$caught=false;try{\RyzeMCBE\HardCoreFactions\airdrop\AirDropConfig::validate(array_replace($cfg,[$key=>$bad]));}catch(RuntimeException){$caught=true;}lootCheck($caught,'configuracion rechaza '.$key.' invalido');}
foreach(['///',"say bad\nline",''] as $bad){$caught=false;try{Loot::command($bad);}catch(DomainException){$caught=true;}lootCheck($caught,'comando vacio o multilinea rechazado');}
$bad=clone $item;$bad->getNamedTag()->setString(Loot::COMMANDS,'invalid');$caught=false;try{Loot::commands($bad);}catch(DomainException){$caught=true;}lootCheck($caught,'NBT de comandos invalido produce error de validacion');
