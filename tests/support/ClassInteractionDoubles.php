<?php

declare(strict_types=1);

namespace pocketmine\block{
    class Block{
        public function __construct(private \pocketmine\world\Position $position){}
        public function getPosition() : \pocketmine\world\Position{return $this->position;}
    }
    class Door extends Block{}
}
namespace pocketmine\event\player{
    class PlayerInteractEvent extends PlayerJoinEvent{
        use \pocketmine\event\TestCancellation;
        public const LEFT_CLICK_BLOCK = 0, RIGHT_CLICK_BLOCK = 1;
        public function __construct(\pocketmine\player\Player $player, private \pocketmine\item\Item $item, private \pocketmine\block\Block $block, private int $action = self::RIGHT_CLICK_BLOCK){parent::__construct($player);}
        public function getAction() : int{return $this->action;}
        public function getItem() : \pocketmine\item\Item{return clone $this->item;}
        public function getBlock() : \pocketmine\block\Block{return $this->block;}
    }
}
