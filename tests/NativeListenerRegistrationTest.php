<?php
declare(strict_types=1);

$native = getenv('POCKETMINE_NATIVE_PHAR');
if(!$native || !is_file($native)){echo "SKIP: set POCKETMINE_NATIVE_PHAR to verify native listener registration.\n"; exit(0);}
require 'phar://' . $native . '/vendor/autoload.php';
spl_autoload_register(static function(string $class) : void{
    $path = __DIR__ . '/../src/' . str_replace('\\', '/', $class) . '.php';
    if(is_file($path)){require_once $path;}
});

use pocketmine\event\HandlerListManager;
use pocketmine\event\Listener;
use pocketmine\event\player\PlayerItemUseEvent;
use pocketmine\event\player\PlayerItemConsumeEvent;
use pocketmine\event\entity\ProjectileLaunchEvent;
use pocketmine\plugin\PluginBase;
use pocketmine\plugin\PluginDescription;
use pocketmine\plugin\PluginManager;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;
use RyzeMCBE\HardCoreFactions\item\SpecialItemManager;

function nativeListenerCheck(bool $ok, string $label) : void{
    if(!$ok){throw new RuntimeException($label);}
    echo 'OK: ' . $label . PHP_EOL;
}

// Real registration and handler lists; constructors are omitted because no event
// is dispatched and no live server, SQL worker or player is needed for discovery.
$plugin = (new ReflectionClass(HardCoreFactions::class))->newInstanceWithoutConstructor();
(new ReflectionProperty(PluginBase::class, 'isEnabled'))->setValue($plugin, true);
(new ReflectionProperty(PluginBase::class, 'description'))->setValue($plugin, new PluginDescription(yaml_parse_file(__DIR__ . '/../plugin.yml')));
$manager = (new ReflectionClass(PluginManager::class))->newInstanceWithoutConstructor();
$handlers = HandlerListManager::global();

final class UnannotatedReloadControl implements Listener{
    public function applyConfiguration(self $candidate) : void{}
}
$rejected = false;
try{$manager->registerEvents(new UnannotatedReloadControl(), $plugin);}
catch(ReflectionException $error){$rejected = str_contains($error->getMessage(), 'self');}
nativeListenerCheck($rejected, 'el registro real reproduce el fallo self del arranque anterior');

$sourceRoot = realpath(__DIR__ . '/../src');
$count = 0;
try{
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($sourceRoot, FilesystemIterator::SKIP_DOTS)) as $file){
        if(!$file->isFile() || $file->getExtension() !== 'php' || !preg_match('/\bimplements\s+Listener\b/', file_get_contents($file->getPathname()))){continue;}
        $class = str_replace('/', '\\', substr($file->getPathname(), strlen($sourceRoot) + 1, -4));
        $listener = (new ReflectionClass($class))->newInstanceWithoutConstructor();
        $manager->registerEvents($listener, $plugin);
        nativeListenerCheck(true, 'PocketMine RyzeMCBE registra todos los metodos publicos de ' . $class);
        ++$count;
    }
    $joinPriorities=[];
    foreach($handlers->getHandlersFor(\pocketmine\event\player\PlayerJoinEvent::class) as $handler){
        $method=new ReflectionFunction($handler->getHandler());$owner=$method->getClosureThis();
        if($owner instanceof \RyzeMCBE\HardCoreFactions\staff\StaffListener){$joinPriorities['staff']=$handler->getPriority();}
        if($owner instanceof \RyzeMCBE\HardCoreFactions\rank\RankListener){$joinPriorities['rank']=$handler->getPriority();}
    }
    nativeListenerCheck(array_search($joinPriorities['staff'],\pocketmine\event\EventPriority::ALL,true)>array_search($joinPriorities['rank'],\pocketmine\event\EventPriority::ALL,true),'staff auto y vanish consultan permisos despues de adjuntar rangos');
    nativeListenerCheck($count > 0, 'la regresion descubre los listeners de produccion');
    $hopperOwners=[];
    foreach($handlers->getHandlersFor(\pocketmine\event\inventory\HopperTransferItemEvent::class) as $handler){
        $method=new ReflectionFunction($handler->getHandler());
        if($method->getName()==='onHopper'){$hopperOwners[]=get_class($method->getClosureThis());}
    }
    nativeListenerCheck(in_array(\RyzeMCBE\HardCoreFactions\claim\TerritoryListener::class,$hopperOwners,true)
        && in_array(\RyzeMCBE\HardCoreFactions\airdrop\AirDropManager::class,$hopperOwners,true),
        'RyzeMP registra ambos handlers de tolvas (claims y AirDrops)');
    $found = false;
    foreach($handlers->getHandlersFor(PlayerItemUseEvent::class) as $handler){
        $method = new ReflectionFunction($handler->getHandler());
        if($method->getClosureThis() instanceof SpecialItemManager && $method->getName() === 'onUse'){$found = true;}
    }
    nativeListenerCheck($found, 'el registro conserva el evento real de uso de abilities');
    foreach([PlayerItemConsumeEvent::class => 'onConsume', ProjectileLaunchEvent::class => 'onLaunch'] as $event => $name){
        $found = false;
        foreach($handlers->getHandlersFor($event) as $handler){
            $method = new ReflectionFunction($handler->getHandler());
            if($method->getClosureThis() instanceof \RyzeMCBE\HardCoreFactions\combat\LoggerListener && $method->getName() === $name){$found = true;}
        }
        nativeListenerCheck($found, 'PocketMine RyzeMCBE registra el bloqueo final de inventario en ' . $event);
    }
}finally{
    $handlers->unregisterAll($plugin);
}
