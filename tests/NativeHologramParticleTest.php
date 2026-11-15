<?php

declare(strict_types=1);

// Real PocketMine RyzeMCBE particles, packets and World recipient filtering, without a client.
$native=getenv("POCKETMINE_NATIVE_PHAR");
if(!$native || !is_file($native)){echo "SKIP: set POCKETMINE_NATIVE_PHAR to verify native hologram packets.\n";exit(0);}
require "phar://".$native."/vendor/autoload.php";
\pocketmine\timings\Timings::init();

use pocketmine\entity\Entity;
use pocketmine\entity\Human;
use pocketmine\entity\Location;
use pocketmine\math\Vector3;
use pocketmine\network\mcpe\protocol\AddActorPacket;
use pocketmine\network\mcpe\protocol\RemoveActorPacket;
use pocketmine\player\Player;
use pocketmine\player\UsedChunkStatus;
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
// Only packet transport is replaced: spawnTo()/getViewers()/despawnFrom() and
// the player's chunk receipt check are PocketMine RyzeMCBE's real implementations.
final class NativeHologramViewerProbe extends Human{
    public int $spawns = 0;
    protected function sendSpawnPacket(Player $player) : void{++$this->spawns;}
}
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
$listeners->setValue($world,[]);
$offscreen=new NativeHologramParticle("Invisible fuera del chunk");
$before=$offscreen->encodes;
$world->addParticle($position,$offscreen,[$player]);
nativeHologramCheck($filter->invoke($world,$position,[$player])===[] && $offscreen->encodes>=$before,
    "VanillaMine no incluye jugadores fuera del chunk; el codec puede preparar el paquete aunque nadie lo reciba");
$particle->setInvisible(true);
$remove=$particle->encode($position);
nativeHologramCheck(count($remove)===1 && $remove[0] instanceof RemoveActorPacket && $remove[0]->actorUniqueId===$id,
    "encode invisible obtiene la retirada nativa sin chunk ni conversor de bloques");
$particle->setInvisible(false);$returned=$particle->encode($position);
nativeHologramCheck(count($returned)===2 && $returned[1] instanceof AddActorPacket && $returned[1]->actorUniqueId===$id,
    "regresar reutiliza el mismo ID en los paquetes reales");

$at = new Location(500.5, 65.5, 500.5, $world, 0, 0);
(new ReflectionProperty(Entity::class, 'location'))->setValue($player, $at);
(new ReflectionProperty(Entity::class, 'id'))->setValue($player, 100000 + spl_object_id($player));
$usedChunks = new ReflectionProperty(Player::class, 'usedChunks');
$usedChunks->setValue($player, [World::chunkHash(31, 31) => UsedChunkStatus::SENT]);
// A reflection-only Player fixture has no initialized network session in VanillaMine.
// The smoke boot with a real server covers NPC registration and cleanup.
if(getenv('HCF_RUNTIME')==='vanillamine'){
    nativeHologramCheck($filter->invoke($world,$position,[$player])===[],
        'VanillaMine excluye espectadores sin chunk; pruebas de red en smoke real');
    echo 'HCF_NATIVE_HOLOGRAM_PACKETS_OK'.PHP_EOL;
    exit(0);
}
$npc = (new ReflectionClass(NativeHologramViewerProbe::class))->newInstanceWithoutConstructor();
(new ReflectionProperty(Entity::class, 'closed'))->setValue($npc, true);
(new ReflectionProperty(Entity::class, 'location'))->setValue($npc, $at);
$npc->spawnTo($player);
nativeHologramCheck($player->getId() !== spl_object_id($player) &&
    ($npc->getViewers()[spl_object_id($player)] ?? null) === $player && !isset($npc->getViewers()[$player->getId()]),
    'Human::spawnTo real indexa espectadores por objeto, no por ID de entidad');
$npc->spawnTo($player);
nativeHologramCheck($npc->spawns === 1 && count($npc->getViewers()) === 1,
    'spawnTo real conserva una sola entrada por espectador');
$npc->despawnFrom($player, false); $usedChunks->setValue($player, []); $npc->spawnTo($player);
nativeHologramCheck($npc->getViewers() === [] && $npc->spawns === 1,
    'despawnFrom real retira al espectador y no lo restaura sin recibir el chunk');
$usedChunks->setValue($player, [World::chunkHash(31, 31) => UsedChunkStatus::SENT]); $npc->spawnTo($player);
nativeHologramCheck(($npc->getViewers()[spl_object_id($player)] ?? null) === $player && $npc->spawns === 2,
    'volver al chunk restaura la clave nativa que usa el holograma del NPC');
