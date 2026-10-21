<?php
declare(strict_types=1);
namespace {require_once __DIR__.'/support/FlowBootstrap.php';require_once __DIR__.'/support/ClassDoubles.php';}
namespace pocketmine\block{class DiamondOre{}class DeepslateDiamondOre extends DiamondOre{}class MiningStone{}}
namespace pocketmine\event\block{
 class BlockBreakEvent{use \pocketmine\event\TestCancellation;public function __construct(private \pocketmine\player\Player $p,private object $block){}public function getPlayer():\pocketmine\player\Player{return $this->p;}public function getBlock():object{return $this->block;}public function getDrops():array{return [(new \pocketmine\item\Item('diamond'))->setCount(64)];}}
}
namespace {
use pocketmine\player\Player;use pocketmine\event\block\BlockBreakEvent;use pocketmine\block\DiamondOre;
function miningCheck(bool $ok,string $label):void{if(!$ok){throw new RuntimeException($label);}echo 'OK: '.$label.PHP_EOL;}
$db=tempnam(sys_get_temp_dir(),'hcf-mining-');$folder=sys_get_temp_dir().'/hcf-mining-'.bin2hex(random_bytes(5));mkdir($folder);[$core,$sql,$store,$server,$world]=flowCore($db,$folder);
$a=new Player('Alice',$world);$b=new Player('Bob',$world);$server->players=['Alice'=>$a,'Bob'=>$b];$core->getFactionManager()->observe($a);$core->getFactionManager()->observe($b);$core->getPreferenceManager()->set($b,'diamonds',false);$sql->drain();$before=count($b->messages);
$listener=new \RyzeMCBE\HardCoreFactions\classes\MiningListener($core);
$cancelled=new BlockBreakEvent($a,new DiamondOre());$cancelled->cancel();$listener->onBreak($cancelled);miningCheck(($core->getStatsManager()->data('alice')['diamonds']??0)===0,'rotura cancelada no avanza mineria ni avisa');
$listener->onBreak(new BlockBreakEvent($a,new DiamondOre()));miningCheck($core->getStatsManager()->data('alice')['diamonds']===1,'Fortune o drops multiplicados cuentan un solo bloque aceptado');
miningCheck(count($b->messages)===$before&&str_contains(end($a->messages),'mineral de diamante'),'avisos respetan preferencia de cada receptor');
$listener->onBreak(new BlockBreakEvent($a,new \pocketmine\block\DeepslateDiamondOre()));miningCheck($core->getStatsManager()->data('alice')['diamonds']===2,'variante de pizarra profunda cuenta como mineral de diamante');
$a->creative=true;$listener->onBreak(new BlockBreakEvent($a,new DiamondOre()));$a->creative=false;
$listener->onBreak(new BlockBreakEvent($a,new \pocketmine\block\MiningStone()));miningCheck($core->getStatsManager()->data('alice')['diamonds']===2,'creativo y bloques distintos no avanzan progresion');
$staff=$core->getStaffManager();(new ReflectionProperty($staff,'records'))->setValue($staff,['alice'=>['token'=>'test','snapshot'=>[]]]);$listener->onBreak(new BlockBreakEvent($a,new DiamondOre()));miningCheck($core->getStatsManager()->data('alice')['diamonds']===2,'staff mode no suma diamantes aunque cambie la armadura');
$server->players=[];$sql->drain();$store->close();unlink($db);foreach(glob($folder.'/*') as $f){unlink($f);}rmdir($folder);
}
