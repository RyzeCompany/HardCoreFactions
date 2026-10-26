<?php
declare(strict_types=1);
namespace RyzeMCBE\HardCoreFactions\staff;
use pocketmine\event\Listener;
use pocketmine\event\block\BlockBreakEvent;
use pocketmine\event\block\BlockPlaceEvent;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\event\entity\EntityItemPickupEvent;
use pocketmine\event\entity\EntityTeleportEvent;
use pocketmine\event\inventory\InventoryTransactionEvent;
use pocketmine\event\player\PlayerJoinEvent;
use pocketmine\event\player\PlayerQuitEvent;
use pocketmine\event\player\PlayerMoveEvent;
use pocketmine\event\player\PlayerDropItemEvent;
use pocketmine\event\player\PlayerInteractEvent;
use pocketmine\event\player\PlayerItemUseEvent;
use pocketmine\event\player\PlayerItemConsumeEvent;
use pocketmine\event\player\PlayerEntityInteractEvent;
use pocketmine\event\player\PlayerChatEvent;
use pocketmine\player\Player;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;

final class StaffListener implements Listener{
    public function __construct(private HardCoreFactions $core,private StaffManager $staff){}
    /** @priority HIGHEST */
    public function onJoin(PlayerJoinEvent $e) : void{if($this->core->isReady()){$this->staff->join($e->getPlayer());}}
    public function onQuit(PlayerQuitEvent $e) : void{$this->staff->quit($e->getPlayer());}
    /** @priority HIGHEST */
    public function onMove(PlayerMoveEvent $e) : void{if(($this->staff->frozen($e->getPlayer())||$this->staff->pending($e->getPlayer()))&&$e->getFrom()->distanceSquared($e->getTo())>0.0001){$e->cancel();}}
    /** @priority HIGHEST */
    public function onTeleport(EntityTeleportEvent $e) : void{if($e->getEntity() instanceof Player&&$this->staff->frozen($e->getEntity())){$e->cancel();}}
    /** @priority HIGHEST */
    public function onDamage(EntityDamageEvent $e) : void{
        $target=$e->getEntity();$source=$e instanceof EntityDamageByEntityEvent?$e->getDamager():null;
        if(($target instanceof Player&&($this->core->isStaff($target)||$this->staff->frozen($target)))||($source instanceof Player&&($this->core->isStaff($source)||$this->staff->frozen($source)))){$e->cancel();}
        if($source instanceof Player&&$target instanceof Player&&$this->staff->active($source)){$this->staff->tool($source,$source->getInventory()->getItemInHand()->getNamedTag()->getString('HCF_Staff',''),$target);}
    }
    /** @priority HIGHEST */
    public function onBreak(BlockBreakEvent $e) : void{if(($this->core->isStaff($e->getPlayer())&&!$this->staff->canBuild($e->getPlayer()))||$this->staff->frozen($e->getPlayer())){$e->cancel();}}
    /** @priority HIGHEST */
    public function onPlace(BlockPlaceEvent $e) : void{if(($this->core->isStaff($e->getPlayer())&&!$this->staff->canBuild($e->getPlayer()))||$this->staff->frozen($e->getPlayer())){$e->cancel();}}
    /** @priority HIGHEST */
    public function onInteract(PlayerInteractEvent $e) : void{
        $p=$e->getPlayer();$action=$e->getItem()->getNamedTag()->getString('HCF_Staff','');
        if(($this->core->isStaff($p)&&(!$this->staff->canBuild($p)||$action!==''))||$this->staff->frozen($p)){$e->cancel();}
        if($this->staff->active($p)){$this->staff->tool($p,$action);}
    }
    /** @priority HIGHEST */
    public function onEntity(PlayerEntityInteractEvent $e) : void{
        $p=$e->getPlayer();if($this->core->isStaff($p)||$this->staff->frozen($p)){$e->cancel();}
        if($this->staff->active($p)&&$e->getEntity() instanceof Player){$this->staff->tool($p,$p->getInventory()->getItemInHand()->getNamedTag()->getString('HCF_Staff',''),$e->getEntity());}
    }
    /** @priority HIGHEST */
    public function onUse(PlayerItemUseEvent $e) : void{
        $p=$e->getPlayer();if($this->core->isStaff($p)||$this->staff->frozen($p)){$e->cancel();}
        if($this->staff->active($p)){$this->staff->tool($p,$e->getItem()->getNamedTag()->getString('HCF_Staff',''));}
    }
    /** @priority HIGHEST */
    public function onConsume(PlayerItemConsumeEvent $e) : void{if($this->core->isStaff($e->getPlayer())||$this->staff->frozen($e->getPlayer())){$e->cancel();}}
    /** @priority HIGHEST */
    public function onLaunch(\pocketmine\event\entity\ProjectileLaunchEvent $e) : void{
        $owner=$e->getEntity()->getOwningEntity();if($owner instanceof Player&&($this->core->isStaff($owner)||$this->staff->frozen($owner))){$e->cancel();}
    }
    /** @priority HIGHEST */
    public function onBucketEmpty(\pocketmine\event\player\PlayerBucketEmptyEvent $e) : void{if(($this->core->isStaff($e->getPlayer())&&!$this->staff->canBuild($e->getPlayer()))||$this->staff->frozen($e->getPlayer())){$e->cancel();}}
    /** @priority HIGHEST */
    public function onBucketFill(\pocketmine\event\player\PlayerBucketFillEvent $e) : void{if(($this->core->isStaff($e->getPlayer())&&!$this->staff->canBuild($e->getPlayer()))||$this->staff->frozen($e->getPlayer())){$e->cancel();}}
    /** @priority HIGHEST */
    public function onDrop(PlayerDropItemEvent $e) : void{if($this->core->isStaff($e->getPlayer())||$this->staff->frozen($e->getPlayer())){$e->cancel();}}
    /** @priority HIGHEST */
    public function onPickup(EntityItemPickupEvent $e) : void{if($e->getEntity() instanceof Player&&($this->core->isStaff($e->getEntity())||$this->staff->frozen($e->getEntity()))){$e->cancel();}}
    /** @priority HIGHEST */
    public function onOpen(\pocketmine\event\inventory\InventoryOpenEvent $e) : void{
        if($this->core->isStaff($e->getPlayer())&&!$this->core->isVirtualInventory($e->getInventory())){$e->cancel();}
    }
    /** @priority HIGHEST */
    public function onTransaction(InventoryTransactionEvent $e) : void{
        $p=$e->getTransaction()->getSource();
        if($this->staff->pending($p)||$this->staff->frozen($p)){$e->cancel();return;}
        if(!$this->staff->active($p)){return;}
        foreach($e->getTransaction()->getInventories() as $inventory){if($this->core->isVirtualInventory($inventory)){return;}}
        $e->cancel();
    }
    /** @priority LOWEST */
    public function onChat(PlayerChatEvent $e) : void{if($this->core->isReady()&&$this->staff->chat($e->getPlayer(),$e->getMessage())){$e->cancel();}}
}
