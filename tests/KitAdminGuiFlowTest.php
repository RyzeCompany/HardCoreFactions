<?php
declare(strict_types=1);
namespace pocketmine\form{
    interface Form extends \JsonSerializable{public function handleResponse(\pocketmine\player\Player $player,$data):void;}
    class FormValidationException extends \UnexpectedValueException{}
}
namespace{
    require_once __DIR__.'/support/FlowBootstrap.php';
    require_once __DIR__.'/support/MenuDoubles.php';
    use pocketmine\item\Item;
    use RyzeMCBE\HardCoreFactions\item\ItemCodec;
    use RyzeMCBE\HardCoreFactions\kit\KitAdminMenu;
    use RyzeMCBE\HardCoreFactions\kit\KitManager;
    use RyzeMCBE\HardCoreFactions\libs\invmenu\InvMenuHandler;
    use RyzeMCBE\HardCoreFactions\command\CommandCatalog;
    class AdminKitPlayer extends \MenuPlayer{
        public array $forms=[];
        public function sendForm(object $form):void{$this->forms[]=$form;}
    }
    function adminCheck(bool $ok,string $label):void{
        if(!$ok){throw new \RuntimeException($label);}echo 'OK: '.$label.PHP_EOL;
    }
    $db=tempnam(sys_get_temp_dir(),'hcf-kitadmin-');$folder=sys_get_temp_dir().'/hcf-kitadmin-'.bin2hex(random_bytes(4));mkdir($folder);
    [$core,$sql,$store,$server,$world]=flowCore($db,$folder);
    $p=new AdminKitPlayer('Alice',$world,$core->getMenuManager());$server->players=['Alice'=>$p];$server->ops=['Alice'=>true];
    $core->getFactionManager()->observe($p);$sql->drain();
    $kits=$core->getKitManager();$kits->putCategory('general',KitManager::categoryRecord('general','&bGeneral'));
    $kits->put('sample',['name'=>'sample','format'=>'&aSample','description'=>'Original',
        'category'=>'general','permission'=>'','enabled'=>true,'slot'=>10,'order'=>0,
        'cooldown'=>7200,'icon'=>'','items'=>ItemCodec::encodeAll([new Item('diamond')]),
        'armor'=>ItemCodec::encodeAll([new Item('helmet')])]);$sql->drain();
    adminCheck(CommandCatalog::definitions()['kitadmin']['subs']===[],'Bedrock publica /kitadmin sin subcomandos');
    $ui=new KitAdminMenu($core,$kits);$ui->open($p);
    $session=InvMenuHandler::getPlayerManager()->get($p);$session->dispatcher->finish();
    $window=$p->getCurrentWindow();$page=$core->getMenuManager()->dynamic($p)?->getPage();
    adminCheck($window!==null&&$window->getSize()===54&&$page!==null&&$window->getItem(10)->kind==='paper',
        'panel principal abre dentro de un solo cofre de 54 espacios');
    ($page->onSelect)($p,10);
    $detail=$core->getMenuManager()->dynamic($p)?->getPage();
    adminCheck($p->getCurrentWindow()===$window&&$window->getItem(11)->kind==='chest'&&$detail!==null,
        'abrir opciones del kit reutiliza el mismo inventario');
    ($detail->onSelect)($p,13);
    adminCheck($kits->find('sample')['enabled']===false&&$p->getCurrentWindow()===$window,
        'activar y desactivar un kit cambia SQLite y actualiza la GUI en el mismo cofre');
    $detail=$core->getMenuManager()->dynamic($p)->getPage();
    ($detail->onSelect)($p,10);
    $form=end($p->forms);
    adminCheck($form->jsonSerialize()['type']==='custom_form'&&count($form->jsonSerialize()['content'])===6,
        'la edicion de textos, permiso y cooldown utiliza un formulario nativo');
    $form->handleResponse($p,['&eSample renovado','Descripcion nueva','none','7200',0,true]);
    adminCheck($kits->find('sample')['enabled']&&$kits->find('sample')['description']==='Descripcion nueva',
        'el formulario guarda datos validados y reactiva el kit');
    $sql->drain();
    $game=$core->getGameplayManager();$game->execute($p,'sotw',['on','1h']);
    $kits->claim($p,'sample');
    adminCheck($kits->remaining($p,'sample')>=3550&&$kits->remaining($p,'sample')<=3600,
        'SOTW aplica una hora de cooldown a un kit configurado con dos horas');
    $game->execute($p,'sotw',['off']);
    adminCheck($kits->remaining($p,'sample')>7100&&$kits->remaining($p,'sample')<=7200,
        'al terminar SOTW se utiliza el cooldown normal desde el instante del reclamo');
    $core->getMenuManager()->shutdown();$server->players=[];$sql->drain();$store->close();
    unlink($db);foreach(glob($folder.'/*') as $file){unlink($file);}rmdir($folder);
}
