<?php
declare(strict_types=1);
namespace RyzeMCBE\HardCoreFactions\item{
    class RewardLightning{public function __construct(object $location){}public function spawnToAll():void{}}
    class PortableBardEntity{
        public bool $closed=false;public function __construct(private object $location,public string $owner){}public function setScale(float $scale):void{}public function setNameTag(string $name):void{}public function spawnToAll():void{}public function isClosed():bool{return $this->closed;}public function isAlive():bool{return !$this->closed;}public function flagForDespawn():void{$this->closed=true;}public function getWorld():object{return $this->location->getWorld();}public function getPosition():object{return $this->location;}
    }
}
namespace pocketmine\world\particle{class HugeExplodeParticle{}}
namespace{
require __DIR__.'/support/FlowBootstrap.php';require __DIR__.'/support/ClassDoubles.php';
use RyzeMCBE\HardCoreFactions\player\HcfPlayer;
use pocketmine\entity\effect\VanillaEffects;
use pocketmine\event\player\PlayerItemUseEvent;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use RyzeMCBE\HardCoreFactions\item\RewardAbilityManager;
class RewardWorld extends \pocketmine\world\World{public array $particles=[];public function addParticle(object $pos,object $particle):void{$this->particles[]=$particle;}}
class RewardLocation extends \pocketmine\world\Position{public float $yaw=0;public float $pitch=0;}
class RewardPlayer extends HcfPlayer{
    public ?object $motion=null;
    public function getDirectionVector():object{return new class{public function multiply(float $value):\pocketmine\math\Vector3{return new \pocketmine\math\Vector3($value,0,0);}};}
    public function setMotion(object $motion):void{$this->motion=$motion;}
    public function getLocation():object{$l=new RewardLocation($this->x,$this->y,$this->z,$this->world);$l->yaw=$this->yaw;return $l;}
    public function teleport(\pocketmine\math\Vector3 $position,?float $yaw=null,?float $pitch=null):bool{if($position instanceof RewardLocation){$this->yaw=$position->yaw;}return parent::teleport($position,$yaw,$pitch);}
    public function attack(object $event):void{$this->setHealth(max(0,$this->getHealth()-$event->getFinalDamage()));}
}
function rewardCheck(bool $ok,string $label):void{if(!$ok){throw new RuntimeException($label);}echo 'OK: '.$label.PHP_EOL;}
$db=tempnam(sys_get_temp_dir(),'hcf-reward-');$folder=sys_get_temp_dir().'/hcf-reward-'.bin2hex(random_bytes(4));mkdir($folder);
$world=new RewardWorld('world');[$core,$sql,$store,$server]=flowCore($db,$folder,null,$world);$a=new RewardPlayer('Alice',$world);$b=new RewardPlayer('Bob',$world);$b->x=503;$server->players=['Alice'=>$a,'Bob'=>$b];foreach([$a,$b] as $p){$core->getFactionManager()->observe($p);}$sql->drain();$manager=$core->getRewardAbilityManager();$game=$core->getGameplayManager();
$hand=function(string $id,int $count=1) use($a,$manager,$game,$server):\pocketmine\item\Item{$game->setCooldown($a,'SpecialItem',0);$game->setCooldown($a,'Reward:'.$id,0);++$server->tick;$a->getInventory()->clearAll();$a->getEffects()->clear();$item=$manager->create($id,$count);$a->getInventory()->setItemInHand($item);return $item;};
$use=function(string $id) use($a,$manager,$hand):void{$manager->onUse(new PlayerItemUseEvent($a,$hand($id)));};
$use('strength');rewardCheck($a->getEffects()->get(VanillaEffects::STRENGTH())->getAmplifier()===1 && $a->getEffects()->get(VanillaEffects::STRENGTH())->getDuration()===160,'Strength aplica fuerza II durante ocho segundos');
$cool=$manager->create('tank_mode');$a->getInventory()->setItemInHand($cool);++$server->tick;$manager->onUse(new PlayerItemUseEvent($a,$cool));rewardCheck(!$a->getInventory()->getItemInHand()->isNull() && $a->getEffects()->get(VanillaEffects::RESISTANCE())===null,'cooldown global compartido impide consumir otra ability');
$use('tank_mode');rewardCheck($a->getEffects()->get(VanillaEffects::RESISTANCE())->getAmplifier()===2,'Tank Mode aplica resistencia III');
$a->health=20;$use('close_call');rewardCheck(!$a->getInventory()->getItemInHand()->isNull() && $game->cooldown($a,'Reward:close_call')===0,'Close Call rechaza salud alta sin gastar item ni cooldown');
$a->health=8;$use('close_call');rewardCheck($a->getEffects()->get(VanillaEffects::REGENERATION())->getAmplifier()===4,'Close Call aplica regeneracion V en salud baja');$a->health=20;
$use('weird_luck');rewardCheck(($a->getEffects()->get(VanillaEffects::REGENERATION())!==null && $a->getEffects()->get(VanillaEffects::STRENGTH())!==null) || ($a->getEffects()->get(VanillaEffects::BLINDNESS())!==null && $a->getEffects()->get(VanillaEffects::SLOWNESS())!==null),'Weird Luck aplica una de sus dos combinaciones originales');
$use('rocket');rewardCheck($a->motion?->x===2.5 && $a->motion?->y===1.2,'Rocket conserva impulso horizontal y vertical');
$use('ball_of_rage');rewardCheck($a->getEffects()->get(VanillaEffects::RESISTANCE())!==null && $b->getEffects()->get(VanillaEffects::WITHER())!==null,'Ball of Rage mejora al usuario y debilita a enemigos cercanos');
$use('focus_mode');rewardCheck(!$a->getInventory()->getItemInHand()->isNull(),'Focus Mode necesita un atacante reciente');$manager->onHit(new EntityDamageByEntityEvent($b,$a));$use('focus_mode');$hit=new EntityDamageByEntityEvent($a,$b);$manager->onDamage($hit);rewardCheck(abs($hit->getFinalDamage()-2.6)<.0001,'Focus Mode aumenta 30 por ciento el daño al objetivo registrado');
$use('ninja_star');$b->x=510;$tasks=$core->getScheduler()->delayed;[$delay,$task]=end($tasks);($task->closure)();rewardCheck($delay===60 && $a->x===510,'Ninja Star espera tres segundos y teletransporta al atacante registrado');
$hand('anti_trapper');$manager->onDamage(new EntityDamageByEntityEvent($a,$b));rewardCheck($game->cooldown($b,'AntiTrapperTarget')>=9,'Anti Trapper comparte el bloqueo persistente de construccion e interaccion');
$hand('switch_stick');$manager->onDamage(new EntityDamageByEntityEvent($a,$b));rewardCheck($b->yaw===180.0,'Switch Stick gira al objetivo 180 grados');
$hand('zap');$hit=new EntityDamageByEntityEvent($a,$b);$manager->onDamage($hit);rewardCheck($hit->getModifier(1002)===5.0 && $b->getEffects()->get(VanillaEffects::BLINDNESS())!==null,'Zap suma cinco de daño y aplica ceguera');
$helmet=new \pocketmine\item\Item('diamond-helmet');$b->getArmorInventory()->setHelmet($helmet);$hand('pumpkin',2);$manager->onDamage(new EntityDamageByEntityEvent($a,$b));$pumpkin=$b->getArmorInventory()->getHelmet();
rewardCheck($pumpkin->getNamedTag()->getString('HCF_PumpkinOriginal','')!=='' && $a->getInventory()->getItemInHand()->getNamedTag()->getInt('HCF_RewardUses')===4,'Pumpkin guarda el casco original y gasta una carga');
rewardCheck(count(array_filter($a->getInventory()->getContents(),static fn($i):bool=>$i->getNamedTag()->getInt('HCF_RewardUses')===5))===1,'una pila de tools conserva intactas las cargas de la otra unidad');
$manager->onJoin(new \pocketmine\event\player\PlayerJoinEvent($b));rewardCheck($b->getArmorInventory()->getHelmet()->kind==='diamond-helmet','el casco original se recupera tras una reconexion');
$use('life_steal');$a->health=10;$b->health=20;$manager->onHit(new EntityDamageByEntityEvent($b,$a));rewardCheck($a->health===11.0 && $b->health===19.0 && $b->getEffects()->get(VanillaEffects::POISON())!==null,'Life Steal refleja la mitad del daño recibido, cura y aplica veneno');
$use('portable_bard');$manager->tick();rewardCheck(count((new ReflectionProperty($manager,'bards'))->getValue($manager))===1,'Portable Bard crea una entidad temporal y procesa sus pulsos');
$item=$hand('aggressive_pearl');$event=new PlayerItemUseEvent($a,$item);$manager->onUse($event);$manager->onLaunch(new \pocketmine\event\entity\ProjectileLaunchEvent(new \pocketmine\entity\projectile\EnderPearl($a)));rewardCheck(!$event->isCancelled() && $a->getEffects()->get(VanillaEffects::STRENGTH())!==null && $game->cooldown($a,'Reward:aggressive_pearl')>0,'Aggressive Pearl conserva lanzamiento nativo y aplica su fuerza al lanzar');
$package=$core->getPartnerPackageManager();$package->installDefaults();$sql->drain();$a->getInventory()->clearAll();$a->getInventory()->setItemInHand($package->item());$package->onUse(new PlayerItemUseEvent($a,$a->getInventory()->getItemInHand()));$package->onUse(new PlayerItemUseEvent($a,$a->getInventory()->getItemInHand()));
rewardCheck($a->getInventory()->getItemInHand()->getCount()===1,'un package espera el COMMIT antes de consumirse');$sql->drain();$ids=[];foreach($a->getInventory()->getContents() as $i){if(($id=$i->getNamedTag()->getString(RewardAbilityManager::TAG,''))!==''){$ids[]=$id;}}
rewardCheck(count($ids)===3 && count(array_unique($ids))===3 && count($world->particles)===1,'doble interaccion consume un package y entrega tres premios distintos una vez');
$manager->shutdown();rewardCheck((new ReflectionProperty($manager,'bards'))->getValue($manager)===[],'apagado elimina entidades y estados temporales');
$server->players=[];$sql->drain();$store->close();unlink($db);foreach(glob($folder.'/*') as $f){unlink($f);}rmdir($folder);
}
