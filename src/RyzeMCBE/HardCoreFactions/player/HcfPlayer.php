<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\player;

use pocketmine\nbt\tag\CompoundTag;
use pocketmine\player\Player;

/** Override native character persistence to acknowledge logger deaths atomically
 * with the cleared inventory. SQLite retries can then never clear fresh gear.
 */
class HcfPlayer extends Player{
    private string $loggerDeathReceipt = "";
    private array $deliveryReceipts = [];

    protected function initEntity(CompoundTag $nbt) : void{
        $this->loggerDeathReceipt = $nbt->getString("HardCoreFactionsLoggerDeath", "");
        $this->deliveryReceipts = json_decode($nbt->getString("HardCoreFactionsDeliveries", "{}"), true, 512, JSON_THROW_ON_ERROR);
        if(!is_array($this->deliveryReceipts)){throw new \RuntimeException("Recibos de entregas invalidos.");}
        parent::initEntity($nbt);
    }

    public function saveNBT() : CompoundTag{
        return parent::saveNBT()->setString("HardCoreFactionsLoggerDeath", $this->loggerDeathReceipt)
            ->setString("HardCoreFactionsDeliveries", json_encode($this->deliveryReceipts, JSON_THROW_ON_ERROR));
    }

    public function consumeObject(\pocketmine\entity\Consumable $consumable) : bool{
        if($consumable instanceof \pocketmine\item\Item){
            $id = $consumable->getTypeId();
            if($id === \pocketmine\item\ItemTypeIds::GOLDEN_APPLE || $id === \pocketmine\item\ItemTypeIds::ENCHANTED_GOLDEN_APPLE){
                $consumable = new \RyzeMCBE\HardCoreFactions\item\HcfApple($consumable, $id === \pocketmine\item\ItemTypeIds::ENCHANTED_GOLDEN_APPLE);
            }
        }
        return parent::consumeObject($consumable);
    }

    public function loggerDeathReceipt() : string{return $this->loggerDeathReceipt;}
    public function acknowledgeLoggerDeath(string $token) : void{$this->loggerDeathReceipt = $token;}
    public function deliveryReceipt(string $id) : ?array{return $this->deliveryReceipts[$id] ?? null;}
    public function acknowledgeDelivery(string $id, array $overflow) : void{$this->deliveryReceipts[$id] = $overflow;}
    public function forgetDelivery(string $id) : void{unset($this->deliveryReceipts[$id]);}
}
