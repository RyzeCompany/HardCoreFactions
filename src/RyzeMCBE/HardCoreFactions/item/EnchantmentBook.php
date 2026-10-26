<?php
declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\item;

use DomainException;
use pocketmine\item\Armor;
use pocketmine\item\Item;
use pocketmine\item\VanillaItems;
use pocketmine\item\enchantment\Enchantment;
use pocketmine\item\enchantment\EnchantmentInstance;
use pocketmine\item\enchantment\StringToEnchantmentParser;
use pocketmine\nbt\tag\CompoundTag;

/** One persistent, unstackable book per purchase. Names and lore are cosmetic. */
final class EnchantmentBook{
    public const TAG = 'HCF_EnchantBook';
    private const DEFINITIONS = [
        'speed' => ['Armaduras', 'Otorga velocidad mientras llevas la pieza equipada.'],
        'fire_resistance' => ['Armaduras', 'Otorga resistencia al fuego al equipar la pieza.'],
        'invisibility' => ['Armaduras', 'Otorga invisibilidad al equipar la pieza.'],
        'jump_boost' => ['Armaduras', 'Mejora el salto mientras llevas la pieza equipada.'],
        'night_vision' => ['Armaduras', 'Otorga vision nocturna al equipar la pieza.'],
        'glowing' => ['Cascos', 'Otorga vision nocturna mientras llevas el casco.'],
        'implants' => ['Cascos', 'Recupera alimento mientras caminas.'],
        'gappler' => ['Cascos', 'Reduce el cooldown de la manzana dorada normal.'],
        'nutrition' => ['Cascos', 'Puede recuperar alimento al golpear en PvP.'],
        'water_breathing' => ['Cascos', 'Permite respirar bajo el agua.'],
        'smelting_touch' => ['Picos', 'Funde los minerales compatibles al minar.'],
        'recover' => ['Espadas', 'Otorga regeneracion y absorcion al matar en PvP.'],
        'rage' => ['Espadas', 'Otorga fuerza segun el nivel al matar en PvP.'],
        'gears' => ['Espadas', 'Otorga velocidad segun el nivel al matar en PvP.']
    ];

    public static function keys() : array{return array_keys(self::DEFINITIONS);}
    public static function type(string $key) : Enchantment{
        if(!isset(self::DEFINITIONS[$key])){throw new DomainException('ce_book_invalid');}
        $type = StringToEnchantmentParser::getInstance()->parse($key);
        if(!$type instanceof ArmorEnchantment && !$type instanceof CustomEnchantment){throw new DomainException('ce_book_invalid');}
        return $type;
    }
    public static function roman(int $level) : string{return [1 => 'I', 2 => 'II', 3 => 'III'][$level] ?? (string) $level;}
    public static function equipment(string $key) : string{return self::DEFINITIONS[$key][0];}
    public static function description(string $key) : string{return self::DEFINITIONS[$key][1];}

    public static function create(string $key, int $level = 1) : Item{
        $type = self::type($key);
        if($level < 1 || $level > $type->getMaxLevel()){throw new DomainException('ce_book_invalid');}
        $book = VanillaItems::ENCHANTED_BOOK();
        // Different serials prevent vanilla stacking from hiding a book-on-book gesture.
        $book->getNamedTag()->setTag(self::TAG, CompoundTag::create()->setByte('version', 1)
            ->setString('enchant', $key)->setInt('level', $level)->setString('serial', bin2hex(random_bytes(16))));
        $book->setCustomName('§r§d'.$type->getName().' '.self::roman($level));
        $book->setLore(['§r§7'.self::description($key), '§r§7Equipo: §f'.self::equipment($key),
            '§r§7Nivel maximo: §f'.self::roman($type->getMaxLevel()),
            '§r§eColoca sobre una pieza en tu inventario.', '§r§eCombina dos libros iguales del mismo nivel.']);
        return $book;
    }

    public static function marked(Item $item) : bool{return $item->getNamedTag()->getTag(self::TAG) !== null;}

    /** Reject malformed tags, forged display names, stacks and out-of-range levels. */
    public static function read(Item $item) : ?array{
        try{
            if($item->getCount() !== 1 || $item->getTypeId() !== VanillaItems::ENCHANTED_BOOK()->getTypeId()){return null;}
            $tag = $item->getNamedTag()->getCompoundTag(self::TAG);
            if($tag === null || $tag->getByte('version', 0) !== 1 || !preg_match('/^[a-f0-9]{32}$/D', $tag->getString('serial', ''))){return null;}
            $key = $tag->getString('enchant', ''); $level = $tag->getInt('level', 0); $type = self::type($key);
            return $level >= 1 && $level <= $type->getMaxLevel() ? ['key' => $key, 'level' => $level] : null;
        }catch(\Throwable){return null;}
    }

    /** Compute a new item without touching either input inventory. */
    public static function result(Item $book, Item $target) : Item{
        $data = self::read($book);
        if($data === null){throw new DomainException('ce_book_invalid');}
        $type = self::type($data['key']); $level = $data['level'];
        if(self::marked($target)){
            $other = self::read($target);
            if($other === null){throw new DomainException('ce_book_invalid');}
            if($other !== $data){throw new DomainException('ce_book_mismatch');}
            if($level >= $type->getMaxLevel()){throw new DomainException('ce_book_maximum');}
            return self::create($data['key'], $level + 1);
        }
        if($target->getCount() !== 1 || !($type instanceof ArmorEnchantment ? $target instanceof Armor : $type->accepts($target))){
            throw new DomainException('ce_book_incompatible');
        }
        if($target->getEnchantmentLevel($type) >= $level){throw new DomainException('ce_book_not_upgrade');}
        $result = clone $target;
        return $result->addEnchantment(new EnchantmentInstance($type, $level));
    }
}
