<?php

declare(strict_types=1);

// Real RyzeMP particles, packets and World recipient filtering, without a client.
$native=getenv("RYZEMP_NATIVE_PHAR");
if(!$native || !is_file($native)){echo "SKIP: set RYZEMP_NATIVE_PHAR to verify native hologram packets.\n";exit(0);}
require "phar://".$native."/vendor/autoload.php";

use pocketmine\entity\Entity;
use pocketmine\math\Vector3;
use pocketmine\network\mcpe\protocol\AddActorPacket;
use pocketmine\network\mcpe\protocol\RemoveActorPacket;
use pocketmine\player\Player;
use pocketmine\world\particle\FloatingTextParticle;
use pocketmine\world\World;

function nativeHologramCheck(bool $ok,string $label) : void{
    if(!$ok){throw new RuntimeException($label);}echo "OK: ".$label.PHP_EOL;
}
if(!function_exists("morton2d_encode")){
    function morton2d_encode(int $x,int $z) : int{
        if($x!==31 || $z!==31){throw new RuntimeException("Unexpected chunk in native hologram fixture");}
        return 1023;
    }
}
// Only the AIR network ID is fixed here; encode(), IDs, metadata and packets
// remain native. No block translator is initialized, including during removal.
final class NativeHologramParticle extends FloatingTextParticle{
    public int $encodes=0;
    public function __construct(string $text){$this->text=$text;$this->title="";}
    public function toRuntimeId() : int{return 0;}
    public function encode(Vector3 $position) : array{++$this->encodes;return parent::encode($position);}
}
// The fixture has no initialized session/logger; avoid Player's live-server destructor.
final class NativeHologramPlayer extends Player{public function __destruct(){}}
$position=new Vector3(500.5,65.5,500.5);$particle=new NativeHologramParticle("Alice");
$spawn=$particle->encode($position);$id=$spawn[0]->actorUniqueId;
nativeHologramCheck(count($spawn)===1 && $spawn[0] instanceof AddActorPacket,"particula real crea un actor virtual");
$particle->setText("SOTW: 1h");$update=$particle->encode($position);
nativeHologramCheck(count($update)===2 && $update[0] instanceof RemoveActorPacket && $update[1] instanceof AddActorPacket &&
    $update[0]->actorUniqueId===$id && $update[1]->actorUniqueId===$id,"actualizar texto nativo conserva el ID y retira antes de recrear");
$world=(new ReflectionClass(World::class))->newInstanceWithoutConstructor();
$player=(new ReflectionClass(NativeHologramPlayer::class))->newInstanceWithoutConstructor();
(new ReflectionProperty(Entity::class,"closed"))->setValue($player,true);
$listeners=new ReflectionProperty(World::class,"playerChunkListeners");
$listeners->setValue($world,[World::chunkHash(31,31)=>[spl_object_id($player)=>$player]]);
$filter=new ReflectionMethod(World::class,"filterViewersForPosition");
nativeHologramCheck(count($filter->invoke($world,$position,[$player]))===1,"filtro nativo acepta al espectador del chunk");
$listeners->setValue($world,[]);$particle->setInvisible(true);$before=$particle->encodes;
$world->addParticle($position,$particle,[$player]);
nativeHologramCheck($filter->invoke($world,$position,[$player])===[] && $particle->encodes===$before,
    "World::addParticle real descarta la retirada tras descargar el chunk");
$remove=$particle->encode($position);
nativeHologramCheck(count($remove)===1 && $remove[0] instanceof RemoveActorPacket && $remove[0]->actorUniqueId===$id,
    "encode invisible obtiene la retirada nativa sin chunk ni conversor de bloques");
$particle->setInvisible(false);$returned=$particle->encode($position);
nativeHologramCheck(count($returned)===2 && $returned[1] instanceof AddActorPacket && $returned[1]->actorUniqueId===$id,
    "regresar reutiliza el mismo ID en los paquetes reales");
