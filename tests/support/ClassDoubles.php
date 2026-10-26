<?php

declare(strict_types=1);

namespace pocketmine\entity\projectile{class Arrow extends Projectile{} class Egg extends Projectile{}}
namespace pocketmine\entity\effect{
    class TestEffect{public function __construct(public string $name){}public function getName():string{return $this->name;}}
    class VanillaEffects{
        private static array $types=[];
        public static function __callStatic(string $name,array $args) : TestEffect{return self::$types[$name]??=new TestEffect($name);}
    }
    class EffectInstance{
        public function __construct(private TestEffect $type,private int $ticks,private int $amp=0,private bool $visible=true,private bool $ambient=false,private mixed $overrideColor=null,private bool $infinite=false){}
        public function getColor():object{return $this->overrideColor??new class{public function toARGB():int{return 0xff123456;}};}
        public function isVisible():bool{return $this->visible;}
        public function isAmbient():bool{return $this->ambient;}
        public function isInfinite():bool{return $this->infinite;}
        public function getEffectLevel():int{return $this->amp+1;}
        public function getType() : TestEffect{return $this->type;}
        public function getAmplifier() : int{return $this->amp;}
        public function getDuration() : int{return $this->ticks;}
        public function decreaseDuration(int $ticks) : void{$this->ticks-=$ticks;}
        public function hasExpired() : bool{return $this->ticks<=0;}
    }
    class TestEffects{
        private array $active=[];
        public function all():array{return $this->active;}
        public function clear():void{$this->active=[];}
        public function get(TestEffect $type) : ?EffectInstance{return $this->active[$type->name]??null;}
        public function canAdd(EffectInstance $effect) : bool{$old=$this->get($effect->getType());return $old===null || $old->getAmplifier()<$effect->getAmplifier() || ($old->getAmplifier()===$effect->getAmplifier() && $old->getDuration()<=$effect->getDuration());}
        public function add(EffectInstance $effect) : bool{if(!$this->canAdd($effect)){return false;}$this->active[$effect->getType()->name]=$effect;return true;}
        public function remove(TestEffect $type) : void{unset($this->active[$type->name]);}
    }
}
