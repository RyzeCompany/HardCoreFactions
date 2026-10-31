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
namespace pocketmine\entity{
    class Skin{
        public function __construct(private string $id, private string $data, private string $cape = '', private string $geometry = '', private string $geometryData = ''){}
        public function getSkinId() : string{return $this->id;}
        public function getSkinData() : string{return $this->data;}
        public function getCapeData() : string{return $this->cape;}
        public function getGeometryName() : string{return $this->geometry;}
        public function getGeometryData() : string{return $this->geometryData;}
    }
}
namespace pocketmine\utils{
    final class Config{
        public const YAML = 2;
        private array $data;
        public function __construct(private string $file, int $type){$this->data = yaml_parse_file($file);}
        public function getAll() : array{return $this->data;}
        public function get(string $key, mixed $default = null) : mixed{return $this->data[$key] ?? $default;}
        public function set(string $key, mixed $value) : void{$this->data[$key] = $value;}
        public function save() : bool{return file_put_contents($this->file, yaml_emit($this->data)) !== false;}
    }
}
namespace pocketmine\plugin{
    interface Plugin{public function isEnabled() : bool;}
    class PluginBase implements Plugin{
        public bool $enabled = true;
        public function isEnabled() : bool{return $this->enabled;}
        public function getName() : string{return "HardCoreFactions";}
        public function getDescription() : object{return new \TestCommandDescription();}
        public array $testLog = [];
        private ?\pocketmine\Server $testServer = null;
        private ?object $testScheduler = null;
        public function setTestServer(\pocketmine\Server $server) : void{$this->testServer = $server;}
        public function getServer() : \pocketmine\Server{return $this->testServer;}
        public function getScheduler() : object{return $this->testScheduler ??= new class{
            public array $tasks = [];
            public array $delayed = [];
            public function scheduleTask(object $task) : void{$this->tasks[] = $task;}
            public function scheduleRepeatingTask(object $task, int $ticks) : void{$this->tasks[] = $task;}
            public function scheduleDelayedTask(object $task, int $ticks) : void{$this->delayed[] = [$ticks, $task];}
        };}
        public function getLogger() : object{return new class($this){
            public function __construct(private PluginBase $plugin){}
            public function info(string $text) : void{}
            public function critical(string $text) : void{$this->plugin->testLog[] = $text;}
            public function warning(string $text) : void{}
        };}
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
        public function __construct(public int|float $x, public int|float $y, public int|float $z){}
        public function add(float $x,float $y,float $z) : self{return new self($this->x+$x,$this->y+$y,$this->z+$z);}
        public function distanceSquared(Vector3 $p) : float{return ($this->x-$p->x)**2+($this->y-$p->y)**2+($this->z-$p->z)**2;}
        public function distance(Vector3 $p) : float{return sqrt($this->distanceSquared($p));}
        public function getFloorX() : int{return (int) floor($this->x);}
        public function getFloorY() : int{return (int) floor($this->y);}
        public function getFloorZ() : int{return (int) floor($this->z);}
    }
}
namespace pocketmine\world{
    use pocketmine\math\Vector3;
    class World{
        public static array $loadedWorlds = [];
        public bool $loaded = true;
        public function isLoaded() : bool{return $this->loaded;}
        public array $restored = [];
        public array $drops = [];
        public function dropItem(Vector3 $p, object $item) : void{$this->drops[] = $item;}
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
        public function getBlock(Vector3 $p) : object{return $this->getBlockAt($p->getFloorX(), $p->getFloorY(), $p->getFloorZ());}
        public function setBlock(Vector3 $p, object $block) : bool{$this->blocks[$p->getFloorX() . ":" . $p->getFloorY() . ":" . $p->getFloorZ()] = $block; return true;}
        public function __construct(private string $name){self::$loadedWorlds[$name] = $this;}
        public function getFolderName() : string{return $this->name;}
        public function getSpawnLocation() : Position{return new Position(0,64,0,$this);}
        public function getSafeSpawn(?Vector3 $p = null) : Position{return $p === null ? $this->getSpawnLocation() : new Position($p->x,$p->y,$p->z,$this);}
        public function getMaxY() : int{return 320;}
        public function createBlockUpdatePackets(object $typeConverter, array $blocks) : array{
            array_push($this->restored, ...$blocks); return [];
        }
    }
    class Position extends Vector3{
        public function __construct(int|float $x, int|float $y, int|float $z, private World $world){parent::__construct($x, $y, $z);}
        public function isValid() : bool{return $this->world->isLoaded();}
        public function getWorld() : World{return $this->world;}
        public function getFloorX() : int{return (int) floor($this->x);}
        public function getFloorY() : int{return (int) floor($this->y);}
        public function getFloorZ() : int{return (int) floor($this->z);}
    }
}
namespace pocketmine\item{
    class TestTag{
        public array $values = [];
        public function setTag(string $key, \pocketmine\nbt\tag\Tag $tag) : self{$this->values[$key]=$tag;return $this;}
        public function getTag(string $key) : mixed{return $this->values[$key]??null;}
        public function getCompoundTag(string $key) : ?\pocketmine\nbt\tag\CompoundTag{$tag=$this->values[$key]??null;return $tag instanceof \pocketmine\nbt\tag\CompoundTag?$tag:null;}
        public function removeTag(string $name) : void{unset($this->values[$name]);}
        public function getString(string $key, string $default = "") : string{return (string)($this->values[$key] ?? $default);}
        public function setString(string $key, string $value) : self{$this->values[$key]=$value; return $this;}
        public function getInt(string $key, int $default = 0) : int{return (int)($this->values[$key] ?? $default);}
        public function setInt(string $key, int $value) : self{$this->values[$key]=$value; return $this;}
        public function setDouble(string $key,float $value) : self{$this->values[$key]=$value;return $this;}
        public function getDouble(string $key,float $default=0.0) : float{return (float)($this->values[$key]??$default);}
        public function getByte(string $key, int $default) : int{return $this->values[$key] ?? $default;}
        public function setByte(string $key, int $value) : self{$this->values[$key] = $value; return $this;}
    }
    class Item{
        private array $lore = [];
        public function __clone(){$this->tag=clone $this->tag;}
        public int $count = 1;
        public function getCount() : int{return $this->count;}
        public function getMaxStackSize() : int{return 64;}
        public function setCount(int $count) : self{$this->count=$count; return $this;}
        public function pop() : self{$copy=clone $this; $copy->count=1; --$this->count; return $copy;}
        public function isNull() : bool{return $this->kind === "air" || $this->count <= 0;}
        public function getEnchantments() : array{return [];}
        public function addEnchantment(object $enchantment) : self{return $this;}
        public function nbtSerialize(int $slot=-1) : \pocketmine\nbt\tag\CompoundTag{
            $tag=\pocketmine\nbt\tag\CompoundTag::create()->setString("Name",$this->kind)->setInt("Count",$this->count)->setInt("Slot",$slot);
            $private=\pocketmine\nbt\tag\CompoundTag::create(); foreach($this->tag->values as $k=>$v){if($v instanceof \pocketmine\nbt\tag\Tag){$private->setTag($k,clone $v);}elseif(is_int($v)){$private->setInt($k,$v);}elseif(is_float($v)){$private->setDouble($k,$v);}else{$private->setString($k,$v);}}
            if($this->lore !== []){$private->setTag("display",\pocketmine\nbt\tag\CompoundTag::create()->setTag("Lore",new \pocketmine\nbt\tag\ListTag(array_map(static fn(string $line)=>new \pocketmine\nbt\tag\StringTag($line),$this->lore))));}
            return $tag->setTag("tag",$private);
        }
        public static function nbtDeserialize(\pocketmine\nbt\tag\CompoundTag $tag) : self{
            $item=new self($tag->getString("Name")); $item->count=$tag->getInt("Count"); foreach($tag->getCompoundTag("tag")??[] as $k=>$value){if($k!=="display"){$item->tag->values[$k]=$value instanceof \pocketmine\nbt\tag\CompoundTag?clone $value:$value->getValue();}}
            foreach($tag->getCompoundTag("tag")?->getCompoundTag("display")?->getListTag("Lore")??[] as $line){$item->lore[]=$line->getValue();}
            return $item;
        }
        public function equals(Item $other,bool $checkDamage=true,bool $checkCompound=true) : bool{
            return $this->kind===$other->kind&&(!$checkCompound||($this->tag->values===$other->tag->values&&$this->lore===$other->lore));
        }
        public function getName() : string{return $this->kind;}
        public function getTypeId() : int{return crc32($this->kind);}
        private TestTag $tag;
        public function __construct(public string $kind){$this->tag = new TestTag();}
        public function setCustomName(string $name) : self{return $this;}
        public function setLore(array $lore) : self{$this->lore=$lore; return $this;}
        public function getLore() : array{return $this->lore;}
        public function getNamedTag() : TestTag{return $this->tag;}
        public function setNamedTag(TestTag $tag) : self{$this->tag = $tag; return $this;}
    }
    class ItemBlock extends Item{
        public function getBlock() : object{return (object)['kind' => $this->kind];}
    }
    if(!class_exists(StringToItemParser::class, false)){
        class StringToItemParser{
            public static function getInstance() : self{return new self();}
            public function parse(string $name) : ?Item{
                if($name === 'invalid_item'){return null;}
                return in_array($name, ['gold_block', 'diamond_block', 'emerald_block', 'stone'], true) ? new ItemBlock($name) : new Item($name);
            }
        }
    }
    class VanillaItems{
        public static function __callStatic(string $method, array $args) : Item{
            require_once __DIR__ . "/RyzeItemRegistry.php";
            if(!\RyzeItemRegistry::has($method)){
                throw new \BadMethodCallException("VanillaItems::" . $method . " no existe en RyzeMP.");
            }
            // Keep the semantic names used by inventory doubles; native leather
            // factories have different names but produce the same armour types.
            return new Item(match($method){
                "LEATHER_CAP" => "leather_helmet",
                "LEATHER_TUNIC" => "leather_chestplate",
                "LEATHER_PANTS" => "leather_leggings",
                default => strtolower($method)
            });
        }
        public static function DIAMOND_HOE() : Item{return new Item("hoe");}
        public static function AIR() : Item{return new Item("air");}
    }
}
namespace pocketmine\block{
    class VanillaBlocks{
        public static function DISPENSER() : object{return new class{public function asItem() : \pocketmine\item\Item{return new \pocketmine\item\Item("dispenser");}public function getStateId() : int{return 23;}public function getTypeId() : int{return 23;}};}
        public static function CHEST() : object{return new class{public function getStateId() : int{return 2;}};}
        public static function CRAFTING_TABLE() : object{return new class{public function getStateId() : int{return 3;}};}
        public static function AIR() : object{return new class{public function getTypeId() : int{return 10000;}public function getStateId() : int{return 10000;}};}
        public static function STAINED_GLASS() : object{return new class{private int $state=100;public function setColor(object $color):self{$this->state=crc32($color->name);return $this;}public function getStateId():int{return $this->state;}};}
        public static function PACKED_ICE() : object{return new class{public function asItem():\pocketmine\item\Item{return new \pocketmine\item\Item('packed_ice');}};}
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
    interface Inventory{}
    class TestInventory implements Inventory{
        public function getSize() : int{return 36;}
        public array $contents = [];
        public bool $full = false;
        public function clearAll() : void{$this->contents=[];}
        public function setContents(array $items) : void{$this->contents=array_map(static fn($item)=>clone $item,$items);}
        public function getContents() : array{return $this->contents;}
        public function getItem(int $slot) : Item{return clone ($this->contents[$slot] ?? new Item("air"));}
        public function getItemInHand() : Item{return $this->getItem(0);}
        public function setItemInHand(Item $item) : void{$this->setItem(0,$item);}
        public function setItem(int $slot, Item $item) : void{$this->contents[$slot] = $item;}
        public function canAddItem(Item $item) : bool{return !$this->full;}
        public function addItem(Item $item) : array{if($item->isNull()){return [];} if($this->full){return [clone $item];} $this->contents[]=clone $item; return [];}
        public function contains(Item $item) : bool{$n=0; foreach($this->contents as $held){if($held->kind===$item->kind && $held->getNamedTag()->values===$item->getNamedTag()->values){$n+=$held->count;}} return $n >= $item->count;}
        public function removeItem(Item $item) : void{$left=$item->count; foreach($this->contents as $slot=>$held){if($held->kind!==$item->kind || $held->getNamedTag()->values!==$item->getNamedTag()->values){continue;} $take=min($left,$held->count); $this->contents[$slot]=(clone $held)->setCount($held->count-$take); $left-=$take; if($left===0){return;}}}
        public function setHelmet(Item $item) : void{$this->setItem(0,$item);}
        public function getHelmet() : Item{return $this->getItem(0);}
        public function getChestplate() : Item{return $this->getItem(1);}
        public function getLeggings() : Item{return $this->getItem(2);}
        public function getBoots() : Item{return $this->getItem(3);}
    }
}
namespace pocketmine\player{
    enum GameMode{case SURVIVAL; case CREATIVE; case ADVENTURE; case SPECTATOR;
        public static function fromString(string $s):?self{foreach(self::cases() as $c){if(strtolower($c->name)===strtolower($s)){return $c;}}return null;}
    }
    use pocketmine\command\CommandSender;
    use pocketmine\inventory\TestInventory;
    use pocketmine\world\World;
    class Player implements CommandSender{
        public function getSkin() : \pocketmine\entity\Skin{return new \pocketmine\entity\Skin('test', str_repeat("\x80", 8192));}
        public bool $playedBefore = true;
        public bool $alive = true;
        public bool $spectator = false;
        public bool $creative = false;
        public GameMode $mode = GameMode::SURVIVAL;
        public bool $cancelGamemode = false;
        public function getGamemode() : GameMode{return $this->mode;}
        public function setGamemode(GameMode $mode) : bool{
            if($this->cancelGamemode){return false;}
            $this->mode = $mode; $this->spectator = $mode === GameMode::SPECTATOR; $this->creative = $mode === GameMode::CREATIVE;
            return true;
        }
        public function isSurvival(bool $literal = false) : bool{return !$this->spectator && !$this->creative;}
        public bool $itemCooldown = false;
        public function isCreative(bool $literal=false) : bool{return $this->creative;}
        public function isSpectator() : bool{return $this->spectator;}
        public function hasItemCooldown(\pocketmine\item\Item $item) : bool{return $this->itemCooldown;}
        public function hasPlayedBefore() : bool{return $this->playedBefore;}
        public function isAlive() : bool{return $this->alive;}
        public array $messages = [];
        public int $x = 500, $y = 64, $z = 500;
        public function getPosition() : \pocketmine\world\Position{return new \pocketmine\world\Position($this->x, $this->y, $this->z, $this->world);}
        public bool $permission = false;
        private TestInventory $inventory;
        private TestInventory $armor;
        public int $saves = 0;
        public bool $connected = true;
        private TestInventory $cursor;
        private TestInventory $offhand;
        private object $network;
        public function __construct(private string $name, public World $world){
            $this->inventory = new TestInventory(); $this->cursor = new TestInventory(); $this->offhand = new TestInventory();
            $this->armor = new TestInventory();
            if(class_exists(\pocketmine\nbt\tag\CompoundTag::class)){$this->initEntity(\pocketmine\nbt\tag\CompoundTag::create());}
            $this->network = new class{
                public array $sent = [];
                public int $commandSyncs = 0;
                public function syncAvailableCommands() : void{++$this->commandSyncs;}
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
        public string $nameTag = "";
        public function setNameTag(string $text) : void{$this->nameTag = $text;}
        private array $hidden = [];
        public function canSee(Player $p) : bool{return !isset($this->hidden[$p->getName()]);}
        public function hidePlayer(Player $p) : void{$this->hidden[$p->getName()]=true;}
        public function showPlayer(Player $p) : void{unset($this->hidden[$p->getName()]);}
        public function getWorld() : World{return $this->world;}
        public array $permissionOverrides = [];
        public function hasPermission(string $permission) : bool{return $this->permissionOverrides[$permission] ?? $this->permission;}
        public function addAttachment(object $plugin) : object{
            return new class{
                private array $permissions = [];
                public function getPermissions() : array{return $this->permissions;}
                public function setPermissions(array $permissions) : void{$this->permissions = $permissions;}
                public function unsetPermissions(array $permissions) : void{foreach($permissions as $name){unset($this->permissions[$name]);}}
            };
        }
        public function removeAttachment(object $attachment) : void{}
        public function sendTip(string $text) : void{$this->messages[] = $text;}
        public function sendMessage(string $text) : void{$this->messages[] = $text;}
        protected function initEntity(\pocketmine\nbt\tag\CompoundTag $nbt) : void{
            foreach(["Inventory"=>$this->inventory,"Armor"=>$this->armor] as $name=>$inventory){$inventory->contents=[]; foreach($nbt->getListTag($name)??[] as $tag){$inventory->contents[$tag->getInt("Slot")]=\pocketmine\item\Item::nbtDeserialize($tag);}}
            $this->setGamemode(GameMode::cases()[$nbt->getInt("playerGameType", 0)]);
        }
        public function saveNBT() : \pocketmine\nbt\tag\CompoundTag{
            $nbt=\pocketmine\nbt\tag\CompoundTag::create(); foreach(["Inventory"=>$this->inventory,"Armor"=>$this->armor] as $name=>$inventory){$list=[]; foreach($inventory->getContents() as $slot=>$item){$list[]=$item->nbtSerialize($slot);} $nbt->setTag($name,new \pocketmine\nbt\tag\ListTag($list));} return $nbt->setInt("playerGameType", array_search($this->mode, GameMode::cases(), true));
        }
        public function getServer() : \pocketmine\Server{return \pocketmine\Server::getInstance();}
        public function getSaveData() : \pocketmine\nbt\tag\CompoundTag{return $this->saveNBT();}
        public function save() : void{++$this->saves; $this->getServer()->saveOfflinePlayerData($this->getName(), $this->getSaveData());}
        public function getArmorInventory() : TestInventory{return $this->armor;}
        private ?object $effects = null;
        public float $health = 20;
        public float $yaw = 0;
        public ?object $lastDamage = null;
        public function getLastDamageCause() : ?object{return $this->lastDamage;}
        public array $cooldownResets = [];
        public function resetItemCooldown(\pocketmine\item\Item $item, ?int $ticks = null) : void{$this->cooldownResets[] = $item;}
        public function setLastDamageCause(object $source) : void{$this->lastDamage=$source;}
        public function getId() : int{return spl_object_id($this);}
        public function getViewers() : array{return [];}
        public function getLocation() : object{return (object)["yaw"=>$this->yaw];}
        public function getEnderInventory() : TestInventory{return $this->offhand;}
        public function getHealth() : float{return $this->health;}
        public function getMaxHealth() : int{return 20;}
        public function setHealth(float $health) : void{$this->health=$health;}
        public int $xp = 99;
        public function getXpManager() : object{return new class($this){public function __construct(private Player $p){}public function setXpAndProgressNoEvent(int $xp,float $progress) : void{$this->p->xp=$xp;}};}
        public function getCraftingGrid() : TestInventory{return $this->offhand;}
        public function teleport(\pocketmine\math\Vector3 $p, ?float $yaw = null, ?float $pitch = null) : bool{$this->x=(int)$p->x;$this->y=(int)$p->y;$this->z=(int)$p->z;if($p instanceof \pocketmine\world\Position){$this->world=$p->getWorld();}return true;}
        public function getEffects() : object{return $this->effects ??= new \pocketmine\entity\effect\TestEffects();}
        public function getInventory() : TestInventory{return $this->inventory;}
        public function getCursorInventory() : TestInventory{return $this->cursor;}
        public function getOffHandInventory() : TestInventory{return $this->offhand;}
        public function getNetworkSession() : object{return $this->network;}
        public function isConnected() : bool{return $this->connected;}
    }
}
namespace pocketmine{
    class Server{
        public array $dispatched=[];
        public function getLanguage():object{return new \stdClass();}
        public function dispatchCommand(\pocketmine\command\CommandSender $sender,string $command):bool{$this->dispatched[]=$command;return true;}
        private static self $instance;
        public static function getInstance() : self{return self::$instance;}
        public array $savedPlayers = [];
        public bool $cancelPlayerSave = false, $failPlayerSave = false;
        public ?\Closure $mutatePlayerSave = null;
        public function saveOfflinePlayerData(string $name, \pocketmine\nbt\tag\CompoundTag $nbt) : void{
            if($this->cancelPlayerSave || $this->failPlayerSave){return;}
            $data = clone $nbt;
            if($this->mutatePlayerSave !== null){($this->mutatePlayerSave)($data);}
            $this->savedPlayers[strtolower($name)] = $data;
        }
        public function getOfflinePlayerData(string $name) : ?\pocketmine\nbt\tag\CompoundTag{
            return isset($this->savedPlayers[strtolower($name)]) ? clone $this->savedPlayers[strtolower($name)] : null;
        }
        private ?object $commandMap = null;
        public function getCommandMap() : object{return $this->commandMap ??= new \TestCommandMap();}
        public array $listeners = [];
        public function getPluginManager() : object{return new class($this){
            public function __construct(private Server $server){}
            public function registerEvents(object $listener, object $plugin) : void{$this->server->listeners[] = $listener;}
        };}
        public int $tick = 100;
        public function getTick() : int{return $this->tick;}
        public array $broadcasts = [];
        public function broadcastMessage(string $message) : void{$this->broadcasts[] = $message;}
        public array $ops = [];
        public array $players = [];
        public function __construct(private \pocketmine\world\World $world){self::$instance = $this;}
        public function isOp(string $name) : bool{return isset($this->ops[$name]);}
        public function getOnlinePlayers() : array{return $this->players;}
        public function getPlayerExact(string $name) : ?\pocketmine\player\Player{return $this->players[$name] ?? null;}
        public function getWorldManager() : object{return new class($this->world){
            public function __construct(private object $world){}
            public function loadWorld(string $name) : bool{return $name===$this->world->getFolderName();}
            public function getWorldByName(string $name) : ?object{return \pocketmine\world\World::$loadedWorlds[$name] ?? null;}
            public function getDefaultWorld() : object{return $this->world;}
        };}
    }
}
