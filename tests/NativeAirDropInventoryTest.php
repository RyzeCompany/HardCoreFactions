<?php
declare(strict_types=1);
$native=getenv('POCKETMINE_NATIVE_PHAR');
if(!$native||!is_file($native)){echo "SKIP: set POCKETMINE_NATIVE_PHAR to verify inventory dispatch.\n";exit(0);}
require 'phar://'.$native.'/vendor/autoload.php';
spl_autoload_register(static function(string $class):void{
    $relative='src/'.str_replace('\\','/',$class).'.php';
    foreach([__DIR__.'/../'.$relative,'phar://'.__DIR__.'/../build/HardCoreFactions.phar/'.$relative] as $path){
        if(is_file($path)){require_once $path;return;}
    }
});
use pocketmine\block\inventory\DispenserInventory;
use pocketmine\block\tile\Tile;
use pocketmine\event\inventory\InventoryOpenEvent;
use pocketmine\math\Vector3;
use pocketmine\player\Player;
use pocketmine\world\Position;
use pocketmine\world\World;
use RyzeMCBE\HardCoreFactions\airdrop\AirDropManager;
use RyzeMCBE\HardCoreFactions\airdrop\AirDropTile;
use RyzeMCBE\HardCoreFactions\libs\invmenu\inventory\InvMenuInventory;
function inventoryCheck(bool $ok,string $label):void{if(!$ok){throw new RuntimeException($label);}echo 'OK: '.$label.PHP_EOL;}
class AirDropInventoryWorld extends World{
    public bool $testLoaded=true;
    public int $tileReads=0;
    public ?Tile $testTile=null;
    public function isLoaded():bool{return $this->testLoaded;}
    public function getTile(Vector3 $pos):?Tile{++$this->tileReads;return $this->testTile;}
}
class AirDropInventoryPlayer extends Player{public function __destruct(){}}
$manager=(new ReflectionClass(AirDropManager::class))->newInstanceWithoutConstructor();
$player=(new ReflectionClass(AirDropInventoryPlayer::class))->newInstanceWithoutConstructor();
(new ReflectionProperty(\pocketmine\entity\Entity::class,'closed'))->setValue($player,true);
$identify=new ReflectionMethod($manager,'containerId');
foreach([9,27,54] as $size){
    $menu=new InvMenuInventory($size);
    inventoryCheck(!$menu->getHolder()->isValid(),'InvMenu real de '.$size.' espacios tiene holder sin mundo');
    $open=new InventoryOpenEvent($menu,$player);$manager->onOpen($open);
    inventoryCheck(!$open->isCancelled()&&$identify->invoke($manager,$menu)===null,'abrir menu virtual de '.$size.' espacios no consulta mundo ni bloquea ventana');
}
$world=(new ReflectionClass(AirDropInventoryWorld::class))->newInstanceWithoutConstructor();
$tile=new AirDropTile($world,new Vector3(500,65,500));$tile->closed=true;$tile->bind('inventory-regression');$world->testTile=$tile;
$inventory=$tile->getInventory();
inventoryCheck($identify->invoke($manager,$inventory)==='inventory-regression','dispensador real conserva identificador AirDrop');
$other=new DispenserInventory($inventory->getHolder());
inventoryCheck($identify->invoke($manager,$other)===null,'inventario ajeno en mismas coordenadas no suplanta el AirDrop');
$virtualDispenser=new DispenserInventory(new Position(0,0,0,null));
inventoryCheck($identify->invoke($manager,$virtualDispenser)===null,'dispensador sin mundo no provoca AssumptionFailedError');
if(class_exists(\pocketmine\event\inventory\HopperTransferItemEvent::class)){
    $hopper=(new ReflectionClass(\pocketmine\block\Hopper::class))->newInstanceWithoutConstructor();
    $item=new \pocketmine\item\Item(new \pocketmine\item\ItemIdentifier(99999),'Test');
    $normal=new \pocketmine\event\inventory\HopperTransferItemEvent($hopper,$menu,0,$virtualDispenser,0,$item);
    $manager->onHopper($normal);
    inventoryCheck(!$normal->isCancelled(),'tolva con inventarios sin mundo no bloquea transferencia');
    $protected=new \pocketmine\event\inventory\HopperTransferItemEvent($hopper,$menu,0,$inventory,0,$item);
    $manager->onHopper($protected);
    inventoryCheck($protected->isCancelled(),'tolva hacia AirDrop se cancela cuando existe evento');
}else{
    inventoryCheck(!class_exists(\pocketmine\event\inventory\HopperTransferItemEvent::class),
        'VanillaMine carece de evento de transferencia de tolvas: pendiente de soporte del motor');
}
$reads=$world->tileReads;$world->testLoaded=false;
inventoryCheck($identify->invoke($manager,$inventory)===null&&$world->tileReads===$reads,'mundo descargado se descarta antes de consultar tiles');
$position=new Position(0,0,0,null);
inventoryCheck((new ReflectionMethod($manager,'tile'))->invoke($manager,$position)===null,'consulta directa de tile sin mundo es segura');
inventoryCheck($manager->at($position)===null,'consulta publica sin mundo no busca un AirDrop');
(new ReflectionMethod($manager,'syncTile'))->invoke($manager,'inventory-regression',$position);
inventoryCheck($world->tileReads===$reads,'sincronizacion diferida descarta una posicion invalidada');
