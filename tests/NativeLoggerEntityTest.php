<?php

declare(strict_types=1);

// Exercise RyzeMP's actual World::addEntity guard without starting workers or networking.
$native = getenv("RYZEMP_NATIVE_PHAR");
if(!$native || !is_file($native)){echo "SKIP: set RYZEMP_NATIVE_PHAR to verify the native logger entity contract.\n"; exit(0);}
require "phar://" . $native . "/vendor/autoload.php";
spl_autoload_register(static function(string $class) : void{
    $file = __DIR__ . "/../src/" . str_replace("\\", "/", $class) . ".php";
    if(is_file($file)){require_once $file;}
});

use pocketmine\entity\Entity;
use pocketmine\entity\EntityFactory;
use pocketmine\entity\Location;
use pocketmine\entity\Villager;
use pocketmine\world\World;
use RyzeMCBE\HardCoreFactions\combat\CombatLoggerEntity;

function nativeLoggerCheck(bool $ok, string $label) : void{
    if(!$ok){throw new RuntimeException($label);}
    echo "OK: " . $label . PHP_EOL;
}

// The generic CLI lacks ext-morton. Only this fixed chunk key is needed for
// native entity indexing; the extension's coordinate encoding is outside scope.
if(!function_exists("morton2d_encode")){
    function morton2d_encode(int $x, int $z) : int{
        if($x !== 31 || $z !== 31){throw new RuntimeException("Unexpected chunk in native logger fixture");}
        return 1023; // Interleaved bits of (31, 31).
    }
}

$world = (new ReflectionClass(World::class))->newInstanceWithoutConstructor();
$closed = new ReflectionProperty(Entity::class, "closed");
$location = new ReflectionProperty(Entity::class, "location");
$id = new ReflectionProperty(Entity::class, "id");
$logger = (new ReflectionClass(CombatLoggerEntity::class))->newInstanceWithoutConstructor();
$closed->setValue($logger, true);
$location->setValue($logger, new Location(500, 90, 500, $world, 0, 0));
$id->setValue($logger, 101);
$logger->setCanSaveWithChunk(false);
nativeLoggerCheck(!EntityFactory::getInstance()->isRegistered(CombatLoggerEntity::class),
    "logger SQL no necesita un save ID de chunks");
try{
    $closed->setValue($logger, false);
    $world->addEntity($logger);
    nativeLoggerCheck($world->getEntity(101) === $logger, "World::addEntity real acepta el Combat Logger sin registro");
    nativeLoggerCheck(!$logger->canSaveWithChunk(), "autosave de RyzeMP excluye el logger de los chunks");
    $world->removeEntity($logger);
    nativeLoggerCheck($world->getEntity(101) === null, "indice nativo permite retirar el logger");
}finally{
    $closed->setValue($logger, true);
}

// Control: the same native guard still rejects ordinary unregistered subclasses.
class UnregisteredLoggerControl extends Villager{}
$control = (new ReflectionClass(UnregisteredLoggerControl::class))->newInstanceWithoutConstructor();
$closed->setValue($control, true);
$location->setValue($control, new Location(500, 90, 500, $world, 0, 0));
$id->setValue($control, 102);
$control->setCanSaveWithChunk(false);
$rejected = false;
try{
    $closed->setValue($control, false);
    $world->addEntity($control);
}catch(LogicException $e){
    $rejected = str_contains($e->getMessage(), "is not registered for a save ID in EntityFactory");
}finally{
    $closed->setValue($control, true);
}
nativeLoggerCheck($rejected, "desactivar el flag mutable sin la interfaz sigue reproduciendo el fallo original");
