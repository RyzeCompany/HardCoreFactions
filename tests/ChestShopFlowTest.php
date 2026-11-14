<?php
declare(strict_types=1);
namespace pocketmine\inventory\transaction{class InventoryTransaction{}}
namespace pocketmine\inventory\transaction\action{class SlotChangeAction{public function __construct(private int $slot){}public function getSlot():int{return $this->slot;}}}
namespace {
require_once __DIR__.'/support/FlowBootstrap.php';require_once __DIR__.'/support/MenuDoubles.php';
use pocketmine\item\Item;
use RyzeMCBE\HardCoreFactions\player\HcfPlayer;
use RyzeMCBE\HardCoreFactions\gameplay\ChestShopManager;
use RyzeMCBE\HardCoreFactions\item\ItemCodec;
use RyzeMCBE\HardCoreFactions\libs\invmenu\InvMenuHandler;
use RyzeMCBE\HardCoreFactions\libs\invmenu\transaction\InvMenuTransaction;
use RyzeMCBE\HardCoreFactions\libs\invmenu\transaction\InvMenuTransactionResult;
function chestCheck(bool $ok,string $label):void{if(!$ok){throw new RuntimeException($label);}echo 'OK: '.$label.PHP_EOL;}
function chestFinish($p){$session=InvMenuHandler::getPlayerManager()->get($p);$session->dispatcher?->finish();return $session->current->menu??null;}
function chestClick($core, $p,int $slot):void{
 $menu=chestFinish($p);$tx=new class($p,$slot) implements InvMenuTransaction{
    public function __construct(private \pocketmine\player\Player $p,private int $slot){}
    public function getPlayer():\pocketmine\player\Player{return $this->p;}
    public function getOut():Item{return new Item('fixture');}public function getIn():Item{return new Item('fixture');}
    public function getItemClicked():Item{return $this->getOut();}public function getItemClickedWith():Item{return $this->getIn();}
    public function getAction():\pocketmine\inventory\transaction\action\SlotChangeAction{return new \pocketmine\inventory\transaction\action\SlotChangeAction($this->slot);}
    public function getTransaction():\pocketmine\inventory\transaction\InventoryTransaction{return new \pocketmine\inventory\transaction\InventoryTransaction();}
    public function continue():InvMenuTransactionResult{return new InvMenuTransactionResult(false);}public function discard():InvMenuTransactionResult{return new InvMenuTransactionResult(true);}
 };
 $result=($menu->getListener())($tx);chestCheck($result->cancelled,'boton del menu nunca extrae su icono');if($result->post_transaction_callback!==null){($result->post_transaction_callback)($p);}
 runMenuTasks($core);
}
$db=tempnam(sys_get_temp_dir(),'hcf-chest-');$folder=sys_get_temp_dir().'/hcf-chest-'.bin2hex(random_bytes(5));mkdir($folder);
[$core,$sql,$store,$server,$world]=flowCore($db,$folder);$p=new HcfPlayer('Alice',$world);$server->players=['Alice'=>$p];$core->getFactionManager()->observe($p);
$product=(new Item('gold_ingot'))->setCount(2);$old=['type'=>'buy','item'=>ItemCodec::encode($product),'price'=>10];
$store->replace('shops',['a'=>$old,'b'=>$old,'c'=>array_replace($old,['type'=>'sell','price'=>5]),'d'=>array_replace($old,['price'=>20])]);$store->replace('shop-catalogue',[]);$sql->drain();
$shops=new ChestShopManager($core,$store);(new ReflectionProperty($core,'shopManager'))->setValue($core,$shops);$sql->drain();
chestCheck(count($shops->entries('shop'))===2&&count($shops->entries('sell'))===1,'migracion agrupa carteles identicos y conserva precios diferentes');
chestCheck(count($store->collection('shops'))===4,'migracion conserva los registros originales');
$state=$core->getFactionManager()->state();$state->adjustBalance('alice',100);$core->getFactionManager()->flush();$sql->drain();$p->permissionOverrides['hardcorefactions.shop']=true;
$entry=$shops->entries('shop')[0];$shops->trade($p,'shop',$entry,1);$shops->trade($p,'shop',$entry,1);
chestCheck($state->balance('alice')===90&&$p->getInventory()->getContents()===[],'compra repetida pendiente debita una vez y espera confirmacion SQL');$sql->drain();
chestCheck($p->getInventory()->contains($product)&&$p->getInventory()->getItem(0)->getLore()===[]&&!$core->getDeliveryManager()->pending($p),'compra entrega cantidad original sin precio ni lore del menu');
$custom=(new Item('gold_ingot'))->setCount(4)->setLore(['custom gear']);$p->getInventory()->setItem(0,$custom);$p->getInventory()->setItem(1,(clone $product)->setCount(4));
$sale=$shops->entries('sell')[0];$shops->trade($p,'sell',$sale,1);$shops->trade($p,'sell',$sale,1);chestCheck($state->balance('alice')===90,'venta no acredita dinero antes del debito confirmado');$sql->drain();
chestCheck($state->balance('alice')===95&&$p->getInventory()->getItem(0)->getLore()===['custom gear']&&$p->getInventory()->getItem(1)->getCount()===2,'venta cobra una vez y conserva objetos con NBT diferente aunque esten primero');
$before=$state->balance('alice');$shops->trade($p,'shop',array_replace($entry,['price'=>1]),1);$shops->trade($p,'shop',$entry,999);$sql->drain();chestCheck($state->balance('alice')===$before,'catalogo rechaza precio manipulado y revision caducada');
$admin=new MenuPlayer('Admin',$world,$core->getMenuManager());$admin->permission=true;$server->players['Admin']=$admin;$admin->getInventory()->setItem(0,new Item('diamond'));
$shops->execute($admin,'shop',['edit']);chestFinish($admin);$server->tick+=20;chestClick($core, $admin,2);chestFinish($admin);$server->tick+=20;chestClick($core, $admin,16);chestFinish($admin);$server->tick+=20;chestClick($core, $admin,34);chestFinish($admin);$server->tick+=20;chestClick($core, $admin,40);$sql->drain();chestFinish($admin);
$added=$shops->entries('shop')[2];chestCheck($added['price']===101&&$added['quantity']===2&&ItemCodec::decode($added['item'])->kind==='diamond','editor de cofre crea producto y cambia precio y cantidad sin comandos extra');
$server->tick+=20;chestClick($core, $admin,2);chestFinish($admin);$admin->permission=false;$server->tick+=20;chestClick($core, $admin,42);$sql->drain();chestCheck(count($shops->entries('shop'))===3,'retirar permiso durante la edicion impide guardar o eliminar');
$viewer=new MenuPlayer('Viewer',$world,$core->getMenuManager());
$viewer->permission=true;$viewer->permissionOverrides['hardcorefactions.shop']=true;
$server->players['Viewer']=$viewer;
$core->getFactionManager()->observe($viewer);$sql->drain();
$server->tick+=20;$shops->execute($viewer,'shop',[]);
$window=chestFinish($viewer)->getInventory();
echo 'DEBUG SHOP: active='.(int)($viewer->window===$window).' size='.$window->getSize().' slot4='.$window->getItem(4)->kind.' slot27='.$window->getItem(27)->kind.' category='.json_encode(array_keys($shops->entries('shop'))).' menuScope='.($core->getMenuManager()->dynamic($viewer)?->scope??'none').' pageItems='.json_encode(array_keys($core->getMenuManager()->dynamic($viewer)?->getPage()?->items??[])).PHP_EOL;
chestCheck($viewer->window===$window && $window->getSize()===54
    && $window->getItem(4)->kind==='emerald'
    && $window->getItem(27)->kind!=='air',
    'GUI Shop muestra balance, categoria y productos en cofre doble');
$server->tick+=20;chestClick($core,$viewer,10);
chestCheck($viewer->window===$window,
    'Navegar por categorias mantiene el mismo inventario nativo');
$viewer->removeCurrentWindow();
chestCheck($sql->waitCalls===0,'tienda y edicion nunca esperan el worker SQL');$server->players=[];$store->close();unlink($db);foreach(glob($folder.'/*') as $f){unlink($f);}rmdir($folder);
}
