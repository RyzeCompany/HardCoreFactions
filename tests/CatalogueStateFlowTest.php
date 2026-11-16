<?php
declare(strict_types=1);
require __DIR__.'/support/FlowBootstrap.php';
use RyzeMCBE\HardCoreFactions\catalogue\DefaultCatalogue;
use RyzeMCBE\HardCoreFactions\item\ItemCodec;
use RyzeMCBE\HardCoreFactions\kit\KitManager;
use RyzeMCBE\HardCoreFactions\player\HcfPlayer;
use pocketmine\item\Item;
use pocketmine\player\Player;
use pocketmine\world\Position;
class CataloguePlayer extends HcfPlayer{public function hasReceivedChunk(int $x,int $z):bool{return false;}}
function catCheck(bool $ok,string $label):void{if(!$ok){throw new RuntimeException($label);}echo 'OK: '.$label.PHP_EOL;}
$db=tempnam(sys_get_temp_dir(),'hcf-catalogue-');$folder=sys_get_temp_dir().'/hcf-catalogue-'.bin2hex(random_bytes(5));mkdir($folder);
[$core,$sql,$store,$server,$world]=flowCore($db,$folder);
$catalog=(new ReflectionClass(DefaultCatalogue::class))->newInstanceWithoutConstructor();(new ReflectionProperty($catalog,'core'))->setValue($catalog,$core);
$kit=['name'=>'sample','format'=>'&6Original','description'=>'','permission'=>'','cooldown'=>3600,'category'=>'general','slot'=>10,'order'=>0,'enabled'=>true,'icon'=>['item'=>'paper'],'items'=>[['item'=>'diamond']],'armor'=>[['item'=>'helmet']]];
$crate=['name'=>'Test','format'=>'&6Test','color'=>'&6','key'=>['item'=>'tripwire_hook'],'menu'=>'DOUBLE_CHEST','rewards'=>1,'effect'=>'NONE','hologram'=>[],'entries'=>[['item'=>['item'=>'diamond'],'type'=>'ITEM','weight'=>100.0,'commands'=>[]]]];
$data=['categories'=>['general'=>[...KitManager::categoryRecord('general','&6General'),'icon'=>['item'=>'paper']]],'kits'=>['sample'=>$kit,'fresh'=>[...$kit,'name'=>'fresh']],'crates'=>['test'=>$crate,'other'=>[...$crate,'name'=>'Other']]];
(new ReflectionProperty($catalog,'data'))->setValue($catalog,$data);
$kits=$core->getKitManager();$kits->putCategory('general',KitManager::categoryRecord('general','&bPersonalizado'));$custom=$kit;$custom['items']=ItemCodec::encodeAll([new Item('gold')]);$custom['armor']=[];$custom['icon']='';$custom['format']='Custom';$kits->put('sample',$custom);
$kits->installDefaults($catalog);$crates=$core->getCrateManager();$crates->installDefaults($catalog);$core->getPartnerPackageManager()->installDefaults();$sql->drain();
catCheck($kits->find('sample')['format']==='Custom' && $kits->category('general')['format']==='&bPersonalizado','defaults conservan kits y categorias existentes');
catCheck(count($kits->kits())===2 && count($crates->definitions())===2 && count($core->getPartnerPackageManager()->entries())===15,'instala solo los defaults faltantes y los quince premios de packages');
catCheck(isset($store->collection('catalogue-state')['kits'],$store->collection('catalogue-state')['crates'],$store->collection('catalogue-state')['packages']),'marcadores y catalogos quedan confirmados en SQLite');
$a=new CataloguePlayer('Alice',$world);$b=new CataloguePlayer('Bob',$world);$server->players=['Alice'=>$a,'Bob'=>$b];$server->ops=['Alice'=>true,'Bob'=>true];foreach([$a,$b] as $p){$core->getFactionManager()->observe($p);}$sql->drain();
$first=new Position(1,64,1,$world);$second=new Position(2,64,2,$world);
$crates->execute($a,'crate',['place','test']);$crates->execute($b,'crate',['place','test']);$crates->breakBlock($a,$first);$crates->breakBlock($b,$second);
catCheck($crates->at($first)==='test' && $crates->at($second)===null,'dos colocaciones armadas reservan una sola ubicacion incluso antes del COMMIT');
catCheck($crates->breakBlock($a,$first) && $crates->at($first)==='test','romper el bloque no retira la crate');
$crates->execute($b,'crate',['place','other']);$crates->breakBlock($b,$first);catCheck($crates->at($first)==='test' && ($crates->definitions()['other']['position']??null)===null,'dos crates no pueden ocupar el mismo bloque');
$beforeRemoval=$crates->definitions()['test'];$crates->execute($a,'crate',['remove','TEST']);
catCheck($crates->at($first)===null && $crates->definitions()['test']['entries']===$beforeRemoval['entries'],'remove por nombre retira inmediatamente y conserva los premios');
$sql->drain();$persisted=$store->collection('crates')['test'];catCheck($persisted['position']===null && $persisted['entries']===$beforeRemoval['entries'],'la retirada queda guardada en SQLite sin tocar el bloque');
$crates->execute($a,'crate',['place','test']);$crates->breakBlock($a,$second);$sql->drain();
catCheck($crates->at($first)===null && $crates->at($second)==='test','retirar explicitamente permite recolocar una unica instancia');
$crates->execute($a,'crate',['remove','test']);$crates->execute($a,'crate',['place','test']);$crates->execute($b,'crate',['place','test']);$crates->breakBlock($a,$first);
$crates->execute($a,'crate',['remove','test']);$crates->breakBlock($b,$second);
catCheck($crates->at($first)===null && $crates->at($second)===null,'retirar por nombre cancela colocaciones antiguas pendientes de otros administradores');
$crates->execute($a,'crate',['place','test']);$crates->breakBlock($a,$second);$sql->drain();
$full=[];for($i=0;$i<36;++$i){$full[$i]=new Item('stone');}
$a->getInventory()->setContents($full);$a->getInventory()->full=true;$kits->claim($a,'fresh');$kits->claim($a,'fresh');
catCheck($kits->remaining($a,'fresh')>3500 && $core->getDeliveryManager()->pending($a)
    && count($a->getInventory()->getContents())===36,'kit con inventario lleno espera recibo SQL y bloquea doble reclamacion');
$sql->drain();
catCheck($kits->remaining($a,'fresh')>3500 && !$core->getDeliveryManager()->pending($a)
    && count($world->drops)>0 && !$a->getArmorInventory()->getItem(0)->isNull(),
    'kit confirmado entrega armadura y suelta excedente una sola vez');
$previousDrops=count($world->drops);
$kits->reset('alice','fresh');$sql->drain();
$a->getInventory()->full=false;$a->getInventory()->clearAll();$a->getArmorInventory()->clearAll();$kits->claim($a,'fresh');
$a->getInventory()->setContents($full);$a->getInventory()->full=true;$sql->drain();
catCheck($kits->remaining($a,'fresh')>3500 && !$core->getDeliveryManager()->pending($a)
    && count($world->drops)>$previousDrops,'si se llena durante COMMIT el excedente se suelta sin cancelar cooldown');
$kits->delete('fresh');$crates->execute($a,'crate',['delete','other']);$kits->installDefaults($catalog);$crates->installDefaults($catalog);$sql->drain();
catCheck($kits->find('fresh')===null && !$crates->exists('other'),'reiniciar instalacion no recrea defaults eliminados');
$server->players=[];$store->close();
[$core2,$sql2,$store2,$server2,$world2]=flowCore($db,$folder);$kits2=$core2->getKitManager();$crates2=$core2->getCrateManager();
$kits2->installDefaults($catalog);$crates2->installDefaults($catalog);$sql2->drain();
catCheck($kits2->find('fresh')===null && $kits2->find('sample')['format']==='Custom' && !$crates2->exists('other'),'reinicio real de SQLite conserva ediciones y eliminaciones');
catCheck($crates2->at(new Position(2,64,2,$world2))==='test' && $crates2->at(new Position(1,64,1,$world2))===null,'la ubicacion unica de la crate persiste al reiniciar');
catCheck($sql->waitCalls===1 && $sql2->waitCalls===0,'solo el cierre espera SQL; las acciones de juego son asincronas');
$server2->ops=['Alice'=>true];$crates2->execute($a,'crate',['remove','test']);$sql2->drain();$store2->close();
[$core3,$sql3,$store3]=flowCore($db,$folder);$crates3=$core3->getCrateManager();
catCheck($crates3->exists('test') && $crates3->definitions()['test']['position']===null && $crates3->definitions()['test']['entries']===$beforeRemoval['entries'],'reiniciar SQLite conserva la retirada por nombre y todos los premios');
$store3->close();unlink($db);foreach(glob($folder.'/*') as $file){if(is_file($file)){unlink($file);}}rmdir($folder);
