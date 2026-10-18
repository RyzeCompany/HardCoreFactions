<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\gameplay;

use pocketmine\block\BlockTypeIds;
use pocketmine\block\EndPortalFrame;
use pocketmine\block\tile\MonsterSpawner;
use pocketmine\event\Listener;
use pocketmine\event\block\BlockBreakEvent;
use pocketmine\event\block\BlockPlaceEvent;
use pocketmine\event\player\PlayerInteractEvent;
use pocketmine\event\player\PlayerJoinEvent;
use pocketmine\event\player\PlayerMoveEvent;
use pocketmine\event\entity\EntityTeleportEvent;
use pocketmine\item\ItemTypeIds;
use pocketmine\player\Player;
use pocketmine\scheduler\ClosureTask;
use pocketmine\utils\Config;
use pocketmine\world\Position;
use RyzeMCBE\HardCoreFactions\faction\FactionManager;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;

final class WorldRules implements Listener{
    private array $settings;
    private array $portalPending = [];
    public function __construct(private HardCoreFactions $core){$this->settings = (new Config($core->getDataFolder() . "gameplay.yml", Config::YAML))->getAll();}
    private function inside(Position $p) : bool{
        $limit = (int) ($this->settings["border-limit"] ?? 1200);
        return $limit <= 0 || (abs($p->getFloorX()) <= $limit && abs($p->getFloorZ()) <= $limit);
    }
    /** @priority HIGHEST */
    public function onMove(PlayerMoveEvent $event) : void{if(!$this->inside($event->getTo()) && ($this->inside($event->getFrom()) || max(abs($event->getTo()->x),abs($event->getTo()->z)) >= max(abs($event->getFrom()->x),abs($event->getFrom()->z)))){$event->cancel(); $event->getPlayer()->sendTip("§cWorld border");}}
    /** @priority HIGHEST */
    public function onTeleport(EntityTeleportEvent $event) : void{if($event->getEntity() instanceof Player && !$this->inside($event->getTo())){$event->cancel();}}
    /** @priority MONITOR */
    public function onMoved(PlayerMoveEvent $event) : void{
        if(!$this->core->isReady() || $event->isCancelled() || !($this->settings["portal-frames-transfer"] ?? true)){return;}
        $p = $event->getPlayer(); $pos = $event->getTo();
        $block = $pos->getWorld()->getBlock($pos);
        // Real EndPortal blocks travel through RyzeMP's native dimension system.
        // HCF's optional extra transfer applies only to standing on a frame.
        if(!$block instanceof EndPortalFrame){return;}
        $uuid = FactionManager::uuid($p); if(isset($this->portalPending[$uuid])){return;}
        $this->portalPending[$uuid] = true; $origin = $p->getWorld();
        $this->core->getScheduler()->scheduleTask(new ClosureTask(function() use ($p, $uuid, $origin) : void{
            unset($this->portalPending[$uuid]);
            if(!$this->core->isReady() || !$p->isConnected() || !$p->isAlive() || $p->getWorld() !== $origin){return;}
            $manager = $this->core->getServer()->getWorldManager(); $default = $manager->getDefaultWorld();
            if($default === null){return;}
            if($origin === $default){
                $name = (string) ($this->settings["end-world"] ?? "End"); $manager->loadWorld($name); $end = $manager->getWorldByName($name);
                if($end === null){$p->sendMessage("§c" . $name . " does not exist."); return;}
                $p->teleport($end->getSafeSpawn());
            }else{
                $exit = $this->settings["end-exit"] ?? [250,68,0];
                $p->teleport(new Position((float)$exit[0], (float)$exit[1], (float)$exit[2], $default));
            }
        }));
    }
    /** @priority MONITOR */
    public function onBreak(BlockBreakEvent $event) : void{
        if(!$this->core->isReady() || $event->isCancelled() || !($this->settings["auto-pickup-block-drops"] ?? true)){return;}
        $left = [];
        foreach($event->getDrops() as $item){array_push($left, ...$event->getPlayer()->getInventory()->addItem($item));}
        $event->setDrops($left);
    }
    /** @priority HIGHEST */
    public function onInteract(PlayerInteractEvent $event) : void{
        if(!$this->core->isReady()){return;}
        if(($this->settings["block-tnt-and-flint-steel"] ?? true) && ($event->getItem()->getTypeId() === ItemTypeIds::FLINT_AND_STEEL || $event->getItem()->getBlock()->getTypeId() === BlockTypeIds::TNT)){$event->cancel();}
    }
    /** @priority MONITOR */
    public function onPlace(BlockPlaceEvent $event) : void{
        if(!$this->core->isReady() || $event->isCancelled()){return;}
        $world = $event->getPlayer()->getWorld(); $type = strtolower(trim($event->getItem()->getCustomName()));
        if($type === ""){return;}
        $type = str_starts_with($type, "minecraft:") ? $type : "minecraft:" . $type;
        foreach($event->getTransaction()->getBlocks() as [$x,$y,$z,$block]){
            if($block->getTypeId() !== BlockTypeIds::MONSTER_SPAWNER){continue;}
            $this->core->getScheduler()->scheduleTask(new ClosureTask(function() use ($world,$x,$y,$z,$type) : void{
                $tile=$world->getTileAt($x,$y,$z); if(!$tile instanceof MonsterSpawner){return;}
                $nbt=$tile->saveNBT(); $delay=max(20,min(32767,(int)($this->settings["spawner-delay-ticks"]??400)));
                $nbt->setString("EntityIdentifier",$type)->setShort("Delay",$delay)->setShort("MinSpawnDelay",$delay)->setShort("MaxSpawnDelay",$delay)->setShort("SpawnCount",1);
                $tile->readSaveData($nbt); $tile->setEntityTypeId($type);
            }));
        }
    }
}
