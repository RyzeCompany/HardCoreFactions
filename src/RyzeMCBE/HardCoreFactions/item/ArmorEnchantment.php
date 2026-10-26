<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\item;

use pocketmine\data\bedrock\EnchantmentIdMap;
use pocketmine\item\enchantment\Enchantment;
use pocketmine\item\enchantment\ItemFlags;
use pocketmine\item\enchantment\Rarity;
use pocketmine\item\enchantment\StringToEnchantmentParser;

final class ArmorEnchantment extends Enchantment{
    private static array $types = [];
    public function __construct(string $name, public readonly string $effect){
        parent::__construct($name, Rarity::COMMON, ItemFlags::ARMOR, ItemFlags::NONE,
            in_array($effect, ['speed', 'jump_boost'], true) ? 2 : 1);
    }
    public static function register() : void{
        $map = EnchantmentIdMap::getInstance(); $parser = StringToEnchantmentParser::getInstance();
        foreach(["speed" => "Speed", "fire_resistance" => "Fire Resistance", "invisibility" => "Invisibility", "jump_boost" => "Jump Boost", "night_vision" => "Night Vision"] as $effect => $name){
            $id = 10001 + count(self::$types);
            if(isset(self::$types[$effect])){continue;}
            if($map->fromId($id) !== null){throw new \RuntimeException("ID de enchant HCF ocupado: " . $id);}
            $type = new self($name, $effect); self::$types[$effect] = $type; $map->register($id, $type);
            $parser->register($effect, static fn() => $type);
        }
    }
}
