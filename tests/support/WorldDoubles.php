<?php

declare(strict_types=1);

// Native portal class names and known constants from RyzeMP 94fbae770c2c.
namespace pocketmine\block{
    class BlockTypeIds{
        public const END_PORTAL_FRAME = 10256, MONSTER_SPAWNER = 10349, TNT = 10522;
    }
    class Block{
        public function __construct(private \pocketmine\world\Position $position, private int $typeId = 10496){}
        public function getPosition() : \pocketmine\world\Position{return $this->position;}
        public function getTypeId() : int{return $this->typeId;}
    }
    class EndPortalFrame extends Block{}
}
namespace pocketmine\world\dimension\portal\block{
    class EndPortal extends \pocketmine\block\Block{}
}
namespace pocketmine\event\player{
    class PlayerInteractEvent extends PlayerJoinEvent{
        use \pocketmine\event\TestCancellation;
        public const RIGHT_CLICK_BLOCK = 1;
        public function __construct(\pocketmine\player\Player $player, private \pocketmine\item\Item $item, private \pocketmine\block\Block $block){parent::__construct($player);}
        public function getAction() : int{return self::RIGHT_CLICK_BLOCK;}
        public function getItem() : \pocketmine\item\Item{return $this->item;}
        public function getBlock() : \pocketmine\block\Block{return $this->block;}
    }
}
