<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\ui;

use Closure;
use pocketmine\inventory\Inventory;
use pocketmine\block\inventory\CraftingTableInventory;
use pocketmine\block\VanillaBlocks;
use pocketmine\event\Listener;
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
use pocketmine\world\Position;
use RyzeMCBE\HardCoreFactions\faction\FactionManager;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;

final class MenuManager implements Listener{
    private array $sessions = [];
    public function __construct(private HardCoreFactions $core){}

    public function show(Player $player, string $title, array $items, ?Closure $select = null, ?Closure $save = null) : void{
        if(!$this->core->isReady()){return;}
        $player->removeCurrentWindow();
        $position = $player->getPosition(); $world = $position->getWorld();
        $p = new Position($position->getFloorX(), max($world->getMinY(), min($world->getMaxY() - 1, $position->getFloorY() + 3)), $position->getFloorZ(), $world);
        $inventory = new ChestMenuInventory($p);
        $inventory->setContents($items);
        $this->sessions[FactionManager::uuid($player)] = ["inventory" => $inventory, "title" => $title, "select" => $select, "save" => $save, "editable" => $save !== null, "admin" => true, "craft" => false];
        $this->sendBlock($player);
        if(!$player->setCurrentWindow($inventory)){$this->close($player, $inventory, false);}
    }

    public function owns(Inventory $inventory) : bool{
        foreach($this->sessions as $session){if($session["inventory"] === $inventory){return true;}}
        return false;
    }
    public function portable(Player $player, bool $craft = false) : void{
        if(!$this->core->isReady()){return;}
        $player->removeCurrentWindow(); $position = $player->getPosition(); $world = $player->getWorld();
        $p = new Position($position->getFloorX(), min($world->getMaxY() - 1, $position->getFloorY() + 3), $position->getFloorZ(), $world);
        $inventory = $craft ? new CraftingTableInventory($p) : new PersonalChestInventory($p, $player->getEnderInventory());
        $this->sessions[FactionManager::uuid($player)] = ["inventory" => $inventory, "title" => $craft ? "Crafting" : "Ender Chest", "select" => null, "save" => null, "editable" => true, "admin" => false, "craft" => $craft];
        $this->sendBlock($player);
        if(!$player->setCurrentWindow($inventory)){$this->close($player, $inventory, false);}
    }
    private function sendBlock(Player $player) : void{
        $session = $this->sessions[FactionManager::uuid($player)] ?? null;
        if($session === null){return;}
        $p = $session["inventory"]->getHolder();
        if($player->getWorld() !== $p->getWorld()){return;}
        $network = $player->getNetworkSession();
        $id = $network->getTypeConverter()->getBlockTranslator()->internalIdToNetworkId(($session["craft"] ? VanillaBlocks::CRAFTING_TABLE() : VanillaBlocks::CHEST())->getStateId());
        $network->sendDataPacket(UpdateBlockPacket::create(BlockPosition::fromVector3($p), $id,
            UpdateBlockPacket::FLAG_NETWORK, UpdateBlockPacket::DATA_LAYER_NORMAL));
        if($session["craft"]){return;}
        $nbt = CompoundTag::create()->setString("id", "Chest")->setInt("x", $p->getFloorX())->setInt("y", $p->getFloorY())
            ->setInt("z", $p->getFloorZ())->setString("CustomName", $session["title"]);
        $network->sendDataPacket(BlockActorDataPacket::create(BlockPosition::fromVector3($p), new CacheableNbt($nbt)));
    }

    private function close(Player $player, Inventory $inventory, bool $save) : void{
        $uuid = FactionManager::uuid($player); $session = $this->sessions[$uuid] ?? null;
        if($session === null || $session["inventory"] !== $inventory){return;}
        unset($this->sessions[$uuid]);
        $p = $inventory->getHolder(); $world = $p->getWorld();
        if($player->isConnected() && $player->getWorld() === $world && $world->isChunkLoaded($p->getFloorX() >> 4, $p->getFloorZ() >> 4)){
            foreach($world->createBlockUpdatePackets($player->getNetworkSession()->getTypeConverter(), [$p]) as $packet){$player->getNetworkSession()->sendDataPacket($packet);}
        }
        if($save && $this->core->isReady() && $session["save"] !== null){($session["save"])($player, $inventory->getContents());}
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
        $session = $this->sessions[FactionManager::uuid($event->getPlayer())] ?? null;
        if($session !== null){$this->close($event->getPlayer(), $session["inventory"], true);}
    }
    public function onChunk(PlayerPostChunkSendEvent $event) : void{
        $session = $this->sessions[FactionManager::uuid($event->getPlayer())] ?? null;
        if($session !== null){
            $p = $session["inventory"]->getHolder();
            if(($p->getFloorX() >> 4) === $event->getChunkX() && ($p->getFloorZ() >> 4) === $event->getChunkZ()){$this->sendBlock($event->getPlayer());}
        }
    }
    public function shutdown() : void{
        foreach($this->core->getServer()->getOnlinePlayers() as $player){
            $session = $this->sessions[FactionManager::uuid($player)] ?? null;
            if($session !== null){$player->removeCurrentWindow(); $this->close($player, $session["inventory"], false);}
        }
    }
}
