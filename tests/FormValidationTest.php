<?php
declare(strict_types=1);
namespace pocketmine\form{interface Form{}class FormValidationException extends \RuntimeException{}}
namespace {
    require_once __DIR__.'/support/FlowBootstrap.php';
    use pocketmine\form\FormValidationException;
    use pocketmine\player\Player;
    use pocketmine\world\World;
    use RyzeMCBE\HardCoreFactions\ui\FormDialog;
    function formCheck(bool $ok,string $label):void{if(!$ok){throw new RuntimeException($label);}echo 'OK: '.$label.PHP_EOL;}
    $player=new Player('Alice',new World('world'));$calls=0;$received=null;
    $form=new FormDialog(['type'=>'custom_form','content'=>[['type'=>'input'],['type'=>'input'],['type'=>'input']]],
        static function(Player $p,array $data)use(&$calls,&$received):void{++$calls;$received=$data;});
    foreach([['name'=>'Starter','time'=>'3600','permission'=>'kit.starter'],[1=>'Starter',2=>'3600',3=>'kit.starter'],
        ['Starter',[], 'kit.starter'],['Starter',3600,'kit.starter'],['Starter',null,'kit.starter'],['Starter','3600']] as $invalid){
        $rejected=false;try{$form->handleResponse($player,$invalid);}catch(FormValidationException){$rejected=true;}
        formCheck($rejected&&$calls===0,'respuesta personalizada invalida se rechaza antes del callback: '.json_encode($invalid));
    }
    $valid=['Starter','3600','kit.starter'];$form->handleResponse($player,$valid);
    formCheck($calls===1&&$received===$valid,'respuesta valida conserva orden y textos, incluido el tiempo como input');
    $form->handleResponse($player,null);formCheck($calls===1,'cerrar formulario no ejecuta callback');
    $menu=new FormDialog(['type'=>'form','buttons'=>[['text'=>'Kit']]],static function(Player $p,int $data)use(&$calls):void{++$calls;});
    foreach([-1,1,'0',[],false] as $invalid){$rejected=false;try{$menu->handleResponse($player,$invalid);}catch(FormValidationException){$rejected=true;}formCheck($rejected,'menu simple rechaza indice invalido: '.json_encode($invalid));}
    $menu->handleResponse($player,0);formCheck($calls===2,'menu simple acepta seleccion entera valida');
}
