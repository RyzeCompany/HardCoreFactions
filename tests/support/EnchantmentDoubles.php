<?php

declare(strict_types=1);

// Narrow doubles checked against RyzeMP 13558cb3 (not a server/client simulation).
namespace pocketmine\item\enchantment{
    class Enchantment{
        public function __construct(private string $name, private int $rarity, private int $primary, private int $secondary, private int $maxLevel){}
        public function getName() : string{return $this->name;}
        public function getMaxLevel() : int{return $this->maxLevel;}
        public function getPrimaryItemFlags() : int{return $this->primary;}
    }
    final class ItemFlags{public const NONE=0, HEAD=1, ARMOR=15, SWORD=16, PICKAXE=1024;}
    final class Rarity{public const COMMON=10;}
    final class EnchantmentInstance{
        public function __construct(private Enchantment $type, private int $level=1){}
        public function getType() : Enchantment{return $this->type;}
        public function getLevel() : int{return $this->level;}
    }
    final class StringToEnchantmentParser{
        private static ?self $instance=null;
        private array $types=[];
        public static function getInstance() : self{return self::$instance??=new self();}
        public function register(string $key, \Closure $factory) : void{$this->types[$key]=$factory;}
        public function parse(string $key) : ?Enchantment{return isset($this->types[$key]) ? ($this->types[$key])() : null;}
    }
}
namespace pocketmine\data\bedrock{
    final class EnchantmentIdMap{
        private static ?self $instance=null;
        private array $types=[];
        public static function getInstance() : self{return self::$instance??=new self();}
        public function fromId(int $id) : ?\pocketmine\item\enchantment\Enchantment{return $this->types[$id]??null;}
        public function register(int $id, \pocketmine\item\enchantment\Enchantment $type) : void{$this->types[$id]=$type;}
    }
}
namespace pocketmine\inventory{class ArmorInventory{public const SLOT_HEAD=0;}}
namespace pocketmine\item{
    trait TestEnchantedItem{
        private array $enchantments=[];
        public function getEnchantments() : array{return $this->enchantments;}
        public function addEnchantment(object $enchantment) : self{$this->enchantments[]=$enchantment;return $this;}
    }
    class Armor extends Item{
        use TestEnchantedItem;
        public function __construct(string $kind="diamond_helmet", private int $slot=0){parent::__construct($kind);}
        public function getArmorSlot() : int{return $this->slot;}
    }
    class Sword extends Item{use TestEnchantedItem;}
    class Pickaxe extends Item{use TestEnchantedItem;}
}
namespace pocketmine\block{
    class BlockTypeIds{
        public const IRON_ORE=10306, DEEPSLATE_IRON_ORE=10641, GOLD_ORE=10277, DEEPSLATE_GOLD_ORE=10642,
            COPPER_ORE=10644, DEEPSLATE_COPPER_ORE=10643, COAL_ORE=10079, DEEPSLATE_COAL_ORE=10636,
            DIAMOND_ORE=10123, DEEPSLATE_DIAMOND_ORE=10637, EMERALD_ORE=10254, DEEPSLATE_EMERALD_ORE=10638,
            LAPIS_LAZULI_ORE=10329, DEEPSLATE_LAPIS_LAZULI_ORE=10639, REDSTONE_ORE=10445, DEEPSLATE_REDSTONE_ORE=10640,
            NETHER_QUARTZ_ORE=10366, NETHER_GOLD_ORE=10645, ANCIENT_DEBRIS=10541;
    }
}
namespace pocketmine\crafting{
    enum FurnaceType{case FURNACE;}
}
namespace pocketmine\event\block{
    class BlockBreakEvent{
        use \pocketmine\event\TestCancellation;
        public function __construct(private \pocketmine\player\Player $player, private object $block, private \pocketmine\item\Item $item, private bool $instaBreak=false, private array $drops=[], private int $xp=0){}
        public function getPlayer() : \pocketmine\player\Player{return $this->player;}
        public function getBlock() : object{return $this->block;}
        public function getItem() : \pocketmine\item\Item{return clone $this->item;}
        public function getDrops() : array{return $this->drops;}
        public function setDrops(array $drops) : void{$this->drops=$drops;}
        public function getXpDropAmount() : int{return $this->xp;}
    }
}
namespace{
    class EnchantmentTestPlayer extends \pocketmine\player\Player{
        public bool $onGround=true, $flying=false;
        public float $food=10;
        public function isOnGround() : bool{return $this->onGround;}
        public function isFlying() : bool{return $this->flying;}
        public function getHungerManager() : object{return new class($this){
            public function __construct(private EnchantmentTestPlayer $player){}
            public function getFood() : float{return $this->player->food;}
            public function getMaxFood() : float{return 20;}
            public function setFood(float $food) : void{$this->player->food=$food;}
            public function isHungry() : bool{return $this->getFood()<$this->getMaxFood();}
        };}
    }
    class EnchantmentTestServer extends \pocketmine\Server{
        public function getCraftingManager() : object{return new class{
            public function getFurnaceRecipeManager(\pocketmine\crafting\FurnaceType $type) : object{return new class{
                public function match(\pocketmine\item\Item $input) : ?object{
                    $result=match($input->kind){"raw_iron","iron_ore"=>"iron_ingot","raw_gold"=>"gold_ingot","raw_copper"=>"copper_ingot","ancient_debris"=>"netherite_scrap","raw_beef"=>"cooked_beef",default=>null};
                    return $result===null ? null : new class($result){
                        public function __construct(private string $result){}
                        public function getResult() : \pocketmine\item\Item{return new \pocketmine\item\Item($this->result);}
                    };
                }
            };}
        };}
    }
}
