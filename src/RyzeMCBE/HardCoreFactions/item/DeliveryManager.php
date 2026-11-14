<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\item;

use pocketmine\player\Player;
use RyzeMCBE\HardCoreFactions\faction\FactionManager;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;
use RyzeMCBE\HardCoreFactions\player\HcfPlayer;
use RyzeMCBE\HardCoreFactions\storage\StateStore;

/** SQL outbox + receipts saved with the character inventory by RyzeMP. */
final class DeliveryManager{
    private array $records;
    private array $ready = [];
    private array $processing = [];
    public function __construct(private HardCoreFactions $core, private StateStore $storage){
        $this->records = $storage->collection("deliveries");
        foreach($this->records as $id => $record){
            if(!is_string($record["owner"] ?? null) || !is_array($record["items"] ?? null) ||
                !is_array($record["armor"] ?? null) || !in_array($record["status"] ?? null, ["pending", "applied"], true)){
                throw new \RuntimeException("Entrega SQL invalida.");
            }
            $this->ready[$id] = true;
        }
    }
    private function stage() : void{$this->storage->replace("deliveries", $this->records);}
    public function pending(Player $player) : bool{
        $uuid = FactionManager::uuid($player);
        foreach($this->records as $record){if($record["owner"] === $uuid){return true;}}
        return false;
    }

    /** Stage related cooldown/balance changes BEFORE calling queue(). */
    public function queue(string $uuid, array $items, array $armor = [], ?string $debitCrate = null, array $debitItems = [], int $credit = 0, bool $enqueue = true, array $messages = [], array $action = []) : string{
        $id = bin2hex(random_bytes(16));
        $this->records[$id] = ["owner" => $uuid, "items" => ItemCodec::encodeAll($items), "armor" => ItemCodec::encodeAll($armor),
            "debitCrate" => $debitCrate, "debitItems" => ItemCodec::encodeAll($debitItems), "credit" => $credit, "status" => "pending", "overflow" => [], "messages" => $messages, "receiptVersion" => 1, "action" => $action];
        $this->stage();
        if($enqueue){$this->commitPending();}
        return $id;
    }

    /** Stage a group with enqueue=false, then confirm the entire SQL revision. */
    public function commitPending() : void{
        $ids = array_keys(array_diff_key($this->records, $this->ready));
        $this->storage->afterCommit(function() use ($ids) : void{
            foreach($ids as $id){if(isset($this->records[$id])){$this->ready[$id] = true;}}
            if($this->core->isReady()){$this->tick();}
        });
    }

    public function tick() : void{
        if(!$this->core->isReady()){return;}
        foreach($this->core->getServer()->getOnlinePlayers() as $player){
            if(!$player instanceof HcfPlayer || !$player->isConnected() || !$player->isAlive() || $this->core->isStaff($player) || $this->core->getLoggerManager()->isPending($player)){continue;}
            $uuid = FactionManager::uuid($player);
            $busy = false;
            foreach($this->records as $id => $record){if($record["owner"] === $uuid && isset($this->processing[$id])){$busy = true; break;}}
            if($busy){continue;}
            foreach(array_keys($this->records) as $id){
                if(!isset($this->records[$id], $this->ready[$id]) || isset($this->processing[$id]) || $this->records[$id]["owner"] !== $uuid){continue;}
                $this->apply($player, $id);
                if(!$this->core->isReady()){return;}
                break; // Keep a single native inventory transition in flight per owner.
            }
        }
    }

    private function apply(HcfPlayer $player, string $id) : void{
        $record = $this->records[$id]; $this->processing[$id] = true;
        if($record["status"] === "pending"){
            $overflow = $player->deliveryReceipt($id);
            // Pending SQL after a crash may carry a receipt from a failed/altered native save.
            // Its inventory evidence must agree before acknowledging or crediting the delivery.
            if($overflow !== null && ($record["receiptVersion"] ?? 0) >= 1 && !$player->deliveryMatchesInventory($id)){
                $this->storage->fail(new \RuntimeException("Recibo pendiente no coincide con el inventario nativo: " . $id)); return;
            }
            if($overflow === null){
                if(($record['action']['type']??'')==='prize' && !\RyzeMCBE\HardCoreFactions\kit\KitManager::fits($player,ItemCodec::decodeAll($record['items']),[])){
                    // Keep the durable prize in the outbox; never drop it on the ground.
                    unset($this->processing[$id]);return;
                }
                if(($record['action']['type']??'')==='kit' && !\RyzeMCBE\HardCoreFactions\kit\KitManager::fits($player,ItemCodec::decodeAll($record['items']),ItemCodec::decodeAll($record['armor']))){
                    $this->actionOutcome($record,false);
                    unset($this->records[$id],$this->ready[$id],$this->processing[$id]);$this->stage();$this->storage->flush();
                    $player->sendMessage('§cNo tienes espacio suficiente para recibir el kit.');return;
                }
                $debits = ItemCodec::decodeAll($record["debitItems"] ?? []);
                if(!self::canDebit($player,$debits)){
                    $this->actionOutcome($record,false);
                    unset($this->records[$id], $this->ready[$id], $this->processing[$id]); $this->stage(); $this->storage->flush();
                    $player->sendMessage("§cNo tienes los objetos requeridos."); return;
                }
                if($record["debitCrate"] !== null){
                    $slot = null;
                    foreach($player->getInventory()->getContents() as $i => $item){
                        if($item->getNamedTag()->getString("HCF_Crate", "") === $record["debitCrate"]){$slot = $i; break;}
                    }
                    if($slot === null){
                        unset($this->records[$id], $this->ready[$id], $this->processing[$id]); $this->stage(); $this->storage->flush();
                        $player->sendMessage("§cNo tienes la llave necesaria para abrir esta crate."); return;
                    }
                    $key = $player->getInventory()->getItem($slot); $key->pop(); $player->getInventory()->setItem($slot, $key);
                }
                foreach($debits as $item){
                    $remaining=$item->getCount();
                    foreach($player->getInventory()->getContents() as $slot=>$stack){
                        if(!$stack->equals($item,true,true)){continue;}
                        $take=min($remaining,$stack->getCount());$player->getInventory()->setItem($slot,(clone $stack)->setCount($stack->getCount()-$take));$remaining-=$take;
                        if($remaining===0){break;}
                    }
                }
                $leftovers = [];
                foreach(ItemCodec::decodeAll($record["items"]) as $item){array_push($leftovers, ...$player->getInventory()->addItem($item));}
                foreach(ItemCodec::decodeAll($record["armor"]) as $slot => $item){
                    if($player->getArmorInventory()->getItem($slot)->isNull()){$player->getArmorInventory()->setItem($slot, $item);}
                    elseif(($record['action']['type']??'')==='kit'){array_push($leftovers,...$player->getInventory()->addItem($item));}
                    else{$leftovers[] = $item;}
                }
                $overflow = ItemCodec::encodeAll($leftovers);
                $player->acknowledgeDelivery($id, $overflow);
                try{$player->saveConfirmed();}
                catch(\Throwable $e){$this->storage->fail($e); return;}
            }
            if(($record["credit"] ?? 0) > 0){
                $this->core->getFactionManager()->state()->adjustBalance($record["owner"], $record["credit"]);
                $this->core->getFactionManager()->flush(false);
            }
            $this->actionOutcome($record,true);
            $this->records[$id]["status"] = "applied"; $this->records[$id]["overflow"] = $overflow;
            $this->stage();
            $this->storage->afterCommit(function() use ($player, $id) : void{$this->finish($player, $id);});
        }else{
            if($player->deliveryReceipt($id) === null){
                $this->storage->fail(new \RuntimeException("Entrega aplicada sin recibo nativo: " . $id)); return;
            }
            $this->finish($player, $id);
        }
    }

    /** Aggregate identical stacks before any removal, including multi-slot AirDrop deposits. */
    private static function canDebit(HcfPlayer $player,array $items) : bool{
        $counts=[];
        foreach($player->getInventory()->getContents() as $item){
            if($item->isNull()){continue;}$key=ItemCodec::encode((clone $item)->setCount(1));$counts[$key]=($counts[$key]??0)+$item->getCount();
        }
        foreach($items as $item){$key=ItemCodec::encode((clone $item)->setCount(1));$counts[$key]=($counts[$key]??0)-$item->getCount();if($counts[$key]<0){return false;}}
        return true;
    }
    private function actionOutcome(array $record,bool $success) : void{
        $action=$record['action']??[];
        if(($action['type']??'')==='kit'){
            if(!$success){$this->core->getKitManager()->deliveryFailed($record['owner'],$action);}
        }elseif(!in_array($action['type']??'',['crate','package','prize'],true) && $action!==[]){$this->core->getAirDropManager()->deliveryOutcome($action,$success);}
    }

    private function finish(HcfPlayer $player, string $id) : void{
        $record = $this->records[$id] ?? null;
        if($record === null){return;}
        if(!$this->core->isReady() || !$player->isConnected()){
            unset($this->processing[$id]); return;
        }
        $position = $player->getPosition();
        unset($this->records[$id], $this->ready[$id]); $this->stage();
        // Claim the overflow before creating world drops: a restart cannot emit
        // them twice. World/player files and SQLite are separate stores.
        $this->storage->afterCommit(function() use ($player, $position, $record, $id) : void{
            if(!$this->core->isReady()){
                $this->records[$id] = $record; $this->ready[$id] = true; unset($this->processing[$id]);
                $this->stage(); $this->storage->flush(); return;
            }
            foreach(ItemCodec::decodeAll($record["overflow"]) as $item){$position->getWorld()->dropItem($position, $item);}
            $player->forgetDelivery($id); unset($this->processing[$id]);
            if(($record['action']['type']??'')==='crate'){$this->core->getCrateManager()->executeRewards($player,$record['action']);}
            elseif(($record['action']['type']??'')==='package'){
                $position->getWorld()->addParticle($position,new \pocketmine\world\particle\HugeExplodeParticle());
            }
            if($player->isConnected()){foreach($record["messages"] ?? [] as $message){$player->sendMessage($message);}}
            $this->tick();
        });
    }
}
