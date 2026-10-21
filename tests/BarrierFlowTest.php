<?php
declare(strict_types=1);
namespace {require_once __DIR__.'/support/FlowBootstrap.php';}
namespace pocketmine\block\utils{class DyeColor{public function __construct(public string $name){}public static function __callStatic(string $name,array $args):self{return new self($name);}}}
namespace {
use pocketmine\world\Position;
use pocketmine\player\Player;
use RyzeMCBE\HardCoreFactions\claim\BarrierManager;
function barrierCheck(bool $ok,string $label):void{if(!$ok){throw new RuntimeException($label);}echo 'OK: '.$label.PHP_EOL;}
class BarrierPlayer extends Player{
 private ?object $barrierNetwork=null;
 public function getNetworkSession():object{
  return $this->barrierNetwork??=new class(parent::getNetworkSession()->getTypeConverter()){
   public array $sent=[];public function __construct(private object $converter){}public function getTypeConverter():object{return $this->converter;}public function sendDataPacket(object $p):void{$this->sent[]=$p;}
  };
 }
}
class BarrierWorld extends \pocketmine\world\World{
 public array $converters=[];
 public function getBlockAt(int $x,int $y,int $z):object{return new class{public function getTypeId():int{return 10000;}};}
 public function createBlockUpdatePackets(object $converter,array $blocks):array{$this->converters[]=$converter;return parent::createBlockUpdatePackets($converter,$blocks);}
}
$db=tempnam(sys_get_temp_dir(),'hcf-barrier-');$folder=sys_get_temp_dir().'/hcf-barrier-'.bin2hex(random_bytes(5));mkdir($folder);$world=new BarrierWorld('world');
[$core,$sql,$store,$server]=flowCore($db,$folder,world:$world);$p=new BarrierPlayer('Alice',$world);$p->playedBefore=false;$p->x=499;$p->z=505;$server->players=['Alice'=>$p];$core->getFactionManager()->observe($p);$core->getCombatManager()->connect($p);$core->getLoggerManager()->joined($p);
$s=$core->getFactionManager()->state();$s->observe('bob','Bob');$s->create('bob','Beta',time());$s->setFactionBalance('Beta',20000);$s->claim('bob',['world'=>'world','x'=>500,'y'=>64,'z'=>500],['world'=>'world','x'=>510,'y'=>64,'z'=>510]);
$manager=(new ReflectionProperty($core,'barrierManager'))->getValue($core);$markers=$core->getClaimManager()->markers();$layers=fn()=>(new ReflectionProperty($markers,'layers'))->getValue($markers)['alice']??[];
$manager->tick();barrierCheck(isset($layers()['barrier:pvp'])&&count($layers()['barrier:pvp']['positions'])>0,'PvP timer muestra barrera en entrada actualmente restringida');
barrierCheck($world->blocks===[],'barreras visuales nunca cambian bloques del mundo');
$p->z=506;$beforeRestore=count($world->restored);$manager->tick();barrierCheck(count($world->restored)-$beforeRestore===5,'desplazar barrera solo restaura las cinco celdas que salen de la vista');
$count=count($p->getNetworkSession()->sent);$manager->tick();barrierCheck(count($p->getNetworkSession()->sent)===$count,'refresco sin cambios no reenvia la misma barrera');
$markers->resendChunk($p,31,31);barrierCheck(count($p->getNetworkSession()->sent)>$count,'reenvio de chunk restaura tambien la barrera virtual');
$core->getCombatManager()->state()->enablePvp('alice',time());$manager->tick();barrierCheck(!isset($layers()['barrier:pvp'])&&count($world->restored)>0,'terminar PvP timer restaura los bloques reales');
barrierCheck($world->converters[0]===$p->getNetworkSession()->getTypeConverter(),'restauracion recibe el conversor de la sesion');
$s->administrativeClaim('Spawn',['world'=>'world','x'=>0,'y'=>64,'z'=>0],['world'=>'world','x'=>10,'y'=>64,'z'=>10],true);$p->x=-1;$p->z=5;$core->getCombatManager()->state()->connect('bob',false,time(),false);$core->getCombatManager()->state()->tag('alice','bob',time());$manager->tick();
barrierCheck(isset($layers()['barrier:combat'])&&$layers()['barrier:combat']['state']===crc32('RED'),'CombatTag usa barrera roja en spawn');
$p->x=5;$manager->tick();barrierCheck(!isset($layers()['barrier:combat']),'claim que rodea al jugador no lo encierra con una barrera');
$p->x=1198;$p->z=0;$manager->tick();barrierCheck(isset($layers()['barrier:border'])&&$layers()['barrier:border']['state']===crc32('BLUE'),'limite del mundo usa la misma regla del servidor y color azul');
$markers->set($p,'map',$world,[new Position(1190,64,0,$world)]);$manager->shutdown();barrierCheck(!isset($layers()['barrier:border'])&&isset($layers()['map']),'limpiar barreras conserva la capa independiente del mapa');
$server->players=[];$sql->drain();$store->close();unlink($db);foreach(glob($folder.'/*') as $f){unlink($f);}rmdir($folder);
}
