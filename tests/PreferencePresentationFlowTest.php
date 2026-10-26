<?php
declare(strict_types=1);
namespace {require_once __DIR__.'/support/FlowBootstrap.php';}
namespace pocketmine\network\mcpe\protocol\types\entity{
 class EntityMetadataProperties{public const NAMETAG=4;}
 class StringMetadataProperty{public function __construct(private string $value){}public function getValue():string{return $this->value;}}
}
namespace pocketmine\network\mcpe\protocol{
 class SetActorDataPacket{public function __construct(public int $actorRuntimeId,public array $metadata){}}
 class AddPlayerPacket extends SetActorDataPacket{}
}
namespace pocketmine\event\server{
 class DataPacketSendEvent{use \pocketmine\event\TestCancellation;public function __construct(private array $targets,private array $packets){}public function getTargets():array{return $this->targets;}public function getPackets():array{return $this->packets;}public function setPackets(array $packets):void{$this->packets=$packets;}}
}
namespace {
require_once __DIR__.'/support/FlowBootstrap.php';require_once __DIR__.'/support/ClassDoubles.php';require_once __DIR__.'/support/PresentationDoubles.php';
use pocketmine\player\Player;
use pocketmine\network\mcpe\protocol\SetActorDataPacket;
use pocketmine\network\mcpe\protocol\types\entity\StringMetadataProperty;
use pocketmine\network\mcpe\protocol\types\entity\EntityMetadataProperties as Meta;
function privacyCheck(bool $ok,string $label):void{if(!$ok){throw new RuntimeException($label);}echo 'OK: '.$label.PHP_EOL;}
class PrivacyPlayer extends Player{public array $overrides=[];public function sendData(?array $targets,?array $data=null):void{foreach($targets??[] as $target){$this->overrides[$target->getName()]=$data[Meta::NAMETAG]->getValue();}}}
class PrivacyWorld extends \pocketmine\world\World{public array $people=[];public function getEntity(int $id):?Player{return $this->people[$id]??null;}}
class PrivacySession{public array $sent=[];public function __construct(private Player $p){}public function getPlayer():Player{return $this->p;}public function sendDataPacket(object $packet):void{$this->sent[]=$packet;}}
$db=tempnam(sys_get_temp_dir(),'hcf-privacy-');$folder=sys_get_temp_dir().'/hcf-privacy-'.bin2hex(random_bytes(5));mkdir($folder);$world=new PrivacyWorld('world');
[$core,$sql,$store,$server]=flowCore($db,$folder,world:$world);$a=new PrivacyPlayer('Alice',$world);$b=new PrivacyPlayer('Bob',$world);$c=new PrivacyPlayer('Carol',$world);$server->players=['Alice'=>$a,'Bob'=>$b,'Carol'=>$c];foreach($server->players as $p){$core->getFactionManager()->observe($p);$core->getLoggerManager()->joined($p);$world->people[$p->getId()]=$p;}
$state=$core->getFactionManager()->state();$state->create('alice','Alpha',time());$state->setDtr('Alpha',0);$core->getFactionManager()->flush();$sql->drain();$prefs=$core->getPreferenceManager();$prefs->set($b,'nametag',false);$prefs->set($b,'color','b');
$presentation=(new ReflectionProperty($core,'presentationManager'))->getValue($core);$presentation->tick();
privacyCheck(!str_contains($a->overrides['Bob'],'Alpha')&&str_contains($a->nameTag,'Alpha'),'preferencia oculta detalles solo al observador que la cambia');
$packet=new SetActorDataPacket($a->getId(),[Meta::NAMETAG=>new StringMetadataProperty('global full'),99=>new StringMetadataProperty('keep')]);$s1=new PrivacySession($b);$s2=new PrivacySession($c);
$event=new \pocketmine\event\server\DataPacketSendEvent([$s1,$s2],[$packet]);$presentation->onPackets($event);
privacyCheck($event->isCancelled()&&!str_contains($s1->sent[0]->metadata[Meta::NAMETAG]->getValue(),'Alpha')&&$s2->sent[0]->metadata[Meta::NAMETAG]->getValue()==='global full','actualizacion global mantiene preferencias distintas por observador');
privacyCheck($packet->metadata[Meta::NAMETAG]->getValue()==='global full'&&$s1->sent[0]->metadata[99]->getValue()==='keep','reescritura no muta el paquete original ni otros metadatos');
$single=new \pocketmine\event\server\DataPacketSendEvent([$s1],[$packet]);$presentation->onPackets($single);privacyCheck(!$single->isCancelled()&&$single->getPackets()[0]!==$packet,'envio individual se reescribe sin reenviar ni duplicar eventos de red');
$prefs->set($b,'nametag',true);$presentation->tick();privacyCheck(str_contains($a->overrides['Bob'],'Alpha'),'volver a activar detalles restaura nametag completo');
$line=new ReflectionMethod($presentation,'line');$claim=$line->invoke($presentation,$b,'Claim',['{claim}'=>'§cEnemy']);$warning=$line->invoke($presentation,$b,'CombatTag',['{time}'=>'00:12']);
privacyCheck(str_contains($claim,'§bClaim')&&str_contains($claim,'§cEnemy')&&str_contains($warning,'§c§lCombatTag'),'color personal cambia acentos y conserva colores semanticos');
$prefs->set($b,'scoreboard',false);$presentation->tick();$boards=(new ReflectionProperty($presentation,'boards'))->getValue($presentation);privacyCheck(!isset($boards['bob'])&&isset($boards['alice']),'ocultar scoreboard solo retira el objetivo del jugador');
$prefs->set($b,'claim',false);$content=(new ReflectionMethod($presentation,'content'))->invoke($presentation,$b);privacyCheck(count(array_filter($content,fn($text)=>str_contains($text,'Claim')))===0,'preferencia claim elimina su fila');
$core->getGameplayManager()->setCooldown($b,'Special:stormbreaker',30);$prefs->set($b,'cooldown:StormBreaker',false);$content=(new ReflectionMethod($presentation,'content'))->invoke($presentation,$b);privacyCheck(count(array_filter($content,fn($text)=>str_contains($text,'StormBreaker')))===0&&$core->getGameplayManager()->cooldown($b,'Special:stormbreaker')>0,'ocultar cooldown no borra el temporizador real');
$server->players=[];$sql->drain();$store->close();unlink($db);foreach(glob($folder.'/*') as $f){unlink($f);}rmdir($folder);
}
