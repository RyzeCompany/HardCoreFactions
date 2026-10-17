<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\item;

use pocketmine\entity\Consumable;
use pocketmine\entity\FoodSource;
use pocketmine\entity\Living;
use pocketmine\entity\effect\EffectInstance;
use pocketmine\entity\effect\VanillaEffects;

/** Preserve Vital's apple balance while keeping native consume events and inventory debits. */
final class HcfApple implements FoodSource{
    public function __construct(private Consumable $original, private bool $enchanted){}
    public function getFoodRestore() : int{return 6;}
    public function getSaturationRestore() : float{return 9.6;}
    public function requiresHunger() : bool{return false;}
    public function getAdditionalEffects() : array{
        return $this->enchanted ? [
            new EffectInstance(VanillaEffects::REGENERATION(),600,4), new EffectInstance(VanillaEffects::ABSORPTION(),2400,3),
            new EffectInstance(VanillaEffects::RESISTANCE(),6000), new EffectInstance(VanillaEffects::FIRE_RESISTANCE(),6000)
        ] : [new EffectInstance(VanillaEffects::REGENERATION(),100), new EffectInstance(VanillaEffects::ABSORPTION(),2400), new EffectInstance(VanillaEffects::RESISTANCE(),1400)];
    }
    public function onConsume(Living $consumer) : void{$this->original->onConsume($consumer);}
}
