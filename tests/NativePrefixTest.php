<?php

declare(strict_types=1);

$native = getenv('POCKETMINE_NATIVE_PHAR');
if(!$native || !is_file($native)){echo 'SKIP: set POCKETMINE_NATIVE_PHAR' . PHP_EOL; exit(0);}
require 'phar://' . $native . '/vendor/autoload.php';
spl_autoload_register(static function(string $class) : void{
    $path = __DIR__ . '/../src/' . str_replace('\\', '/', $class) . '.php';
    if(is_file($path)){require_once $path;}
});
use pocketmine\item\StringToItemParser;
use RyzeMCBE\HardCoreFactions\prefix\PrefixManager;

function nativePrefixCheck(bool $ok, string $label) : void{if(!$ok){throw new RuntimeException($label);} echo 'OK: ' . $label . PHP_EOL;}
$catalogue = PrefixManager::prepare(['prefixes' => [
    'dragon' => ['text' => '&c[Dragon]', 'price' => 100, 'icon' => 'paper'],
    'exclusive' => ['text' => '&d[Exclusive]', 'price' => null, 'icon' => 'name_tag']
]]);
foreach($catalogue as $id => $definition){
    $icon = StringToItemParser::getInstance()->parse($definition['icon'])->setCount(1)
        ->setCustomName($definition['text'])->setLore(['Preview: ' . $definition['text']]);
    nativePrefixCheck(!$icon->isNull() && $icon->getCustomName() === $definition['text'] &&
        str_contains($definition['text'], '§'), 'PocketMine RyzeMCBE crea icono nativo y nombre coloreado de ' . $id);
}
$caught = false;
try{PrefixManager::prepare(['prefixes' => ['invalid' => ['text' => '[Invalid]', 'icon' => 'not_a_real_minecraft_item']]]);}catch(DomainException){$caught = true;}
nativePrefixCheck($caught, 'parser real de PocketMine RyzeMCBE rechaza un icono inexistente');
$command = yaml_parse_file(__DIR__ . '/../plugin.yml');
nativePrefixCheck($command['permissions']['hardcorefactions.prefix.use']['default'] === true &&
    $command['commands']['prefix']['permission'] === 'hardcorefactions.prefix.use', 'comando de prefijos accesible con permiso general predeterminado');
$instance = (new ReflectionClass(PrefixManager::class))->newInstanceWithoutConstructor();
$frame = (new ReflectionMethod($instance, 'frame'))->invoke($instance);
nativePrefixCheck($frame[0]->getBlock()->getColor() === \pocketmine\block\utils\DyeColor::MAGENTA &&
    $frame[1]->getBlock()->getColor() === \pocketmine\block\utils\DyeColor::BLACK && $frame[0]->getCustomName() === ' ', 'marco de GUI usa cristales reales negros y morados del fork');
foreach(['lime_dye', 'red_dye'] as $name){nativePrefixCheck(!StringToItemParser::getInstance()->parse($name)->isNull(), 'boton de confirmacion usa item nativo ' . $name);}
