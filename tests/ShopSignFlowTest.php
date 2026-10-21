<?php
declare(strict_types=1);
namespace {require_once __DIR__.'/support/FlowBootstrap.php';}
namespace pocketmine\block{
    class BaseSign{
        public function __construct(private \pocketmine\world\Position $position){}
        public function getPosition():\pocketmine\world\Position{return $this->position;}
    }
}
namespace pocketmine\block\utils{
    class SignText{
        public function __construct(private array $lines){}
        public function getLines():array{return $this->lines;}
    }
}
namespace pocketmine\utils{
    class TextFormat{public static function clean(string $text):string{return preg_replace('/§./u','',$text);}}
}
namespace pocketmine\event\block{
    class SignChangeEvent{
        use \pocketmine\event\TestCancellation;
        public function __construct(private \pocketmine\block\BaseSign $sign,private \pocketmine\player\Player $player,
            private \pocketmine\block\utils\SignText $text,private bool $front=true){}
        public function getSign():\pocketmine\block\BaseSign{return $this->sign;}
        public function getPlayer():\pocketmine\player\Player{return $this->player;}
        public function getNewText():\pocketmine\block\utils\SignText{return $this->text;}
        public function isFrontFace():bool{return $this->front;}
    }
}
namespace {
    use pocketmine\block\BaseSign;
    use pocketmine\block\utils\SignText;
    use pocketmine\event\block\SignChangeEvent;
    use pocketmine\player\Player;
    use pocketmine\world\Position;
    use RyzeMCBE\HardCoreFactions\faction\FactionState;
    function shopCheck(bool $ok,string $label):void{if(!$ok){throw new RuntimeException($label);}echo 'OK: '.$label.PHP_EOL;}
    $db=tempnam(sys_get_temp_dir(),'hcf-shop-sign-');$folder=sys_get_temp_dir().'/hcf-shop-sign-'.bin2hex(random_bytes(5));mkdir($folder);
    [$core,$sql,$store,$server,$world]=flowCore($db,$folder);$p=new Player('Bob',$world);$server->players=['Bob'=>$p];
    $core->getFactionManager()->observe($p);$sql->drain();
    $sign=new BaseSign(new Position(500,64,500,$world));$key=FactionState::subclaimKey('world',500,64,500);
    $store->replace('shops',[$key=>['type'=>'buy','item'=>'unchanged','price'=>10]]);$store->flush();$sql->drain();
    $manager=(new ReflectionProperty($core,'signManager'))->getValue($core);
    foreach([true,false] as $front){
        $event=new SignChangeEvent($sign,$p,new SignText(['ordinary','text','','']),$front);
        $manager->onSign($event);$manager->onAccepted($event);$sql->drain();
        shopCheck($event->isCancelled()&&$manager->isShop($sign->getPosition()),'usuario sin OP no edita ni elimina tienda por cara '.($front?'frontal':'trasera'));
    }
    shopCheck($store->collection('shops')[$key]['price']===10,'edicion rechazada conserva el registro SQL de la tienda');
    $plain=new BaseSign(new Position(501,64,500,$world));$event=new SignChangeEvent($plain,$p,new SignText(['ordinary','text','','']));
    $manager->onSign($event);$manager->onAccepted($event);
    shopCheck(!$event->isCancelled(),'cartel normal sigue editable en territorio permitido');
    $server->ops['Bob']=true;
    $cancelled=new SignChangeEvent($sign,$p,new SignText(['ordinary','text','','']));$cancelled->cancel();$manager->onAccepted($cancelled);
    shopCheck($manager->isShop($sign->getPosition()),'evento cancelado por otro plugin no retira la tienda');
    $event=new SignChangeEvent($sign,$p,new SignText(['ordinary','text','','']));$manager->onSign($event);$manager->onAccepted($event);$sql->drain();
    shopCheck(!$event->isCancelled()&&!$manager->isShop($sign->getPosition()),'OP puede retirar la tienda editando su cara frontal');
    shopCheck($sql->waitCalls===0,'edicion de carteles no espera al worker SQL');
    $server->players=[];$store->close();unlink($db);foreach(glob($folder.'/*') as $f){unlink($f);}rmdir($folder);
}
