<?php
declare(strict_types=1);
namespace pocketmine\command{
    class ConsoleCommandSender implements CommandSender{
        public function __construct(object $server,object $language){}
        public function sendMessage(string $message):void{}
        public function hasPermission(string $permission):bool{return true;}
    }
}
namespace pocketmine\block\inventory{
    interface BlockInventory extends \pocketmine\inventory\Inventory{public function getHolder():\pocketmine\world\Position;}
    class DispenserInventory extends \pocketmine\inventory\TestInventory implements BlockInventory{
        public function __construct(private \pocketmine\world\Position $holder){}
        public function getHolder():\pocketmine\world\Position{return $this->holder;}
        public function getSize():int{return 9;}
        public function setContents(array $items):void{$this->contents=array_map(static fn($i)=>clone $i,$items);}
    }
}
namespace pocketmine\block\tile{
    class Dispenser{
        protected \pocketmine\block\inventory\DispenserInventory $inventory;
        protected \pocketmine\world\Position $position;
        public bool $closed=false;
        public function __construct(\pocketmine\world\World $world,\pocketmine\math\Vector3 $p){$this->position=new \pocketmine\world\Position($p->x,$p->y,$p->z,$world);$this->inventory=new \pocketmine\block\inventory\DispenserInventory($this->position);}
        public function getPosition():\pocketmine\world\Position{return $this->position;}
        public function getInventory():\pocketmine\block\inventory\DispenserInventory{return $this->inventory;}
        public function close():void{$this->closed=true;$this->position->getWorld()->removeTile($this);}
        protected function loadName($nbt):void{}
        protected function saveName($nbt):void{}
        public function addAdditionalSpawnData(\pocketmine\nbt\tag\CompoundTag $nbt, \pocketmine\network\mcpe\convert\TypeConverter $typeConverter):void{}
    }
}
namespace pocketmine\item\enchantment{
    class EnchantmentInstance{public function __construct(object $type,int $level){}}
    class VanillaEnchantments{public static function PROTECTION():object{return new \stdClass();}}
}
namespace pocketmine\inventory\transaction\action{
    class SlotChangeAction{
        public function __construct(private \pocketmine\inventory\Inventory $inventory,private int $slot,private \pocketmine\item\Item $source,private \pocketmine\item\Item $target){}
        public function getInventory():\pocketmine\inventory\Inventory{return $this->inventory;}
        public function getSlot():int{return $this->slot;}
        public function getSourceItem():\pocketmine\item\Item{return $this->source;}
        public function getTargetItem():\pocketmine\item\Item{return $this->target;}
    }
}
namespace pocketmine\event\inventory{
    class InventoryTransactionEvent{
        use \pocketmine\event\TestCancellation;
        public function __construct(private object $transaction){}
        public function getTransaction():object{return $this->transaction;}
    }
    class InventoryOpenEvent{
        use \pocketmine\event\TestCancellation;
        public function __construct(private \pocketmine\inventory\Inventory $inventory,private \pocketmine\player\Player $player){}
        public function getInventory():\pocketmine\inventory\Inventory{return $this->inventory;}
        public function getPlayer():\pocketmine\player\Player{return $this->player;}
    }
}
namespace pocketmine\event\block{
    class BlockBreakEvent{
        use \pocketmine\event\TestCancellation;
        public function __construct(private \pocketmine\player\Player $player,private object $block){}
        public function getPlayer():\pocketmine\player\Player{return $this->player;}
        public function getBlock():object{return $this->block;}
    }
}
namespace{
    class AirDropTestBlock{
        public function __construct(private ?\pocketmine\world\Position $position=null,private bool $air=false){}
        public function getTypeId():int{return $this->air?10000:23;}
        public function getPosition():\pocketmine\world\Position{return $this->position;}
        public function getStateId():int{return $this->air?10000:23;}
    }
    class AirDropTestWorld extends \pocketmine\world\World{
        public function getBlockAt(int $x,int $y,int $z):object{return $this->blocks[$x.':'.$y.':'.$z]??new AirDropTestBlock(new \pocketmine\world\Position($x,$y,$z,$this),true);}
        public function setBlock(\pocketmine\math\Vector3 $p,object $block):bool{
            $air=$block->getStateId()===10000;$key=$p->getFloorX().':'.$p->getFloorY().':'.$p->getFloorZ();
            if(isset($this->tiles[$key])){$this->tiles[$key]->close();}
            $this->blocks[$key]=new AirDropTestBlock(new \pocketmine\world\Position($p->x,$p->y,$p->z,$this),$air);return true;
        }
        public function addTile($tile):void{$p=$tile->getPosition();$this->tiles[$p->x.':'.$p->y.':'.$p->z]=$tile;}
        public function removeTile($tile):void{$p=$tile->getPosition();unset($this->tiles[$p->x.':'.$p->y.':'.$p->z]);}
    }
    function airDropEvent($player,$inventory,array $changes):\pocketmine\event\inventory\InventoryTransactionEvent{
        $actions=[];foreach($changes as $slot=>$target){$actions[]=new \pocketmine\inventory\transaction\action\SlotChangeAction($inventory,$slot,$inventory->getItem($slot),$target);}
        return new \pocketmine\event\inventory\InventoryTransactionEvent(new class($player,$actions){
            public function __construct(private $p,private array $a){}public function getSource(){return $this->p;}public function getActions():array{return $this->a;}
        });
    }
}
