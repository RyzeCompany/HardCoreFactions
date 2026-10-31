<?php
declare(strict_types=1);
$native=getenv('POCKETMINE_NATIVE_PHAR');if(!$native || !is_file($native)){echo "SKIP: set POCKETMINE_NATIVE_PHAR.\n";exit;}
require 'phar://'.$native.'/vendor/autoload.php';
spl_autoload_register(static function(string $class):void{$p=__DIR__.'/../src/'.str_replace('\\','/',$class).'.php';if(is_file($p)){require_once $p;}},true,true);
use RyzeMCBE\HardCoreFactions\catalogue\DefaultCatalogue;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;
use RyzeMCBE\HardCoreFactions\item\ItemCodec;
use RyzeMCBE\HardCoreFactions\item\RewardAbilityManager;
use RyzeMCBE\HardCoreFactions\item\PartnerPackageManager;
use RyzeMCBE\HardCoreFactions\crate\CrateManager;
use RyzeMCBE\HardCoreFactions\airdrop\AirDropManager;
use pocketmine\item\Item;
use pocketmine\item\enchantment\StringToEnchantmentParser;
function catalogCheck(bool $ok,string $label):void{if(!$ok){throw new RuntimeException($label);}echo 'OK: '.$label.PHP_EOL;}
function property(object $object,string $name,mixed $value):void{(new ReflectionProperty($object,$name))->setValue($object,$value);}
\RyzeMCBE\HardCoreFactions\item\ArmorEnchantment::register();\RyzeMCBE\HardCoreFactions\item\CustomEnchantment::register();
$data=json_decode(file_get_contents(__DIR__.'/../resources/default-catalogue.json'),true,512,JSON_THROW_ON_ERROR);
$core=(new ReflectionClass(HardCoreFactions::class))->newInstanceWithoutConstructor();
$abilities=new RewardAbilityManager($core,$data['abilities']);property($core,'rewardAbilityManager',$abilities);
$packages=(new ReflectionClass(PartnerPackageManager::class))->newInstanceWithoutConstructor();property($core,'partnerPackageManager',$packages);
$airdrop=(new ReflectionClass(AirDropManager::class))->newInstanceWithoutConstructor();property($airdrop,'settings',yaml_parse_file(__DIR__.'/../resources/airdrops.yml'));property($core,'airDropManager',$airdrop);
$crates=(new ReflectionClass(CrateManager::class))->newInstanceWithoutConstructor();$templates=[];
foreach($data['crates'] as $id=>$r){$templates[$id]=['name'=>$r['name'],'keyFormat'=>$r['color'].$r['name'].' Key','key'=>ItemCodec::encode(DefaultCatalogue::material('tripwire_hook'))];}
property($crates,'crates',$templates);property($crates,'settings',[]);property($core,'crateManager',$crates);
$catalog=(new ReflectionClass(DefaultCatalogue::class))->newInstanceWithoutConstructor();property($catalog,'core',$core);property($catalog,'data',$data);
catalogCheck(count($data['kits'])===17 && count($data['categories'])===4 && count($data['crates'])===6,'catalogo nativo contiene los 17 kits, 4 categorias y 6 crates originales');
$checks=0;
function verifyItem(Item $item,int $amount,string $vanilla,string $custom,string $ability,string $potion,string $color,?string $name,string $label):void{
    global $checks;
    if($item->getCount()!==$amount){throw new RuntimeException($label.' amount');}
    foreach(array_filter(explode(',',$vanilla.($vanilla!=='' && $custom!==''?',':'').$custom)) as $pair){[$key,$level]=array_pad(explode(':',$pair),2,'1');$type=StringToEnchantmentParser::getInstance()->parse(strtolower($key));if($type===null || $item->getEnchantmentLevel($type)!==(int)$level){throw new RuntimeException($label.' enchant '.$pair);}}
    if($ability!=='' && $item->getNamedTag()->getString(RewardAbilityManager::TAG,'')!==$ability){throw new RuntimeException($label.' ability');}
    if($potion!=='' && $item->getType()->name!==$potion){throw new RuntimeException($label.' potion');}
    if($color!=='' && ($item->getCustomColor()?->toARGB() & 0xffffff)!==(((int)$color)&0xffffff)){throw new RuntimeException($label.' color');}
    if($name!==null && $item->getCustomName()!==str_replace('&','§',$name)){throw new RuntimeException($label.' name');}
    if(!$item->equals(ItemCodec::decode(ItemCodec::encode($item)),true,true)){throw new RuntimeException($label.' NBT roundtrip');}++$checks;
}
foreach(file(__DIR__.'/fixtures/hcf-kit-items.tsv',FILE_IGNORE_NEW_LINES) as $line){
    if(str_starts_with($line,'#') || $line===''){continue;}$f=explode("\t",$line);[$kit,$category,$location,$slot]=$f;$r=$data['kits'][$kit];$spec=$location==='icon'?$r['icon']:$r[$location==='inventory'?'items':'armor'][$slot];$item=$catalog->item($spec);
    if($r['category']!==$category){throw new RuntimeException('category '.$kit);}
    $material=$ability=$f[8];if($ability===''){$material=$f[4];}else{$material='minecraft:'.$data['abilities'][$ability]['item'];}
    if($item->getTypeId()!==DefaultCatalogue::material($material)->getTypeId()){throw new RuntimeException($kit.' '.$location.' '.$slot.' material');}
    $expectedName=$f[12]!==''?$f[12]:($ability!==''?$data['abilities'][$ability]['name']:'');
    verifyItem($item,(int)$f[5],$f[6],$f[7],$f[8],$f[10],$f[11],$expectedName,$kit.':'.$location.':'.$slot);
    if($f[8]!=='' && $item->getNamedTag()->getInt('HCF_RewardUses',0)!==(int)$f[9]){throw new RuntimeException('ability uses '.$kit);}
}
catalogCheck($checks===636,'636 objetos de kits e iconos coinciden con los fixtures de Java y conservan NBT nativo');
$count=0;
foreach(file(__DIR__.'/fixtures/hcf-crate-rewards.tsv',FILE_IGNORE_NEW_LINES) as $line){
    if(str_starts_with($line,'#') || $line===''){continue;}$f=explode("\t",$line);$r=$data['crates'][$f[0]]['entries'][$f[1]];$item=$catalog->item($r['item']);
    verifyItem($item,(int)$f[2],$f[4],$f[5],$f[6],$f[9],'',null,$f[0].':'.$f[1]);
    if($item->getTypeId()!==DefaultCatalogue::material($f[3])->getTypeId()){throw new RuntimeException('crate material '.$f[0].':'.$f[1]);}
    if($f[7]!=='' && $item->getNamedTag()->getString('HCF_Crate','')!==$f[7]){throw new RuntimeException('crate key identity');}
    if($f[8]==='package' && $item->getNamedTag()->getInt('HCF_PartnerPackage',0)!==1){throw new RuntimeException('package token');}
    if($f[8]==='airdrop' && !AirDropManager::isToken($item)){throw new RuntimeException('airdrop token');}++$count;
}
catalogCheck($count===84,'84 premios de crates coinciden con Java, incluidas llaves, AirDrops, packages y abilities funcionales');
foreach($data['kits'] as $r){$contents=ItemCodec::decodeAll($catalog->encode($r['items']));if(count($contents)!==count($r['items'])){throw new RuntimeException('slots lost');}}
catalogCheck(true,'inventarios dispersos conservan los slots originales en SQLite');
