<?php
declare(strict_types=1);
namespace RyzeMCBE\HardCoreFactions\airdrop;
use pocketmine\entity\NeverSavedWithChunkEntity;
use pocketmine\entity\object\FallingBlock;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\nbt\tag\CompoundTag;
/** Reuses RyzeMP's per-client falling-block codec; only the manager controls movement and landing. */
final class AirDropVisual extends FallingBlock implements NeverSavedWithChunkEntity{
    protected function initEntity(CompoundTag $nbt) : void{parent::initEntity($nbt);$this->setCanSaveWithChunk(false);}
    protected function getInitialGravity() : float{return 0.0;}
    protected function getInitialDragMultiplier() : float{return 0.0;}
    protected function entityBaseTick(int $tickDiff=1) : bool{return false;}
    public function isImmobile() : bool{return true;}
    public function canBeCollidedWith() : bool{return false;}
    public function attack(EntityDamageEvent $source) : void{$source->cancel();}
}
