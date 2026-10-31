<?php
declare(strict_types=1);
namespace RyzeMCBE\HardCoreFactions\airdrop;
use pocketmine\block\tile\Dispenser;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\tag\ListTag;
use pocketmine\network\mcpe\convert\TypeConverter;

/** Native nine-slot display. SQLite owns its items; chunk snapshots never carry a second loot copy. */
final class AirDropTile extends Dispenser{
    private string $airdropId='';
    public function bind(string $id) : void{$this->airdropId=$id;}
    public function getAirDropId() : string{return $this->airdropId;}
    public function readSaveData(CompoundTag $nbt) : void{
        $this->loadName($nbt);$this->airdropId=$nbt->getString('HCFAirDrop','');$this->inventory->clearAll();
    }
    protected function writeSaveData(CompoundTag $nbt) : void{
        $this->saveName($nbt);$nbt->setString('HCFAirDrop',$this->airdropId)->setTag('Items',new ListTag([]));
    }
    public function addAdditionalSpawnData(CompoundTag $nbt, TypeConverter $typeConverter) : void{
        parent::addAdditionalSpawnData($nbt, $typeConverter);$nbt->setString('id','Dispenser');
    }
    protected function onBlockDestroyedHook() : void{$this->inventory->clearAll();}
}
