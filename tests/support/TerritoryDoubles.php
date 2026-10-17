<?php

declare(strict_types=1);

// Narrow test doubles for UI scenarios. They do not emulate or validate a
// running RyzeMP server, networking, protocol translation or worker threads.
namespace pocketmine\command{
    interface CommandSender{
        public function sendMessage(string $text) : void;
        public function hasPermission(string $permission) : bool;
    }
}
namespace pocketmine\utils{
    final class Config{
        public const YAML = 2;
        private array $data;
        public function __construct(string $file, int $type){$this->data = yaml_parse_file($file);}
        public function getAll() : array{return $this->data;}
        public function get(string $key, mixed $default = null) : mixed{return $this->data[$key] ?? $default;}
    }
}
namespace pocketmine\plugin{
    class PluginBase{
        public function __construct(private string $folder){}
        public function getResource(string $name){return fopen(__DIR__ . "/../../resources/" . $name, "rb");}
        public function getDataFolder() : string{return $this->folder . "/";}
        public function saveResource(string $name) : void{
            if(!is_file($this->getDataFolder() . $name)){copy(__DIR__ . "/../../resources/" . $name, $this->getDataFolder() . $name);}
        }
    }
}
namespace pocketmine\math{
    class Vector3{
        public function __construct(public int $x, public int $y, public int $z){}
        public function getFloorX() : int{return $this->x;}
        public function getFloorY() : int{return $this->y;}
        public function getFloorZ() : int{return $this->z;}
    }
}
namespace pocketmine\world{
    use pocketmine\math\Vector3;
    class World{
        public array $restored = [];
        public array $tiles = [];
        public array $blocks = [];
        public array $unloadedChunks = [];
        public function isChunkLoaded(int $x, int $z) : bool{return !isset($this->unloadedChunks[$x . ":" . $z]);}
        public function getMinY() : int{return -64;}
        public function isInWorld(int $x, int $y, int $z) : bool{return $y >= -64 && $y < 320;}
        public function getTile(Vector3 $p) : ?object{return $this->tiles[$p->x . ":" . $p->y . ":" . $p->z] ?? null;}
        public function getBlockAt(int $x, int $y, int $z) : object{
            return $this->blocks[$x . ":" . $y . ":" . $z] ?? new \pocketmine\block\Block(new Position($x, $y, $z, $this));
        }
        public function __construct(private string $name){}
        public function getFolderName() : string{return $this->name;}
        public function getMaxY() : int{return 320;}
        public function createBlockUpdatePackets(object $converter, array $blocks) : array{
            array_push($this->restored, ...$blocks); return [];
        }
    }
    class Position extends Vector3{
        public function __construct(int $x, int $y, int $z, private World $world){parent::__construct($x, $y, $z);}
        public function getWorld() : World{return $this->world;}
        public function getFloorX() : int{return $this->x;}
        public function getFloorY() : int{return $this->y;}
        public function getFloorZ() : int{return $this->z;}
    }
}
namespace pocketmine\item{
    class TestTag{
        private array $values = [];
        public function getByte(string $key, int $default) : int{return $this->values[$key] ?? $default;}
        public function setByte(string $key, int $value) : self{$this->values[$key] = $value; return $this;}
    }
    class Item{
        private TestTag $tag;
        public function __construct(public string $kind){$this->tag = new TestTag();}
        public function setCustomName(string $name) : self{return $this;}
        public function setLore(array $lore) : self{return $this;}
        public function getNamedTag() : TestTag{return $this->tag;}
        public function setNamedTag(TestTag $tag) : self{$this->tag = $tag; return $this;}
    }
    class VanillaItems{
        public static function DIAMOND_HOE() : Item{return new Item("hoe");}
        public static function AIR() : Item{return new Item("air");}
    }
}
namespace pocketmine\block{
    class VanillaBlocks{
        public static function GLASS() : object{return new class{public function getStateId() : int{return 1;}};}
    }
}
namespace pocketmine\network\mcpe\protocol\types{
    class BlockPosition{
        public static function fromVector3(object $p) : object{return $p;}
    }
}
namespace pocketmine\network\mcpe\protocol{
    class UpdateBlockPacket{
        public const FLAG_NETWORK = 1, DATA_LAYER_NORMAL = 0;
        public static function create(object $position, int $id, int $flag, int $layer) : object{return (object) ["position" => $position];}
    }
}
namespace pocketmine\inventory{
    use pocketmine\item\Item;
    class TestInventory{
        public array $contents = [];
        public bool $full = false;
        public function getContents() : array{return $this->contents;}
        public function getItem(int $slot) : Item{return $this->contents[$slot] ?? new Item("air");}
        public function setItem(int $slot, Item $item) : void{$this->contents[$slot] = $item;}
        public function canAddItem(Item $item) : bool{return !$this->full;}
        public function addItem(Item $item) : void{$this->contents[] = $item;}
    }
}
namespace pocketmine\player{
    use pocketmine\command\CommandSender;
    use pocketmine\inventory\TestInventory;
    use pocketmine\world\World;
    class Player implements CommandSender{
        public bool $playedBefore = true;
        public bool $alive = true;
        public function hasPlayedBefore() : bool{return $this->playedBefore;}
        public function isAlive() : bool{return $this->alive;}
        public array $messages = [];
        public int $x = 500, $y = 64, $z = 500;
        public function getPosition() : \pocketmine\world\Position{return new \pocketmine\world\Position($this->x, $this->y, $this->z, $this->world);}
        public bool $permission = false;
        private TestInventory $inventory;
        private TestInventory $cursor;
        private TestInventory $offhand;
        private object $network;
        public function __construct(private string $name, public World $world){
            $this->inventory = new TestInventory(); $this->cursor = new TestInventory(); $this->offhand = new TestInventory();
            $this->network = new class{
                public array $sent = [];
                public function getTypeConverter() : object{
                    return new class{
                        public function getBlockTranslator() : object{
                            return new class{public function internalIdToNetworkId(int $id) : int{return $id;}};
                        }
                    };
                }
                public function sendDataPacket(object $packet) : void{$this->sent[] = $packet;}
            };
        }
        public function getUniqueId() : object{return new class($this->name){
            public function __construct(private string $name){}
            public function toString() : string{return strtolower($this->name);}
        };}
        public function getName() : string{return $this->name;}
        public function getWorld() : World{return $this->world;}
        public function hasPermission(string $permission) : bool{return $this->permission;}
        public function sendMessage(string $text) : void{$this->messages[] = $text;}
        public function getInventory() : TestInventory{return $this->inventory;}
        public function getCursorInventory() : TestInventory{return $this->cursor;}
        public function getOffHandInventory() : TestInventory{return $this->offhand;}
        public function getNetworkSession() : object{return $this->network;}
        public function isConnected() : bool{return true;}
    }
}
namespace pocketmine{
    class Server{
        public array $ops = [];
        public array $players = [];
        public function __construct(private \pocketmine\world\World $world){}
        public function isOp(string $name) : bool{return isset($this->ops[$name]);}
        public function getOnlinePlayers() : array{return $this->players;}
        public function getPlayerExact(string $name) : ?\pocketmine\player\Player{return $this->players[$name] ?? null;}
        public function getWorldManager() : object{return new class($this->world){
            public function __construct(private object $world){}
            public function getDefaultWorld() : object{return $this->world;}
        };}
    }
}
