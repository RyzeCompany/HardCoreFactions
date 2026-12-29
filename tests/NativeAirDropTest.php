<?php
declare(strict_types=1);
$native=getenv('POCKETMINE_NATIVE_PHAR');
if(!$native||!is_file($native)){echo "SKIP: set POCKETMINE_NATIVE_PHAR to verify native AirDrops.\n";exit(0);}
require 'phar://'.$native.'/vendor/autoload.php';
spl_autoload_register(static function(string $class):void{
    $path=__DIR__.'/../src/'.str_replace('\\','/',$class).'.php';if(is_file($path)){require_once $path;}
});
use RyzeMCBE\HardCoreFactions\airdrop\AirDropManager;
use RyzeMCBE\HardCoreFactions\airdrop\AirDropTile;
use RyzeMCBE\HardCoreFactions\airdrop\AirDropVisual;
use RyzeMCBE\HardCoreFactions\airdrop\AirDropFirework;
function nativeDropCheck(bool $ok,string $label):void{if(!$ok){throw new RuntimeException($label);}echo 'OK: '.$label.PHP_EOL;}
$world=(new ReflectionClass(\pocketmine\world\World::class))->newInstanceWithoutConstructor();
AirDropManager::registerTile();AirDropManager::registerTile();
$tile=new AirDropTile($world,new \pocketmine\math\Vector3(500,64,500));$tile->closed=true;$tile->bind('native-test');
nativeDropCheck($tile instanceof \pocketmine\block\tile\Dispenser&&$tile->getInventory()->getSize()===9,'AirDrop usa tile e inventario de dispensador reales de PocketMine RyzeMCBE');
// Seed the native slots directly: only item factory bootstrap needs the live server.
$item=new \pocketmine\item\Item(new \pocketmine\item\ItemIdentifier(99999),'Test');
$slots=new SplFixedArray(9);for($i=0;$i<9;++$i){$slots[$i]=clone $item;}
(new ReflectionProperty(\pocketmine\inventory\SimpleInventory::class,'slots'))->setValue($tile->getInventory(),$slots);
$nbt=$tile->saveNBT();
nativeDropCheck($nbt->getString('id')==='HCFAirDrop'&&$nbt->getString('HCFAirDrop')==='native-test'&&count($nbt->getListTag('Items'))===0&&count($tile->getInventory()->getContents())===9,'NBT de chunk conserva marcador sin serializar los premios visibles');
nativeDropCheck($tile->getSpawnCompound()->getString('id')==='Dispenser','cliente recibe identificador vanilla del dispensador');
// The reflection World fixture has no network, chunks or timings. Detach native
// comparator callbacks before clearing inventory; real server boot tests them.
$tile->getInventory()->getListeners()->clear();
$tile->readSaveData($nbt);
nativeDropCheck($tile->getAirDropId()==='native-test'&&$tile->getInventory()->getContents()===[],'lectura del chunk espera contenido SQL y no resucita premios');
nativeDropCheck(is_subclass_of(AirDropVisual::class,\pocketmine\entity\object\FallingBlock::class)&&is_subclass_of(AirDropVisual::class,\pocketmine\entity\NeverSavedWithChunkEntity::class),'caida usa codec nativo y nunca se guarda como entidad de chunk');
nativeDropCheck(is_subclass_of(AirDropFirework::class,\pocketmine\entity\object\FireworkRocket::class)&&is_subclass_of(AirDropFirework::class,\pocketmine\entity\NeverSavedWithChunkEntity::class),'cohete cosmetico conserva entidad nativa no persistente');
