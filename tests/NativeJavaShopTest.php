<?php
declare(strict_types=1);
$native=getenv('POCKETMINE_NATIVE_PHAR');
if(!$native || !is_file($native)){echo "SKIP: POCKETMINE_NATIVE_PHAR required\n";exit;}
require 'phar://'.$native.'/vendor/autoload.php';
spl_autoload_register(static function(string $class):void{
    $file=__DIR__.'/../src/'.str_replace('\\','/',$class).'.php';
    if(is_file($file)){require_once $file;}
},true,true);
$catalog=yaml_parse_file(__DIR__.'/../resources/shops.yml');
$missing=[];$mapped=0;$fallbacks=[];
foreach($catalog['categories'] as $category){
    foreach($category['products'] as $product){
        $name=$product['item'];$id=str_replace('minecraft:','',$name);
        if($id==='glistering_melon_slice'){$name='minecraft:glistering_melon';}
        try{$item=\RyzeMCBE\HardCoreFactions\catalogue\DefaultCatalogue::material($name);}
        catch(\Throwable $error){
            $method=strtoupper($id);
            try{$item=\pocketmine\block\VanillaBlocks::$method()->asItem();$fallbacks[$id]=true;}
            catch(\Throwable){$missing[$id]=true;continue;}
        }
        if($item->isNull()){$missing[$id]=true;}
        ++$mapped;
    }
}
foreach($catalog['sell-prices'] as $sale){
    $name=$sale['item'];$id=str_replace('minecraft:','',$name);
    try{$item=\RyzeMCBE\HardCoreFactions\catalogue\DefaultCatalogue::material($name);}
    catch(\Throwable $error){
        $method=strtoupper($id);
        try{$item=\pocketmine\block\VanillaBlocks::$method()->asItem();$fallbacks[$id]=true;}
        catch(\Throwable){$missing[$id]=true;continue;}
    }
    if($item->isNull()){$missing[$id]=true;}
}
$known=['piston','sticky_piston','observer','dropper'];
sort($known);$found=array_keys($missing);sort($found);
if($found!==$known){throw new RuntimeException('Cambios en materiales incompatibles del Shop Java: '.implode(', ',$found));}
if($mapped!==180){throw new RuntimeException('Se esperaban 180 productos nativos: '.$mapped);}
echo 'OK: '.count($catalog['categories']).' categorias, '.$mapped.' productos compatibles de 184, '.count($catalog['sell-prices']).' precios de venta y 4 materiales no soportados por RyzeMP.'.PHP_EOL;
