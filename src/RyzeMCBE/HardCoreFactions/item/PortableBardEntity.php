<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\item;

use pocketmine\entity\Location;
use pocketmine\entity\NeverSavedWithChunkEntity;
use pocketmine\entity\Zombie;
use pocketmine\item\VanillaItems;

/** Temporary ability entity; its lifetime is managed by SpecialItemManager. */
final class PortableBardEntity extends Zombie implements NeverSavedWithChunkEntity{
    public function __construct(Location $location, public readonly string $owner){
        parent::__construct($location); $this->setCanSaveWithChunk(false);
        $this->setNameTag("§r§5§l§oSwox's §r§7Portable Bard"); $this->setNameTagAlwaysVisible();
        $this->getArmorInventory()->setContents([VanillaItems::GOLDEN_HELMET(), VanillaItems::GOLDEN_CHESTPLATE(), VanillaItems::GOLDEN_LEGGINGS(), VanillaItems::GOLDEN_BOOTS()]);
    }
    public function getDrops() : array{return [];}
    public function getXpDropAmount() : int{return 0;}
}
