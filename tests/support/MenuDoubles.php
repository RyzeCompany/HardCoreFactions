<?php

declare(strict_types=1);

namespace pocketmine\scheduler{
    class TaskHandler{public function cancel() : void{}}
}
namespace pocketmine\promise{
    class Promise{
        private ?bool $state = null;
        private array $callbacks = [];
        public function onCompletion(\Closure $ok, \Closure $error) : void{
            if($this->state === null){$this->callbacks[] = [$ok, $error];}
            else{($this->state ? $ok : $error)();}
        }
        public function complete(bool $success = true) : void{
            $this->state = $success; $callbacks = $this->callbacks; $this->callbacks = [];
            foreach($callbacks as [$ok, $error]){($success ? $ok : $error)();}
        }
    }
}
namespace pocketmine\inventory{
    interface InventoryListener{
        public function onContentChange(Inventory $inventory, array $old_contents) : void;
        public function onSlotChange(Inventory $inventory, int $slot, \pocketmine\item\Item $old_item) : void;
    }
    class MenuListeners{
        public array $all = [];
        public function add(object $listener) : void{$this->all[spl_object_id($listener)] = $listener;}
        public function remove(object $listener) : void{unset($this->all[spl_object_id($listener)]);}
    }
    class SimpleInventory extends TestInventory{
        private ?MenuListeners $listeners = null;
        public function __construct(private int $size){}
        public function getListeners() : MenuListeners{return $this->listeners ??= new MenuListeners();}
        public function setContents(array $items) : void{
            $old = $this->contents; $this->contents = array_map(static fn($item) => clone $item, $items);
            foreach($this->getListeners()->all as $listener){$listener->onContentChange($this, $old);}
        }
        public function setItem(int $slot, \pocketmine\item\Item $item) : void{
            $old = $this->getItem($slot); $this->contents[$slot] = clone $item;
            foreach($this->getListeners()->all as $listener){$listener->onSlotChange($this, $slot, $old);}
        }
        public function getSize() : int{return $this->size;}
    }
    class DelegateInventory implements Inventory{
        public function __construct(private Inventory $inventory){}
        public function setItem(int $slot, \pocketmine\item\Item $item) : void{$this->inventory->setItem($slot, $item);}
        public function getItem(int $slot) : \pocketmine\item\Item{return $this->inventory->getItem($slot);}
        public function getContents() : array{return $this->inventory->getContents();}
    }
}
namespace pocketmine\block\inventory{
    interface BlockInventory{}
    class CraftingTableInventory extends \pocketmine\inventory\SimpleInventory implements BlockInventory{
        public function __construct(private \pocketmine\world\Position $holder){parent::__construct(9);}
        public function getHolder() : \pocketmine\world\Position{return $this->holder;}
    }
}
namespace pocketmine\block{
    class Block{public function getStateId() : int{return 2;}}
}
namespace pocketmine\network\mcpe\protocol\types{
    class CacheableNbt{public function __construct(public \pocketmine\nbt\tag\CompoundTag $nbt){}}
}
namespace pocketmine\network\mcpe\protocol{
    class BlockActorDataPacket{
        public static function create(object $p, object $nbt) : self{return new self();}
    }
}
namespace pocketmine\event\inventory{
    class InventoryCloseEvent{
        public function __construct(private \pocketmine\inventory\Inventory $inventory, private \pocketmine\player\Player $player){}
        public function getInventory() : \pocketmine\inventory\Inventory{return $this->inventory;}
        public function getPlayer() : \pocketmine\player\Player{return $this->player;}
    }
}
namespace {
    function runMenuTasks(\pocketmine\plugin\PluginBase $core) : void{
        $scheduler = $core->getScheduler(); $pending = $scheduler->delayed; $scheduler->delayed = [];
        foreach($pending as [$ticks, $task]){
            if($ticks === 1){($task->closure)();}
            else{$scheduler->delayed[] = [$ticks, $task];}
        }
    }
    class MenuNetwork{
        public array $sent = [], $receipts = [];
        public function __construct(private object $nativeDouble){}
        public function getTypeConverter() : \pocketmine\network\mcpe\convert\TypeConverter{return \pocketmine\network\mcpe\convert\TypeConverter::getInstance();}
        public function sendDataPacket(object $packet, bool $immediate = false) : bool{$this->sent[] = $packet; return true;}
        public function sendDataPacketWithReceipt(object $packet, bool $immediate = false) : \pocketmine\promise\Promise{
            $this->sent[] = $packet; $promise = new \pocketmine\promise\Promise(); $this->receipts[] = $promise; return $promise;
        }
    }
    class MenuPlayer extends \pocketmine\player\Player{
        public MenuNetwork $menuNetwork;
        public ?\pocketmine\inventory\Inventory $window = null;
        public int $opens = 0;
        public bool $allowOpen = true;
        private \pocketmine\inventory\TestInventory $ender;
        public function __construct(string $name, \pocketmine\world\World $world, private \RyzeMCBE\HardCoreFactions\ui\MenuManager $menus){
            parent::__construct($name, $world); $this->menuNetwork = new MenuNetwork(parent::getNetworkSession()); $this->ender = new \pocketmine\inventory\SimpleInventory(27);
        }
        public function getNetworkSession() : object{return $this->menuNetwork;}
        public function getEnderInventory() : \pocketmine\inventory\TestInventory{return $this->ender;}
        public function getCurrentWindow() : ?\pocketmine\inventory\Inventory{return $this->window;}
        public function setCurrentWindow(\pocketmine\inventory\Inventory $inventory) : bool{
            ++$this->opens; if(!$this->allowOpen){return false;} $this->window = $inventory; return true;
        }
        public function removeCurrentWindow() : void{
            $old = $this->window; $this->window = null;
            if($old !== null){
                $this->menus->onClose(new \pocketmine\event\inventory\InventoryCloseEvent($old, $this));
                \RyzeMCBE\HardCoreFactions\libs\invmenu\InvMenuHandler::getPlayerManager()->closed($this, $old);
            }
        }
    }
}
// Only dispatch/network and handler registration are simulated. InvMenu itself
// and all three inventory synchronization classes are loaded from the PHAR.
namespace RyzeMCBE\HardCoreFactions\libs\invmenu{
    class InvMenuHandler{
        public static function isRegistered() : bool{return true;}
        public static function getRegistrant() : object{return new class{
            public function getScheduler() : object{return new class{
                public function scheduleDelayedTask(object $task, int $ticks) : \pocketmine\scheduler\TaskHandler{return new \pocketmine\scheduler\TaskHandler();}
            };}
        };}
        public static function getTypeRegistry() : object{return new class{
            public function get(string $id) : type\InvMenuType{return new class($id) implements type\InvMenuType{
                public function __construct(private string $type){}
                public function createInventory() : \pocketmine\inventory\Inventory{return new \pocketmine\inventory\SimpleInventory(match($this->type){'invmenu:double_chest'=>54,'invmenu:hopper'=>5,default=>27});}
                public function createGraphic(InvMenu $menu, \pocketmine\player\Player $player) : ?type\graphic\InvMenuGraphic{
                    return new class implements type\graphic\InvMenuGraphic{
                        public function send(\pocketmine\player\Player $player, ?string $name) : void{}
                        public function remove(\pocketmine\player\Player $player) : void{}
                        public function sendInventory(\pocketmine\player\Player $player, \pocketmine\inventory\Inventory $inventory) : bool{return $player->setCurrentWindow($inventory);}
                        public function getNetworkTranslator() : ?type\graphic\network\InvMenuGraphicNetworkTranslator{return null;}
                        public function getAnimationDuration() : int{return 0;}
                    };
                }
            };}
        };}
        public static function getPlayerManager() : object{
            static $manager = null;
            return $manager ??= new class{
                public array $sessions = [];
                public function get(\pocketmine\player\Player $player) : object{
                    return $this->sessions[spl_object_id($player)] ??= new class($player){
                        public ?object $dispatcher = null, $current = null;
                        public ?object $network = null;
                        public function __construct(public \pocketmine\player\Player $player){}
                        public function finalize() : void{
                            $this->network?->finalize();
                            $this->dispatcher?->finalize();
                            if($this->current !== null){$this->player->removeCurrentWindow(); $this->current = null;}
                        }
                    };
                }
                public function getNullable(\pocketmine\player\Player $player) : ?object{return $this->sessions[spl_object_id($player)] ?? null;}
                public function closed(\pocketmine\player\Player $player, \pocketmine\inventory\Inventory $inventory) : void{
                    $session = $this->getNullable($player);
                    if($session?->current !== null && $session->current->menu->getInventory() === $inventory){
                        $menu = $session->current->menu; $session->current = null; $menu->onClose($player);
                        $session->network?->wait(0, static fn(bool $success) : bool => false);
                    }
                }
            };
        }
    }
}
namespace RyzeMCBE\HardCoreFactions\libs\invmenu\session{
    class PlayerWindowDispatcher{
        public ?array $after_finalization = null;
        private array $callbacks = [];
        private bool $finished = false;
        public function __construct(public object $session, public InvMenuInfo $info){
        }
        public function start() : void{
            // The regression test attaches InvMenu's actual PlayerNetwork. Double
            // chests wait for animation/ACKs before exposing their inventory.
            $this->session->network?->waitUntil(1, 1, function(bool $success) : bool{$this->finish($success); return false;});
        }
        public function addCallback(\Closure $callback) : void{$this->callbacks[] = $callback;}
        public function finish(bool $success = true) : void{
            if($this->finished){return;}
            $this->finished = true;
            $success = $success && $this->session->player->setCurrentWindow($this->info->menu->getInventory());
            if($success){$this->session->current = $this->info;}
            $this->session->dispatcher = null;
            foreach($this->callbacks as $callback){$callback($success);} $this->callbacks = [];
        }
        public function finalize() : void{$this->finish(false);}
    }
}

namespace pocketmine\network\mcpe\convert{
    class TypeConverter{
        public static function getInstance() : self{return new self();}
        public function getBlockTranslator() : object{return new class{public function internalIdToNetworkId(int $id) : int{return $id;}};}
    }
}
