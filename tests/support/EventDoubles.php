<?php

declare(strict_types=1);

namespace pocketmine\player{enum GameMode{case SPECTATOR;}}
namespace pocketmine\item\enchantment{
    class EnchantmentInstance{public function __construct(object $type, int $level){}}
    class VanillaEnchantments{public static function PROTECTION() : object{return new \stdClass();}}
}
namespace {
    class EventPlayer extends \RyzeMCBE\HardCoreFactions\player\HcfPlayer{
        public ?\pocketmine\player\GameMode $mode=null;
        public function setGamemode(\pocketmine\player\GameMode $mode) : bool{$this->mode=$mode; return true;}
    }
}
