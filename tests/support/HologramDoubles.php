<?php

declare(strict_types=1);

// Particle/chunk signatures checked against RyzeMCBE/RyzeMP; network rendering is not simulated.
namespace pocketmine\world\particle{
    class FloatingTextParticle{
        private bool $invisible = false;
        public function __construct(private string $text, private string $title = ""){}
        public function getText() : string{return $this->text;}
        public function setText(string $text) : void{$this->text = $text;}
        public function isInvisible() : bool{return $this->invisible;}
        public function setInvisible(bool $value = true) : void{$this->invisible = $value;}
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
    class HologramPlayer extends \pocketmine\player\Player{
        public array $received = [];
        public function hasReceivedChunk(int $x, int $z) : bool{return $this->received[$x.":".$z] ?? true;}
    }
    class HologramWorld extends \pocketmine\world\World{
        public array $particles = [];
        public function addParticle(\pocketmine\math\Vector3 $position, \pocketmine\world\particle\FloatingTextParticle $particle, ?array $players = null) : void{
            $this->particles[] = ["position" => clone $position, "id" => spl_object_id($particle),
                "text" => $particle->getText(), "hidden" => $particle->isInvisible(), "players" => $players];
        }
    }
}
