<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\item;

use pocketmine\data\bedrock\EnchantmentIdMap;
use pocketmine\inventory\ArmorInventory;
use pocketmine\item\Armor;
use pocketmine\item\Item;
use pocketmine\item\Pickaxe;
use pocketmine\item\Sword;
use pocketmine\item\enchantment\Enchantment;
use pocketmine\item\enchantment\ItemFlags;
use pocketmine\item\enchantment\Rarity;
use pocketmine\item\enchantment\StringToEnchantmentParser;

/** Stable save IDs: never reorder or reuse an existing entry. */
final class CustomEnchantment extends Enchantment{
    private const DEFINITIONS = [
        "glowing" => [10006, "Glowing", ItemFlags::HEAD, 1],
        "implants" => [10007, "Implants", ItemFlags::HEAD, 1],
        "gappler" => [10008, "Gappler", ItemFlags::HEAD, 1],
        "nutrition" => [10009, "Nutrition", ItemFlags::HEAD, 1],
        "water_breathing" => [10010, "Water Breathing", ItemFlags::HEAD, 1],
        "smelting_touch" => [10011, "Smelting Touch", ItemFlags::PICKAXE, 1],
        "recover" => [10012, "Recover", ItemFlags::SWORD, 1],
        "rage" => [10013, "Rage", ItemFlags::SWORD, 2],
        "gears" => [10014, "Gears", ItemFlags::SWORD, 3]
    ];
    /** @var array<string, self> */
    private static array $types = [];

    private function __construct(public readonly string $key, string $name, private int $itemFlag, int $level){
        parent::__construct($name, Rarity::COMMON, $itemFlag, ItemFlags::NONE, $level);
    }

    public static function register() : void{
        $map = EnchantmentIdMap::getInstance();
        $parser = StringToEnchantmentParser::getInstance();
        foreach(self::DEFINITIONS as $key => [$id, $name, $flag, $level]){
            if(isset(self::$types[$key])){continue;}
            if($map->fromId($id) !== null){throw new \RuntimeException("ID de enchant HCF ocupado: " . $id);}
            $type = new self($key, $name, $flag, $level);
            self::$types[$key] = $type;
            $map->register($id, $type);
            $parser->register($key, static fn() => $type);
        }
    }

    public function accepts(Item $item) : bool{
        return match($this->itemFlag){
            ItemFlags::HEAD => $item instanceof Armor && $item->getArmorSlot() === ArmorInventory::SLOT_HEAD,
            ItemFlags::PICKAXE => $item instanceof Pickaxe,
            ItemFlags::SWORD => $item instanceof Sword,
            default => false
        };
    }

    /** Commands/NBT can bypass item flags; gameplay always validates the real item. */
    public static function level(Item $item, string $key) : int{
        foreach($item->getEnchantments() as $instance){
            $type = $instance->getType();
            if($type instanceof self && $type->key === $key && $type->accepts($item)){
                return max(0, min($type->getMaxLevel(), $instance->getLevel()));
            }
        }
        return 0;
    }
}
