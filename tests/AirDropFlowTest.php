<?php
declare(strict_types=1);
require_once __DIR__.'/support/FlowBootstrap.php';
require_once __DIR__.'/support/AirDropDoubles.php';
use RyzeMCBE\HardCoreFactions\airdrop\AirDropLoot as Loot;
use RyzeMCBE\HardCoreFactions\airdrop\AirDropTile;
use RyzeMCBE\HardCoreFactions\player\HcfPlayer;
use pocketmine\item\Item;
use pocketmine\world\Position;
use pocketmine\event\block\BlockBreakEvent;
function dropCheck(bool $ok,string $label):void{if(!$ok){throw new RuntimeException($label);}echo 'OK: '.$label.PHP_EOL;}
function dropAge($manager,$store,string $id):void{$p=new ReflectionProperty($manager,'drops');$all=$p->getValue($manager);$all[$id]['started']=microtime(true)-10;$p->setValue($manager,$all);$store->replace('airdrops',$all);}
function dropLoot($manager,$store):void{$item=(new Item('gold'))->setCount(3);$item->getNamedTag()->setInt(Loot::CHANCE,100);$data=['version'=>'test','entries'=>Loot::entries([$item])];(new ReflectionProperty($manager,'loot'))->setValue($manager,$data);$store->replace('airdrop-loot',['default'=>$data]);}
$db=tempnam(sys_get_temp_dir(),'hcf-drop-');$folder=sys_get_temp_dir().'/hcf-drop-'.bin2hex(random_bytes(5));mkdir($folder);
[$core,$sql,$store,$server,$world]=flowCore($db,$folder,world:new AirDropTestWorld('world'));
$a=new HcfPlayer('Alice',$world);$b=new HcfPlayer('Bob',$world);$server->players=['Alice'=>$a,'Bob'=>$b];
foreach($server->players as $p){$core->getFactionManager()->observe($p);}$sql->drain();
$m=$core->getAirDropManager();
$seed=$store->collection('airdrop-loot')['default']['entries']??[];
dropCheck(count($seed)===8,'nueva instalacion prepara ocho premios AirDrop en SQL');
// Validate an administrator intentionally leaving the catalog empty: it must stay empty.
$empty=['version'=>'empty-admin','entries'=>[]];
(new ReflectionProperty($m,'loot'))->setValue($m,$empty);
$store->replace('airdrop-loot',['default'=>$empty]);$store->flush();$sql->drain();
$a->getInventory()->setItem(0,$m->token(2));$clicked=new Position(500,64,500,$world);$target=new Position(500,65,500,$world);
$caught=false;try{$m->activate($a,$clicked);}catch(DomainException $e){$caught=$e->getMessage()==='airdrop_loot_empty';}
dropCheck($caught&&$a->getInventory()->getItem(0)->getCount()===2&&$store->collection('airdrops')===[],'loot vacio no consume token ni crea despliegue');
dropLoot($m,$store);$store->flush();$sql->drain();
foreach([0,yaml_parse_file(__DIR__.'/../resources/airdrops.yml')['clearance-blocks']-1] as $height){
    $obstacle=new Position(500,65+$height,500,$world);$key='500:'.(65+$height).':500';$world->blocks[$key]=new AirDropTestBlock($obstacle);
    $caught=false;try{$m->activate($a,$clicked);}catch(DomainException $e){$caught=$e->getMessage()==='airdrop_no_space';}
    dropCheck($caught&&$a->getInventory()->getItem(0)->getCount()===2&&$store->collection('airdrops')===[]&&$store->collection('deliveries')===[],
        'obstaculo a altura '.$height.' rechaza activacion sin consumir token ni crear entrega');
    unset($world->blocks[$key]);
}
$m->activate($a,$clicked);$id=$m->at($target);
dropCheck($id!==null&&$a->getInventory()->getItem(0)->getCount()===2&&$store->collection('airdrops')[$id]['phase']==='pending','activacion reserva destino y premios antes del debito nativo');
$caught=false;try{$m->activate($b,$clicked);}catch(DomainException){$caught=true;}dropCheck($caught,'destino reservado no admite segunda activacion');
$sql->drainOne();dropCheck($a->getInventory()->getItem(0)->getCount()===1&&$store->collection('airdrops')[$id]['phase']==='descending','consumo confirmado inicia una sola caida');$sql->drain();
dropAge($m,$store,$id);$m->tickEffects();dropCheck($world->getTile($target)===null,'aterrizaje espera confirmacion SQL');$sql->drain();
$tile=$world->getTile($target);dropCheck($tile instanceof AirDropTile&&$tile->getInventory()->getSize()===9&&$tile->getInventory()->getItem(0)->getCount()===3,'aterriza dispensador nativo compartido de nueve huecos');
$nbt=\pocketmine\nbt\tag\CompoundTag::create();(new ReflectionMethod($tile,'writeSaveData'))->invoke($tile,$nbt);
dropCheck(count($nbt->getListTag('Items'))===0&&$nbt->getString('HCFAirDrop')===$id,'chunk guarda identificador y nunca una copia de premios');
$inv=$tile->getInventory();$sort=airDropEvent($a,$inv,[0=>new Item('air'),2=>(new Item('gold'))->setCount(3)]);$m->onTransaction($sort);$sql->drain();
dropCheck($sort->isCancelled()&&$inv->getItem(0)->isNull()&&$inv->getItem(2)->getCount()===3,'reordenar espacios conserva loot SQL aunque no haya retiro ni deposito neto');
$take=airDropEvent($b,$inv,[2=>new Item('air')]);$m->onTransaction($take);
dropCheck($take->isCancelled()&&!$b->getInventory()->contains(new Item('gold'))&&$inv->getItem(2)->getCount()===3,'retiro cancela transaccion nativa y espera outbox');
$contender=airDropEvent($a,$inv,[2=>new Item('air')]);$m->onTransaction($contender);$sql->drain();
dropCheck($b->getInventory()->getItem(0)->kind==='gold'&&$b->getInventory()->getItem(0)->getCount()===3&&$inv->getContents()===[],'dos jugadores no retiran el mismo premio');
$deposit=airDropEvent($b,$inv,[0=>(new Item('gold'))->setCount(3)]);$m->onTransaction($deposit);$sql->drain();
dropCheck(!$b->getInventory()->contains(new Item('gold'))&&$inv->getItem(0)->getCount()===3,'deposito confirma debito del jugador antes de publicar contenido SQL');
// Depositing more than the player owns cancels the operation and unlocks the container.
$bad=airDropEvent($b,$inv,[1=>(new Item('diamond'))->setCount(64),2=>(new Item('diamond'))->setCount(64)]);$b->getInventory()->setItem(0,(new Item('diamond'))->setCount(64));$m->onTransaction($bad);$sql->drain();
dropCheck($b->getInventory()->getItem(0)->getCount()===64&&count($inv->getContents())===1&&$store->collection('airdrops')[$id]['busy']===null,'debitos agregados rechazan deposito duplicado sin perder objetos');
$cancelled=airDropEvent($a,$inv,[0=>new Item('air')]);$cancelled->cancel();$m->onTransaction($cancelled);
dropCheck($store->collection('deliveries')===[],'transaccion cancelada por otra proteccion no inicia entrega');
$core->getGameplayManager()->setCooldown($a,'AntiTrapperTarget',10);$trapped=new BlockBreakEvent($a,$world->getBlock($target));$m->onBreak($trapped);
dropCheck($store->collection('deliveries')===[]&&$world->getTile($target)===$tile,'AntiTrapper impide romper el AirDrop antes de confirmar una entrega');
$caught=false;try{$m->activate($a,new Position(504,64,504,$world));}catch(DomainException){$caught=true;}dropCheck($caught,'AntiTrapper tambien impide desplegar otro contenedor');
$core->getGameplayManager()->setCooldown($a,'AntiTrapperTarget',0);
$break=new BlockBreakEvent($a,$world->getBlock($target));$m->onBreak($break);$sql->drain();
dropCheck($break->isCancelled()&&$m->at($target)===null&&$world->getBlock($target)->getTypeId()===\pocketmine\block\VanillaBlocks::AIR()->getTypeId(),'romper confirma entrega y retira el dispensador');
dropCheck($a->getInventory()->contains((new Item('gold'))->setCount(3)),'rotura recupera el loot por la entrega confirmada');
// A stale world snapshot cannot resurrect a removed box or reward.
$ghost=new AirDropTile($world,$target);$ghost->bind($id);$world->addTile($ghost);(new ReflectionMethod($m,'syncTile'))->invoke($m,$id,$target);
dropCheck($world->getTile($target)===null,'contenedor obsoleto sin registro SQL se retira sin premios');
dropCheck($sql->waitCalls===0,'operaciones de AirDrop no esperan SQL en juego');
$core->getAirDropManager()->shutdown();$server->players=[];$store->close();unlink($db);foreach(glob($folder.'/*') as $f){unlink($f);}rmdir($folder);
