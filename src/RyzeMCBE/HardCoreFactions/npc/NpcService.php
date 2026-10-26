<?php
declare(strict_types=1);
namespace RyzeMCBE\HardCoreFactions\npc;

use Closure;
use InvalidArgumentException;
use LogicException;
use pocketmine\entity\Location;
use pocketmine\entity\Skin;
use pocketmine\player\Player;
use pocketmine\Server;
use RyzeMCBE\HardCoreFactions\hologram\Hologram;
use RyzeMCBE\HardCoreFactions\hologram\HologramService;

/** Runtime NPC lifecycle only. Owning managers commit their definitions before calling this API. */
final class NpcService{
    public const API_VERSION = 1;
    /** @var array<string, NpcEntity> */
    private array $entities = [];
    private array $effects = [];
    /** @var array<string, Hologram> */
    private array $attached = [];
    private array $intervals = ['emote' => 160, 'particle' => 4];
    private array $particleSettings = [];
    /** @var array<string, \pocketmine\world\particle\Particle> */
    private array $particles = [];
    private bool $closed = false;

    public function __construct(private Server $server, private HologramService $holograms, private Closure $active){}

    public function get(string $id) : ?NpcEntity{
        $entity = $this->entities[$id] ?? null;
        return $entity !== null && !$entity->isClosed() ? $entity : null;
    }

    /** @param Closure(Player): void $interact */
    public function create(string $id, Location $location, Skin $skin, Closure $interact, string $nameTag = '') : NpcEntity{
        if($this->closed || !($this->active)()){throw new LogicException('NPC service is not active.');}
        if($id === '' || $this->get($id) !== null){throw new InvalidArgumentException('Empty or duplicate NPC ID: '.$id);}
        $this->remove($id);
        $entity = new NpcEntity($location, $skin, $interact, $nameTag);
        $this->entities[$id] = $entity;
        $this->effects[$id] = ['emote' => NpcEffectRegistry::NONE, 'particle' => NpcEffectRegistry::NONE, 'nextEmote' => 0, 'nextParticle' => 0];
        $entity->spawnToAll();
        return $entity;
    }

    public function setHologram(string $id, array $lines, float $height = 2.3, float $spacing = 0.22) : Hologram{
        $entity = $this->get($id);
        if($entity === null){throw new InvalidArgumentException('Unknown NPC ID: '.$id);}
        $hologram = $this->attached[$id] ?? null;
        if($hologram === null || $hologram->isRemoved()){$hologram = $this->attached[$id] = $this->holograms->attachTo($id, $entity, $lines, $height);}
        else{$hologram->setLines($lines)->setHeight($height);}
        return $hologram->setSpacing($spacing);
    }

    /** Invalid or absent persisted effects safely resolve to none. */
    public static function selectedEffect(array $record, string $kind) : string{
        $value = $record[$kind] ?? NpcEffectRegistry::NONE;
        if(!is_string($value)){return NpcEffectRegistry::NONE;}
        $value = NpcEffectRegistry::normalize($value);
        return ($kind === 'emote' ? NpcEffectRegistry::isEmote($value) : NpcEffectRegistry::isParticle($value)) ? $value : NpcEffectRegistry::NONE;
    }

    public function setEffects(string $id, array $record, ?string $resetKind = null) : void{
        if($this->get($id) === null){return;}
        foreach(['emote' => 'nextEmote', 'particle' => 'nextParticle'] as $kind => $deadline){
            $value = self::selectedEffect($record, $kind);
            if($this->effects[$id][$kind] !== $value || $resetKind === $kind){$this->effects[$id][$kind] = $value; $this->effects[$id][$deadline] = 0;}
        }
    }

    /** Shared cadence from the existing NPC configuration; selection stays per NPC. */
    public function configureEffects(array $settings) : void{
        foreach(['emote' => [20, 72000], 'particle' => [2, 1200]] as $kind => [$min, $max]){
            $value = $settings[$kind]['interval-ticks'] ?? null;
            if(!is_int($value) || $value < $min || $value > $max){throw new InvalidArgumentException('Invalid NPC '.$kind.' interval.');}
        }
        $particleSettings = NpcParticleDesign::prepareSettings($settings['particle']);
        $this->intervals = ['emote' => $settings['emote']['interval-ticks'], 'particle' => $settings['particle']['interval-ticks']];
        $this->particleSettings = $particleSettings;
        $this->particles = [];
        $now = $this->server->getTick();
        foreach($this->effects as &$state){$state['nextEmote'] = $now + $this->intervals['emote']; $state['nextParticle'] = $now;}
        unset($state);
    }

    /** Uses the core's existing one-tick task. Never schedules work per NPC or writes SQL. */
    public function tickEffects() : void{
        if($this->closed || !($this->active)()){return;}
        $now = $this->server->getTick();
        foreach($this->entities as $id => $npc){
            if($npc->isClosed()){$this->remove($id); continue;}
            if(!$npc->getWorld()->isLoaded()){continue;}
            $at = $npc->getPosition(); $cx = $at->getFloorX() >> 4; $cz = $at->getFloorZ() >> 4;
            if(!$npc->getWorld()->isChunkLoaded($cx, $cz)){continue;}
            $viewers = array_values(array_filter($npc->getViewers(), static fn(Player $p) : bool =>
                $p->isConnected() && $p->getWorld() === $npc->getWorld() && $p->hasReceivedChunk($cx, $cz)));
            if($viewers === []){$this->effects[$id]['nextEmote'] = $this->effects[$id]['nextParticle'] = 0; continue;}
            $state = &$this->effects[$id];
            $emote = NpcEffectRegistry::emoteId($state['emote']);
            if($emote !== null && $now >= $state['nextEmote']){$npc->emote($emote); $state['nextEmote'] = $now + $this->intervals['emote'];}
            if($state['particle'] !== NpcEffectRegistry::NONE && $now >= $state['nextParticle']){
                $name = $state['particle'];
                // Native particles are reusable. Only rainbow changes color per frame.
                $particle = $name === 'rainbow' ? NpcParticleDesign::particle($name, $now) :
                    ($this->particles[$name] ??= NpcParticleDesign::particle($name, $now, $this->particleSettings));
                NpcParticleDesign::render($npc, $name, $now, $viewers, $particle);
                $state['nextParticle'] = $now + $this->intervals['particle'];
            }
            unset($state);
        }
    }

    public function remove(string $id) : void{
        ($this->attached[$id] ?? null)?->remove();
        $entity = $this->entities[$id] ?? null;
        if($entity !== null && !$entity->isClosed()){$entity->close();}
        unset($this->entities[$id], $this->effects[$id], $this->attached[$id]);
    }

    public function shutdown() : void{
        $this->closed = true;
        foreach(array_keys($this->entities) as $id){$this->remove($id);}
    }
}
