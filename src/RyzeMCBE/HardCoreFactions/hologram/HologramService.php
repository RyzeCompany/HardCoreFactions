<?php
declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\hologram;

use Closure;
use InvalidArgumentException;
use LogicException;
use pocketmine\entity\Entity;
use pocketmine\event\Listener;
use pocketmine\event\entity\EntityTeleportEvent;
use pocketmine\event\player\PlayerPostChunkSendEvent;
use pocketmine\event\player\PlayerQuitEvent;
use pocketmine\player\Player;
use pocketmine\Server;
use pocketmine\world\Position;

/** Shared lifecycle for fixed and entity-attached holograms; owns no gameplay data. */
final class HologramService implements Listener{
    public const API_VERSION = 1;
    /** @var array<string, Hologram> */
    private array $holograms = [];
    private bool $closed = false;
    public function __construct(private Server $server, private ?Closure $active = null){}
    public function getServer() : Server{return $this->server;}
    public function isActive() : bool{return !$this->closed && ($this->active === null || ($this->active)());}
    public function get(string $id) : ?Hologram{return $this->holograms[$id] ?? null;}
    private function create(string $id, Position|Closure|Entity $anchor, array $lines, float $height) : Hologram{
        if($this->closed){throw new LogicException('Hologram service is shut down.');}
        if($id === '' || isset($this->holograms[$id])){throw new InvalidArgumentException('Empty or duplicate hologram ID: ' . $id);}
        $hologram = new Hologram($this, $id, $anchor, $lines);
        $hologram->setHeight($height);
        return $this->holograms[$id] = $hologram;
    }
    /** @param Position|Closure(): ?Position $position A provider may return null until its world is loaded. */
    public function createAt(string $id, Position|Closure $position, array $lines) : Hologram{return $this->create($id, $position, $lines, 0.0);}
    public function attachTo(string $id, Entity $entity, array $lines, float $height = 2.3) : Hologram{
        if($entity->isClosed()){throw new InvalidArgumentException('Cannot attach a hologram to a closed entity.');}
        return $this->create($id, $entity, $lines, $height);
    }
    /** @internal Identity check prevents a stale handle from removing its replacement. */
    public function release(Hologram $hologram) : void{
        if(($this->holograms[$hologram->getId()] ?? null) === $hologram){unset($this->holograms[$hologram->getId()]);}
    }
    /** Resolve persisted coordinates without loading a world or chunk. */
    public function resolvePosition(string $worldName, float $x, float $y, float $z) : ?Position{
        $world = $this->server->getWorldManager()->getWorldByName($worldName);
        return $world === null ? null : new Position($x, $y, $z, $world);
    }
    public function syncVisibility() : void{foreach($this->holograms as $hologram){$hologram->sync();}}
    public function tick() : void{foreach($this->holograms as $hologram){$hologram->refresh();}}
    public function onChunk(PlayerPostChunkSendEvent $event) : void{
        foreach($this->holograms as $hologram){
            $at = $hologram->getPosition();
            if($at !== null && $event->getPlayer()->getWorld() === $at->getWorld() &&
                ($at->getFloorX() >> 4) === $event->getChunkX() && ($at->getFloorZ() >> 4) === $event->getChunkZ()){
                $hologram->refresh($event->getPlayer(), true);
            }
        }
    }
    /** @priority MONITOR */
    public function onTeleport(EntityTeleportEvent $event) : void{
        if(!$event->isCancelled() && $event->getEntity() instanceof Player){
            foreach($this->holograms as $hologram){$hologram->hide($event->getEntity());}
        }
    }
    public function onQuit(PlayerQuitEvent $event) : void{
        foreach($this->holograms as $hologram){$hologram->hide($event->getPlayer(), true);}
    }
    public function shutdown() : void{
        foreach($this->holograms as $hologram){$hologram->remove();}
        $this->closed = true;
    }
}
