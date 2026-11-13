<?php
declare(strict_types=1);
namespace pocketmine\form{interface Form extends \JsonSerializable{public function handleResponse(\pocketmine\player\Player $player,$data):void;}class FormValidationException extends \UnexpectedValueException{}}
namespace pocketmine\inventory\transaction{class InventoryTransaction{public function __construct(private array $actions=[]){}public function getActions():array{return $this->actions;}}}
namespace pocketmine\inventory\transaction\action{class SlotChangeAction{public function __construct(private int $slot,private \pocketmine\inventory\Inventory $inventory){}public function getSlot():int{return $this->slot;}public function getInventory():\pocketmine\inventory\Inventory{return $this->inventory;}}}
namespace{
require __DIR__.'/support/FlowBootstrap.php';require __DIR__.'/support/MenuDoubles.php';
use pocketmine\item\Item;
use RyzeMCBE\HardCoreFactions\item\ItemCodec;
use RyzeMCBE\HardCoreFactions\kit\KitManager;
use RyzeMCBE\HardCoreFactions\kit\KitMenus;
use RyzeMCBE\HardCoreFactions\libs\invmenu\InvMenuHandler;
use RyzeMCBE\HardCoreFactions\libs\invmenu\transaction\InvMenuTransaction;
use RyzeMCBE\HardCoreFactions\libs\invmenu\transaction\InvMenuTransactionResult;
class CatalogueMenuPlayer extends MenuPlayer{
    public int $profile=0;public array $forms=[];
    public function getPlayerInfo():object{return new class($this->profile){public function __construct(private int $profile){}public function getExtraData():array{return ['UIProfile'=>$this->profile];}};}
    public function sendForm(object $form):void{$this->forms[]=$form;}
}
function cmCheck(bool $ok,string $label):void{if(!$ok){throw new RuntimeException($label);}echo 'OK: '.$label.PHP_EOL;}
function click(CatalogueMenuPlayer $p,int $slot,array $actions=[]):InvMenuTransaction{return new class($p,$slot,$actions) implements InvMenuTransaction{
    public function __construct(private CatalogueMenuPlayer $p,private int $slot,private array $actions){}
    public function getPlayer():\pocketmine\player\Player{return $this->p;}public function getOut():Item{return new Item('fixture');}public function getIn():Item{return new Item('fixture');}public function getItemClicked():Item{return $this->getOut();}public function getItemClickedWith():Item{return $this->getIn();}
    public function getAction():\pocketmine\inventory\transaction\action\SlotChangeAction{return new \pocketmine\inventory\transaction\action\SlotChangeAction($this->slot,$this->p->window);}
    public function getTransaction():\pocketmine\inventory\transaction\InventoryTransaction{return new \pocketmine\inventory\transaction\InventoryTransaction($this->actions);}
    public function continue():InvMenuTransactionResult{return new InvMenuTransactionResult(false);}public function discard():InvMenuTransactionResult{return new InvMenuTransactionResult(true);}
};}
$db=tempnam(sys_get_temp_dir(),'hcf-kitmenu-');$folder=sys_get_temp_dir().'/hcf-kitmenu-'.bin2hex(random_bytes(4));mkdir($folder);
[$core,$sql,$store,$server,$world]=flowCore($db,$folder);$p=new CatalogueMenuPlayer('Alice',$world,$core->getMenuManager());$p->permission=true;$server->players=['Alice'=>$p];$server->ops=['Alice'=>true];$core->getFactionManager()->observe($p);$sql->drain();
$kits=$core->getKitManager();$kits->putCategory('general',[...KitManager::categoryRecord('general','General'),'slot'=>37]);
$kits->put('sample',['name'=>'sample','format'=>'Sample','description'=>'Test','category'=>'general','permission'=>'','enabled'=>true,'slot'=>10,'order'=>0,'cooldown'=>7200,'icon'=>'','items'=>ItemCodec::encodeAll([new Item('diamond')]),'armor'=>ItemCodec::encodeAll([new Item('helmet')])]);
$ui=new KitMenus($core,$kits);$ui->open($p);$session=InvMenuHandler::getPlayerManager()->get($p);$session->dispatcher->finish();$menu=$session->current->menu;
cmCheck($p->window->getSize()===54 && $p->window->getItem(10)->kind==='paper' && $p->window->getItem(37)->kind==='chest' && $p->window->getItem(49)->kind==='barrier','menu clasico combina kits, categorias y salida en los slots originales');
$result=($menu->getListener())(click($p,10));cmCheck($result->cancelled,'los iconos de kits son de solo lectura');
$ui->preview($p,'sample');$session->dispatcher?->finish();cmCheck($p->window->getItem(0)->kind==='diamond' && $p->window->getItem(45)->kind==='helmet' && $p->window->getItem(53)->kind==='book','preview separa inventario, armadura e informacion sin entregar objetos');
$p->removeCurrentWindow();$p->profile=1;$ui->open($p);$form=end($p->forms);cmCheck($form->jsonSerialize()['type']==='form' && count($form->jsonSerialize()['buttons'])===1,'interfaz Pocket abre categorias mediante formulario');$form->handleResponse($p,0);cmCheck(count(end($p->forms)->jsonSerialize()['buttons'])===2,'categoria Pocket contiene volver y el kit disponible');
$p->profile=0;$ui->layout($p,null);$session->dispatcher->finish();$editor=$session->current->menu;$inventory=$p->window;
$result=($editor->getListener())(click($p,37,[new \pocketmine\inventory\transaction\action\SlotChangeAction(0,$p->getInventory())]));cmCheck($result->cancelled,'editor de layout impide extraer iconos al inventario personal');
$result=($editor->getListener())(click($p,37,[new \pocketmine\inventory\transaction\action\SlotChangeAction(37,$inventory)]));cmCheck(!$result->cancelled,'editor permite mover iconos dentro del menu');
$item=$inventory->getItem(37);$inventory->setContents([39=>$item]);$p->removeCurrentWindow();cmCheck($kits->category('general')['slot']===39,'cerrar el editor guarda la nueva distribucion');
$crates=$core->getCrateManager();$definitions=[];foreach(['hopper'=>['HOPPER',4],'chest'=>['CHEST',26],'double'=>['DOUBLE_CHEST',49]] as $id=>[$type,$slot]){$definitions[$id]=['name'=>$id,'format'=>$id,'menu'=>$type,'version'=>'initial','position'=>null,'entries'=>[$slot=>['item'=>ItemCodec::encode(new Item('prize')),'type'=>'ITEM','weight'=>100.0,'commands'=>[]]]];}
(new \ReflectionProperty($crates,'crates'))->setValue($crates,$definitions);
foreach(['hopper'=>5,'chest'=>27,'double'=>54] as $id=>$size){$crates->preview($p,$id);$session->dispatcher->finish();$menu=$session->current->menu;cmCheck($p->window->getSize()===$size,'preview de crate '.$id.' respeta su capacidad');$slot=$id==='double'?49:($size-1);$result=($menu->getListener())(click($p,$slot));cmCheck($result->cancelled && $result->post_transaction_callback===null,'premios incluso en slot 49 no se extraen ni cierran la vista');}
$crates->execute($p,'crate',['edit','content','double']);$session->dispatcher->finish();$editor=$session->current->menu;$p->window->setContents([3=>new Item('new-prize')]);$p->removeCurrentWindow();cmCheck(ItemCodec::decode($crates->definitions()['double']['entries'][3]['item'])->kind==='new-prize','editor guarda contenido de crate con su peso y slot');
$crates->execute($p,'crate',['edit','content','double']);$session->dispatcher->finish();unset($server->ops['Alice']);$p->window->setContents([4=>new Item('forged')]);$p->removeCurrentWindow();cmCheck(isset($crates->definitions()['double']['entries'][3]) && !isset($crates->definitions()['double']['entries'][4]),'perder OP invalida el guardado y libera el editor');
cmCheck($p->getInventory()->getContents()===[] && $store->collection('deliveries')===[],'previews y editores de layout no conceden premios');
$core->getMenuManager()->shutdown();$server->players=[];$sql->drain();$store->close();unlink($db);foreach(glob($folder.'/*') as $file){unlink($file);}rmdir($folder);
}
