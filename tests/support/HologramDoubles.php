<?php

declare(strict_types=1);

// Models RyzeMP's chunk recipient filter and stable particle actor IDs.
// Tracks delivered actors, not Bedrock's visual rendering or protocol translation.
namespace pocketmine\color{
    if(!class_exists(Color::class, false)){
        class Color{
            private function __construct(private int $code){}
            public static function fromARGB(int $code) : self{return new self($code);}
            public function toARGB() : int{return $this->code;}
        }
    }
}
namespace pocketmine\world\particle{
    interface Particle{public function encode(\pocketmine\math\Vector3 $position) : array;}
    class EffectParticle implements Particle{public function encode(\pocketmine\math\Vector3 $position) : array{return [];}}
    class FlameParticle extends EffectParticle{}
    class HeartParticle extends EffectParticle{}
    class EndermanTeleportParticle extends EffectParticle{}
    class EnchantmentTableParticle extends EffectParticle{}
    class CriticalParticle extends EffectParticle{}
    class HappyVillagerParticle extends EffectParticle{}
    class SmokeParticle extends EffectParticle{}
    class RedstoneParticle extends EffectParticle{}
    class DustParticle extends EffectParticle{public function __construct(public \pocketmine\color\Color $color){}}
    class EnchantParticle extends DustParticle{}
    class InstantEnchantParticle extends DustParticle{}
    class SnowballPoofParticle extends EffectParticle{}
    class WaterDripParticle extends EffectParticle{}
    class SplashParticle extends EffectParticle{}
    class LavaDripParticle extends EffectParticle{}
    class LavaParticle extends EffectParticle{}
    class AngryVillagerParticle extends EffectParticle{}
    class SporeParticle extends EffectParticle{}
    class InkParticle extends EffectParticle{}
    class EntityFlameParticle extends EffectParticle{}
    class PortalParticle extends EffectParticle{}
    class BlockBreakParticle extends EffectParticle{public function __construct(public object $block){}}
    class ItemBreakParticle extends EffectParticle{public function __construct(public \pocketmine\item\Item $item){}}
    class FloatingTextParticle implements Particle{
        private bool $invisible = false;
        private static int $nextId = 1;
        private ?int $entityId = null;
        public function __construct(private string $text, private string $title = ""){}
        public function getText() : string{return $this->text;}
        public function setText(string $text) : void{$this->text = $text;}
        public function isInvisible() : bool{return $this->invisible;}
        public function setInvisible(bool $value = true) : void{$this->invisible = $value;}
        public function getRuntimeId() : ?int{return $this->entityId;}
        public function encode(\pocketmine\math\Vector3 $position) : array{
            $packets = [];
            if($this->entityId !== null){$packets[] = new \HologramPacket($this->entityId, true, $this->text);}
            else{$this->entityId = self::$nextId++;}
            if(!$this->invisible){$packets[] = new \HologramPacket($this->entityId, false, $this->text);}
            return $packets;
        }
    }
}
namespace pocketmine\event\player{
    class PlayerPostChunkSendEvent extends PlayerJoinEvent{
        public function __construct(\pocketmine\player\Player $player, private int $chunkX, private int $chunkZ){parent::__construct($player);}
        public function getChunkX() : int{return $this->chunkX;}
        public function getChunkZ() : int{return $this->chunkZ;}
    }
}
namespace{
    final class HologramPacket{
        public function __construct(public int $actorUniqueId, public bool $hidden, public string $text){}
    }
    class HologramPlayer extends \pocketmine\player\Player{
        public array $received = [];
        public array $using = [];
        public array $actors = [];
        private ?object $hologramNetwork = null;
        public function hasReceivedChunk(int $x, int $z) : bool{return $this->received[$x.":".$z] ?? true;}
        public function isUsingChunk(int $x, int $z) : bool{return $this->using[$x.":".$z] ?? $this->hasReceivedChunk($x,$z);}
        public function getNetworkSession() : object{
            return $this->hologramNetwork ??= new class($this, parent::getNetworkSession()){
                public array $sent = [];
                public function __construct(private HologramPlayer $player, private object $base){}
                public function sendDataPacket(object $packet) : void{
                    $this->sent[] = $packet;
                    if($packet instanceof HologramPacket){
                        if($packet->hidden){unset($this->player->actors[$packet->actorUniqueId]);}
                        else{$this->player->actors[$packet->actorUniqueId] = $packet->text;}
                    }
                }
                public function __call(string $name, array $args) : mixed{return $this->base->$name(...$args);}
            };
        }
    }
    class HologramWorld extends \pocketmine\world\World{
        public array $particles = [];
        public array $effects = [];
        public function addParticle(\pocketmine\math\Vector3 $position, \pocketmine\world\particle\Particle $particle, ?array $players = null) : void{
            $players = array_values(array_filter($players ?? [], fn($player) => $player->getWorld() === $this &&
                $player->isUsingChunk($position->getFloorX() >> 4, $position->getFloorZ() >> 4)));
            if($players === []){return;}
            if(!$particle instanceof \pocketmine\world\particle\FloatingTextParticle){$this->effects[]=['position'=>clone $position,'particle'=>$particle,'players'=>$players];return;}
            $packets = $particle->encode($position);
            foreach($players as $player){foreach($packets as $packet){$player->getNetworkSession()->sendDataPacket($packet);}}
            $this->particles[] = ["position" => clone $position, "id" => spl_object_id($particle),
                "text" => $particle->getText(), "hidden" => $particle->isInvisible(), "players" => $players];
        }
    }
}
