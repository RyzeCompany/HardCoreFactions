<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\gameplay;

use DomainException;
use pocketmine\command\CommandSender;
use pocketmine\entity\projectile\EnderPearl;
use pocketmine\event\Listener;
use pocketmine\event\entity\EntityCombustEvent;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\event\entity\EntityTeleportEvent;
use pocketmine\event\entity\ProjectileLaunchEvent;
use pocketmine\event\player\PlayerDeathEvent;
use pocketmine\event\player\PlayerLoginEvent;
use pocketmine\event\player\PlayerItemConsumeEvent;
use pocketmine\event\player\PlayerMoveEvent;
use pocketmine\event\player\PlayerQuitEvent;
use pocketmine\item\VanillaItems;
use pocketmine\math\Vector3;
use pocketmine\player\GameMode;
use pocketmine\player\Player;
use pocketmine\utils\Config;
use pocketmine\world\Position;
use RyzeMCBE\HardCoreFactions\faction\FactionManager;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;
use RyzeMCBE\HardCoreFactions\koth\KothManager;
use RyzeMCBE\HardCoreFactions\player\HcfPlayer;
use RyzeMCBE\HardCoreFactions\presentation\ScoreRows;
use RyzeMCBE\HardCoreFactions\storage\StateStore;

final class GameplayManager implements Listener{
    private array $teleports = [];
    private array $hidden = [];
    private array $settings;
    private array $pendingEotwStops = [];
    public function applyConfiguration(array $settings) : void{$this->settings=$settings;}
    public function __construct(private HardCoreFactions $core, private StateStore $storage){
        $core->saveResource("gameplay.yml");
        $this->settings = (new Config($core->getDataFolder() . "gameplay.yml", Config::YAML))->getAll();
    }
    private function events() : array{return $this->storage->isReady() ? $this->storage->collection("events") : [];}
    private function put(string $key, array $data) : void{
        $events = $this->events(); if($data === []){unset($events[$key]);}else{$events[$key] = $data;}
        $this->storage->replace("events", $events); $this->storage->flush();
    }
    public function eventRemaining(string $name) : int{return max(0, (int) ($this->events()[$name]["until"] ?? 0) - time());}
    public function sotw() : bool{return $this->eventRemaining("sotw") > 0;}
    public function cooldown(Player $player, string $name) : int{
        return max(0, (int) ($this->events()["item-cooldowns"][FactionManager::uuid($player)][$name] ?? 0) - time());
    }
    public function setCooldown(Player $player, string $name, int $seconds) : void{
        if(!$this->storage->isReady()){return;}
        $records = $this->events()["item-cooldowns"] ?? [];
        $records[FactionManager::uuid($player)][$name] = time() + $seconds; $this->put("item-cooldowns", $records);
    }
    public function execute(CommandSender $sender, string $name, array $args) : bool{
        try{
            if($sender instanceof Player ? !$this->core->getServer()->isOp($sender->getName()) : !$sender->hasPermission("hardcorefactions.events.admin")){
                throw new DomainException("You have not permissions to use this command");
            }
            $action = strtolower($args[0] ?? "");
            if($action === "on" && count($args) === 2){
                if($this->eventRemaining($name) > 0){throw new DomainException("event_already_started");}
                $seconds = KothManager::duration($args[1]);
                if($name === "keyall"){
                    $this->keyallItems();
                }
                $this->put($name, ["until" => time() + $seconds] + ($name === "eotw" ? ["run" => bin2hex(random_bytes(16))] : []));
                $sender->sendMessage($this->core->getMessages()->get("event_started", ["event" => strtoupper($name), "time" => ScoreRows::time($seconds, true)]));
            }elseif($action === "off" && count($args) === 1){
                if($this->eventRemaining($name) === 0){throw new DomainException("event_not_started");}
                $run = $name === "eotw" ? $this->eotwRun() : null;
                if($run !== null){$this->pendingEotwStops[$run] = true;}
                $this->put($name, []);
                if($run !== null){$this->storage->afterCommit(function() use ($run) : void{unset($this->pendingEotwStops[$run]); $this->reconcileEotwPlayers();});}
                $sender->sendMessage($this->core->getMessages()->get("event_stopped", ["event" => strtoupper($name)]));
            }else{throw new DomainException("Use: /" . $name . " on <5m|1h> / " . $name . " off");}
        }catch(DomainException $e){$sender->sendMessage($this->core->getMessages()->get($e->getMessage()));}
        return true;
    }
    private function keyallItems() : array{
        $items = [];
        foreach($this->settings["keyall-rewards"] ?? [] as $crate => $raw){
            $amount = \RyzeMCBE\HardCoreFactions\faction\FactionState::amount((string) $raw);
            if($amount > 2304){throw new DomainException("KeyAll admite hasta 2304 llaves por crate.");}
            for($left = $amount; $left > 0; $left -= 64){$items[] = $this->core->getCrateManager()->key((string) $crate, min(64, $left));}
        }
        return $items;
    }
    public function request(Player $player, string $kind) : void{
        $uuid = FactionManager::uuid($player); $combat = $this->core->getCombatManager();
        if(isset($this->teleports[$uuid])){throw new DomainException("player_is_in_teleport_time");}
        if($combat->tagRemaining($player) > 0){throw new DomainException("player_is_in_combatTag");}
        $spawn = $this->core->getClaimManager()->isSpawn($player->getPosition());
        $position = $player->getPosition(); $destination = null; $faction = null;
        if($kind === "home"){
            $state = $this->core->getFactionManager()->state(); $faction = $state->getFactionId($uuid);
            if($faction === null){throw new DomainException("sender_not_in_faction");}
            $home = $state->info($faction, time())["home"] ?? null;
            if($home === null){throw new DomainException("faction_home_not_exists");}
            if($combat->pvpRemaining($player) > 0){throw new DomainException("player_not_execute_command_with_invincibility");}
            $destination = $home;
            if($spawn){$this->teleport($player, $destination); return;}
        }elseif($spawn){return;}
        $seconds = max(1, (int) ($this->settings[$kind . "-seconds"] ?? ($kind === "home" ? 25 : 35)));
        $this->teleports[$uuid] = ["kind" => $kind, "until" => time() + $seconds, "origin" => clone $position, "destination" => $destination, "faction" => $faction];
        $player->sendMessage($this->core->getMessages()->get("sender_got_to_" . $kind, ["time" => $seconds]));
    }
    private function teleport(Player $player, array $destination) : void{
        $worlds = $this->core->getServer()->getWorldManager(); $worlds->loadWorld($destination["world"]);
        $world = $worlds->getWorldByName($destination["world"]);
        if($world === null){throw new DomainException("El mundo de destino no esta disponible.");}
        if(!$player->teleport(new Position($destination["x"], $destination["y"], $destination["z"], $world))){throw new DomainException("Teletransporte cancelado.");}
    }
    /** A queued faction home teleport remains valid after a rename. */
    public function renameFaction(string $oldId, string $newId) : void{
        if($oldId === $newId){return;}
        foreach($this->teleports as &$teleport){
            if(($teleport["faction"] ?? null) === $oldId){$teleport["faction"] = $newId;}
        }
        unset($teleport);
    }

    public function teleportRemaining(Player $player, string $kind) : int{
        $record = $this->teleports[FactionManager::uuid($player)] ?? null;
        return ($record["kind"] ?? null) === $kind ? max(0, $record["until"] - time()) : 0;
    }
    public function cancel(Player $player) : void{
        $uuid = FactionManager::uuid($player);
        if(isset($this->teleports[$uuid])){unset($this->teleports[$uuid]); $player->sendMessage($this->core->getMessages()->get("player_move_in_teleport_time"));}
    }
    public function tick() : void{
        $this->reconcileEotwPlayers();
        if(!$this->core->isReady()){return;}
        $this->visibility();
        foreach($this->core->getServer()->getOnlinePlayers() as $player){
            $uuid = FactionManager::uuid($player); $record = $this->teleports[$uuid] ?? null;
            if($record === null){continue;}
            if(!$player->isAlive() || !$player->isConnected() || $this->core->getCombatManager()->tagRemaining($player) > 0){$this->cancel($player); continue;}
            if($record["until"] > time()){continue;}
            unset($this->teleports[$uuid]);
            try{
                if($record["kind"] === "home"){
                    $state = $this->core->getFactionManager()->state();
                    if($state->getFactionId($uuid) !== $record["faction"] || ($state->info($record["faction"], time())["home"] ?? null) !== $record["destination"]){throw new DomainException("El home de tu faccion cambio.");}
                    if($this->core->getCombatManager()->pvpRemaining($player) > 0){throw new DomainException("player_not_execute_command_with_invincibility");}
                    $this->teleport($player, $record["destination"]);
                }else{
                    // Offset +20/+20 at Y75, resolving a safe floor to avoid embedding the player in terrain.
                    $p = $player->getPosition(); $target = $p->getWorld()->getSafeSpawn(new Vector3($p->x + 20, 75, $p->z + 20));
                    $player->teleport($target);
                }
            }catch(DomainException $e){$player->sendMessage($this->core->getMessages()->get($e->getMessage()));}
        }
        foreach(["sotw", "eotw", "keyall"] as $name){
            $event = $this->events()[$name] ?? null; if($event === null){continue;}
            if($this->eventRemaining($name) === 0){
                if($name === "keyall"){
                    $rewards = [];
                    try{$rewards = $this->keyallItems();}
                    catch(DomainException $e){$this->core->getLogger()->warning("KeyAll cancelado: " . $e->getMessage()); $rewards = [];}
                    // Remove the event and stage every delivery in the same SQL revision.
                    $events = $this->events(); unset($events[$name]); $this->storage->replace("events", $events);
                    if($rewards !== []){
                        foreach($this->core->getServer()->getOnlinePlayers() as $p){$this->core->getDeliveryManager()->queue(FactionManager::uuid($p), $rewards, enqueue: false);}
                        $this->core->getDeliveryManager()->commitPending();
                    }
                    $this->storage->flush();
                }else{$this->put($name, []);}
                $this->core->getServer()->broadcastMessage($this->core->getMessages()->get("event_ended", ["event" => strtoupper($name)]));
            }elseif($name === "keyall" && empty($event["warned"]) && $this->eventRemaining($name) <= 30){
                $event["warned"] = true; $this->put($name, $event);
                $this->core->getServer()->broadcastMessage($this->core->getMessages()->get("keyall_warning"));
            }
        }
    }
    private function visibility() : void{
        $players = $this->core->getServer()->getOnlinePlayers(); $sotw = $this->sotw();
        foreach($players as $viewer){foreach($players as $target){
            if($viewer === $target){continue;}
            $key = FactionManager::uuid($viewer) . ":" . FactionManager::uuid($target);
            $hide = $sotw && ($this->core->getClaimManager()->isSpawn($viewer->getPosition()) || $this->core->getClaimManager()->isSpawn($target->getPosition())) && !$this->core->getFactionManager()->sameFaction($viewer, $target);
            if($hide && $viewer->canSee($target)){$viewer->hidePlayer($target); $this->hidden[$key] = [$viewer, $target];}
            elseif(!$hide && isset($this->hidden[$key])){$viewer->showPlayer($target); unset($this->hidden[$key]);}
        }}
        foreach($this->hidden as $key => [$viewer,$target]){if(!$viewer->isConnected() || !$target->isConnected()){unset($this->hidden[$key]);}}
    }
    public function shutdown() : void{
        foreach($this->hidden as [$viewer,$target]){if($viewer->isConnected() && $target->isConnected()){$viewer->showPlayer($target);}}
        $this->hidden = []; $this->teleports = [];
    }
    /** @priority HIGHEST */
    public function onDamage(EntityDamageEvent $event) : void{if(!$this->core->isReady() || $this->sotw()){$event->cancel();}}
    /** @priority HIGHEST */
    public function onFire(EntityCombustEvent $event) : void{if(!$this->core->isReady() || $this->sotw()){$event->cancel();}}
    /** @priority MONITOR */
    public function onHurt(EntityDamageEvent $event) : void{if(!$event->isCancelled() && $event->getEntity() instanceof Player){$this->cancel($event->getEntity());}}
    /** @priority MONITOR */
    public function onMove(PlayerMoveEvent $event) : void{
        if(!$event->isCancelled() && $event->getFrom()->distanceSquared($event->getTo()) > 0.0001){$this->cancel($event->getPlayer());}
    }
    /** @priority MONITOR */
    public function onTeleport(EntityTeleportEvent $event) : void{if(!$event->isCancelled() && $event->getEntity() instanceof Player){$this->cancel($event->getEntity());}}
    public function onQuit(PlayerQuitEvent $event) : void{unset($this->teleports[FactionManager::uuid($event->getPlayer())]);}
    private function eotwRun() : ?string{
        if($this->eventRemaining("eotw") === 0){return null;}
        $event = $this->events()["eotw"];
        return $event["run"] ?? "legacy:" . $event["until"];
    }
    private function reconcileEotwPlayers() : void{
        if(!$this->core->isReady()){return;}
        foreach($this->core->getServer()->getOnlinePlayers() as $player){
            if($player->isConnected()){$this->reconcileEotw($player);}
            if(!$this->core->isReady()){return;}
        }
    }
    private function reconcileEotw(Player $player) : void{
        if(!$player instanceof HcfPlayer || $this->core->isStaff($player) || ($receipt = $player->eotwReceipt()) === null){return;}
        // An administrator's later mode change takes precedence over the event.
        if($player->getGamemode() !== GameMode::SPECTATOR){$player->setEotwReceipt(null); return;}
        if(isset($this->pendingEotwStops[$receipt["run"]])){return;}
        if($receipt["run"] === $this->eotwRun()){return;}
        $previous = match($receipt["previous"]){
            "CREATIVE" => GameMode::CREATIVE, "ADVENTURE" => GameMode::ADVENTURE, default => GameMode::SURVIVAL
        };
        if($player->setGamemode($previous)){
            $player->setEotwReceipt(null);
            try{$player->saveConfirmed();}catch(\Throwable $e){$this->storage->fail($e);}
        }
    }
    /** @priority HIGHEST */
    public function onLogin(PlayerLoginEvent $event) : void{
        if(!$this->core->isReady() || $event->isCancelled()){return;}
        $this->reconcileEotw($event->getPlayer());
        if(!$this->core->isReady()){$event->setKickMessage("§cNo se pudo confirmar tu estado HCF."); $event->cancel();}
    }
    public function onDeath(PlayerDeathEvent $event) : void{
        $player = $event->getPlayer(); $this->cancel($player);
        if(!$this->core->isReady() || !$player instanceof HcfPlayer || $player->getGamemode() === GameMode::SPECTATOR || ($run = $this->eotwRun()) === null){return;}
        $old = $player->eotwReceipt();
        $player->setEotwReceipt(["run" => $run, "previous" => $player->getGamemode()->name]);
        if(!$player->setGamemode(GameMode::SPECTATOR)){$player->setEotwReceipt($old);}
    }
    /** @priority HIGHEST */
    public function onLaunch(ProjectileLaunchEvent $event) : void{
        if(!$this->core->isReady()){$event->cancel(); return;}
        $entity = $event->getEntity(); $p = $entity->getOwningEntity();
        if($entity instanceof EnderPearl && $p instanceof Player && $this->cooldown($p, "EnderPearl") > 0){
            $event->cancel(); $p->sendTip($this->core->getMessages()->get("enderpearl_cooldown", ["time" => ScoreRows::time($this->cooldown($p, "EnderPearl"))]));
        }
    }
    /** @priority MONITOR */
    public function onLaunched(ProjectileLaunchEvent $event) : void{
        $entity = $event->getEntity(); $p = $entity->getOwningEntity();
        if(!$event->isCancelled() && $entity instanceof EnderPearl && $p instanceof Player){$this->setCooldown($p, "EnderPearl", (int) ($this->settings["ender-pearl-seconds"] ?? 15));}
    }
    private function apple(PlayerItemConsumeEvent $event) : ?string{
        $id = $event->getItem()->getTypeId();
        return $id === VanillaItems::ENCHANTED_GOLDEN_APPLE()->getTypeId() ? "Gapple" : ($id === VanillaItems::GOLDEN_APPLE()->getTypeId() ? "Apple" : null);
    }
    /** @priority HIGHEST */
    public function onEat(PlayerItemConsumeEvent $event) : void{
        if(!$this->core->isReady()){$event->cancel(); return;}
        $kind = $this->apple($event); $p = $event->getPlayer();
        if($kind !== null && $this->cooldown($p, $kind) > 0){$event->cancel(); $p->sendTip($this->core->getMessages()->get("apple_cooldown", ["time" => ScoreRows::time($this->cooldown($p, $kind), true)]));}
    }
    /** @priority MONITOR */
    public function onEaten(PlayerItemConsumeEvent $event) : void{
        if($this->core->isReady() && !$event->isCancelled() && ($kind = $this->apple($event)) !== null){
            $seconds = (int) ($this->settings[$kind === "Gapple" ? "enchanted-apple-seconds" : "golden-apple-seconds"] ?? ($kind === "Gapple" ? 3600 : 30));
            if($kind === "Apple" && $this->core->getCustomEnchantmentManager()->hasHelmet($event->getPlayer(), "gappler")){$seconds = min($seconds, 20);}
            $this->setCooldown($event->getPlayer(), $kind, $seconds);
        }
    }
}
