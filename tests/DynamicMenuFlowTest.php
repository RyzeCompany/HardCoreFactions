<?php
declare(strict_types=1);

require_once __DIR__.'/support/FlowBootstrap.php';
require_once __DIR__.'/support/MenuDoubles.php';

use pocketmine\item\Item;
use RyzeMCBE\HardCoreFactions\libs\invmenu\InvMenu;
use RyzeMCBE\HardCoreFactions\ui\dynamic\DynamicMenuPage;
use RyzeMCBE\HardCoreFactions\ui\dynamic\DynamicMenuSession;

function dynamicCheck(bool $ok,string $label):void{
    if(!$ok){throw new RuntimeException($label);}
    echo 'OK: '.$label.PHP_EOL;
}
$menu=InvMenu::create(InvMenu::TYPE_DOUBLE_CHEST);
$inventory=$menu->getInventory();
$session=new DynamicMenuSession($menu,InvMenu::TYPE_DOUBLE_CHEST,'test');
$first=new DynamicMenuPage('Principal',[10=>new Item('diamond')],null,49);
$second=new DynamicMenuPage('Detalles',[20=>new Item('emerald')],null,49);
$session->render($first);
$firstRevision=$session->revision();
dynamicCheck($session->reserve($firstRevision),'primer clic reservado');
dynamicCheck(!$session->reserve($firstRevision),'doble clic rechazado');
$session->navigate($second);
dynamicCheck(!$session->isPending($firstRevision) && !$session->reserve($firstRevision),'cambio de pantalla invalida clic anterior');
dynamicCheck($session->getMenu()->getInventory()===$inventory && $session->getPage()===$second,'navigate mantiene el objeto inventario');
dynamicCheck($inventory->getItem(10)->isNull() && !$inventory->getItem(20)->isNull(),'contenido cambia sin crear otra ventana');
dynamicCheck($session->back() && $session->getPage()===$first && !$session->back(),'back restaura la pagina anterior');
dynamicCheck($session->refresh() && $session->getMenu()->getInventory()===$inventory,'refresh mantiene inventario');
try{
    $session->render(new DynamicMenuPage('Invalido',[54=>new Item('diamond')]));
    throw new RuntimeException('Se acepto un slot fuera de la ventana');
}catch(InvalidArgumentException $e){
    dynamicCheck(true,'el API valida los slots');
}
$revision=$session->revision();
$session->close();
dynamicCheck($session->isClosed() && !$session->reserve($revision) && !$session->back(),'close invalida acciones pendientes e historial');
