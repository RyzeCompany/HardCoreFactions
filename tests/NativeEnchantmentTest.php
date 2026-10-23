<?php

declare(strict_types=1);

// Optional integration with the actual paired PocketMine RyzeMCBE PHAR, including its NBT library.
$native = getenv("POCKETMINE_NATIVE_PHAR");
if(!$native || !is_file($native)) {echo "SKIP: set POCKETMINE_NATIVE_PHAR to verify native enchantment/NBT integration.\n"; exit(0);}
require "phar://" . $native . "/vendor/autoload.php";
spl_autoload_register(static function(string $class) : void{
    $path = __DIR__ . "/../src/" . str_replace("\\", "/", $class) . ".php";
    if(is_file($path)){require_once $path;}
});

use pocketmine\data\bedrock\EnchantmentIdMap;
use pocketmine\inventory\ArmorInventory;
use pocketmine\item\Armor;
use pocketmine\item\ArmorTypeInfo;
use pocketmine\item\ItemIdentifier;
use pocketmine\item\ItemTypeIds;
use pocketmine\item\Pickaxe;
use pocketmine\item\Sword;
use pocketmine\item\ToolTier;
use pocketmine\item\enchantment\EnchantmentInstance;
use pocketmine\item\enchantment\StringToEnchantmentParser;
use pocketmine\nbt\LittleEndianNbtSerializer;
use pocketmine\nbt\TreeRoot;
use RyzeMCBE\HardCoreFactions\item\ArmorEnchantment;
use RyzeMCBE\HardCoreFactions\item\CustomEnchantment;

ArmorEnchantment::register();CustomEnchantment::register();CustomEnchantment::register();
$helmet = new Armor(new ItemIdentifier(ItemTypeIds::DIAMOND_HELMET), "Diamond Helmet", new ArmorTypeInfo(3, 363, ArmorInventory::SLOT_HEAD));
$pickaxe = new Pickaxe(new ItemIdentifier(ItemTypeIds::DIAMOND_PICKAXE), "Diamond Pickaxe", ToolTier::DIAMOND);
$sword = new Sword(new ItemIdentifier(ItemTypeIds::DIAMOND_SWORD), "Diamond Sword", ToolTier::DIAMOND);
$serializer = new LittleEndianNbtSerializer();
$keys = ["glowing", "implants", "gappler", "nutrition", "water_breathing", "smelting_touch", "recover", "rage", "gears"];
foreach($keys as $index => $key){
    $type = StringToEnchantmentParser::getInstance()->parse($key);
    if($type === null || EnchantmentIdMap::getInstance()->toId($type) !== 10006 + $index){throw new RuntimeException("Registro nativo incorrecto: " . $key);}
    $prototype = $index < 5 ? $helmet : ($index === 5 ? $pickaxe : $sword);
    $item = clone $prototype;
    $item->addEnchantment(new EnchantmentInstance($type, $type->getMaxLevel()));
    $encoded = $serializer->write(new TreeRoot($item->getNamedTag()));
    $restored = clone $prototype;
    $restored->setNamedTag($serializer->read($encoded)->mustGetCompoundTag());
    if(CustomEnchantment::level($restored, $key) !== $type->getMaxLevel()){throw new RuntimeException("NBT nativo pierde el enchant: " . $key);}
    echo "OK: parser, ID, objeto y NBT nativos conservan " . $key . PHP_EOL;
}
foreach(["speed", "fire_resistance", "invisibility", "jump_boost", "night_vision"] as $index => $key){
    if(EnchantmentIdMap::getInstance()->toId(StringToEnchantmentParser::getInstance()->parse($key)) !== 10001 + $index){throw new RuntimeException("Cambio de ID anterior: " . $key);}
}
echo "OK: los cinco IDs anteriores permanecen compatibles con PocketMine RyzeMCBE." . PHP_EOL;
