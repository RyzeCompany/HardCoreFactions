<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\conquest;

use DomainException;
use pocketmine\command\CommandSender;
use pocketmine\player\Player;
use pocketmine\utils\Config;
use pocketmine\world\Position;
use RyzeMCBE\HardCoreFactions\claim\ClaimGeometry;
use RyzeMCBE\HardCoreFactions\faction\FactionManager;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;
use RyzeMCBE\HardCoreFactions\item\ItemCodec;
use RyzeMCBE\HardCoreFactions\storage\StateStore;

final class ConquestManager{
    public const LABELS = ["red" => "§cRoja", "blue" => "§9Azul", "green" => "§aVerde", "yellow" => "§eAmarilla"];
    private array $arenas;
    private array $rules;
    private ConquestState $state;

    public function applyConfiguration(array $rules) : void{$this->rules=$rules;}
    public function __construct(private HardCoreFactions $core, private StateStore $storage){
        $core->saveResource("conquest.yml");
        $this->rules = ConquestState::rules((new Config($core->getDataFolder() . "conquest.yml", Config::YAML))->getAll());
        $this->arenas = $storage->collection("conquests");
        foreach($this->arenas as $id => $arena){
            if(!is_string($id) || !is_array($arena) || !is_string($arena["name"] ?? null) || !is_array($arena["zones"] ?? null)){
                throw new \RuntimeException("Arena Conquest SQL invalida.");
            }
            foreach($arena["zones"] as $zone => $bounds){
                if(!in_array($zone, ConquestState::ZONES, true) || !is_array($bounds) ||
                    !is_string($bounds["world"] ?? null) || $bounds["world"] !== ($arena["world"] ?? null)){
                    throw new \RuntimeException("Zona Conquest SQL invalida.");
                }
                foreach(["x", "y", "z"] as $axis){
                    if(!is_int($bounds[$axis . "1"] ?? null) || !is_int($bounds[$axis . "2"] ?? null) ||
                        $bounds[$axis . "1"] > $bounds[$axis . "2"]){throw new \RuntimeException("Limites Conquest SQL invalidos.");}
                }
            }
        }
        $this->state = new ConquestState($storage->collection("events")["conquest"] ?? null);
        $this->state->resetCaptures();
        if($this->state->active() !== null && !isset($this->arenas[$this->state->active()["arena"]])){$this->state->stop();}
        $this->stage(); $storage->flush();
    }

    private function stage() : void{
        $events = $this->storage->collection("events");
        if($this->state->active() === null){unset($events["conquest"]);}else{$events["conquest"] = $this->state->active();}
        $this->storage->replace("events", $events);
        $this->storage->replace("conquests", $this->arenas);
    }
    public function renameFaction(string $oldId, string $newId, string $name) : void{
        $this->state->renameTeam($oldId, $newId, $name);
        $this->stage();
    }

    private function message(string $key, array $params = []) : string{return $this->core->getMessages()->get($key, $params);}
    private static function id(string $name) : string{
        $id = strtolower(trim($name));
        if(preg_match('/^[a-z][a-z0-9_-]{0,31}$/D', $id) !== 1){throw new DomainException("conquest_invalid_name");}
        return $id;
    }
    public static function contains(array $zone, Position $p) : bool{
        // Select blocks, including their full X/Z footprint and the top surface where players stand.
        return $zone["world"] === $p->getWorld()->getFolderName() &&
            $p->getFloorX() >= $zone["x1"] && $p->getFloorX() <= $zone["x2"] &&
            $p->getFloorY() >= $zone["y1"] && $p->getFloorY() <= $zone["y2"] + 1 &&
            $p->getFloorZ() >= $zone["z1"] && $p->getFloorZ() <= $zone["z2"];
    }
    private function teams() : array{
        $state = $this->core->getFactionManager()->state(); $teams = [];
        foreach($state->factions() as $id){
            $faction = $state->info($id, time());
            $teams[$id] = ["token" => $state->identity($id), "name" => $faction["name"], "leader" => $faction["leader"]];
        }
        return $teams;
    }
    private function eligible(Player $player) : bool{
        return $player->isConnected() && $player->isAlive() && $player->isSurvival() &&
            !$this->core->getClaimManager()->isGod($player) && !$this->core->getClaimManager()->isSpawn($player->getPosition()) &&
            !$this->core->getLoggerManager()->isPending($player) && !$this->core->getDeliveryManager()->pending($player) &&
            $this->core->getCombatManager()->pvpRemaining($player) === 0 && !$this->core->getGameplayManager()->sotw();
    }
    public function execute(CommandSender $sender, array $args) : bool{
        $sub = strtolower($args[0] ?? "status"); $name = $args[1] ?? "";
        try{
            $counts = ["list" => 1, "status" => 1, "create" => 2, "delete" => 2, "setzone" => 3, "start" => 2, "stop" => 1];
            if(!isset($counts[$sub]) || ($args !== [] && count($args) !== $counts[$sub])){throw new DomainException("conquest_usage");}
            if($sub === "list"){
                $sender->sendMessage($this->message("conquest_list"));
                foreach($this->arenas as $id => $arena){$sender->sendMessage($this->message("conquest_list_entry", ["arena" => $arena["name"],
                    "zones" => count($arena["zones"]), "status" => ($this->state->active()["arena"] ?? null) === $id ? "RUNNING" : "IDLE"]));}
                return true;
            }
            if($sub === "status"){
                $display = $this->display();
                if($display === null){
                    $last = $this->storage->collection("events")["conquest-last-result"] ?? null;
                    $sender->sendMessage($this->message($last === null ? "conquest_not_running" : "conquest_last_winner",
                        $last === null ? [] : ["arena" => $last["arena"], "faction" => $last["faction"]]));
                    return true;
                }
                $sender->sendMessage($this->message("conquest_status", ["arena" => $display["name"], "target" => $display["target"]]));
                foreach(array_slice($display["scores"], 0, 5) as $score){$sender->sendMessage($this->message("conquest_score", ["faction" => $score["name"], "points" => $score["points"]]));}
                foreach($display["zones"] as $zone){$sender->sendMessage($this->message("conquest_zone", $zone));}
                return true;
            }
            $admin = $sender instanceof Player ? $this->core->getServer()->isOp($sender->getName()) : $sender->hasPermission("hardcorefactions.events.admin");
            if(!$admin){throw new DomainException("You have not permissions to use this command");}
            if($sub === "stop"){
                if($this->state->active() === null){throw new DomainException("conquest_not_running");}
                $this->state->stop(); $this->stage();
                $this->storage->afterCommit(function() : void{if($this->core->isReady()){$this->core->getServer()->broadcastMessage($this->message("conquest_stopped"));}});
                return true;
            }
            $id = self::id($name);
            if($sub === "create"){
                if(isset($this->arenas[$id])){throw new DomainException("conquest_already_exists");}
                $this->arenas[$id] = ["name" => trim($name), "world" => null, "zones" => []];
                $this->stage(); $this->storage->flush();
                $sender->sendMessage($this->message("conquest_created", ["arena" => $name])); return true;
            }
            $arena = $this->arenas[$id] ?? null;
            if($arena === null){throw new DomainException("conquest_not_exists");}
            if($sub === "setzone" || $sub === "delete"){
                if(($this->state->active()["arena"] ?? null) === $id){throw new DomainException("conquest_edit_running");}
                if($sub === "delete"){
                    unset($this->arenas[$id]); $this->stage(); $this->storage->flush();
                    $sender->sendMessage($this->message("conquest_deleted", ["arena" => $arena["name"]])); return true;
                }
                if(!$sender instanceof Player){throw new DomainException("Este comando requiere un jugador.");}
                $zone = strtolower($args[2]);
                if(!in_array($zone, ConquestState::ZONES, true)){throw new DomainException("conquest_invalid_zone");}
                $claims = $this->core->getClaimManager();
                if(!$claims->active($sender)){
                    $claims->start($sender, true, "conquest");
                    $sender->sendMessage($this->message("conquest_select", ["arena" => $arena["name"], "zone" => $zone])); return true;
                }
                $points = $claims->eventPoints($sender, "conquest"); $a = $points[1]; $b = $points[2];
                $bounds = ClaimGeometry::rectangle($a, $b) + ["y1" => min($a["y"], $b["y"]), "y2" => max($a["y"], $b["y"])];
                foreach($arena["zones"] as $other => $existing){
                    if($other === $zone){continue;}
                    if($existing["world"] !== $bounds["world"]){throw new DomainException("conquest_same_world");}
                    if(ClaimGeometry::overlaps($bounds, $existing)){throw new DomainException("conquest_zone_overlap");}
                }
                $claims->finishEventSelection($sender, "conquest");
                $this->arenas[$id]["world"] = $bounds["world"]; $this->arenas[$id]["zones"][$zone] = $bounds;
                $this->stage(); $this->storage->flush();
                $sender->sendMessage($this->message("conquest_zone_saved", ["arena" => $arena["name"], "zone" => self::LABELS[$zone]])); return true;
            }
            if(count($arena["zones"]) !== 4){throw new DomainException("conquest_missing_zones");}
            if($this->core->getGameplayManager()->sotw()){throw new DomainException("conquest_sotw");}
            $prizes = [];
            if($this->rules["winner-keys"] > 0){
                if(!$this->core->getCrateManager()->exists($this->rules["winner-crate"])){throw new DomainException("conquest_missing_crate");}
                $prizes = ItemCodec::encodeAll([$this->core->getCrateManager()->key($this->rules["winner-crate"], $this->rules["winner-keys"], "Conquest")]);
            }
            $this->state->start($id, $this->rules, $prizes); $this->stage();
            $this->storage->afterCommit(function() use ($arena) : void{
                if($this->core->isReady()){$this->core->getServer()->broadcastMessage($this->message("conquest_started", ["arena" => $arena["name"], "target" => $this->rules["points-to-win"]]));}
            });
        }catch(DomainException $e){$sender->sendMessage($this->message($e->getMessage()));}
        return true;
    }

    public function display() : ?array{
        $active = $this->state->active();
        if($active === null){return null;}
        $arena = $this->arenas[$active["arena"]] ?? null;
        if($arena === null){return null;}
        $scores = $active["scores"];
        uasort($scores, static fn(array $a, array $b) : int => ($b["points"] <=> $a["points"]) ?: strcasecmp($a["name"], $b["name"]));
        $zones = [];
        foreach(ConquestState::ZONES as $zone){
            $capture = $active["captures"][$zone];
            $zones[$zone] = ["zone" => self::LABELS[$zone], "faction" => $capture === null ? "Libre" : ($active["scores"][$capture["team"]]["name"] ?? "Libre"),
                "time" => $this->state->remaining($zone, time())];
        }
        return ["name" => $arena["name"], "target" => $active["rules"]["points-to-win"], "scores" => $scores, "zones" => $zones];
    }
    public function release(string $uuid) : void{
        if($this->state->release($uuid)){$this->stage(); $this->storage->flush();}
    }
    public function moved(Player $player, Position $to) : void{
        $active = $this->state->active(); if($active === null){return;}
        $uuid = FactionManager::uuid($player); $factions = $this->core->getFactionManager()->state();
        foreach($active["captures"] as $zone => $capture){
            if(($capture["player"] ?? null) !== $uuid){continue;}
            if(!$this->eligible($player) || $factions->getFactionId($uuid) !== $capture["team"] ||
                $factions->identity($capture["team"]) !== $capture["token"] || !self::contains($this->arenas[$active["arena"]]["zones"][$zone], $to)){
                $this->release($uuid); return;
            }
        }
    }
    /** Called once by StatsManager for both authenticated player and logger deaths. */
    public function death(string $uuid) : void{
        if($this->state->active() === null){return;}
        $this->state->release($uuid);
        $factions = $this->core->getFactionManager()->state(); $team = $factions->getFactionId($uuid);
        $loss = $team === null ? 0 : $this->state->penalize($team, $factions->identity($team));
        $this->stage();
        if($loss > 0){
            $name = $factions->info($team, time())["name"];
            $message = $this->message("conquest_death", ["faction" => $name, "points" => $loss]);
            // Logger death, faction changes, stats and event changes share the caller's transaction.
            $this->storage->afterCommit(function() use ($message) : void{
                if($this->core->isReady()){$this->core->getServer()->broadcastMessage($message);}
            }, enqueue: false);
        }
    }
    public function tick() : void{
        $active = $this->state->active(); if($active === null){return;}
        $arena = $this->arenas[$active["arena"]] ?? null;
        if($arena === null || count($arena["zones"]) !== 4){$this->state->stop(); $this->stage(); $this->storage->flush(); return;}
        $eligible = array_fill_keys(ConquestState::ZONES, []); $teams = $this->teams();
        foreach($this->core->getServer()->getOnlinePlayers() as $player){
            if(!$this->eligible($player)){continue;}
            $uuid = FactionManager::uuid($player); $team = $this->core->getFactionManager()->state()->getFactionId($uuid);
            if($team === null){continue;}
            foreach($arena["zones"] as $zone => $bounds){if(self::contains($bounds, $player->getPosition())){$eligible[$zone][$uuid] = $team;}}
        }
        $result = $this->state->step($eligible, $teams, time()); $this->stage();
        if(isset($result["winner"])){
            $won = $result["winner"]; $team = $teams[$won["winner"]]; $factions = $this->core->getFactionManager()->state();
            $credit = $won["rules"]["winner-faction-points"]; $current = (int) ($factions->info($won["winner"], time())["points"] ?? 0);
            if($current > PHP_INT_MAX - $credit){$credit = PHP_INT_MAX - $current;}
            if($credit > 0){$factions->addPoints($team["leader"], $credit);}
            $events = $this->storage->collection("events");
            $events["conquest-last-result"] = ["run" => $won["run"], "arena" => $arena["name"], "faction" => $team["name"], "finished" => $won["finished"], "scores" => $won["scores"]];
            $this->storage->replace("events", $events); $this->core->getFactionManager()->flush(false);
            if(($won["prizes"] ?? []) !== []){$this->core->getDeliveryManager()->queue($team["leader"], ItemCodec::decodeAll($won["prizes"]), enqueue: false);}
            $this->storage->afterCommit(function() use ($arena, $team) : void{
                if($this->core->isReady()){$this->core->getServer()->broadcastMessage($this->message("conquest_won", ["arena" => $arena["name"], "faction" => $team["name"]]));}
            });
            if(($won["prizes"] ?? []) !== []){$this->core->getDeliveryManager()->commitPending();}
            return;
        }
        $this->core->getFactionManager()->flush(false);
        $announcements = [];
        foreach($result["changes"] ?? [] as $zone => $capture){
            $announcements[] = $this->message("conquest_capturing", ["zone" => self::LABELS[$zone], "faction" => $teams[$capture["team"]]["name"]]);
        }
        if($announcements !== []){
            $this->storage->afterCommit(function() use ($announcements) : void{
                if($this->core->isReady()){
                    foreach($announcements as $message){$this->core->getServer()->broadcastMessage($message);}
                }
            }, enqueue: false);
        }
        $this->storage->flush();
    }
    public function shutdown() : void{$this->state->resetCaptures(); $this->stage(); $this->storage->flush();}
}
