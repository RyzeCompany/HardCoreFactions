<?php
declare(strict_types=1);
$native=getenv('POCKETMINE_NATIVE_PHAR');
if(!$native || !is_file($native)){echo "SKIP: set POCKETMINE_NATIVE_PHAR to verify native leaderboard skins.\n";exit(0);}
require 'phar://'.$native.'/vendor/autoload.php';
spl_autoload_register(static function(string $class) : void{
    $file=__DIR__.'/../src/'.str_replace('\\','/',$class).'.php';if(is_file($file)){require_once $file;}
});
use pocketmine\entity\Skin;
use RyzeMCBE\HardCoreFactions\leaderboard\TopSkin;
function nativeTopCheck(bool $ok,string $label) : void{if(!$ok){throw new RuntimeException($label);}echo 'OK: '.$label.PHP_EOL;}
$original=new Skin('winner',str_repeat("\x80",64*64*4),str_repeat("\x40",8192),'geometry.humanoid.custom',json_encode(['format_version'=>'1.12.0','minecraft:geometry'=>[]]));
$record=TopSkin::encode($original);$restored=TopSkin::decode(json_decode(json_encode($record,JSON_THROW_ON_ERROR),true,512,JSON_THROW_ON_ERROR));
nativeTopCheck($restored instanceof Skin && TopSkin::encode($restored)===$record, 'Skin real de PocketMine RyzeMCBE sobrevive SQLite/JSON con textura, capa y geometria completas');
foreach(['data'=>'broken','cape'=>base64_encode('short'),'id'=>'','geometryData'=>base64_encode('not json')] as $key=>$invalid){
    $bad=$record;$bad[$key]=$invalid;
    nativeTopCheck(TopSkin::decode($bad)===null,'Skin real rechaza '.$key.' invalido y permite usar la skin de respaldo');
}
nativeTopCheck(TopSkin::decode([])===null,'registro incompleto no llega al constructor de Skin');
