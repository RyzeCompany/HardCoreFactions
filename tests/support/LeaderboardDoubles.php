<?php
declare(strict_types=1);
namespace pocketmine\event\player;

/** Native event signature; native listener discovery checks the real class. */
class PlayerChangeSkinEvent extends PlayerJoinEvent{
    use \pocketmine\event\TestCancellation;
    public function __construct(\pocketmine\player\Player $player, private \pocketmine\entity\Skin $oldSkin, private \pocketmine\entity\Skin $newSkin){parent::__construct($player);}
    public function getOldSkin() : \pocketmine\entity\Skin{return $this->oldSkin;}
    public function getNewSkin() : \pocketmine\entity\Skin{return $this->newSkin;}
    public function setNewSkin(\pocketmine\entity\Skin $skin) : void{$this->newSkin = $skin;}
}
