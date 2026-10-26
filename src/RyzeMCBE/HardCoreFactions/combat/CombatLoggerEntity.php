<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\combat;

use pocketmine\entity\Location;
use pocketmine\entity\NeverSavedWithChunkEntity;
use pocketmine\entity\Villager;
use pocketmine\event\entity\EntityDamageEvent;

/** SQL owns lifetime/state; this entity is never saved in a world chunk. */
final class CombatLoggerEntity extends Villager implements NeverSavedWithChunkEntity{
    public function __construct(Location $location, private LoggerManager $manager,
        public readonly string $ownerUuid, public readonly string $token, string $name, float $health){
        parent::__construct($location);
        $this->setCanSaveWithChunk(false);
        $this->setMaxHealth(60);
        $this->setHealth($health);
        $this->setNameTag("§7(Combat-Logger)§c" . $name);
        $this->setNameTagAlwaysVisible();
    }

    protected function entityBaseTick(int $tickDiff = 1) : bool{
        if(!$this->manager->active($this)){$this->flagForDespawn(); return false;}
        return parent::entityBaseTick($tickDiff);
    }

    public function attack(EntityDamageEvent $source) : void{
        parent::attack($source);
        if(!$source->isCancelled() && $this->isAlive()){$this->manager->checkpoint($this);}
    }

    protected function onDeath() : void{
        $this->manager->killed($this);
        $this->flagForDespawn();
    }

    public function getDrops() : array{return [];}
    public function getXpDropAmount() : int{return 0;}
}
