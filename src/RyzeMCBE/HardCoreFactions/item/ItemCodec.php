<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\item;

use pocketmine\item\Item;
use pocketmine\nbt\LittleEndianNbtSerializer;
use pocketmine\nbt\TreeRoot;
use RuntimeException;

/** Lossless item data, including custom names, enchants, damage and private NBT. */
final class ItemCodec{
    public static function encode(Item $item) : string{
        return base64_encode((new LittleEndianNbtSerializer())->write(new TreeRoot($item->nbtSerialize())));
    }

    public static function decode(string $encoded) : Item{
        $bytes = base64_decode($encoded, true);
        if($bytes === false){throw new RuntimeException("Item SQL invalido.");}
        return Item::nbtDeserialize((new LittleEndianNbtSerializer())->read($bytes)->mustGetCompoundTag());
    }

    public static function encodeAll(array $items) : array{
        $result = [];
        foreach($items as $slot => $item){if(!$item->isNull()){$result[$slot] = self::encode($item);}}
        return $result;
    }

    public static function decodeAll(array $items) : array{
        $result = [];
        foreach($items as $slot => $encoded){$result[(int) $slot] = self::decode($encoded);}
        return $result;
    }
}
