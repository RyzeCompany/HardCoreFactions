<?php

declare(strict_types=1);

namespace pocketmine\entity\projectile{class Arrow extends Projectile{} class Egg extends Projectile{}}
namespace pocketmine\entity\effect{
    class TestEffect{public function __construct(public string $name){}}
    class VanillaEffects{
        private static array $types=[];
        public static function __callStatic(string $name,array $args) : TestEffect{return self::$types[$name]??=new TestEffect($name);}
    }
    class EffectInstance{
        public function __construct(private TestEffect $type,private int $ticks,private int $amp=0){}
        public function getType() : TestEffect{return $this->type;}
        public function getAmplifier() : int{return $this->amp;}
        public function getDuration() : int{return $this->ticks;}
        public function decreaseDuration(int $ticks) : void{$this->ticks-=$ticks;}
        public function hasExpired() : bool{return $this->ticks<=0;}
    }
    class TestEffects{
        private array $active=[];
        public function get(TestEffect $type) : ?EffectInstance{return $this->active[$type->name]??null;}
        public function canAdd(EffectInstance $effect) : bool{$old=$this->get($effect->getType());return $old===null || $old->getAmplifier()<$effect->getAmplifier() || ($old->getAmplifier()===$effect->getAmplifier() && $old->getDuration()<=$effect->getDuration());}
        public function add(EffectInstance $effect) : bool{if(!$this->canAdd($effect)){return false;}$this->active[$effect->getType()->name]=$effect;return true;}
        public function remove(TestEffect $type) : void{unset($this->active[$type->name]);}
    }
}
