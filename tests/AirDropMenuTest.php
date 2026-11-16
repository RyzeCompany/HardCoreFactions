<?php
declare(strict_types=1);
require_once __DIR__.'/support/FlowBootstrap.php';
require_once __DIR__.'/support/MenuDoubles.php';
use RyzeMCBE\HardCoreFactions\airdrop\AirDropLoot;
use RyzeMCBE\HardCoreFactions\libs\invmenu\InvMenuHandler;
use pocketmine\item\Item;
function dropMenuCheck(bool $ok,string $label):void{if(!$ok){throw new RuntimeException($label);}echo 'OK: '.$label.PHP_EOL;}
$db=tempnam(sys_get_temp_dir(),'hcf-drop-menu-');$folder=sys_get_temp_dir().'/hcf-drop-menu-'.bin2hex(random_bytes(5));mkdir($folder);
[$core,$sql,$store,$server,$world]=flowCore($db,$folder);
$a=new MenuPlayer('Alice',$world,$core->getMenuManager());$b=new MenuPlayer('Bob',$world,$core->getMenuManager());
$server->players=['Alice'=>$a,'Bob'=>$b];foreach($server->players as $p){$p->permission=true;$core->getFactionManager()->observe($p);}$sql->drain();
$open=function($p) use($core){$core->dispatchHcfCommand($p,'airdrops',['loot']);$session=InvMenuHandler::getPlayerManager()->get($p);$session->dispatcher->finish();return $p->window;};
$first=$open($a);$other=$open($b);
dropMenuCheck($first->getSize()===54&&count($first->getContents())===8&&$core->getMenuManager()->owns($first),'editor AirDrop abre ocho premios iniciales con InvMenu empaquetado');
$first->clearAll(); // El administrador puede sustituir el botin completo.
$item=(new Item('diamond'))->setCount(3);$a->getInventory()->setItemInHand($item);
$core->dispatchHcfCommand($a,'airdrops',['item','command','say','configured']);
$first->setItem(0,$a->getInventory()->getItemInHand());
$quarter=new Item('gold');$quarter->getNamedTag()->setInt(AirDropLoot::CHANCE,25);$first->setItem(4,$quarter);
$disabled=new Item('iron');$disabled->getNamedTag()->setInt(AirDropLoot::CHANCE,0);$first->setItem(9,$disabled);
$a->removeCurrentWindow();
dropMenuCheck(count($store->collection('airdrop-loot')['default']['entries'])===3&&!$core->getMenuManager()->owns($first),'cerrar editor guarda objetos con y sin chance y libera la ventana');$sql->drain();
$oldVersion=$store->collection('airdrop-loot')['default']['version'];$other->setItem(0,(new Item('gold')));$b->removeCurrentWindow();
dropMenuCheck($store->collection('airdrop-loot')['default']['version']===$oldVersion&&str_contains(end($b->messages),'Another editor'),'editor concurrente obsoleto no sobrescribe el loot mas reciente');
$next=$open($a);$saved=$next->getItem(0);
dropMenuCheck($saved->getCount()===3&&$saved->getNamedTag()->getInt(AirDropLoot::CHANCE)===100&&AirDropLoot::commands($saved)===['say configured'],'reabrir conserva cantidad, chance y comando del objeto');
dropMenuCheck($next->getItem(4)->getNamedTag()->getInt(AirDropLoot::CHANCE)===25&&$next->getItem(9)->getNamedTag()->getInt(AirDropLoot::CHANCE)===0,
    'reabrir conserva 25% y 0% junto al objeto normalizado a 100%');
$a->permissionOverrides['airdrops.command']=false;$next->clearAll();$a->removeCurrentWindow();
dropMenuCheck($store->collection('airdrop-loot')['default']['version']===$oldVersion,'perder permiso antes de cerrar impide guardar cambios');
$a->permissionOverrides['airdrops.command']=true;$pending=$open($a);$core->getMenuManager()->shutdown();
dropMenuCheck($a->window===null&&!$core->getMenuManager()->owns($pending)&&$store->collection('airdrop-loot')['default']['version']===$oldVersion,'apagado cierra editor sin guardar una edicion incompleta');
dropMenuCheck($server->dispatched===[]&&$store->collection('deliveries')===[]&&$sql->waitCalls===0,'configurar loot no ejecuta comandos ni premios ni espera SQL');
$server->players=[];$sql->drain();$store->close();unlink($db);foreach(glob($folder.'/*') as $f){unlink($f);}rmdir($folder);
