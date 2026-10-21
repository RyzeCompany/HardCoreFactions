<?php

declare(strict_types=1);

require_once __DIR__ . "/TerritoryDoubles.php";
require_once __DIR__ . "/CombatDoubles.php";
spl_autoload_register(static function(string $class) : void{
    foreach(["pocketmine\\nbt\\" => ".build-deps/nbt/src/", "pocketmine\\utils\\" => ".build-deps/binaryutils/src/"] as $prefix=>$root){
        if(str_starts_with($class,$prefix)){$f=__DIR__."/../../".$root.str_replace("\\","/",substr($class,strlen($prefix))).".php"; if(is_file($f)){require_once $f;return;}}
    }
    $p=__DIR__."/../../src/".str_replace("\\","/",$class).".php";
    if(is_file($p)){require_once $p;return;}
    $p="phar://".__DIR__."/../../build/HardCoreFactions.phar/src/".str_replace("\\","/",$class).".php";
    if(file_exists($p)){require_once $p;}
});
require_once __DIR__ . "/DeferredSql.php";

function flowCore(string $db,string $folder, ?callable $onError = null, ?\pocketmine\world\World $world = null) : array{
    $sql=new \DeferredSql($db); $store=new \RyzeMCBE\HardCoreFactions\storage\StateStore($sql,$onError ?? static function(Throwable $e) : void{throw $e;}); $store->open(static function() : void{}); $sql->drain();
    $core=new \RyzeMCBE\HardCoreFactions\HardCoreFactions($folder); $world??=new \pocketmine\world\World("world"); $server=new \pocketmine\Server($world); $core->setTestServer($server);
    (new ReflectionProperty($core,"storage"))->setValue($core,$store); (new ReflectionProperty($core,"messages"))->setValue($core,new \RyzeMCBE\HardCoreFactions\Messages($core)); (new ReflectionMethod($core,"activate"))->invoke($core); $sql->drain();
    return [$core,$sql,$store,$server,$world];
}
