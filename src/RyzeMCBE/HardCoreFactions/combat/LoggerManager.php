<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\combat;

use pocketmine\command\CommandSender;
use pocketmine\entity\Location;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\player\Player;
use pocketmine\Server;
use pocketmine\world\ChunkLoader;
use pocketmine\world\Position;
use RyzeMCBE\HardCoreFactions\claim\ClaimManager;
use RyzeMCBE\HardCoreFactions\faction\FactionManager;
use RyzeMCBE\HardCoreFactions\item\ItemCodec;
use RyzeMCBE\HardCoreFactions\Messages;
use RyzeMCBE\HardCoreFactions\player\HcfPlayer;
use RyzeMCBE\HardCoreFactions\player\StatsManager;
use RyzeMCBE\HardCoreFactions\storage\StateStore;

final class LoggerManager{
    private LoggerState $state;
    private array $entities = [];
    private array $chunks = [];
    private array $logout = [];
    private array $safeExit = [];
    private array $pending = [];
    private array $pendingSpawns = [];
    private array $joined = [];
    private bool $stopping = false;

    public function applyConfiguration(array $settings) : void{$this->logoutSeconds=$settings["logout-seconds"];}
    public function __construct(private StateStore $storage, private FactionManager $factions,
        private CombatManager $combat, private ClaimManager $claims, private Server $server,
        private Messages $messages, private int $logoutSeconds = 30, private ?StatsManager $stats = null){
        if($logoutSeconds < 1){throw new \InvalidArgumentException("Logout Time invalido.");}
        $this->state = new LoggerState($storage->collection("loggers"));
    }

    private static function position(Position $p) : array{
        return ["world" => $p->getWorld()->getFolderName(), "x" => $p->x, "y" => $p->y, "z" => $p->z];
    }

    private function stage() : void{$this->storage->replace("loggers", $this->state->snapshot());}
    public function isPending(Player $player) : bool{return isset($this->pending[FactionManager::uuid($player)]);}
    public function hasJoined(Player $player) : bool{return isset($this->joined[FactionManager::uuid($player)]);}
    public function joined(Player $player) : void{$this->joined[FactionManager::uuid($player)] = true;}
    public function logoutRemaining(Player $player) : int{
        return max(0, (int) ceil(($this->logout[FactionManager::uuid($player)] ?? 0) - microtime(true)));
    }

    public function execute(CommandSender $sender, array $args) : bool{
        if(!$sender instanceof Player){$sender->sendMessage("§cEste comando requiere un jugador."); return true;}
        if($args !== []){$sender->sendMessage("§cUse: /logout"); return true;}
        $uuid = FactionManager::uuid($sender);
        if(isset($this->logout[$uuid])){$sender->sendMessage($this->messages->get("player_is_in_logout_time")); return true;}
        $this->logout[$uuid] = microtime(true) + $this->logoutSeconds;
        $sender->sendMessage($this->messages->get("sender_logout", ["time" => $this->logoutSeconds]));
        return true;
    }

    public function cancelLogout(Player $player) : void{
        $uuid = FactionManager::uuid($player);
        if(isset($this->logout[$uuid])){
            unset($this->logout[$uuid]);
            $player->sendMessage($this->messages->get("player_move_in_logout_time"));
        }
    }

    private ?\Closure $staffGuard=null;
    public function setStaffGuard(\Closure $guard) : void{$this->staffGuard=$guard;}
    public function quit(Player $player) : void{
        $uuid = FactionManager::uuid($player);
        if(!isset($this->joined[$uuid])){return;}
        unset($this->joined[$uuid]);
        $safe = isset($this->safeExit[$uuid]);
        unset($this->logout[$uuid], $this->safeExit[$uuid], $this->pending[$uuid]);
        if(($this->staffGuard!==null&&($this->staffGuard)($player)) || $this->stopping || $safe || !$player->isAlive() || $this->claims->isSpawn($player->getPosition()) ||
            ($this->state->get($uuid)["status"] ?? null) === "dead"){return;}
        $items = array_merge(array_values($player->getInventory()->getContents()), array_values($player->getArmorInventory()->getContents()),
            array_values($player->getOffHandInventory()->getContents()));
        $drops = array_values(array_filter($items, static fn($item) : bool => !ClaimManager::isTool($item)));
        $record = $this->state->create($uuid, $player->getName(), self::position($player->getPosition()), ItemCodec::encodeAll($drops), microtime(true));
        $this->pendingSpawns[$uuid] = $record["token"];
        $this->stage();
        $this->storage->afterCommit(function() use ($uuid, $record) : void{
            if(($this->pendingSpawns[$uuid] ?? null) === $record["token"]){unset($this->pendingSpawns[$uuid]);}
            if(!$this->stopping && $this->state->active($uuid, $record["token"], microtime(true))){$this->spawn($uuid);}
        });
    }

    /** Resolve before the player can interact with the world after authentication. */
    public function login(Player $player) : bool{
        $uuid = FactionManager::uuid($player); $record = $this->state->get($uuid);
        if($record === null){return true;}
        $this->closeEntity($uuid);
        if($record["status"] === "alive"){
            $this->state->retire($uuid, $record["token"]);
            $this->stage(); $this->storage->flush();
            return true;
        }
        if(!$player instanceof HcfPlayer){return false;}
        if($record["status"] === "resolved" && $player->loggerDeathReceipt() === $record["token"]){return true;}
        $this->pending[$uuid] = true;
        if($player->loggerDeathReceipt() !== $record["token"]){
            $player->getInventory()->clearAll();
            $player->getArmorInventory()->clearAll();
            $player->getOffHandInventory()->clearAll();
            $player->getCursorInventory()->clearAll();
            $player->getCraftingGrid()->clearAll();
            $player->getXpManager()->setXpAndProgressNoEvent(0, 0.0);
            $player->setHealth($player->getMaxHealth());
            $spawn = $this->server->getWorldManager()->getDefaultWorld()?->getSpawnLocation();
            if($spawn !== null){
                $this->combat->respawn($player, $spawn);
                $player->teleport($spawn);
            }
            $player->acknowledgeLoggerDeath($record["token"]);
        }
        // RyzeMP's own player save is synchronous; never edit offline NBT by name.
        // Keep the death tombstone until the cleared character was saved.
        try{$player->saveConfirmed();}
        catch(\Throwable $e){$this->storage->fail($e); return false;}
        $this->state->resolveDeath($uuid, $record["token"]);
        $this->stage();
        $this->storage->afterCommit(function() use ($uuid) : void{unset($this->pending[$uuid]);});
        $player->sendMessage("§cTu Combat Logger murio mientras estabas desconectado.");
        return true;
    }

    private function spawn(string $uuid) : void{
        $r = $this->state->get($uuid);
        if($r === null || !$this->state->active($uuid, $r["token"], microtime(true))){return;}
        if(isset($this->entities[$uuid]) || isset($this->pendingSpawns[$uuid])){return;}
        foreach($this->server->getOnlinePlayers() as $online){if(FactionManager::uuid($online) === $uuid){return;}}
        $manager = $this->server->getWorldManager(); $world = $manager->getWorldByName($r["position"]["world"]);
        if($world === null && $manager->loadWorld($r["position"]["world"])){$world = $manager->getWorldByName($r["position"]["world"]);}
        if($world === null){return;}
        $p = $r["position"]; $cx = ((int) floor($p["x"])) >> 4; $cz = ((int) floor($p["z"])) >> 4;
        $loader = new class implements ChunkLoader{};
        $world->registerChunkLoader($loader, $cx, $cz);
        $this->chunks[$uuid] = [$world, $cx, $cz, $loader];
        $entity = new CombatLoggerEntity(new Location($p["x"], $p["y"], $p["z"], $world, 0, 0), $this,
            $uuid, $r["token"], $r["name"], (float) $r["health"]);
        $this->entities[$uuid] = $entity;
        $entity->spawnToAll();
    }

    public function active(CombatLoggerEntity $entity) : bool{
        return !$this->stopping && $this->storage->isReady() &&
            $this->state->active($entity->ownerUuid, $entity->token, microtime(true));
    }

    public function checkpoint(CombatLoggerEntity $entity) : void{
        if(!$this->active($entity)){return;}
        $this->holdChunk($entity);
        $this->state->checkpoint($entity->ownerUuid, $entity->token, self::position($entity->getPosition()), $entity->getHealth());
        $this->stage(); $this->storage->flush();
    }

    private function holdChunk(CombatLoggerEntity $entity) : void{
        $uuid = $entity->ownerUuid; $p = $entity->getPosition();
        $world = $p->getWorld(); $x = $p->getFloorX() >> 4; $z = $p->getFloorZ() >> 4;
        $old = $this->chunks[$uuid] ?? null;
        if($old !== null && $old[0] === $world && $old[1] === $x && $old[2] === $z){return;}
        $loader = $old[3] ?? new class implements ChunkLoader{};
        $world->registerChunkLoader($loader, $x, $z);
        if($old !== null){$old[0]->unregisterChunkLoader($loader, $old[1], $old[2]);}
        $this->chunks[$uuid] = [$world, $x, $z, $loader];
    }

    public function protect(EntityDamageEvent $event) : void{
        $logger = $event->getEntity();
        if(!$logger instanceof CombatLoggerEntity){return;}
        if(!$this->active($logger)){$event->cancel(); return;}
        if($event instanceof EntityDamageByEntityEvent && ($attacker = $event->getDamager()) instanceof Player){
            $id = $this->factions->state()->getFactionId($logger->ownerUuid);
            if($this->combat->pvpRemaining($attacker) > 0 || $this->claims->isSpawn($attacker->getPosition()) ||
                ($id !== null && $id === $this->factions->state()->getFactionId(FactionManager::uuid($attacker)))){$event->cancel();}
        }
    }

    public function protectCombust(\pocketmine\event\entity\EntityCombustByEntityEvent $event) : void{
        $logger = $event->getEntity(); if(!$logger instanceof CombatLoggerEntity){return;}
        $source = $event->getCombuster();
        $attacker = $source instanceof \pocketmine\entity\projectile\Projectile ? $source->getOwningEntity() : $source;
        $id = $this->factions->state()->getFactionId($logger->ownerUuid);
        if(!$this->active($logger) || $this->claims->isSpawn($logger->getPosition()) ||
            ($attacker instanceof Player && ($this->combat->pvpRemaining($attacker) > 0 || $this->claims->isSpawn($attacker->getPosition()) ||
            ($id !== null && $id === $this->factions->state()->getFactionId(FactionManager::uuid($attacker)))))){$event->cancel();}
    }

    public function killed(CombatLoggerEntity $entity) : void{
        $this->state->checkpoint($entity->ownerUuid, $entity->token, self::position($entity->getPosition()), 0.0);
        $record = $this->state->die($entity->ownerUuid, $entity->token, microtime(true));
        if($record === null){return;}
        $cause = $entity->getLastDamageCause();
        if($cause instanceof EntityDamageByEntityEvent && $cause->getDamager() instanceof Player){
            $this->factions->state()->death($entity->ownerUuid, time());
        }
        $killer = $cause instanceof EntityDamageByEntityEvent && $cause->getDamager() instanceof Player ? FactionManager::uuid($cause->getDamager()) : null;
        $this->stats?->recordDeath($entity->ownerUuid, $killer, null, false, true);
        $this->stage(); $this->factions->flush(false);
        $this->storage->afterCommit(function() use ($record) : void{
            $p = $record["position"];
            $world = $this->server->getWorldManager()->getWorldByName($p["world"]);
            if($world === null){return;}
            foreach(ItemCodec::decodeAll($record["drops"]) as $item){$world->dropItem(new Position($p["x"], $p["y"], $p["z"], $world), $item);}
        });
    }

    private function closeEntity(string $uuid) : void{
        if(isset($this->entities[$uuid])){
            $entity = $this->entities[$uuid]; unset($this->entities[$uuid]);
            if(!$entity->isClosed()){$entity->close();}
        }
        if(isset($this->chunks[$uuid])){
            [$world, $x, $z, $loader] = $this->chunks[$uuid]; unset($this->chunks[$uuid]);
            $world->unregisterChunkLoader($loader, $x, $z);
        }
    }

    public function tick() : void{
        $now = microtime(true);
        foreach($this->server->getOnlinePlayers() as $player){
            $uuid = FactionManager::uuid($player);
            if(isset($this->logout[$uuid]) && $this->logout[$uuid] <= $now && $this->combat->tagRemaining($player) === 0){
                $this->safeExit[$uuid] = true; unset($this->logout[$uuid]);
                if(!$player->kick("§b[Logout] §7You have successfully logged out!")){unset($this->safeExit[$uuid]);}
            }
        }
        foreach($this->state->snapshot() as $uuid => $r){
            if($r["status"] !== "alive"){$this->closeEntity($uuid); continue;}
            if($r["expires"] <= $now){$this->state->retire($uuid, $r["token"]); $this->closeEntity($uuid); continue;}
            if(isset($this->entities[$uuid]) && $this->entities[$uuid]->isClosed()){$this->closeEntity($uuid);}
            $this->spawn($uuid);
            if(isset($this->entities[$uuid])){
                $entity = $this->entities[$uuid];
                $this->holdChunk($entity);
                $this->state->checkpoint($uuid, $entity->token, self::position($entity->getPosition()), $entity->getHealth());
            }
        }
        $this->stage(); $this->storage->flush();
    }

    public function shutdown() : void{
        $this->stopping = true;
        foreach($this->entities as $uuid => $entity){
            if(!$entity->isClosed() && $entity->isAlive()){
                $this->state->checkpoint($uuid, $entity->token, self::position($entity->getPosition()), $entity->getHealth());
            }
            $this->closeEntity($uuid);
        }
        if($this->storage->isReady()){$this->stage(); $this->storage->flush();}
    }
}
