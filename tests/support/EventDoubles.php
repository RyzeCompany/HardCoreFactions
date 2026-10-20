<?php

declare(strict_types=1);

namespace pocketmine\item\enchantment{
    class EnchantmentInstance{public function __construct(object $type, int $level){}}
    class VanillaEnchantments{public static function PROTECTION() : object{return new \stdClass();}}
}
namespace {
    class EventPlayer extends \RyzeMCBE\HardCoreFactions\player\HcfPlayer{}
}
