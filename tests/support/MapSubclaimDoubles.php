<?php

declare(strict_types=1);

// UI/event test doubles only. Public method names were checked against RyzeMP.
namespace pocketmine\math{
    class Facing{
        public const DOWN = 0, UP = 1, NORTH = 2, SOUTH = 3, WEST = 4, EAST = 5;
        public static function opposite(int $face) : int{return $face ^ 1;}
        public static function rotateY(int $face, bool $clockwise) : int{return [2 => 5, 5 => 3, 3 => 4, 4 => 2][$face];}
    }
}
namespace pocketmine\utils{
    class TextFormat{
        public static function clean(string $text, bool $removeFormat = true) : string{return preg_replace('/§./u', '', $text);}
    }
}
namespace pocketmine\event{interface Listener{}}
namespace pocketmine\block\utils{
    class SignText{
        public function __construct(private array $lines = ["", "", "", ""], private mixed $color = null, private bool $glow = false){}
        public function getLine(int $line) : string{return $this->lines[$line];}
        public function getLines() : array{return $this->lines;}
        public function getBaseColor() : mixed{return $this->color;}
        public function isGlowing() : bool{return $this->glow;}
    }
}
namespace pocketmine\block{
    use pocketmine\world\Position;
    class Block{
        public function __construct(protected Position $position){}
        public function getPosition() : Position{return $this->position;}
        public function getSide(int $face) : Block{
            [$dx, $dy, $dz] = [[0, -1, 0], [0, 1, 0], [0, 0, -1], [0, 0, 1], [-1, 0, 0], [1, 0, 0]][$face];
            return $this->position->getWorld()->getBlockAt($this->position->x + $dx, $this->position->y + $dy, $this->position->z + $dz);
        }
        public function getAffectedBlocks() : array{return [$this];}
    }
    class BaseSign extends Block{}
    class FloorSign extends BaseSign{}
    class WallSign extends BaseSign{
        public function getFacing() : int{return \pocketmine\math\Facing::NORTH;}
    }
    class WallHangingSign extends BaseSign{
        public function getFacing() : int{return \pocketmine\math\Facing::NORTH;}
    }
}
namespace pocketmine\block\tile{
    use pocketmine\world\Position;
    use pocketmine\block\utils\SignText;
    class Sign{
        public function __construct(private Position $p, public SignText $text){}
        public function getText() : SignText{return $this->text;}
        public function getPosition() : Position{return $this->p;}
    }
    class Chest{
        public ?Chest $pair = null;
        public function __construct(private Position $p){}
        public function getPosition() : Position{return $this->p;}
        public function getPair() : ?Chest{return $this->pair;}
    }
}
namespace pocketmine\event\block{
    use pocketmine\block\BaseSign;
    use pocketmine\block\utils\SignText;
    use pocketmine\player\Player;
    class SignChangeEvent{
        private bool $cancelled = false;
        public function __construct(private BaseSign $sign, private Player $player, private SignText $text, private bool $front = true){}
        public function getSign() : BaseSign{return $this->sign;}
        public function getPlayer() : Player{return $this->player;}
        public function getNewText() : SignText{return $this->text;}
        public function setNewText(SignText $text) : void{$this->text = $text;}
        public function isFrontFace() : bool{return $this->front;}
        public function cancel() : void{$this->cancelled = true;}
        public function isCancelled() : bool{return $this->cancelled;}
    }
}
namespace pocketmine\event\entity{
    use pocketmine\player\Player;
    class EntityDamageEvent{
        private bool $cancelled = false;
        public function __construct(private Player $entity){}
        public function getEntity() : Player{return $this->entity;}
        public function cancel() : void{$this->cancelled = true;}
        public function isCancelled() : bool{return $this->cancelled;}
    }
    class EntityDamageByEntityEvent extends EntityDamageEvent{
        public function __construct(private Player $damager, Player $entity){parent::__construct($entity);}
        public function getDamager() : Player{return $this->damager;}
    }
}
namespace pocketmine\event\player{
    class PlayerBucketEmptyEvent{
        private bool $cancelled = false;
        public function __construct(private \pocketmine\player\Player $player, private \pocketmine\block\Block $clicked, private int $face){}
        public function getPlayer() : \pocketmine\player\Player{return $this->player;}
        public function getBlockClicked() : \pocketmine\block\Block{return $this->clicked;}
        public function getBlockFace() : int{return $this->face;}
        public function cancel() : void{$this->cancelled = true;}
        public function isCancelled() : bool{return $this->cancelled;}
    }
}
