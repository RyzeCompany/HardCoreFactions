<?php
declare(strict_types=1);
// Lifecycle and visibility doubles, not the native Human renderer. Its chunk contract is tested separately.
namespace pocketmine\entity{
    interface NeverSavedWithChunkEntity{}
    class Skin{
        public function __construct(private string $id,private string $data,private string $cape='',private string $geometry='',private string $geometryData=''){}
        public function getSkinId():string{return $this->id;} public function getSkinData():string{return $this->data;} public function getCapeData():string{return $this->cape;}
        public function getGeometryName():string{return $this->geometry;}public function getGeometryData():string{return $this->geometryData;}
    }
    class Location extends \pocketmine\world\Position{
        public function __construct(int|float $x,int|float $y,int|float $z,\pocketmine\world\World $world,public float $yaw=0,public float $pitch=0){parent::__construct($x,$y,$z,$world);}
    }
    class Entity{}
    class Human extends Entity{
        private bool $closed=false;private static int $next=9000;private int $id;
        public bool $cancelTeleport=false;public bool $saved=true;public bool $gravity=true;public bool $nameVisible=true;
        public array $emotes=[];
        public function emote(string $id):void{$this->emotes[]=['id'=>$id,'viewers'=>$this->getViewers()];}
        public function __construct(private Location $at,private Skin $skin){$this->id=++self::$next;}
        public function setCanSaveWithChunk(bool $value):void{$this->saved=$value;}
        public function setHasGravity(bool $value=true):void{$this->gravity=$value;}
        public function setNoClientPredictions(bool $value=true):void{}
        public function setNameTag(string $name):void{}
        public function setNameTagVisible(bool $value=true):void{$this->nameVisible=$value;}
        public function getLocation():Location{return $this->at;}
        public function getPosition():\pocketmine\world\Position{return $this->at;}
        public function getWorld():\pocketmine\world\World{return $this->at->getWorld();}
        public function getSkin():Skin{return $this->skin;}
        public function isClosed():bool{return $this->closed;}
        public function getId():int{return $this->id;}
        public function close():void{$this->closed=true;}
        public function spawnToAll():void{}
        public function teleport(\pocketmine\world\Position $to):bool{if($this->cancelTeleport){return false;}$this->at=new Location($to->x,$to->y,$to->z,$to->getWorld());return true;}
        public function getViewers():array{$out=[];foreach(\pocketmine\Server::getInstance()->getOnlinePlayers() as $p){if($p->isConnected() && $p->getWorld()===$this->getWorld() && $p->hasReceivedChunk($this->at->getFloorX()>>4,$this->at->getFloorZ()>>4)){$out[spl_object_id($p)]=$p;}}return $out;}
    }
}
namespace{
    class NpcTestPlayer extends HologramPlayer{
        public function getId():int{return 100000+spl_object_id($this);}
        public function getSkin():\pocketmine\entity\Skin{return new \pocketmine\entity\Skin('test',str_repeat("\x80",8192));}
        public function getLocation():\pocketmine\entity\Location{return new \pocketmine\entity\Location($this->x,$this->y,$this->z,$this->world,$this->yaw,0);}
    }
}
