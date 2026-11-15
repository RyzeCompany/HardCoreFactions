<?php
declare(strict_types=1);
$native=getenv('POCKETMINE_NATIVE_PHAR');
if(!$native || !is_file($native)){throw new RuntimeException('Se necesita PHAR VanillaMine nativo');}
require 'phar://'.$native.'/vendor/autoload.php';
$hcf=dirname(__DIR__).'/build/HardCoreFactions.phar';
if(!is_file($hcf)){throw new RuntimeException('PHAR HCF no compilado');}
spl_autoload_register(static function(string $class) use($hcf) : void{
    $path='phar://'.$hcf.'/src/'.str_replace('\\','/',$class).'.php';
    if(is_file($path)){require_once $path;}
},true,true);
use pocketmine\command\parameter\CommandParameter;
use pocketmine\command\parameter\ParameterizedCommand;
use RyzeMCBE\HardCoreFactions\command\CommandRegistry;
use RyzeMCBE\HardCoreFactions\command\HcfArgument;
use RyzeMCBE\HardCoreFactions\command\HcfCommand;
function assertVanilla(bool $passed,string $reason) : void{
    if(!$passed){throw new RuntimeException($reason);}
    echo 'OK: '.$reason.PHP_EOL;
}
assertVanilla(interface_exists(ParameterizedCommand::class) && is_subclass_of(HcfCommand::class,ParameterizedCommand::class),
    'HCF usa sobrecargas nativas de VanillaMine 5.48');
$reflection=new ReflectionClass(\RyzeMCBE\HardCoreFactions\libs\commando\BaseCommand::class);
assertVanilla(str_contains((string)$reflection->getFileName(),'HardCoreFactions.phar'),
    'Commando oficial viene empaquetado en HCF, no depende de RyzeMP');
$registry=(new ReflectionClass(CommandRegistry::class))->newInstanceWithoutConstructor();
$spec=['name'=>'action','optional'=>false,'type'=>'enum','values'=>['OPEN','CLOSE']];
$parameter=(new HcfArgument($registry,$spec))->getVanillaParameter();
assertVanilla($parameter instanceof CommandParameter && $parameter->getEnumValues()===['open','close'],
    'Enum HCF anunciado usando tipos nativos sin perder el parser');
$hcfCommand=(new ReflectionClass(HcfCommand::class))->newInstanceWithoutConstructor();
(new ReflectionProperty(HcfCommand::class,'registry'))->setValue($hcfCommand,$registry);
(new ReflectionProperty(HcfCommand::class,'definition'))->setValue($hcfCommand,['subs'=>[],'args'=>[$spec]]);
$overloads=$hcfCommand->getOverloads();
assertVanilla(count($overloads)===1&&count($overloads[0])===1&&
    $overloads[0][0] instanceof CommandParameter &&
    $overloads[0][0]->getEnumValues()===['open','close'],
    'HCF prepara sobrecargas para el CommandOverloadMapper de VanillaMine');
$defs=\RyzeMCBE\HardCoreFactions\command\CommandCatalog::definitions();
assertVanilla(count($defs)===64,'se conservan los 64 comandos principales con sus esquemas');
echo 'HCF_VANILLAMINE_COMMANDS_OK'.PHP_EOL;
