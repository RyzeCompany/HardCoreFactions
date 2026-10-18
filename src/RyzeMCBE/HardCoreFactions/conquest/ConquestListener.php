<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\conquest;

use pocketmine\event\Listener;
use pocketmine\event\entity\EntityTeleportEvent;
use pocketmine\event\player\PlayerMoveEvent;
use pocketmine\event\player\PlayerQuitEvent;
use pocketmine\player\Player;
use RyzeMCBE\HardCoreFactions\faction\FactionManager;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;

final class ConquestListener implements Listener{
    public function __construct(private HardCoreFactions $core){}
    /** @priority MONITOR */
    public function onMove(PlayerMoveEvent $event) : void{
        if($this->core->isReady() && !$event->isCancelled()){$this->core->getConquestManager()->moved($event->getPlayer(), $event->getTo());}
    }
    /** @priority MONITOR */
    public function onTeleport(EntityTeleportEvent $event) : void{
        if($this->core->isReady() && !$event->isCancelled() && ($player = $event->getEntity()) instanceof Player){
            $this->core->getConquestManager()->moved($player, $event->getTo());
        }
    }
    /** @priority MONITOR */
    public function onQuit(PlayerQuitEvent $event) : void{
        if($this->core->isReady()){$this->core->getConquestManager()->release(FactionManager::uuid($event->getPlayer()));}
    }
}
