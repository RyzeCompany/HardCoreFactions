<?php
declare(strict_types=1);
namespace pocketmine\color{if(!class_exists(Color::class,false)){class Color{public function __construct(private int $code){}public static function fromARGB(int $code):self{return new self($code);}public function toARGB():int{return $this->code;}}}}
namespace pocketmine\data\bedrock{
    class EffectIdMap{
        private static array $effects=[];
        public static function getInstance():self{return new self();}
        public function toId(\pocketmine\entity\effect\TestEffect $effect):int{$id=crc32($effect->name);self::$effects[$id]=$effect;return $id;}
        public function fromId(int $id):?\pocketmine\entity\effect\TestEffect{return self::$effects[$id]??null;}
    }
}
namespace {
    class StaffPlayer extends \RyzeMCBE\HardCoreFactions\player\HcfPlayer{
        private bool $flight=false,$flying=false;
        private ?\pocketmine\inventory\TestInventory $craft=null;
        private float $absorption=0;
        public function getCraftingGrid():\pocketmine\inventory\TestInventory{return $this->craft??=new \pocketmine\inventory\TestInventory();}
        public function getLocation():object{
            return new class($this->x,$this->y,$this->z,$this->world,$this->yaw) extends \pocketmine\world\Position{
                public float $pitch=0;public function __construct($x,$y,$z,$world,public float $yaw){parent::__construct($x,$y,$z,$world);}
            };
        }
        public function getAllowFlight():bool{return $this->flight;}public function setAllowFlight(bool $v):void{$this->flight=$v;}
        public function isFlying():bool{return $this->flying;}public function setFlying(bool $v):void{$this->flying=$v;}
        public function getAbsorption():float{return $this->absorption;}public function setAbsorption(float $v):void{$this->absorption=$v;}
        public function removeCurrentWindow():void{}public function getCurrentWindow():?\pocketmine\inventory\Inventory{return null;}
        public function kick(string $message):void{$this->sendMessage($message);$this->connected=false;}
    }
}
