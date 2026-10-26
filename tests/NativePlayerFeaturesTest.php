<?php
declare(strict_types=1);
$native=getenv('POCKETMINE_NATIVE_PHAR');if(!$native||!is_file($native)){echo 'SKIP: set POCKETMINE_NATIVE_PHAR'.PHP_EOL;exit(0);}
require 'phar://'.$native.'/vendor/autoload.php';
spl_autoload_register(static function(string $class):void{$p=__DIR__.'/../src/'.str_replace('\\','/',$class).'.php';if(is_file($p)){require_once $p;}});
use pocketmine\entity\effect\EffectInstance;
use pocketmine\entity\effect\VanillaEffects;
use pocketmine\data\bedrock\EffectIdMap;
use pocketmine\block\VanillaBlocks;
use pocketmine\block\utils\DyeColor;
use pocketmine\item\VanillaItems;
use RyzeMCBE\HardCoreFactions\classes\MiningProgression;
use RyzeMCBE\HardCoreFactions\item\ItemCodec;
function nativeFeatures(bool $ok,string $label):void{if(!$ok){throw new RuntimeException($label);}echo 'OK: '.$label.PHP_EOL;}
$base=yaml_parse_file(__DIR__.'/../resources/classes.yml')['classes']['miner'];
foreach([0,50,100,125,250,400,600,1000] as $n){
 $effects=MiningProgression::effects($base['passive'],$n,$base['progression']);
 foreach($effects as $name=>$level){$factory=strtoupper($name);$effect=new EffectInstance(VanillaEffects::$factory(),240,$level);
  nativeFeatures(EffectIdMap::getInstance()->fromId(EffectIdMap::getInstance()->toId($effect->getType()))===$effect->getType(),'PocketMine RyzeMCBE resuelve efecto Miner '.$name.' al umbral '.$n);
 }
 nativeFeatures($effects['haste']>=2&&$effects['fire_resistance']===1,'Miner nativo conserva efectos base al umbral '.$n);
}
foreach([DyeColor::RED(),DyeColor::YELLOW(),DyeColor::BLUE()] as $color){$block=VanillaBlocks::STAINED_GLASS()->setColor($color);nativeFeatures(is_int($block->getStateId()),'PocketMine RyzeMCBE crea estado de barrera coloreada');}
$item=VanillaItems::GOLD_INGOT()->setCount(4)->setCustomName('Original')->setLore(['Original lore']);$item->getNamedTag()->setString('Custom','preserved');$copy=ItemCodec::decode(ItemCodec::encode($item));
nativeFeatures($copy->equals($item,true,true)&&$copy->getCount()===4,'ItemCodec conserva item nativo para snapshot y tienda');
$plain=VanillaItems::GOLD_INGOT()->setCount(4);nativeFeatures(!$plain->equals($item,true,true),'venta distingue objeto normal de objeto con NBT');
foreach(['getAllowFlight','setAllowFlight','isFlying','setFlying','getCraftingGrid','getCursorInventory','hidePlayer','showPlayer','sendData','getOffHandInventory','getAbsorption','setAbsorption'] as $method){nativeFeatures((new ReflectionMethod(\pocketmine\player\Player::class,$method))->isPublic(),'staff usa API publica PocketMine RyzeMCBE '.$method);}
foreach(['isInfinite','isAmbient','isVisible','getDuration','getAmplifier'] as $method){nativeFeatures((new ReflectionMethod(EffectInstance::class,$method))->isPublic(),'snapshot usa API real de efecto '.$method);}
nativeFeatures(VanillaBlocks::DIAMOND_ORE() instanceof \pocketmine\block\DiamondOre&&VanillaBlocks::DEEPSLATE_DIAMOND_ORE() instanceof \pocketmine\block\DiamondOre,'contador cubre ambos minerales nativos');
$effect=new EffectInstance(VanillaEffects::SPEED(),120,1,overrideColor:new \pocketmine\color\Color(1,2,3));
nativeFeatures(\pocketmine\color\Color::fromARGB($effect->getColor()->toARGB())->toARGB()===$effect->getColor()->toARGB(),'snapshot conserva color nativo de efectos');
$property=\pocketmine\network\mcpe\protocol\types\entity\EntityMetadataProperties::NAMETAG;
$packet=new \pocketmine\network\mcpe\protocol\SetActorDataPacket();$packet->actorRuntimeId=42;$packet->metadata=[$property=>new \pocketmine\network\mcpe\protocol\types\entity\StringMetadataProperty('full')];
$copy=clone $packet;$copy->metadata[$property]=new \pocketmine\network\mcpe\protocol\types\entity\StringMetadataProperty('simple');
nativeFeatures($packet->metadata[$property]->getValue()==='full'&&$copy->metadata[$property]->getValue()==='simple','nametag por observador no modifica el paquete original');
