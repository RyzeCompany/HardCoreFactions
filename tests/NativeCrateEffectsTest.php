<?php
declare(strict_types=1);
$native=getenv('POCKETMINE_NATIVE_PHAR');if(!$native || !is_file($native)){echo "SKIP: set POCKETMINE_NATIVE_PHAR.\n";exit;}
require 'phar://'.$native.'/vendor/autoload.php';
spl_autoload_register(static function(string $class):void{$p=__DIR__.'/../src/'.str_replace('\\','/',$class).'.php';if(is_file($p)){require_once $p;}},true,true);

use RyzeMCBE\HardCoreFactions\crate\CrateEffectDesign as Design;
use RyzeMCBE\HardCoreFactions\npc\NpcEffectRegistry as Npc;
use pocketmine\network\mcpe\protocol\LevelEventPacket;
use pocketmine\network\mcpe\convert\TypeConverter;
use pocketmine\world\particle\ProtocolParticle;
use pocketmine\world\particle\BlockParticle;
use pocketmine\world\particle\ItemParticle;

function fxCheck(bool $ok,string $label):void{if(!$ok){throw new RuntimeException($label);}echo 'OK: '.$label.PHP_EOL;}
$reference=json_decode(file_get_contents(__DIR__.'/fixtures/hcf-java-effects.json'),true,512,JSON_THROW_ON_ERROR);
fxCheck($reference['crate_effects']===['NONE',...Design::LEGACY] && count(Design::EXTRA)===48 && count(array_unique(Design::EFFECTS))===57,'conserva los ocho efectos Java y suma 48 presets diferentes, ademas de NONE');
fxCheck($reference['npc_particles']===Npc::particles(),'los 26 nombres de particulas NPC coinciden exactamente con Java');
$emotes=array_keys($reference['npc_emotes']);$registered=array_slice(Npc::emotes(),1);sort($emotes);sort($registered);
fxCheck($emotes===$registered,'los 21 emotes de Java estan disponibles sin nombres inventados');
foreach($reference['npc_emotes'] as $name=>$id){fxCheck(Npc::emoteId($name)===$id,'UUID de Java conservado para '.$name);}
$converter=TypeConverter::getInstance();
foreach(array_slice(Design::EFFECTS,1) as $name){
    $valid=true;
    foreach([0,4,37,79,120,159,PHP_INT_MAX-1] as $tick){
        $points=Design::points($name,$tick);$valid=$valid && count($points)>=8 && count($points)<=24;
        foreach($points as $p){$valid=$valid && is_finite($p->x) && is_finite($p->y) && is_finite($p->z) && abs($p->x)<=1.6 && abs($p->z)<=1.6 && $p->y>=0 && $p->y<=2.5;}
        fxCheck(count(Design::sample($points,8))===8,'limite de ocho puntos preserva '.$name.' en tick '.$tick);
    }
    fxCheck($valid && Design::points($name,0)!=Design::points($name,37),'animacion '.$name.' cambia con el tiempo y permanece junto a la crate');
    foreach(Design::palette($name) as $particleName){
        $particle=Design::particle($particleName,37);
        if($particle instanceof ProtocolParticle){$particle->setProtocolId($converter->getProtocolId());}
        elseif($particle instanceof BlockParticle){$particle->setBlockTranslator($converter->getBlockTranslator());}
        elseif($particle instanceof ItemParticle){$particle->setItemTranslator($converter->getItemTranslator());}
        $packets=$particle->encode(new \pocketmine\math\Vector3(500,65,500));
        fxCheck(count($packets)===1 && $packets[0] instanceof LevelEventPacket,$name.' usa particula nativa valida: '.$particleName);
    }
}
foreach([0,20,40,80] as $tick){$p=Design::points('FLAME',$tick);$angle=$tick/320*M_PI*2;
    fxCheck(abs($p[0]->x-cos($angle)*.65)<1e-9 && abs($p[0]->z-sin($angle)*.65)<1e-9 && abs($p[7]->y-.81)<1e-9,'geometria y velocidad originales de Java en tick '.$tick);
}
$keys=[];foreach(range(0,1000) as $tick){$keys[Design::particleKey('rainbow',$tick)]=true;}
fxCheck(count($keys)===80 && Design::points('NONE',0)===[] && Design::selected('corrupt')==='NONE','cache RGB acotada, NONE sin particulas y registros invalidos desactivados');
foreach([['interval-ticks',1],['interval-ticks',1.5],['view-distance',129],['max-points-per-crate',65],['max-points-per-tick',0],['enabled','true']] as [$key,$value]){
    $caught=false;try{Design::prepareSettings([$key=>$value]);}catch(DomainException){$caught=true;}fxCheck($caught,'rechaza configuracion de efectos invalida: '.$key);
}

$parameters=[
    \pocketmine\network\mcpe\protocol\types\command\CommandParameter::enum('subcommand', new \pocketmine\network\mcpe\protocol\types\command\CommandHardEnum('hcf:crate:edit',['edit']), 0),
    \pocketmine\network\mcpe\protocol\types\command\CommandParameter::enum('field', new \pocketmine\network\mcpe\protocol\types\command\CommandHardEnum('hcf:crate:effect',['effect']), 0),
    \pocketmine\network\mcpe\protocol\types\command\CommandParameter::enum('namecrate', new \pocketmine\network\mcpe\protocol\types\command\CommandHardEnum('hcf:crate_choice:probe',['King','Zeus']), 0),
    \pocketmine\network\mcpe\protocol\types\command\CommandParameter::enum('effect', new \pocketmine\network\mcpe\protocol\types\command\CommandHardEnum('hcf:crate_effects:probe',Design::EFFECTS), 0),
];
$packet=\pocketmine\network\mcpe\protocol\serializer\AvailableCommandsPacketAssembler::assemble([
    new \pocketmine\network\mcpe\protocol\types\command\CommandData('crate','crate',0,\pocketmine\network\mcpe\protocol\types\command\CommandPermissions::NORMAL,null,[
        new \pocketmine\network\mcpe\protocol\types\command\CommandOverload(false,$parameters)
    ],chainedSubCommandData:[])
],[],[]);
$roundtrip=\pocketmine\network\mcpe\protocol\serializer\AvailableCommandsPacketDisassembler::disassemble($packet)->commandData[0]->getOverloads()[0]->getParameters();
fxCheck(($roundtrip[0]->enum?->getValues()??[])===['edit']
    && ($roundtrip[1]->enum?->getValues()??[])===['effect']
    && ($roundtrip[2]->enum?->getValues()??[])===['King','Zeus']
    && ($roundtrip[3]->enum?->getValues()??[])===Design::EFFECTS,
    'paquete Bedrock nativo conserva edit effect, nombre de crate y las 57 sugerencias de efectos');
