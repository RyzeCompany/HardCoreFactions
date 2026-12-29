<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\claim;

use DomainException;
use pocketmine\block\Block;
use pocketmine\block\Door;
use pocketmine\block\Fence;
use pocketmine\block\FenceGate;
use pocketmine\block\ItemFrame;
use pocketmine\block\Trapdoor;
use pocketmine\block\inventory\BlockInventory;
use pocketmine\block\inventory\DoubleChestInventory;
use pocketmine\block\tile\Container;
use pocketmine\event\Listener;
use pocketmine\event\block\BlockBreakEvent;
use pocketmine\event\block\BlockBurnEvent;
use pocketmine\event\block\BlockExplodeEvent;
use pocketmine\event\block\BlockPlaceEvent;
use pocketmine\event\block\BlockSpreadEvent;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\event\entity\EntityExplodeEvent;
use pocketmine\event\entity\EntityTeleportEvent;
use pocketmine\event\entity\EntityTrampleFarmlandEvent;
use pocketmine\event\inventory\InventoryOpenEvent;
use pocketmine\event\inventory\InventoryTransactionEvent;
use pocketmine\event\inventory\HopperTransferItemEvent;
use pocketmine\event\block\BlockItemPickupEvent;
use pocketmine\event\player\PlayerBucketEmptyEvent;
use pocketmine\event\player\PlayerBucketFillEvent;
use pocketmine\event\player\PlayerChatEvent;
use pocketmine\event\player\PlayerDeathEvent;
use pocketmine\event\player\PlayerDropItemEvent;
use pocketmine\event\player\PlayerInteractEvent;
use pocketmine\event\player\PlayerJoinEvent;
use pocketmine\event\player\PlayerQuitEvent;
use pocketmine\event\player\PlayerMoveEvent;
use pocketmine\event\player\PlayerPostChunkSendEvent;
use pocketmine\inventory\Inventory;
use pocketmine\inventory\transaction\action\SlotChangeAction;
use pocketmine\item\Bucket;
use pocketmine\item\Axe;
use pocketmine\item\Fertilizer;
use pocketmine\item\FlintSteel;
use pocketmine\item\FireCharge;
use pocketmine\item\Hoe;
use pocketmine\item\Item;
use pocketmine\item\Shovel;
use pocketmine\player\Player;
use pocketmine\world\Position;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;
use RyzeMCBE\HardCoreFactions\faction\FactionManager;

/** Registered before SQL loads: mutations are blocked until claims are available. */
final class TerritoryListener implements Listener{
    public function __construct(private HardCoreFactions $core){}

    private function allowed(Player $player, Position $p) : bool{
        if(!$this->core->isReady()){return false;}
        $claims = $this->core->getClaimManager();
        if($claims->canBuild($player, $p)){return true;}
        $claims->deny($player, $p);
        return false;
    }


    /** A rank rule only applies in the actor's own faction claim. */
    private function ownAction(Player $player, Position $position, string $key) : bool{
        return $this->core->getFactionManager()->state()->permittedInOwnClaim(
            FactionManager::uuid($player),
            $position->getWorld()->getFolderName(),$position->getFloorX(),$position->getFloorZ(),$key);
    }

    /** @priority LOWEST
     * @handleCancelled
     */
    public function onBreak(BlockBreakEvent $event) : void{
        $player = $event->getPlayer();
        if(!$this->core->isReady()){$event->cancel(); return;}
        if(ClaimManager::isTool($event->getItem())){
            $event->cancel();
            try{$this->core->getClaimManager()->select($player, $event->getBlock()->getPosition(), 2);}
            catch(DomainException $e){$player->sendMessage($this->core->getMessages()->get($e->getMessage()));}
            return;
        }
        foreach($event->getBlock()->getAffectedBlocks() as $block){
            if(!$this->allowed($player, $block->getPosition()) || !$this->ownAction($player,$block->getPosition(),'block-break') || !$this->core->getSubclaimManager()->canModify($player, $block->getPosition())){$event->cancel(); return;}
        }
    }

    /** @priority LOWEST */
    public function onPlace(BlockPlaceEvent $event) : void{
        if(!$this->core->isReady()){$event->cancel(); return;}
        foreach($event->getTransaction()->getBlocks() as [$x, $y, $z, $block]){
            $p = new Position($x, $y, $z, $event->getBlockAgainst()->getPosition()->getWorld());
            if(!$this->allowed($event->getPlayer(), $p) || !$this->ownAction($event->getPlayer(),$p,'block-place') || !$this->core->getSubclaimManager()->canModify($event->getPlayer(), $p)){$event->cancel(); return;}
        }
    }

    /** @priority LOWEST
     * @handleCancelled
     */
    public function onInteract(PlayerInteractEvent $event) : void{
        if(!$this->core->isReady()){$event->cancel(); return;}
        $player = $event->getPlayer();
        if(ClaimManager::isTool($event->getItem())){
            if($event->getAction() === PlayerInteractEvent::RIGHT_CLICK_BLOCK){
                $event->cancel();
                try{$this->core->getClaimManager()->select($player, $event->getBlock()->getPosition(), 1);}
                catch(DomainException $e){$player->sendMessage($this->core->getMessages()->get($e->getMessage()));}
            }
            return;
        }
        $block = $event->getBlock();
        $item = $event->getItem();
        $p = $block->getPosition();
        if($this->core->getCrateManager()->at($p) !== null){return;}
        if(!$this->core->getSubclaimManager()->canAccess($player, $p)){
            $event->cancel(); $this->core->getClaimManager()->deny($player, $p); return;
        }
        $container = $p->getWorld()->getTile($p) instanceof Container;
        if($event->getAction()===PlayerInteractEvent::RIGHT_CLICK_BLOCK){
            if($container && !$this->ownAction($player,$p,'containers')){$event->cancel();return;}
            if(($block instanceof Door || $block instanceof Trapdoor || $block instanceof FenceGate || $block instanceof Fence) &&
                !$this->ownAction($player,$p,'doors')){$event->cancel();return;}
        }
        if($block instanceof Door || $block instanceof Trapdoor || $block instanceof FenceGate || $block instanceof Fence ||
            $block instanceof ItemFrame || $container || $item instanceof Bucket || $item instanceof Hoe || $item instanceof Shovel ||
            $item instanceof Axe || $item instanceof Fertilizer || $item instanceof FlintSteel || $item instanceof FireCharge){
            if(!$this->allowed($player, $p)){$event->cancel();}
        }
    }

    public function onEmpty(PlayerBucketEmptyEvent $event) : void{
        $clicked = $event->getBlockClicked();
        $destination = $clicked->getSide($event->getBlockFace())->getPosition();
        if(!$this->allowed($event->getPlayer(), $clicked->getPosition()) || !$this->allowed($event->getPlayer(), $destination) ||
            !$this->ownAction($event->getPlayer(),$destination,'block-place') ||
            !$this->core->getSubclaimManager()->canModify($event->getPlayer(), $clicked->getPosition()) ||
            !$this->core->getSubclaimManager()->canModify($event->getPlayer(), $destination)){$event->cancel();}
    }

    public function onFill(PlayerBucketFillEvent $event) : void{
        if(!$this->allowed($event->getPlayer(), $event->getBlockClicked()->getPosition()) ||
            !$this->ownAction($event->getPlayer(),$event->getBlockClicked()->getPosition(),'block-break') ||
            !$this->core->getSubclaimManager()->canModify($event->getPlayer(), $event->getBlockClicked()->getPosition())){$event->cancel();}
    }

    /** @priority LOWEST */
    public function onChat(PlayerChatEvent $event) : void{
        if($this->core->isReady() && $this->core->getClaimManager()->chat($event->getPlayer(), $event->getMessage())){$event->cancel();}
    }

    public function onDrop(PlayerDropItemEvent $event) : void{
        if(ClaimManager::isTool($event->getItem())){
            $event->cancel();
            $event->getPlayer()->sendMessage($this->core->getMessages()->get("player_not_drop_tool"));
        }
    }

    /** Includes both halves of a double chest crossing a territory boundary. */
    private function inventoryPositions(Inventory $inventory) : array{
        if($inventory instanceof \RyzeMCBE\HardCoreFactions\ui\ChestMenuInventory || $this->core->isVirtualInventory($inventory)){return [];}
        if($inventory instanceof DoubleChestInventory){
            return [$inventory->getLeftSide()->getHolder(), $inventory->getRightSide()->getHolder()];
        }
        return $inventory instanceof BlockInventory ? [$inventory->getHolder()] : [];
    }

    public function onOpen(InventoryOpenEvent $event) : void{
        foreach($this->inventoryPositions($event->getInventory()) as $p){
            if(!$this->allowed($event->getPlayer(), $p) || !$this->ownAction($event->getPlayer(),$p,'containers') || !$this->core->getSubclaimManager()->canAccess($event->getPlayer(), $p)){$event->cancel(); return;}
        }
    }

    public function onTransaction(InventoryTransactionEvent $event) : void{
        $transaction = $event->getTransaction();
        foreach($transaction->getActions() as $action){
            if(ClaimManager::isTool($action->getSourceItem()) || ClaimManager::isTool($action->getTargetItem())){
                $event->cancel(); return;
            }
            if($action instanceof SlotChangeAction){
                foreach($this->inventoryPositions($action->getInventory()) as $p){
                    if(!$this->allowed($transaction->getSource(), $p) || !$this->ownAction($transaction->getSource(),$p,'containers') || !$this->core->getSubclaimManager()->canAccess($transaction->getSource(), $p)){$event->cancel(); return;}
                }
            }
        }
    }

    /** @priority HIGHEST */
    public function onHopper(HopperTransferItemEvent $event) : void{
        if(!$this->core->isReady() || ClaimManager::isTool($event->getItem())){$event->cancel(); return;}
        $state = $this->core->getFactionManager()->state();
        $hopper = $event->getHopper()->getPosition();
        $origin = $state->regionAt($hopper->getWorld()->getFolderName(), $hopper->getFloorX(), $hopper->getFloorZ());
        foreach([$event->getSourceInventory(), $event->getDestinationInventory()] as $inventory){
            foreach($this->inventoryPositions($inventory) as $p){
                if(!$this->core->getSubclaimManager()->canAccess(null, $p)){$event->cancel(); return;}
                $region = $state->regionAt($p->getWorld()->getFolderName(), $p->getFloorX(), $p->getFloorZ());
                if(($origin["id"] ?? null) !== ($region["id"] ?? null) && !$this->core->getClaimManager()->canBuild(null, $p)){
                    $event->cancel(); return;
                }
            }
        }
    }

    /** Claim selection tools must not be vacuumed up by RyzeMP's hopper item pickup. */
    public function onHopperPickup(BlockItemPickupEvent $event) : void{
        if(ClaimManager::isTool($event->getItem())){$event->cancel();}
    }
    public function onDamage(EntityDamageEvent $event) : void{
        if(!$this->core->isReady()){$event->cancel(); return;}
        $claims = $this->core->getClaimManager();
        $entity = $event->getEntity();
        if($entity instanceof Player && ($claims->isGod($entity) || $claims->isSpawn($entity->getPosition()))){$event->cancel();}
        if($event instanceof EntityDamageByEntityEvent){
            $damager = $event->getDamager();
            if($damager instanceof Player && $claims->isSpawn($damager->getPosition())){$event->cancel();}
        }
    }

    private function vulnerableBlocks(array $blocks) : array{
        if(!$this->core->isReady()){return [];}
        return array_values(array_filter($blocks, fn(Block $b) : bool => !$this->core->isProtectedFixture($b->getPosition()) && $this->core->getClaimManager()->canBuild(null, $b->getPosition()) &&
            $this->core->getSubclaimManager()->canModify(null, $b->getPosition())));
    }

    public function onEntityExplosion(EntityExplodeEvent $event) : void{
        $event->setBlockList($this->vulnerableBlocks($event->getBlockList()));
        $event->setIgnitions($this->vulnerableBlocks($event->getIgnitions()));
    }

    public function onBlockExplosion(BlockExplodeEvent $event) : void{
        $event->setAffectedBlocks($this->vulnerableBlocks($event->getAffectedBlocks()));
        $event->setIgnitions($this->vulnerableBlocks($event->getIgnitions()));
    }

    public function onBurn(BlockBurnEvent $event) : void{
        if(!$this->core->isReady() || (!$this->core->getClaimManager()->canBuild(null, $event->getBlock()->getPosition()) ||
            !$this->core->getSubclaimManager()->canModify(null, $event->getBlock()->getPosition()))){$event->cancel();}
    }

    public function onSpread(BlockSpreadEvent $event) : void{
        if(!$this->core->isReady() || (!$this->core->getClaimManager()->allowsSpread($event->getBlock()->getPosition()) ||
            !$this->core->getSubclaimManager()->canModify(null, $event->getBlock()->getPosition()))){$event->cancel();}
    }

    public function onTrample(EntityTrampleFarmlandEvent $event) : void{
        $entity = $event->getEntity();
        if(!$this->core->isReady() || !$this->core->getClaimManager()->canBuild($entity instanceof Player ? $entity : null, $event->getBlock()->getPosition())){$event->cancel();}
    }

    public function onJoin(PlayerJoinEvent $event) : void{
        if($this->core->isReady()){$this->core->getClaimManager()->clear($event->getPlayer(), true);}
    }

    public function onQuit(PlayerQuitEvent $event) : void{
        if($this->core->isReady()){$this->core->getClaimManager()->clear($event->getPlayer(), true);}
    }

    public function onDeath(PlayerDeathEvent $event) : void{
        $event->setDrops(array_values(array_filter($event->getDrops(), static fn(Item $item) : bool => !ClaimManager::isTool($item))));
        if($this->core->isReady()){$this->core->getClaimManager()->clear($event->getPlayer());}
    }

    public function onMove(PlayerMoveEvent $event) : void{
        if($this->core->isReady()){$this->core->getClaimManager()->reconcileMap($event->getPlayer());}
    }

    public function onChunkSent(PlayerPostChunkSendEvent $event) : void{
        if($this->core->isReady()){$this->core->getClaimManager()->resendMarkers($event->getPlayer(), $event->getChunkX(), $event->getChunkZ());}
    }

    public function onTeleport(EntityTeleportEvent $event) : void{
        $entity = $event->getEntity();
        if($this->core->isReady() && $entity instanceof Player && $event->getFrom()->getWorld() !== $event->getTo()->getWorld()){
            $this->core->getClaimManager()->clear($entity);
        }
    }
}
