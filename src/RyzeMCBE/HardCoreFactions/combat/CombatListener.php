<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\combat;

use pocketmine\entity\object\ItemEntity;
use pocketmine\event\Listener;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\event\entity\EntityCombustByEntityEvent;
use pocketmine\event\entity\EntityItemPickupEvent;
use pocketmine\event\entity\EntityTeleportEvent;
use pocketmine\event\player\PlayerDeathEvent;
use pocketmine\event\player\PlayerJoinEvent;
use pocketmine\event\player\PlayerMoveEvent;
use pocketmine\event\player\PlayerQuitEvent;
use pocketmine\event\player\PlayerRespawnEvent;
use pocketmine\player\Player;

/** Registered after SQL activation; territory already blocks damage during load. */
final class CombatListener implements Listener{
    public function __construct(private CombatManager $combat){}

    public function onJoin(PlayerJoinEvent $event) : void{$this->combat->connect($event->getPlayer());}
    public function onQuit(PlayerQuitEvent $event) : void{$this->combat->disconnect($event->getPlayer());}
    public function onDeath(PlayerDeathEvent $event) : void{$this->combat->death($event->getPlayer());}

    /** @priority MONITOR */
    public function onRespawn(PlayerRespawnEvent $event) : void{
        $this->combat->respawn($event->getPlayer(), $event->getRespawnPosition());
    }

    /** @priority HIGHEST */
    public function onDamage(EntityDamageEvent $event) : void{$this->combat->protectDamage($event);}

    /** @priority MONITOR */
    public function onAcceptedHit(EntityDamageByEntityEvent $event) : void{$this->combat->acceptedHit($event);}

    /** @priority HIGHEST */
    public function onCombust(EntityCombustByEntityEvent $event) : void{$this->combat->protectCombust($event);}

    /** @priority HIGHEST */
    public function onMove(PlayerMoveEvent $event) : void{
        if(!$this->combat->canEnter($event->getPlayer(), $event->getFrom(), $event->getTo())){$event->cancel();}
    }

    /** @priority MONITOR */
    public function onMoved(PlayerMoveEvent $event) : void{
        if(!$event->isCancelled()){$this->combat->location($event->getPlayer(), $event->getTo());}
    }

    /** @priority HIGHEST */
    public function onTeleport(EntityTeleportEvent $event) : void{
        $player = $event->getEntity();
        // RyzeMP teleports the dead player before restoring health on respawn.
        if($player instanceof Player && $player->isAlive() && !$this->combat->canEnter($player, $event->getFrom(), $event->getTo())){$event->cancel();}
    }

    /** @priority MONITOR */
    public function onTeleported(EntityTeleportEvent $event) : void{
        if(!$event->isCancelled() && ($player = $event->getEntity()) instanceof Player){$this->combat->location($player, $event->getTo());}
    }

    public function onPickup(EntityItemPickupEvent $event) : void{
        $player = $event->getEntity();
        if($player instanceof Player && $event->getOrigin() instanceof ItemEntity && !$this->combat->canPickup($player)){$event->cancel();}
    }
}
