<?php

declare(strict_types=1);

// Focused native signatures from RyzeMP and its BedrockProtocol fork.
namespace pocketmine\world\sound{
    interface Sound{public function encode(\pocketmine\math\Vector3 $pos) : array;}
}
namespace pocketmine\network\mcpe\protocol\types{class LevelSoundEvent{public const THUNDER = "thunder";}}
namespace pocketmine\network\mcpe\protocol{
    class LevelSoundEventPacket{
        public static function nonActorSound(string $event, \pocketmine\math\Vector3 $pos, bool $disableRelativeVolume, int $extraData = -1) : self{
            $p = new self(); $p->event = $event; $p->position = $pos; return $p;
        }
        public string $event; public \pocketmine\math\Vector3 $position;
    }
}
namespace pocketmine\item{
    class Durable extends Item{
        public int $damage = 5;
        public string $customName = "";
        public function setDamage(int $damage) : self{$this->damage = $damage; return $this;}
        public function setCustomName(string $name) : self{$this->customName = $name; return $this;}
        public function getName() : string{return $this->customName === "" ? $this->kind : $this->customName;}
    }
    class Armor extends Durable{}
    class Tool extends Durable{}
}
namespace {
    class FeedbackWorld extends \pocketmine\world\World{
        public array $sounds = [];
        public array $entities = [];
        public function addSound(\pocketmine\math\Vector3 $p, \pocketmine\world\sound\Sound $sound, ?array $players = null) : void{$this->sounds[] = $sound->encode($p);}
        public function getNearbyEntities(object $box, ?object $except = null) : array{
            return array_filter($this->entities, fn($e) => $e !== $except && $e->getWorld() === $this && abs($e->x-$box->player->x) <= $box->range && abs($e->y-$box->player->y) <= $box->range && abs($e->z-$box->player->z) <= $box->range);
        }
    }
    class FeedbackPlayer extends \pocketmine\player\Player{
        public int $food = 0, $saturation = 0;
        public function getHungerManager() : object{return new class($this){
            public function __construct(private FeedbackPlayer $p){}
            public function setFood(int $food) : void{$this->p->food = $food;}
            public function setSaturation(int $saturation) : void{$this->p->saturation = $saturation;}
        };}
        public function getBoundingBox() : object{return new class($this){
            public int $range = 0;
            public function __construct(public FeedbackPlayer $player){}
            public function expandedCopy(int $x, int $y, int $z) : self{$copy = clone $this; $copy->range = $x; return $copy;}
        };}
    }
}
