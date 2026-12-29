<?php
declare(strict_types=1);

$native=getenv('POCKETMINE_NATIVE_PHAR');
if(!$native || !is_file($native)){echo "SKIP: POCKETMINE_NATIVE_PHAR required\n";exit;}
require 'phar://'.$native.'/vendor/autoload.php';
spl_autoload_register(static function(string $class):void{
    $file=__DIR__.'/../src/'.str_replace('\\','/',$class).'.php';
    if(is_file($file)){require_once $file;}
},true,true);
use pocketmine\item\VanillaItems;
use RyzeMCBE\HardCoreFactions\player\TouchProjectileListener;
$listener=(new ReflectionClass(TouchProjectileListener::class))->newInstanceWithoutConstructor();
$check=new ReflectionMethod(TouchProjectileListener::class,'supported');
$pearl=VanillaItems::ENDER_PEARL();
$potion=VanillaItems::SPLASH_POTION();
if($check->invoke($listener,$pearl)!=='one-tap-pearl' ||
    $check->invoke($listener,$potion)!=='one-tap-potion'){
    throw new RuntimeException('Las perlas y pociones vanilla deben ser reconocidas.');
}
$pearl->setCustomName('§cAbility');
if($check->invoke($listener,$pearl)!==null){
    throw new RuntimeException('Los objetos renombrados no deben activar el modo un toque.');
}
if(!(new ReflectionMethod(\pocketmine\player\Player::class,'useHeldItem'))->isPublic()){
    throw new RuntimeException('La ruta nativa de lanzamiento no esta disponible.');
}
if(\pocketmine\network\mcpe\protocol\types\InputMode::TOUCHSCREEN === \pocketmine\network\mcpe\protocol\types\InputMode::MOUSE_KEYBOARD){
    throw new RuntimeException('Los modos de entrada no se diferencian.');
}
echo "OK: proyectiles vanilla y controles de entrada reconocidos, objetos especiales excluidos.\n";
