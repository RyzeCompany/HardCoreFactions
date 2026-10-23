<?php
declare(strict_types=1);

$native=getenv('POCKETMINE_NATIVE_PHAR');
if(!$native || !is_file($native)){echo "SKIP: set POCKETMINE_NATIVE_PHAR to verify real item lore/NBT.\n";exit(0);}
require 'phar://'.$native.'/vendor/autoload.php';
spl_autoload_register(static function(string $class) : void{
    $path=__DIR__.'/../src/'.str_replace('\\','/',$class).'.php';if(is_file($path)){require_once $path;}
});
use pocketmine\item\Item;
use pocketmine\item\ItemIdentifier;
use pocketmine\item\ItemTypeIds;
use pocketmine\nbt\LittleEndianNbtSerializer;
use pocketmine\nbt\TreeRoot;
use RyzeMCBE\HardCoreFactions\item\SpecialItemManager;
function nativeLoreCheck(bool $ok,string $label) : void{if(!$ok){throw new RuntimeException($label);}echo 'OK: '.$label.PHP_EOL;}
$settings=yaml_parse_file(__DIR__.'/../resources/special-items.yml');
$manager=(new ReflectionClass(SpecialItemManager::class))->newInstanceWithoutConstructor();
$property=new ReflectionProperty($manager,'settings');$property->setValue($manager,$settings);
$render=new ReflectionMethod($manager,'applyLore');$serializer=new LittleEndianNbtSerializer();
foreach($settings['items'] as $id=>$data){
    $item=new Item(new ItemIdentifier(ItemTypeIds::STICK),'Lore fixture');
    $item->setCustomName(str_replace('&','§',$data['name']));
    $item->getNamedTag()->setString('HCF_Special',$id)->setInt('HCF_Uses',$data['uses']);$render->invoke($manager,$item,$id);
    $restored=new Item(new ItemIdentifier(ItemTypeIds::STICK),'Lore fixture');
    $restored->setNamedTag($serializer->read($serializer->write(new TreeRoot($item->getNamedTag())))->mustGetCompoundTag());
    nativeLoreCheck($restored->getLore()===$item->getLore() && $restored->getCustomName()===$item->getCustomName()
        && $restored->getNamedTag()->getString('HCF_Special')===$id && $restored->getNamedTag()->getInt('HCF_Uses')===$data['uses'],
        'PocketMine RyzeMCBE Item y NBT conservan lore, nombre, identidad y cargas de '.$id);
}
$settings['items']['stormbreaker']['lore']=['&a{name}','','&e{uses} / {cooldown} / {global_cooldown}'];
$property->setValue($manager,$settings);$item=new Item(new ItemIdentifier(ItemTypeIds::STICK),'Lore fixture');
$item->getNamedTag()->setInt('HCF_Uses',2);$render->invoke($manager,$item,'stormbreaker');
nativeLoreCheck($item->getLore()===['§a§r§6StormBreaker','','§e2 / 120 / 15'],'render nativo toma cargas del item y cooldowns de configuracion');
$settings['items']['stormbreaker']['lore']=[];$property->setValue($manager,$settings);$render->invoke($manager,$item,'stormbreaker');
nativeLoreCheck($item->getLore()===[] && $item->getNamedTag()->getCompoundTag('display')?->getTag('Lore')===null,'lore vacio retira la etiqueta nativa sin conservar texto anterior');
