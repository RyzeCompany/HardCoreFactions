<?php
declare(strict_types=1);
$native=getenv('RYZEMP_NATIVE_PHAR');
if(!$native||!is_file($native)){echo "SKIP: set RYZEMP_NATIVE_PHAR to verify NPC effects against RyzeMP.\n";exit(0);}
require 'phar://'.$native.'/vendor/autoload.php';
spl_autoload_register(static function(string $class):void{
    $path=__DIR__.'/../src/'.str_replace('\\','/',$class).'.php';if(is_file($path)){require_once $path;}
});
use pocketmine\entity\Entity;
use pocketmine\math\Vector3;
use pocketmine\network\mcpe\NetworkSession;
use pocketmine\network\mcpe\PacketBroadcaster;
use pocketmine\network\mcpe\StandardEntityEventBroadcaster;
use pocketmine\network\mcpe\convert\TypeConverter;
use pocketmine\network\mcpe\protocol\EmotePacket;
use pocketmine\network\mcpe\protocol\LevelEventPacket;
use pocketmine\network\mcpe\protocol\ProtocolInfo;
use pocketmine\player\Player;
use pocketmine\world\particle\ProtocolParticle;
use RyzeMCBE\HardCoreFactions\npc\NpcEntity;
use RyzeMCBE\HardCoreFactions\leaderboard\TopNpc;
use RyzeMCBE\HardCoreFactions\npc\NpcEffectRegistry as Effects;
use RyzeMCBE\HardCoreFactions\npc\NpcParticleDesign as Design;
function nativeEffectCheck(bool $ok,string $label):void{if(!$ok){throw new RuntimeException($label);}echo 'OK: '.$label.PHP_EOL;}
final class NativeEffectPlayer extends Player{public function __destruct(){}}

foreach(['flame'=>6,'heart'=>5,'portal'=>8,'enchant'=>6,'critical'=>8,'villager'=>6] as $name=>$count){
    $particle=Design::particle($name);if($particle instanceof ProtocolParticle){$particle->setProtocolId(ProtocolInfo::CURRENT_PROTOCOL);}
    $packets=$particle->encode(new Vector3(500,65,500));
    nativeEffectCheck(count($packets)===1&&$packets[0] instanceof LevelEventPacket,'diseno '.$name.' codifica particula real de RyzeMP');
    foreach([0,4,19,40,PHP_INT_MAX-1] as $tick){
        $points=Design::points($name,$tick);
        nativeEffectCheck(count($points)===$count&&count(array_filter($points,static fn(Vector3 $p)=>is_finite($p->x)&&is_finite($p->y)&&is_finite($p->z)&&abs($p->x)<=0.71&&abs($p->z)<=0.71&&$p->y>=0.14&&$p->y<=2.14))===$count,'geometria '.$name.' permanece junto al NPC en tick '.$tick);
    }
}
$flame=Design::points('flame',0);$heart=Design::points('heart',0);$portal=Design::points('portal',0);
nativeEffectCheck(abs($flame[0]->x-0.55)<1e-9&&abs($flame[1]->x+0.55)<1e-9&&abs($flame[4]->y-1.55)<1e-9&&abs($heart[0]->y-2.05)<1e-9&&abs($portal[0]->x-0.7)<1e-9,'puntos de referencia conservan helices, coronas y anillo de LobbyCore');

// Real Human::emote -> NetworkBroadcastUtils -> StandardEntityEventBroadcaster.
// Only the packet transport is captured; no packet or emote method is replaced.
$transport=new class implements PacketBroadcaster{
    public array $sent=[];
    public function broadcastPackets(array $recipients,array $packets):void{$this->sent[]=[$recipients,$packets];}
};
$converter=(new ReflectionClass(TypeConverter::class))->newInstanceWithoutConstructor();
$broadcaster=new StandardEntityEventBroadcaster($transport,$converter);
$sessions=[];$viewers=[];
for($i=0;$i<2;++$i){
    $session=(new ReflectionClass(NetworkSession::class))->newInstanceWithoutConstructor();
    (new ReflectionProperty(NetworkSession::class,'entityEventBroadcaster'))->setValue($session,$broadcaster);
    $player=(new ReflectionClass(NativeEffectPlayer::class))->newInstanceWithoutConstructor();
    (new ReflectionProperty(Player::class,'networkSession'))->setValue($player,$session);
    (new ReflectionProperty(Entity::class,'closed'))->setValue($player,true);
    $viewers[spl_object_id($player)]=$player;$sessions[spl_object_id($session)]=$session;
}
$npc=(new ReflectionClass(NpcEntity::class))->newInstanceWithoutConstructor();
(new ReflectionProperty(Entity::class,'closed'))->setValue($npc,true);
(new ReflectionProperty(Entity::class,'id'))->setValue($npc,47);
(new ReflectionProperty(Entity::class,'hasSpawned'))->setValue($npc,$viewers);
foreach(array_slice(Effects::emotes(),1) as $name){
    $npc->emote(Effects::emoteId($name));[$recipients,$packets]=array_pop($transport->sent);$packet=$packets[0];
    nativeEffectCheck($recipients===$sessions&&count($packets)===1&&$packet instanceof EmotePacket&&$packet->getActorRuntimeId()===47&&$packet->getEmoteId()===Effects::emoteId($name)&&($packet->getFlags()&EmotePacket::FLAG_SERVER)!==0&&($packet->getFlags()&EmotePacket::FLAG_MUTE_ANNOUNCEMENT)!==0,'emote '.$name.' usa ID del NPC, espectadores y flags nativos');
}
(new ReflectionProperty(Entity::class,'hasSpawned'))->setValue($npc,[]);$npc->emote(Effects::emoteId('wave'));
nativeEffectCheck($transport->sent===[],'API nativa no transmite emotes sin espectadores');


$top=(new ReflectionClass(TopNpc::class))->newInstanceWithoutConstructor();
(new ReflectionProperty(Entity::class,'closed'))->setValue($top,true);
(new ReflectionProperty(Entity::class,'id'))->setValue($top,48);
(new ReflectionProperty(Entity::class,'hasSpawned'))->setValue($top,$viewers);
$top->emote(Effects::emoteId('wave'));[$recipients,$packets]=array_pop($transport->sent);
nativeEffectCheck($top instanceof NpcEntity&&$packets[0]->getActorRuntimeId()===48&&$recipients===$sessions,'NPC de tops hereda entidad comun y transmite emote con API real de RyzeMP');
$render=new ReflectionMethod(Design::class,'render');
nativeEffectCheck($render->getParameters()[0]->getType()->getName()===NpcEntity::class,'renderizador de particulas acepta la entidad comun de abilities y tops');
