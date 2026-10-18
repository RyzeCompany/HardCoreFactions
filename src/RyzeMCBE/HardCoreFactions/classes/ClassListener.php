<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\classes;

use pocketmine\event\Listener;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\event\player\PlayerDeathEvent;
use pocketmine\event\player\PlayerInteractEvent;
use pocketmine\event\player\PlayerItemUseEvent;
use pocketmine\event\player\PlayerQuitEvent;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;

final class ClassListener implements Listener{
    public function __construct(private HardCoreFactions $core){}
    /** @priority HIGHEST */
    public function onDamage(EntityDamageByEntityEvent $event) : void{
        if($this->core->isReady()){$this->core->getClassManager()->damage($event);}
    }
    /**
     * @priority MONITOR
     * @handleCancelled
     */
    public function onHit(EntityDamageByEntityEvent $event) : void{
        if($this->core->isReady()){$this->core->getClassManager()->acceptedHit($event);}
    }
    /** @priority HIGHEST */
    public function onUse(PlayerItemUseEvent $event) : void{
        if($this->core->isReady() && $this->core->getClassManager()->useItem($event->getPlayer(), $event->getItem())){$event->cancel();}
    }
    /**
     * A protected block may reject interaction without rejecting a class spell.
     * The event remains cancelled; class, player and PvP rules are checked again.
     * @priority HIGHEST
     * @handleCancelled
     */
    public function onInteract(PlayerInteractEvent $event) : void{
        if($event->getAction() === PlayerInteractEvent::RIGHT_CLICK_BLOCK && $this->core->isReady() &&
            $this->core->getClassManager()->useItem($event->getPlayer(), $event->getItem())){$event->cancel();}
    }
    public function onQuit(PlayerQuitEvent $event) : void{if($this->core->isReady()){$this->core->getClassManager()->clear($event->getPlayer(), true);}}
    public function onDeath(PlayerDeathEvent $event) : void{if($this->core->isReady()){$this->core->getClassManager()->clear($event->getPlayer());}}
}
