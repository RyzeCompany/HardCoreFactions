<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\combat;

use pocketmine\event\Listener;
use pocketmine\event\block\BlockBreakEvent;
use pocketmine\event\block\BlockPlaceEvent;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\event\entity\EntityItemPickupEvent;
use pocketmine\event\entity\EntityTeleportEvent;
use pocketmine\event\entity\ProjectileLaunchEvent;
use pocketmine\event\inventory\InventoryTransactionEvent;
use pocketmine\event\player\PlayerDropItemEvent;
use pocketmine\event\player\PlayerCreationEvent;
use pocketmine\event\player\PlayerInteractEvent;
use pocketmine\event\player\PlayerItemUseEvent;
use pocketmine\event\player\PlayerItemConsumeEvent;
use pocketmine\event\player\PlayerJoinEvent;
use pocketmine\event\player\PlayerLoginEvent;
use pocketmine\event\player\PlayerMoveEvent;
use pocketmine\event\player\PlayerQuitEvent;
use pocketmine\player\Player;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;
use RyzeMCBE\HardCoreFactions\player\HcfPlayer;

final class LoggerListener implements Listener{
    public function __construct(private HardCoreFactions $core){}
    /** @priority LOWEST */
    public function onCreate(PlayerCreationEvent $event) : void{
        $event->setBaseClass(HcfPlayer::class);
        $event->setPlayerClass(HcfPlayer::class);
    }
    private function pending(Player $p) : bool{
        return !$this->core->isReady() || $this->core->staffPending($p) || $this->core->getLoggerManager()->isPending($p) || $this->core->getDeliveryManager()->pending($p);
    }

    /** @priority HIGHEST */
    public function onLogin(PlayerLoginEvent $event) : void{
        if(!$this->core->isReady()){
            $event->setKickMessage("§cLos datos HCF se estan cargando. Vuelve a conectar."); $event->cancel(); return;
        }
        if(!$this->core->getLoggerManager()->login($event->getPlayer())){
            $event->setKickMessage("§cVuelve a conectar para cargar tu estado HCF."); $event->cancel();
        }
    }

    public function onJoin(PlayerJoinEvent $event) : void{
        if($this->core->isReady()){$this->core->getLoggerManager()->joined($event->getPlayer());}
    }

    /** @priority LOWEST */
    public function onQuit(PlayerQuitEvent $event) : void{
        if($this->core->isReady()){$this->core->getLoggerManager()->quit($event->getPlayer());}
    }

    /** @priority HIGHEST */
    public function onDamage(EntityDamageEvent $event) : void{
        if(!$this->core->isReady()){$event->cancel(); return;}
        $this->core->getLoggerManager()->protect($event);
        if($event->getEntity() instanceof Player && $this->pending($event->getEntity())){$event->cancel();}
        if($event instanceof \pocketmine\event\entity\EntityDamageByEntityEvent && ($attacker = $event->getDamager()) instanceof Player && $this->pending($attacker)){$event->cancel();}
    }

    /** @priority MONITOR */
    public function onHurt(EntityDamageEvent $event) : void{
        if(!$event->isCancelled() && $this->core->isReady() && $event->getEntity() instanceof Player){
            $this->core->getLoggerManager()->cancelLogout($event->getEntity());
        }
    }

    /** @priority HIGHEST */
    public function onFire(\pocketmine\event\entity\EntityCombustByEntityEvent $event) : void{
        if(!$this->core->isReady()){$event->cancel(); return;}
        $this->core->getLoggerManager()->protectCombust($event);
    }

    public function onMove(PlayerMoveEvent $event) : void{
        if(!$this->core->isReady() || $this->core->getLoggerManager()->isPending($event->getPlayer())){$event->cancel(); return;}
        if($event->getFrom()->distanceSquared($event->getTo()) > 0.0001){$this->core->getLoggerManager()->cancelLogout($event->getPlayer());}
    }

    /** @priority MONITOR */
    public function onTeleport(EntityTeleportEvent $event) : void{
        if(!$event->isCancelled() && $this->core->isReady() && $event->getEntity() instanceof Player){
            $this->core->getLoggerManager()->cancelLogout($event->getEntity());
        }
    }

    public function onBreak(BlockBreakEvent $event) : void{if($this->pending($event->getPlayer())){$event->cancel();}}
    public function onPlace(BlockPlaceEvent $event) : void{if($this->pending($event->getPlayer())){$event->cancel();}}
    public function onInteract(PlayerInteractEvent $event) : void{if($this->pending($event->getPlayer())){$event->cancel();}}
    public function onUse(PlayerItemUseEvent $event) : void{if($this->pending($event->getPlayer())){$event->cancel();}}
    /** @priority HIGHEST */
    public function onConsume(PlayerItemConsumeEvent $event) : void{
        // Eating may have started before a delivery became pending.
        if($this->pending($event->getPlayer())){$event->cancel();}
    }
    /** @priority HIGHEST */
    public function onLaunch(ProjectileLaunchEvent $event) : void{
        // Releasing a drawn bow does not fire a new PlayerItemUseEvent.
        $owner = $event->getEntity()->getOwningEntity();
        if($owner instanceof Player && $this->pending($owner)){$event->cancel();}
    }
    public function onDrop(PlayerDropItemEvent $event) : void{if($this->pending($event->getPlayer())){$event->cancel();}}
    public function onTransaction(InventoryTransactionEvent $event) : void{
        if($this->pending($event->getTransaction()->getSource())){$event->cancel();}
    }
    public function onPickup(EntityItemPickupEvent $event) : void{
        if($event->getEntity() instanceof Player && $this->pending($event->getEntity())){$event->cancel();}
    }
}
