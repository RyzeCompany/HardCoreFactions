<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\gameplay;

use DomainException;
use pocketmine\block\BaseSign;
use pocketmine\block\utils\SignText;
use pocketmine\event\Listener;
use pocketmine\event\block\BlockBreakEvent;
use pocketmine\event\block\SignChangeEvent;
use pocketmine\event\player\PlayerInteractEvent;
use pocketmine\item\StringToItemParser;
use pocketmine\item\LegacyStringToItemParser;
use pocketmine\utils\TextFormat;
use pocketmine\world\Position;
use RyzeMCBE\HardCoreFactions\faction\FactionManager;
use RyzeMCBE\HardCoreFactions\faction\FactionState;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;
use RyzeMCBE\HardCoreFactions\item\ItemCodec;
use RyzeMCBE\HardCoreFactions\storage\StateStore;

final class SignManager implements Listener{
    public function __construct(private HardCoreFactions $core, private StateStore $storage){}
    private static function key(Position $p) : string{return FactionState::subclaimKey($p->getWorld()->getFolderName(), $p->getFloorX(), $p->getFloorY(), $p->getFloorZ());}
    public function isShop(Position $p) : bool{return $this->storage->isReady() && isset($this->storage->collection("shops")[self::key($p)]);}
    /** @priority HIGHEST */
    public function onSign(SignChangeEvent $event) : void{
        if(!$this->core->isReady()){return;}
        if($this->isShop($event->getSign()->getPosition()) && !$this->core->getServer()->isOp($event->getPlayer()->getName())){
            $event->cancel();
            $event->getPlayer()->sendMessage("§cYou have not permissions to edit shops.");
            return;
        }
        if(!$event->isFrontFace()){return;}
        $text = $event->getNewText(); $lines = $text->getLines(); $type = strtolower(TextFormat::clean($lines[0]));
        $p = $event->getPlayer(); $position = $event->getSign()->getPosition();
        if(!$this->core->getClaimManager()->canBuild($p, $position)){return;}
        if($type === "[elevator]" && in_array(strtolower($lines[1]), ["up", "down"], true)){
            $lines[0] = "§c[Elevator]"; $lines[1] = strtolower($lines[1]);
            $event->setNewText(new SignText($lines, $text->getBaseColor(), $text->isGlowing()));
        }elseif(in_array($type, ["buy", "sell"], true)){
            try{
                if(!$this->core->getServer()->isOp($p->getName())){throw new DomainException("You have not permissions to create shops.");}
                $amount = FactionState::amount($lines[2]); $price = FactionState::amount($lines[3]);
                $item = StringToItemParser::getInstance()->parse($lines[1]);
                if($item === null){try{$item = LegacyStringToItemParser::getInstance()->parse($lines[1]);}catch(\Throwable){}}
                if($item === null || $item->isNull() || $amount > $item->getMaxStackSize()){throw new DomainException("Cantidad o item invalido.");}
                $item->setCount($amount);
                $lines = [$type === "buy" ? "§a[Shop]" : "§c[Sell]", $item->getName(), "x" . $amount, "$" . $price];
                $event->setNewText(new SignText($lines, $text->getBaseColor(), $text->isGlowing()));
                // Commit only from the accepted event, after all cancellation checks.
                $this->candidates[spl_object_id($event)] = ["type" => $type, "item" => ItemCodec::encode($item), "price" => $price];
            }catch(DomainException $e){$event->cancel(); $p->sendMessage("§c" . $e->getMessage());}
        }
    }
    private array $candidates = [];
    /** @priority MONITOR
     * @handleCancelled
     */
    public function onAccepted(SignChangeEvent $event) : void{
        $key = spl_object_id($event); $candidate = $this->candidates[$key] ?? null; unset($this->candidates[$key]);
        if(!$this->core->isReady() || !$event->isFrontFace() || $event->isCancelled()){return;}
        $shops = $this->storage->collection("shops"); $position = self::key($event->getSign()->getPosition());
        if($candidate === null){unset($shops[$position]);}else{$shops[$position] = $candidate;}
        $this->storage->replace("shops", $shops); $this->storage->flush();
    }
    /** @priority HIGHEST */
    public function onInteract(PlayerInteractEvent $event) : void{
        if(!$this->core->isReady() || $event->getAction() !== PlayerInteractEvent::RIGHT_CLICK_BLOCK || !$event->getBlock() instanceof BaseSign){return;}
        $player = $event->getPlayer(); $p = $event->getBlock()->getPosition();
        if($this->core->getDeliveryManager()->pending($player) || $this->core->getLoggerManager()->isPending($player)){return;}
        $shop = $this->storage->collection("shops")[self::key($p)] ?? null;
        if($shop !== null){
            $event->cancel(); $state = $this->core->getFactionManager()->state(); $uuid = FactionManager::uuid($player);
            try{
                $item = ItemCodec::decode($shop["item"]); $price = $shop["price"];
                if($shop["type"] === "buy"){
                    if(!$player->getInventory()->canAddItem($item)){throw new DomainException("shop_inventory_is_full");}
                    $state->adjustBalance($uuid, -$price); $this->core->getFactionManager()->flush(false);
                    $this->core->getDeliveryManager()->queue($uuid, [$item]);
                }else{
                    if(!$player->getInventory()->contains($item)){throw new DomainException("shop_dont_have_that_item");}
                    if($state->balance($uuid) > PHP_INT_MAX - $price){throw new DomainException("Saldo maximo alcanzado.");}
                    $this->core->getDeliveryManager()->queue($uuid, [], [], null, [$item], $price);
                }
                $player->sendMessage($this->core->getMessages()->get($shop["type"] === "buy" ? "shop_correctly_bought_the_item" : "shop_successfully_sold_the_item", ["itemName" => $item->getName()]));
            }catch(DomainException $e){$player->sendMessage($this->core->getMessages()->get($e->getMessage()));}
            return;
        }
        $lines = $event->getBlock()->getText()->getLines();
        if(($lines[0] ?? "") !== "§c[Elevator]" || !in_array($lines[1] ?? "", ["up", "down"], true)){return;}
        $event->cancel(); $world = $p->getWorld(); $step = $lines[1] === "up" ? 1 : -1;
        for($y = $p->getFloorY() + $step; $y > $world->getMinY() && $y < $world->getMaxY() - 1; $y += $step){
            if($world->getBlockAt($p->getFloorX(), $y, $p->getFloorZ())->isAir() && $world->getBlockAt($p->getFloorX(), $y + 1, $p->getFloorZ())->isAir()){
                $player->teleport(new Position($p->x + 0.5, $y, $p->z + 0.5, $world)); return;
            }
        }
        $player->sendMessage("§cNo hay espacio libre en esa direccion.");
    }
    /** @priority HIGHEST */
    public function onBreak(BlockBreakEvent $event) : void{
        if(!$this->core->isReady()){return;}
        if(isset($this->storage->collection("shops")[self::key($event->getBlock()->getPosition())]) && !$this->core->getServer()->isOp($event->getPlayer()->getName())){$event->cancel();}
    }
    /** @priority MONITOR */
    public function onBroken(BlockBreakEvent $event) : void{
        if(!$this->core->isReady() || $event->isCancelled()){return;}
        $shops = $this->storage->collection("shops"); unset($shops[self::key($event->getBlock()->getPosition())]);
        $this->storage->replace("shops", $shops); $this->storage->flush();
    }
}
