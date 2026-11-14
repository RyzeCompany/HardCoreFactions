<?php
declare(strict_types=1);
require_once __DIR__.'/support/FlowBootstrap.php';
require_once __DIR__.'/support/AirDropDoubles.php';
use RyzeMCBE\HardCoreFactions\player\HcfPlayer;
use pocketmine\item\Item;
use RyzeMCBE\HardCoreFactions\item\ItemCodec;
function legendsCheck(bool $condition,string $label):void{
    if(!$condition){throw new RuntimeException($label);}
    echo "OK: ".$label.PHP_EOL;
}
$ranks=yaml_parse_file(__DIR__.'/../resources/ranks.yml');
legendsCheck(count($ranks)===17 && isset($ranks['default'],$ranks['partner'],$ranks['owner']) && !isset($ranks['vip']),
    '17 rangos nativos Legends; default muestra Guest sin rango VIP adicional');
legendsCheck(in_array('tiktok',$ranks['miniyt']['inherits'],true)
    && in_array('miniyt',$ranks['youtuber']['inherits'],true)
    && in_array('famous',$ranks['partner']['inherits'],true)
    && $ranks['default']['permissions']['hardcorefactions.utility.use']===true
    && $ranks['miniyt']['permissions']['angel.kit']===true,'herencias y permisos media nativos');
$cfg=yaml_parse_file(__DIR__.'/../resources/pouches.yml');
legendsCheck(array_keys($cfg['tiers'])===['I','II','III','IV','V']
    && $cfg['tiers']['I']===['min'=>100,'max'=>300]
    && $cfg['tiers']['V']===['min'=>1200,'max'=>2000],'cinco intervalos pouch');
$prizes=yaml_parse_file(__DIR__.'/../resources/prizes.yml')['rewards'];
legendsCheck(count($prizes)===6 && $prizes['reward-3h-zeus']['time-seconds']===$prizes['reward-3h-infernal']['time-seconds']
    && $prizes['reward-3h-zeus']['slot']!==$prizes['reward-3h-infernal']['slot'],'premios de tres horas independientes');
$db=tempnam(sys_get_temp_dir(),'hcf-legends-');
$folder=sys_get_temp_dir().'/hcf-legends-'.bin2hex(random_bytes(5));mkdir($folder);
[$core,$sql,$store,$server,$world]=flowCore($db,$folder);
// Portable tests use six native-key-shaped fixtures; the full item catalogue
// is validated separately by NativeCatalogueTest against RyzeMP.
$crates=[];
foreach(['king','mythic','legends','zeus','infernal','koth'] as $name){
    $crates[$name]=['name'=>ucfirst($name),'keyFormat'=>'&d'.ucfirst($name).' Key',
        'key'=>ItemCodec::encode(new Item('tripwire_hook'))];
}
(new ReflectionProperty($core->getCrateManager(),'crates'))->setValue($core->getCrateManager(),$crates);
$reclaim=(new ReflectionProperty($core,'reclaimManager'))->getValue($core);
$reclaim->installDefaults();$sql->drain();
$defaults=$store->collection('reclaims');
legendsCheck(count($defaults)===17 && $defaults['default']['time']===86400
    && $defaults['partner']['time']===86400,'17 reclaims iniciales de 24h');
$guest=ItemCodec::decodeAll($defaults['default']['items']);
legendsCheck(count($guest)===7 && $guest[0]->getCount()===10
    && $guest[5]->getCount()===10 && $guest[6]->getCount()===2,'reclaim Guest: llaves, packages y airdrops nativos');
$reclaim->installDefaults();$sql->drain();
legendsCheck(count($store->collection('reclaims'))===17,'defaults idempotentes');
$p=new HcfPlayer('Alice',$world);$server->players=['Alice'=>$p];
$core->getFactionManager()->observe($p);$sql->drain();
$pouch=(new ReflectionProperty($core,'pouchManager'))->getValue($core);
$item=$pouch->item('I');
legendsCheck($item->getNamedTag()->getString('HCF_PouchTier','')==='I'
    && $item->getNamedTag()->getInt('HCF_PouchMin',0)===100
    && $item->getNamedTag()->getInt('HCF_PouchMax',0)===300,'pouch conserva su rango en NBT');
$p->getInventory()->setItem(0,$item);
$redeem=new ReflectionMethod($pouch,'redeem');
$redeem->invoke($pouch,$p,$item);$redeem->invoke($pouch,$p,$item);
legendsCheck(count($store->collection('deliveries'))===1,'doble clic pouch reserva un unico recibo');
$sql->drain();
$balance=$core->getFactionManager()->state()->balance('alice');
legendsCheck($balance>=100 && $balance<=300,'recibo debita el pouch y acredita dinero una vez');
$prizeManager=(new ReflectionProperty($core,'prizesManager'))->getValue($core);
$prizeManager->startOnline();
$starts=(new ReflectionProperty($prizeManager,'sessionStart'));
$startMap=$starts->getValue($prizeManager);$startMap['alice']=time()-10800;$starts->setValue($prizeManager,$startMap);
$claim=new ReflectionMethod($prizeManager,'claim');
$claim->invoke($prizeManager,$p,'reward-3h-zeus');
$claim->invoke($prizeManager,$p,'reward-3h-zeus');
legendsCheck(count($store->collection('deliveries'))===1
    && $store->collection('prizes-playtime')['alice']['claimed']['reward-3h-zeus']===true,
    'prizes: reserva unica por UUID e ID de recompensa');
$sql->drain();
$claim->invoke($prizeManager,$p,'reward-3h-zeus');
legendsCheck(count($store->collection('deliveries'))===0,'prize no se entrega dos veces despues del COMMIT');
$full=[];for($slot=0;$slot<36;$slot++){$full[$slot]=new Item('stone');}
$p->getInventory()->setContents($full);
$claim->invoke($prizeManager,$p,'reward-3h-infernal');$sql->drain();
$record=$store->collection('prizes-playtime')['alice'];
legendsCheck(!empty($record['pending']['reward-3h-infernal']) && empty($record['claimed']['reward-3h-infernal']),
    'prizes conserva el premio sin espacio y no lo marca reclamado');
$p->getInventory()->clearAll();
$prizeManager->tick();$sql->drain();
$record=$store->collection('prizes-playtime')['alice'];
legendsCheck(!empty($record['claimed']['reward-3h-infernal']) && empty($record['pending']['reward-3h-infernal'])
    && count($store->collection('deliveries'))===0,
    'prize pendiente se entrega al liberar espacio sin duplicacion');
$store->close();
unlink($db);foreach(glob($folder.'/*') as $path){unlink($path);}rmdir($folder);
echo "Catalogos y entregas Legends validados con dobles y SQLite.".PHP_EOL;
