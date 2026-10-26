<?php
declare(strict_types=1);
namespace pocketmine\inventory\transaction{class InventoryTransaction{}}
namespace pocketmine\inventory\transaction\action{class SlotChangeAction{public function __construct(private int $slot){}public function getSlot():int{return $this->slot;}}}
namespace{
require_once __DIR__.'/support/FlowBootstrap.php';require_once __DIR__.'/support/MenuDoubles.php';
use RyzeMCBE\HardCoreFactions\libs\invmenu\InvMenuHandler;
use RyzeMCBE\HardCoreFactions\libs\invmenu\transaction\InvMenuTransaction;
use RyzeMCBE\HardCoreFactions\libs\invmenu\transaction\InvMenuTransactionResult;
use pocketmine\item\Item;
function catalogueCheck(bool $ok,string $label):void{if(!$ok){throw new RuntimeException($label);}echo 'OK: '.$label.PHP_EOL;}
$db=tempnam(sys_get_temp_dir(),'hcf-catalogue-');$folder=sys_get_temp_dir().'/hcf-catalogue-'.bin2hex(random_bytes(4));mkdir($folder);
[$core,$sql,$store,$server,$world]=flowCore($db,$folder);$p=new MenuPlayer('Alice',$world,$core->getMenuManager());$p->permission=true;$p->permissionOverrides['hardcorefactions.abilities.admin']=false;$server->players=['Alice'=>$p];$core->getFactionManager()->observe($p);$sql->drain();
$core->dispatchHcfCommand($p,'abilities',[]);$session=InvMenuHandler::getPlayerManager()->get($p);$session->dispatcher->finish();$menu=$session->current->menu;$inventory=$p->window;
 catalogueCheck($inventory->getSize()===54 && $core->getMenuManager()->owns($inventory),'abilities abre catalogo de cofre doble con InvMenu real empaquetado');
$abilities=[];foreach($inventory->getContents() as $slot=>$item){$id=$item->getNamedTag()->getString('HCF_Special');if($id!==''){$abilities[$id]=$slot;}}
 catalogueCheck(count($abilities)===22 && array_unique(array_values($abilities))===array_values($abilities),'catalogo muestra las 22 abilities en espacios distintos');
 catalogueCheck($inventory->getItem(0)->kind==='black_stained_glass_pane' && $inventory->getItem(45)->kind==='book' && $inventory->getItem(49)->kind==='barrier','borde, informacion y boton de cierre tienen sus espacios de diseno');
 catalogueCheck($inventory->getItem($abilities['stormbreaker'])->getLore()!==[] && $inventory->getItem($abilities['stormbreaker'])->getNamedTag()->getInt('HCF_Uses')===5,'vista usa nombre, lore y cargas de la ability real');
$make=function(int $slot) use($p):InvMenuTransaction{return new class($p,$slot) implements InvMenuTransaction{
    public function __construct(private \pocketmine\player\Player $p,private int $slot){}
    public function getPlayer():\pocketmine\player\Player{return $this->p;}
    public function getOut():Item{return new Item('fixture');}public function getIn():Item{return new Item('fixture');}
    public function getItemClicked():Item{return $this->getOut();}public function getItemClickedWith():Item{return $this->getIn();}
    public function getAction():\pocketmine\inventory\transaction\action\SlotChangeAction{return new \pocketmine\inventory\transaction\action\SlotChangeAction($this->slot);}
    public function getTransaction():\pocketmine\inventory\transaction\InventoryTransaction{return new \pocketmine\inventory\transaction\InventoryTransaction();}
    public function continue():InvMenuTransactionResult{return new InvMenuTransactionResult(false);}public function discard():InvMenuTransactionResult{return new InvMenuTransactionResult(true);}
};};
foreach([0,$abilities['stormbreaker'],45,49] as $slot){$result=($menu->getListener())($make($slot));catalogueCheck($result->cancelled,'transaccion de muestra descartada en espacio '.$slot);if($slot===49){($result->post_transaction_callback)($p);}}
runMenuTasks($core);
 catalogueCheck($p->window===null && $p->getInventory()->getContents()===[] && $store->collection('deliveries')===[],'cerrar catalogo no entrega objetos ni conserva ventana');
$server->tick+=20;$core->getAbilityManager()->open($p);$queued=$session->dispatcher;$core->getMenuManager()->closeCatalogues();$queued->finish();
 catalogueCheck($p->window===null,'cerrar catalogos cancela tambien aperturas pendientes de red');
$server->tick+=20;$core->getAbilityManager()->open($p);$session->dispatcher->finish();$old=$p->window;$config=$core->getAbilityManager();$settings=(new ReflectionProperty($config,'settings'))->getValue($config);$settings['menu']['title']='NEW';$config->configure($settings);
 catalogueCheck($p->window===null && !$core->getMenuManager()->owns($old),'recargar catalogo cierra la vista anterior para no mostrar datos obsoletos');
$server->tick+=20;$p->permissionOverrides['hardcorefactions.abilities.use']=false;$core->getAbilityManager()->open($p);catalogueCheck($p->window===null,'permiso de consulta se comprueba tambien al abrir desde NPC');
 catalogueCheck($sql->waitCalls===0,'catalogo no espera SQL');$server->players=[];$sql->drain();$store->close();unlink($db);foreach(glob($folder.'/*') as $f){unlink($f);}rmdir($folder);
}
