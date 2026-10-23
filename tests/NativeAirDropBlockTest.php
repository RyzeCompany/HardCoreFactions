<?php
declare(strict_types=1);
$native=getenv('POCKETMINE_NATIVE_PHAR');
if(!$native||!is_file($native)){echo "SKIP: set POCKETMINE_NATIVE_PHAR to verify native AirDrop blocks.\n";exit(0);}
require 'phar://'.$native.'/vendor/autoload.php';
spl_autoload_register(static function(string $class):void{
    $path=__DIR__.'/../src/'.str_replace('\\','/',$class).'.php';if(is_file($path)){require_once $path;}
});
use pocketmine\block\Air;
use pocketmine\block\Block;
use pocketmine\block\BlockIdentifier;
use pocketmine\block\BlockTypeIds;
use pocketmine\block\Dispenser;
use pocketmine\block\Opaque;
use pocketmine\block\VanillaBlocks;
use pocketmine\block\Water;
use pocketmine\block\tile\Tile;
use pocketmine\math\Vector3;
use pocketmine\world\Position;
use pocketmine\world\World;
use RyzeMCBE\HardCoreFactions\airdrop\AirDropManager;
use RyzeMCBE\HardCoreFactions\airdrop\AirDropTile;
function nativeBlockCheck(bool $ok,string $label):void{if(!$ok){throw new RuntimeException($label);}echo 'OK: '.$label.PHP_EOL;}
// Seed only block identity/position without starting the protocol codecs. All
// block classes, getTypeId(), factories and tile/inventory code remain PocketMine RyzeMCBE's.
function nativeDropBlock(string $class,int $type):Block{
    $block=(new ReflectionClass($class))->newInstanceWithoutConstructor();
    (new ReflectionProperty(Block::class,'idInfo'))->setValue($block,new BlockIdentifier($type));
    (new ReflectionProperty(Block::class,'position'))->setValue($block,new Position(0,0,0,null));
    return $block;
}
class NativeAirDropBlockWorld extends World{
    public Block $testBlock;
    public ?Tile $testTile=null;
    public int $writes=0;
    public function isLoaded():bool{return true;}
    public function getBlock(Vector3 $pos,bool $cached=true,bool $addToCache=true):Block{return $this->testBlock;}
    public function getTile(Vector3 $pos):?Tile{return $this->testTile;}
    public function setBlock(Vector3 $pos,Block $block,bool $update=true):void{$this->testBlock=$block;++$this->writes;}
    public function addTile(Tile $tile):void{$tile->closed=true;$this->testTile=$tile;}
}
$air=nativeDropBlock(Air::class,BlockTypeIds::AIR);
(new ReflectionProperty(VanillaBlocks::class,'_mAIR'))->setValue(null,$air);
$dispenser=nativeDropBlock(Dispenser::class,BlockTypeIds::DISPENSER);
(new ReflectionProperty(VanillaBlocks::class,'_mDISPENSER'))->setValue(null,$dispenser);
nativeBlockCheck(!method_exists($air,'isAir')&&$air->getTypeId()===VanillaBlocks::AIR()->getTypeId(),'aire real de PocketMine RyzeMCBE expone getTypeId y no inventa isAir');
$world=(new ReflectionClass(NativeAirDropBlockWorld::class))->newInstanceWithoutConstructor();
$position=new Position(500,65,500,$world);
$manager=(new ReflectionClass(AirDropManager::class))->newInstanceWithoutConstructor();
(new ReflectionProperty($manager,'drops'))->setValue($manager,['native-block'=>['phase'=>'ready','contents'=>[]]]);
$sync=new ReflectionMethod($manager,'syncTile');
foreach([Opaque::class=>BlockTypeIds::STONE,Water::class=>BlockTypeIds::WATER] as $class=>$type){
    $block=nativeDropBlock($class,$type);$world->testBlock=$block;
    $sync->invoke($manager,'native-block',$position);
    nativeBlockCheck($world->writes===0&&$world->testTile===null&&$world->testBlock===$block,'reconstruccion conserva bloque ajeno real '.$class);
}
$world->testBlock=$air;
$foreign=new \pocketmine\block\tile\Dispenser($world,$position);$foreign->closed=true;$world->testTile=$foreign;
$sync->invoke($manager,'native-block',$position);
nativeBlockCheck($world->writes===0&&$world->testTile===$foreign,'aire con tile ajeno no se sustituye');
$world->testTile=null;$sync->invoke($manager,'native-block',$position);
nativeBlockCheck($world->writes===1&&$world->testBlock->getTypeId()===BlockTypeIds::DISPENSER&&
    $world->testTile instanceof AirDropTile&&$world->testTile->getAirDropId()==='native-block'&&$world->testTile->getInventory()->getSize()===9,
    'reconstruccion en aire real crea el dispensador AirDrop sin llamar metodos inexistentes');
