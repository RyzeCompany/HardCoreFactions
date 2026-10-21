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
        $manager->onSign($event);$sql->drain();
        shopCheck(!$event->isCancelled()&&!$manager->isShop($sign->getPosition()),'carteles antiguos dejan de procesar compras y ventas por ambas caras');
    }
    shopCheck($store->collection('shops')[$key]['price']===10,'datos antiguos se conservan para migracion sin borrar bloques del mundo');
    shopCheck($sql->waitCalls===0,'carteles normales no esperan al worker SQL');
    $server->players=[];$store->close();unlink($db);foreach(glob($folder.'/*') as $f){unlink($f);}rmdir($folder);
}
