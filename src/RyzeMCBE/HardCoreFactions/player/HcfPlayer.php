<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\player;

use pocketmine\nbt\tag\CompoundTag;
use pocketmine\player\Player;

/** Override native character persistence to acknowledge logger deaths atomically
 * with the cleared inventory. SQLite retries can then never clear fresh gear.
 */
class HcfPlayer extends Player{
    private ?array $staffReceipt = null;
    private string $loggerDeathReceipt = "";
    private array $deliveryReceipts = [];
    private array $deliveryEvidence = [];
    private string $saveReceipt = "";
    private ?array $eotwReceipt = null;

    protected function initEntity(CompoundTag $nbt) : void{
        $this->loggerDeathReceipt = $nbt->getString("HardCoreFactionsLoggerDeath", "");
        $this->deliveryReceipts = json_decode($nbt->getString("HardCoreFactionsDeliveries", "{}"), true, 512, JSON_THROW_ON_ERROR);
        if(!is_array($this->deliveryReceipts)){throw new \RuntimeException("Recibos de entregas invalidos.");}
        $this->deliveryEvidence = json_decode($nbt->getString("HardCoreFactionsDeliveryEvidence", "{}"), true, 512, JSON_THROW_ON_ERROR);
        if(!is_array($this->deliveryEvidence)){throw new \RuntimeException("Evidencia de entregas invalida.");}
        $this->saveReceipt = $nbt->getString("HardCoreFactionsSaveReceipt", "");
        $this->eotwReceipt = json_decode($nbt->getString("HardCoreFactionsEotw", "null"), true, 512, JSON_THROW_ON_ERROR);
        if($this->eotwReceipt !== null && (!is_array($this->eotwReceipt) || !is_string($this->eotwReceipt["run"] ?? null) ||
            !in_array($this->eotwReceipt["previous"] ?? null, ["SURVIVAL", "ADVENTURE", "CREATIVE"], true))){
            throw new \RuntimeException("Recibo EOTW invalido.");
        }
        $this->staffReceipt=json_decode($nbt->getString('HardCoreFactionsStaff','null'),true,512,JSON_THROW_ON_ERROR);
        if($this->staffReceipt!==null && (!is_string($this->staffReceipt['token']??null)||!in_array($this->staffReceipt['phase']??null,['active','restored'],true))){throw new \RuntimeException('Recibo staff invalido.');}
        parent::initEntity($nbt);
    }

    public function saveNBT() : CompoundTag{
        return parent::saveNBT()->setString('HardCoreFactionsStaff',json_encode($this->staffReceipt,JSON_THROW_ON_ERROR))->setString("HardCoreFactionsLoggerDeath", $this->loggerDeathReceipt)
            ->setString("HardCoreFactionsDeliveries", json_encode($this->deliveryReceipts, JSON_THROW_ON_ERROR))
            ->setString("HardCoreFactionsDeliveryEvidence", json_encode($this->deliveryEvidence, JSON_THROW_ON_ERROR))
            ->setString("HardCoreFactionsSaveReceipt", $this->saveReceipt)
            ->setString("HardCoreFactionsEotw", json_encode($this->eotwReceipt, JSON_THROW_ON_ERROR));
    }

    /** RyzeMP save() is void and can swallow provider failures or event cancellation.
     * Read back a fresh nonce and the critical native tags before acknowledging SQL.
     * This uses only RyzeMP's public provider API and does not bypass save events.
     */
    public function saveConfirmed() : void{
        $this->saveReceipt = bin2hex(random_bytes(16));
        $expected = clone $this->getSaveData();
        $this->save();
        $saved = $this->getServer()->getOfflinePlayerData($this->getName());
        if($saved === null){throw new \RuntimeException("No se pudo confirmar el guardado nativo de " . $this->getName());}
        foreach(["HardCoreFactionsSaveReceipt", "HardCoreFactionsLoggerDeath", "HardCoreFactionsDeliveries", "HardCoreFactionsDeliveryEvidence", "HardCoreFactionsEotw", "HardCoreFactionsStaff",
            "Inventory", "OffHandItem", "EnderChestInventory", "ActiveEffects", "Pos", "Rotation", "Level", "XpLevel", "XpP", "XpTotal", "Health", "playerGameType"] as $name){
            $wanted = $expected->getTag($name); $actual = $saved->getTag($name);
            if($wanted === null ? $actual !== null : ($actual === null || !$wanted->equals($actual))){
                throw new \RuntimeException("Guardado nativo no confirmado para " . $this->getName() . " (" . $name . ")");
            }
        }
    }

    public function staffReceipt() : ?array{return $this->staffReceipt;}
    public function setStaffReceipt(?array $receipt) : void{$this->staffReceipt=$receipt;}
    public function eotwReceipt() : ?array{return $this->eotwReceipt;}
    public function setEotwReceipt(?array $receipt) : void{$this->eotwReceipt = $receipt;}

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
    private function inventoryFingerprint() : string{
        $data = $this->saveNBT(); $inventory = CompoundTag::create();
        foreach(["Inventory", "OffHandItem", "EnderChestInventory"] as $name){
            if(($tag = $data->getTag($name)) !== null){$inventory->setTag($name, clone $tag);}
        }
        return hash("sha256", (new \pocketmine\nbt\LittleEndianNbtSerializer())->write(new \pocketmine\nbt\TreeRoot($inventory)));
    }
    public function acknowledgeDelivery(string $id, array $overflow) : void{
        $this->deliveryReceipts[$id] = $overflow; $this->deliveryEvidence[$id] = $this->inventoryFingerprint();
    }
    public function deliveryMatchesInventory(string $id) : bool{
        return isset($this->deliveryEvidence[$id]) && hash_equals($this->deliveryEvidence[$id], $this->inventoryFingerprint());
    }
    public function forgetDelivery(string $id) : void{unset($this->deliveryReceipts[$id], $this->deliveryEvidence[$id]);}
}
