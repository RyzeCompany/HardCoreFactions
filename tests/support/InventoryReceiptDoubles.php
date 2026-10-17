<?php

declare(strict_types=1);

namespace pocketmine\item{
    use pocketmine\nbt\tag\CompoundTag;
    /** Only replace the server's item registry; NBT uses RyzeMP's real dependency. */
    class Item{
        public function __construct(private CompoundTag $data){}
        public function nbtSerialize(int $slot = -1) : CompoundTag{return clone $this->data;}
        public static function nbtDeserialize(CompoundTag $tag) : self{return new self(clone $tag);}
        public function isNull() : bool{return false;}
    }
}
namespace pocketmine\player{
    use pocketmine\nbt\tag\CompoundTag;
    /** Native inventory/character state is represented by a sentinel payload. */
    class Player{
        protected CompoundTag $data;
        public function __construct(CompoundTag $data){$this->initEntity($data);}
        protected function initEntity(CompoundTag $nbt) : void{$this->data = clone $nbt;}
        public function saveNBT() : CompoundTag{return clone $this->data;}
        public function inventorySentinel(string $value) : void{$this->data->setString("inventory", $value);}
    }
}
