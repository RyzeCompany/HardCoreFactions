<?php
declare(strict_types=1);
namespace RyzeMCBE\HardCoreFactions\item;

use pocketmine\entity\Entity;
use pocketmine\entity\EntitySizeInfo;
use pocketmine\entity\NeverSavedWithChunkEntity;
use pocketmine\nbt\tag\CompoundTag;

/** Zap's short-lived visual actor has no fire or lightning damage. */
final class RewardLightning extends Entity implements NeverSavedWithChunkEntity{
    public static function getNetworkTypeId() : string{return 'minecraft:lightning_bolt';}
    protected function getInitialSizeInfo() : EntitySizeInfo{return new EntitySizeInfo(0.1,0.1);}
    protected function getInitialDragMultiplier() : float{return 0.0;}
    protected function getInitialGravity() : float{return 0.0;}
    protected function initEntity(CompoundTag $nbt) : void{parent::initEntity($nbt);$this->setCanSaveWithChunk(false);}
    protected function entityBaseTick(int $tickDiff=1) : bool{parent::entityBaseTick($tickDiff);if($this->ticksLived>=3){$this->flagForDespawn();}return true;}
    public function canBeCollidedWith() : bool{return false;}
}
