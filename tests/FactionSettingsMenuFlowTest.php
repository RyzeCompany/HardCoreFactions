<?php
declare(strict_types=1);
namespace pocketmine\inventory\transaction{class InventoryTransaction{}}
namespace pocketmine\inventory\transaction\action{
    class SlotChangeAction{public function __construct(private int $slot){}public function getSlot():int{return $this->slot;}}
}
namespace{
require_once __DIR__.'/support/FlowBootstrap.php';
require_once __DIR__.'/support/MenuDoubles.php';
use RyzeMCBE\HardCoreFactions\faction\FactionManager;
use RyzeMCBE\HardCoreFactions\libs\invmenu\InvMenuHandler;

function fsGuiCheck(bool $ok,string $label):void{
    if(!$ok){throw new RuntimeException($label);}echo 'OK: '.$label.PHP_EOL;
}
function fsCurrent(\pocketmine\player\Player $p){
    $session=InvMenuHandler::getPlayerManager()->get($p);
    $session->dispatcher?->finish();
    return $session->current->menu??null;
}
function fsSelect($core,$p,int $slot):void{
    $session=$core->getMenuManager()->dynamic($p);
    if($session===null || $session->getPage()?->onSelect===null){
        throw new RuntimeException('Falta una sesion dinamica valida');
    }
    ($session->getPage()->onSelect)($p,$slot);
}

$db=tempnam(sys_get_temp_dir(),'hcf-fgui-');
$folder=sys_get_temp_dir().'/hcf-fgui-'.bin2hex(random_bytes(5));mkdir($folder);
[$core,$sql,$store,$server,$world]=flowCore($db,$folder);
$leader=new MenuPlayer('Leader',$world,$core->getMenuManager());
$captain=new MenuPlayer('Captain',$world,$core->getMenuManager());
$guest=new MenuPlayer('Guest',$world,$core->getMenuManager());
$server->players=['Leader'=>$leader,'Captain'=>$captain,'Guest'=>$guest];
$fm=$core->getFactionManager();
foreach($server->players as $p){$fm->observe($p);}
$state=$fm->state();
$a=FactionManager::uuid($leader);$b=FactionManager::uuid($captain);$c=FactionManager::uuid($guest);
$state->create($a,'Legends',time());
$state->invite($a,$b,time());$state->join($b,'Legends',time());$state->setCoLeader($a,$b,true);
$state->invite($a,$c,time());$state->join($c,'Legends',time());$sql->drain();
$handler=(new ReflectionProperty($core,'factionCommands'))->getValue($core);
$handler->execute($leader,['settings']);
$menu=fsCurrent($leader);
fsGuiCheck($menu!==null && $menu->getInventory()->getSize()===54,'/f settings abre menu doble de Legends');
$window=$leader->window;
fsGuiCheck($window!==null && $core->getMenuManager()->dynamic($leader)?->scope==='faction-settings',
    'Menu principal registra sesion dinamica propia');
fsSelect($core,$leader,20);
fsGuiCheck($leader->window===$window && $core->getMenuManager()->dynamic($leader)?->getPage()?->items[22]!==null,
    'Seleccionar Permissions cambia de pagina sin reemplazar el cofre');
fsSelect($core,$leader,24);
$guestPermissions=$core->getMenuManager()->dynamic($leader)->getPage()->items;
fsGuiCheck(str_contains($core->getMenuManager()->dynamic($leader)->getPage()->title,'GUEST'),
    'La seleccion Guest equivale a miembros');
fsSelect($core,$leader,16); // Invite: last position on first row
fsGuiCheck($state->permitted($c,'invite'),'Leader activa Invite para Guest desde el GUI');
fsGuiCheck($leader->window===$window,'Togglear permisos conserva el inventario abierto');
fsSelect($core,$leader,45);
fsSelect($core,$leader,22);
fsGuiCheck(str_contains($core->getMenuManager()->dynamic($leader)->getPage()->title,'CAPTAIN'),
    'Captain equivale a co-lider y no a Ally');
fsSelect($core,$leader,45);
fsSelect($core,$leader,45);
fsSelect($core,$leader,24);
fsGuiCheck($state->friendlyFireOptIn($a),'Leader activa su fuego amigo con un click');
$handler->execute($guest,['settings']);fsCurrent($guest);
fsSelect($core,$guest,20);fsSelect($core,$guest,22);
$before=$state->rolePermissions('legends','captain');
fsSelect($core,$guest,15);
fsGuiCheck($before===$state->rolePermissions('legends','captain'),
    'Guest puede consultar pero no cambiar permisos de Captain');
fsSelect($core,$guest,45);fsSelect($core,$guest,45);
fsSelect($core,$guest,24);
fsGuiCheck($state->canFriendlyFire($a,$c),
    'Cada miembro autoriza por separado y el PvP requiere consentimiento mutuo');
$fm->flush();$sql->drain();
fsGuiCheck($store->collection('factions')['legends']['settings']['permissions']['guest']['invite']===true,
    'Permisos se guardan en la coleccion SQL existente, sin migracion');
fsGuiCheck($store->collection('users')[$c]['friendlyFire']===true,
    'Preferencia personal se guarda por UUID sin otra base de datos');
$store->close();unlink($db);foreach(glob($folder.'/*') as $file){unlink($file);}rmdir($folder);
echo 'FACTION_SETTINGS_GUI_OK'.PHP_EOL;
}
