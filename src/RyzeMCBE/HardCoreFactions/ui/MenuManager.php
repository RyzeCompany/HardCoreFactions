<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\ui;

use Closure;
use pocketmine\inventory\Inventory;
use pocketmine\block\inventory\CraftingTableInventory;
use pocketmine\block\VanillaBlocks;
use pocketmine\event\Listener;
use pocketmine\event\entity\EntityTeleportEvent;
use pocketmine\event\inventory\InventoryCloseEvent;
use pocketmine\event\inventory\InventoryTransactionEvent;
use pocketmine\event\player\PlayerPostChunkSendEvent;
use pocketmine\event\player\PlayerQuitEvent;
use pocketmine\inventory\transaction\action\SlotChangeAction;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\network\mcpe\protocol\BlockActorDataPacket;
use pocketmine\network\mcpe\protocol\UpdateBlockPacket;
use pocketmine\network\mcpe\protocol\types\BlockPosition;
use pocketmine\network\mcpe\protocol\types\CacheableNbt;
use pocketmine\player\Player;
use pocketmine\promise\Promise;
use pocketmine\scheduler\ClosureTask;
use pocketmine\world\Position;
use RyzeMCBE\HardCoreFactions\faction\FactionManager;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;
use RyzeMCBE\HardCoreFactions\libs\invmenu\InvMenu;
use RyzeMCBE\HardCoreFactions\libs\invmenu\InvMenuHandler;
use RyzeMCBE\HardCoreFactions\libs\invmenu\transaction\InvMenuTransaction;
use RyzeMCBE\HardCoreFactions\libs\invmenu\transaction\InvMenuTransactionResult;
use RyzeMCBE\HardCoreFactions\ui\dynamic\DynamicMenuPage;
use RyzeMCBE\HardCoreFactions\ui\dynamic\DynamicMenuSession;

final class MenuManager implements Listener{
    private array $sessions = [];
    private array $enderMenus = [];
    private array $catalogues = [];
    /** @var array<string, DynamicMenuSession> */
    private array $dynamicCatalogues = [];
    private array $editors = [];
    private array $editorClosed = [];
    /** Double-chest editor with a per-transaction authorization check and an optimistic save callback. */
    public function editDoubleChest(Player $player,string $title,array $items,Closure $allowed,Closure $save) : void{
        $this->editInventory($player,$title,$items,$allowed,$save);
    }
    public function editInventory(Player $player,string $title,array $items,Closure $allowed,Closure $save,string $type=InvMenu::TYPE_DOUBLE_CHEST,bool $internalOnly=false,?Closure $closed=null) : void{
        if(!$this->core->isReady() || !$allowed($player)){return;}
        $this->replace($player);$id=FactionManager::uuid($player);
        $menu=InvMenu::create($type);$menu->setName($title);$menu->getInventory()->setContents($items);
        $this->editors[$id]=$menu;
        if($closed!==null){$this->editorClosed[$id]=$closed;}
        $menu->setListener(function(InvMenuTransaction $tx) use($menu,$allowed,$internalOnly):InvMenuTransactionResult{
            if(!$this->core->isReady() || !$allowed($tx->getPlayer())){return $tx->discard();}
            if($internalOnly){
                foreach($tx->getTransaction()->getActions() as $action){
                    if(!$action instanceof SlotChangeAction || $action->getInventory()!==$menu->getInventory()){return $tx->discard();}
                }
            }
            return $tx->continue();
        });
        $menu->setInventoryCloseListener(function(Player $p,Inventory $inventory) use($menu,$allowed,$save):void{
            $id=FactionManager::uuid($p);
            if(($this->editors[$id]??null)!==$menu){return;}
            unset($this->editors[$id]);$items=$inventory->getContents();$menu->setInventory(null);
            $this->editorFinished($id);
            if($this->core->isReady() && $allowed($p)){$save($p,$items);}
        });
        $menu->send($player,callback:function(bool $success) use($player,$id,$menu):void{
            if(!$success && ($this->editors[$id]??null)===$menu){unset($this->editors[$id]);$menu->setInventory(null);$this->editorFinished($id);}
            elseif($success && !$this->core->isReady()){$this->closeEditor($player);}
        });
    }
    private function editorFinished(string $id) : void{
        $closed=$this->editorClosed[$id]??null;unset($this->editorClosed[$id]);if($closed!==null){$closed();}
    }
    private function closeEditor(Player $player) : void{
        $id=FactionManager::uuid($player);$menu=$this->editors[$id]??null;if($menu===null){return;}
        unset($this->editors[$id]);
        $this->editorFinished($id);
        if($player->getCurrentWindow()===$menu->getInventory()){$player->removeCurrentWindow();}
        $session=InvMenuHandler::getPlayerManager()->getNullable($player);
        if($session?->dispatcher!==null){$queued=$session->dispatcher->after_finalization;$session->dispatcher->after_finalization=null;if($queued!==null && $queued[2]!==null){$queued[2](false);}}
        $session?->finalize();$menu->setInventory(null);
    }
    /**
     * Legacy API. Opt in to in-place navigation with a stable, module-specific
     * scope. Unscoped catalogues continue to open their own window.
     */
    public function catalogue(Player $player,string $title,array $items,?Closure $select=null,string $type=InvMenu::TYPE_DOUBLE_CHEST,?int $exitSlot=49,?string $scope=null) : void{
        $this->presentDynamic($player,new DynamicMenuPage($title,$items,$select,$exitSlot),$type,$scope,false);
    }

    /** HCF-only API with explicit pages, history and refresh. */
    public function openDynamic(Player $player,string $scope,DynamicMenuPage $page,string $type=InvMenu::TYPE_DOUBLE_CHEST) : void{
        if($scope===''){throw new \InvalidArgumentException('Empty dynamic menu scope');}
        $this->presentDynamic($player,$page,$type,$scope,true);
    }
    public function dynamic(Player $player) : ?DynamicMenuSession{
        $id=FactionManager::uuid($player);
        $session=$this->dynamicCatalogues[$id]??null;
        if($session===null || $session->isClosed() || $player->getCurrentWindow()!==$session->getMenu()->getInventory()){return null;}
        return $session;
    }
    public function navigateDynamic(Player $player,DynamicMenuPage $page) : bool{
        $session=$this->dynamic($player);
        if($session===null){return false;}
        $session->navigate($page);
        return true;
    }
    public function backDynamic(Player $player) : bool{return $this->dynamic($player)?->back()??false;}
    public function refreshDynamic(Player $player) : bool{return $this->dynamic($player)?->refresh()??false;}

    private function presentDynamic(Player $player,DynamicMenuPage $page,string $type,?string $scope,bool $pushHistory) : void{
        if(!$this->core->isReady()){return;}
        $uuid=FactionManager::uuid($player);
        $previous=$this->dynamic($player);
        if($scope!==null && $previous!==null && $previous->scope===$scope && $previous->type===$type){
            $previous->render($page,$pushHistory);
            return;
        }
        $this->replace($player);
        $menu=InvMenu::create($type);
        $menu->setName($page->title);
        $session=new DynamicMenuSession($menu,$type,$scope);
        $session->render($page);
        $this->catalogues[$uuid]=$menu;
        $this->dynamicCatalogues[$uuid]=$session;
        $menu->setListener(function(InvMenuTransaction $transaction) use($menu,$session):InvMenuTransactionResult{
            $result=$transaction->discard();
            $page=$session->getPage();
            $slot=$transaction->getAction()->getSlot();
            if($page===null || ($slot!==$page->exitSlot && $page->onSelect===null)){return $result;}
            $revision=$session->revision();
            $result->then(function(Player $p) use($menu,$session,$slot,$revision):void{
                $uuid=FactionManager::uuid($p);
                if(!$this->core->isReady() || !$p->isConnected() || !$p->isAlive() ||
                    ($this->dynamicCatalogues[$uuid]??null)!==$session ||
                    $p->getCurrentWindow()!==$menu->getInventory() || !$session->reserve($revision)){return;}
                $world=$p->getWorld();
                // Exit the InvMenu network ACK callback before modifying slots.
                $this->core->getScheduler()->scheduleDelayedTask(new ClosureTask(function() use($p,$uuid,$world,$menu,$session,$slot,$revision):void{
                    if(!$session->isPending($revision)){return;}
                    if(!$this->core->isReady() || !$p->isConnected() || !$p->isAlive() || $p->getWorld()!==$world ||
                        ($this->dynamicCatalogues[$uuid]??null)!==$session ||
                        $p->getCurrentWindow()!==$menu->getInventory()){
                        $session->release($revision);
                        return;
                    }
                    $page=$session->getPage();
                    $session->release($revision);
                    if($page===null){return;}
                    if($slot===$page->exitSlot){$p->removeCurrentWindow();}
                    elseif($page->onSelect!==null){($page->onSelect)($p,$slot);}
                }),1);
            });
            return $result;
        });
        $menu->setInventoryCloseListener(function(Player $p,Inventory $inventory) use($menu,$session):void{
            $id=FactionManager::uuid($p);
            if(($this->catalogues[$id]??null)===$menu){unset($this->catalogues[$id]);}
            if(($this->dynamicCatalogues[$id]??null)===$session){unset($this->dynamicCatalogues[$id]);}
            $session->close();
            $menu->setInventory(null);
        });
        $menu->send($player,callback:function(bool $success) use($player,$uuid,$menu,$session):void{
            if(!$success && ($this->catalogues[$uuid]??null)===$menu){
                unset($this->catalogues[$uuid],$this->dynamicCatalogues[$uuid]);
                $session->close();
                $menu->setInventory(null);
            }elseif($success && !$this->core->isReady()){$this->closeCatalogue($player);}
        });
    }
    private function closeCatalogue(Player $player) : void{
        $uuid=FactionManager::uuid($player);
        $menu=$this->catalogues[$uuid]??null;
        $dynamic=$this->dynamicCatalogues[$uuid]??null;
        unset($this->catalogues[$uuid],$this->dynamicCatalogues[$uuid]);
        $dynamic?->close();
        if($menu===null){return;}
        if($player->getCurrentWindow()===$menu->getInventory()){$player->removeCurrentWindow();}
        // Invalidate any queued open before finalizing the network session.
        $session=InvMenuHandler::getPlayerManager()->getNullable($player);
        if($session?->dispatcher!==null){
            $queued=$session->dispatcher->after_finalization;
            $session->dispatcher->after_finalization=null;
            if($queued!==null && $queued[2]!==null){$queued[2](false);}
        }
        $session?->finalize();
        $menu->setInventory(null);
    }
    public function closeCatalogues() : void{foreach($this->core->getServer()->getOnlinePlayers() as $p){$this->closeCatalogue($p);}}
    public function __construct(private HardCoreFactions $core){}

    public function show(Player $player, string $title, array $items, ?Closure $select = null, ?Closure $save = null) : void{
        if(!$this->core->isReady()){return;}
        $this->replace($player);
        $position = $player->getPosition(); $world = $position->getWorld();
        $p = new Position($position->getFloorX(), max($world->getMinY(), min($world->getMaxY() - 1, $position->getFloorY() + 3)), $position->getFloorZ(), $world);
        $inventory = new ChestMenuInventory($p);
        $inventory->setContents($items);
        $this->sessions[FactionManager::uuid($player)] = ["inventory" => $inventory, "title" => $title, "select" => $select, "save" => $save, "editable" => $save !== null, "admin" => true, "craft" => false];
        $this->prepare($player, $inventory);
    }

    public function owns(Inventory $inventory) : bool{
        foreach($this->editors as $menu){if($menu->getInventory()===$inventory){return true;}}
        foreach($this->catalogues as $menu){if($menu->getInventory() === $inventory){return true;}}
        foreach($this->sessions as $session){if($session["inventory"] === $inventory){return true;}}
        foreach($this->enderMenus as $menu){if($menu->getInventory() === $inventory){return true;}}
        return false;
    }
    public function portable(Player $player, bool $craft = false) : void{
        if(!$this->core->isReady()){return;}
        $this->replace($player);
        if(!$craft){$this->enderChest($player); return;}
        $position = $player->getPosition(); $world = $player->getWorld();
        $p = new Position($position->getFloorX(), min($world->getMaxY() - 1, $position->getFloorY() + 3), $position->getFloorZ(), $world);
        $inventory = new CraftingTableInventory($p);
        $this->sessions[FactionManager::uuid($player)] = ["inventory" => $inventory, "title" => $craft ? "Crafting" : "Ender Chest", "select" => null, "save" => null, "editable" => true, "admin" => false, "craft" => $craft];
        $this->prepare($player, $inventory);
    }
    private function enderChest(Player $player) : void{
        // InvMenu synchronizes both ways while the menu is open. Native player
        // autosaves see every accepted edit, without waiting for a close event.
        $menu = InvMenu::create(InvMenu::TYPE_CHEST, $player->getEnderInventory());
        $menu->setName("Ender Chest");
        $uuid = FactionManager::uuid($player);
        $this->enderMenus[$uuid] = $menu;
        $menu->setListener(fn(InvMenuTransaction $transaction) : InvMenuTransactionResult =>
            $this->core->isReady() ? $transaction->continue() : $transaction->discard());
        $menu->setInventoryCloseListener(function(Player $owner, Inventory $inventory) use ($menu) : void{
            $uuid = FactionManager::uuid($owner);
            if(($this->enderMenus[$uuid] ?? null) === $menu){unset($this->enderMenus[$uuid]);}
            $menu->setInventory(null);
        });
        $menu->send($player, callback: function(bool $success) use ($player, $menu, $uuid) : void{
            if($success && !$this->core->isReady() && ($this->enderMenus[$uuid] ?? null) === $menu){$this->closeEnder($player); return;}
            if(!$success){
                if(($this->enderMenus[$uuid] ?? null) === $menu){
                    unset($this->enderMenus[$uuid]);
                    if($player->isConnected()){$player->sendMessage("§cNo se pudo abrir el Ender Chest. Intentalo de nuevo.");}
                }
                $menu->setInventory(null);
            }
        });
    }
    private function closeEnder(Player $player) : void{
        $uuid = FactionManager::uuid($player); $menu = $this->enderMenus[$uuid] ?? null;
        if($menu === null){return;}
        unset($this->enderMenus[$uuid]);
        // This shaded InvMenu instance belongs only to HCF. Cancel its queued
        // dispatch before finalizing, so an old /ec cannot reopen after travel.
        $session = InvMenuHandler::getPlayerManager()->getNullable($player);
        if($session?->dispatcher !== null){
            $queued = $session->dispatcher->after_finalization;
            $session->dispatcher->after_finalization = null;
            if($queued !== null && $queued[2] !== null){$queued[2](false);}
        }
        $session?->finalize();
        if($player->getCurrentWindow() === $menu->getInventory()){$player->removeCurrentWindow();}
        $menu->setInventory(null);
    }
    public function closeFor(Player $player) : void{$this->replace($player);}
    private function replace(Player $player) : void{
        $this->closeEditor($player);
        $this->closeCatalogue($player);
        $this->closeEnder($player);
        $player->removeCurrentWindow();
        $session = $this->sessions[FactionManager::uuid($player)] ?? null;
        if($session !== null){$this->close($player, $session["inventory"], false);}
    }

    private function prepare(Player $player, Inventory $inventory) : void{
        $uuid = FactionManager::uuid($player);
        $this->sessions[$uuid]["opened"] = false;
        $receipt = $this->sendBlock($player, true);
        if($receipt === null){$this->close($player, $inventory, false); return;}
        // RakLib confirms transport delivery, not rendering. Leave five game
        // ticks after delivery for the client's block/actor update to settle.
        $receipt->onCompletion(function() use ($player, $inventory) : void{
            $this->core->getScheduler()->scheduleDelayedTask(new ClosureTask(function() use ($player, $inventory) : void{
                $uuid = FactionManager::uuid($player); $session = $this->sessions[$uuid] ?? null;
                if($session === null || $session["inventory"] !== $inventory){return;}
                $holder = $inventory->getHolder();
                if(!$this->core->isReady() || !$player->isConnected() || !$player->isAlive() ||
                    $player->getWorld() !== $holder->getWorld() || $player->getPosition()->distanceSquared($holder) > 64 ||
                    $player->getCurrentWindow() !== null || ($session["admin"] && $session["editable"] && !$this->core->getServer()->isOp($player->getName()))){
                    $this->close($player, $inventory, false); return;
                }
                if(!$player->setCurrentWindow($inventory)){$this->close($player, $inventory, false); return;}
                $this->sessions[$uuid]["opened"] = true;
            }), 5);
        }, function() use ($player, $inventory) : void{$this->close($player, $inventory, false);});
        $this->core->getScheduler()->scheduleDelayedTask(new ClosureTask(function() use ($player, $inventory) : void{
            $session = $this->sessions[FactionManager::uuid($player)] ?? null;
            if($session !== null && $session["inventory"] === $inventory && !$session["opened"]){
                $this->close($player, $inventory, false);
                if($player->isConnected()){$player->sendMessage("§cNo se pudo abrir el inventario. Intentalo de nuevo.");}
            }
        }), 200);
    }

    private function sendBlock(Player $player, bool $receipt = false) : ?Promise{
        $session = $this->sessions[FactionManager::uuid($player)] ?? null;
        if($session === null){return null;}
        $p = $session["inventory"]->getHolder();
        if($player->getWorld() !== $p->getWorld()){return null;}
        $network = $player->getNetworkSession();
        $id = $network->getTypeConverter()->getBlockTranslator()->internalIdToNetworkId(($session["craft"] ? VanillaBlocks::CRAFTING_TABLE() : VanillaBlocks::CHEST())->getStateId());
        $block = UpdateBlockPacket::create(BlockPosition::fromVector3($p), $id,
            UpdateBlockPacket::FLAG_NETWORK, UpdateBlockPacket::DATA_LAYER_NORMAL);
        if($session["craft"]){
            if($receipt){return $network->sendDataPacketWithReceipt($block);}
            $network->sendDataPacket($block); return null;
        }
        $network->sendDataPacket($block);
        $nbt = CompoundTag::create()->setString("id", "Chest")->setInt("x", $p->getFloorX())->setInt("y", $p->getFloorY())
            ->setInt("z", $p->getFloorZ())->setString("CustomName", $session["title"]);
        $actor = BlockActorDataPacket::create(BlockPosition::fromVector3($p), new CacheableNbt($nbt));
        if($receipt){return $network->sendDataPacketWithReceipt($actor);}
        $network->sendDataPacket($actor); return null;
    }

    private function close(Player $player, Inventory $inventory, bool $save) : void{
        $uuid = FactionManager::uuid($player); $session = $this->sessions[$uuid] ?? null;
        if($session === null || $session["inventory"] !== $inventory){return;}
        unset($this->sessions[$uuid]);
        $p = $inventory->getHolder(); $world = $p->getWorld();
        if($player->isConnected() && $player->getWorld() === $world && $world->isChunkLoaded($p->getFloorX() >> 4, $p->getFloorZ() >> 4)){
            foreach($world->createBlockUpdatePackets($player->getNetworkSession()->getTypeConverter(), [$p]) as $packet){$player->getNetworkSession()->sendDataPacket($packet);}
        }
        if($save && $session["opened"] && $this->core->isReady() && $session["save"] !== null){($session["save"])($player, $inventory->getContents());}
    }

    /** @priority HIGHEST */
    public function onTransaction(InventoryTransactionEvent $event) : void{
        $player = $event->getTransaction()->getSource(); $session = $this->sessions[FactionManager::uuid($player)] ?? null;
        if($session === null){return;}
        if($session["editable"]){
            if($session["admin"] && !$this->core->getServer()->isOp($player->getName())){$event->cancel(); $player->removeCurrentWindow();}
            return;
        }
        foreach($event->getTransaction()->getActions() as $action){
            if($action instanceof SlotChangeAction && $action->getInventory() === $session["inventory"]){
                $event->cancel();
                if($session["select"] !== null && $this->core->isReady()){($session["select"])($player, $action->getSlot());}
                return;
            }
        }
    }

    public function onClose(InventoryCloseEvent $event) : void{
        if($this->owns($event->getInventory())){$this->close($event->getPlayer(), $event->getInventory(), true);}
    }
    public function onQuit(PlayerQuitEvent $event) : void{
        $this->closeEditor($event->getPlayer());
        $this->closeCatalogue($event->getPlayer());
        $this->closeEnder($event->getPlayer());
        $session = $this->sessions[FactionManager::uuid($event->getPlayer())] ?? null;
        if($session !== null){$this->close($event->getPlayer(), $session["inventory"], true);}
    }
    /** @priority MONITOR */
    public function onTeleport(EntityTeleportEvent $event) : void{
        $player = $event->getEntity();
        if($event->isCancelled() || !$player instanceof Player || $event->getFrom()->getWorld() === $event->getTo()->getWorld()){return;}
        if(!isset($this->sessions[FactionManager::uuid($player)]) && !isset($this->enderMenus[FactionManager::uuid($player)]) && !isset($this->catalogues[FactionManager::uuid($player)]) && !isset($this->editors[FactionManager::uuid($player)])){return;}
        $this->replace($player);
    }
    public function onChunk(PlayerPostChunkSendEvent $event) : void{
        $session = $this->sessions[FactionManager::uuid($event->getPlayer())] ?? null;
        if($session !== null){
            $p = $session["inventory"]->getHolder();
            if(($p->getFloorX() >> 4) === $event->getChunkX() && ($p->getFloorZ() >> 4) === $event->getChunkZ()){$this->sendBlock($event->getPlayer());}
        }
    }
    public function shutdown() : void{
        $this->closeCatalogues();
        foreach($this->core->getServer()->getOnlinePlayers() as $player){
            $this->closeEditor($player);
            $this->closeEnder($player);
            $session = $this->sessions[FactionManager::uuid($player)] ?? null;
            if($session !== null){$player->removeCurrentWindow(); $this->close($player, $session["inventory"], false);}
        }
    }
}
