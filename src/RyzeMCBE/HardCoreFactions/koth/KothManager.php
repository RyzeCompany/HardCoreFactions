<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\koth;

use DomainException;
use pocketmine\command\CommandSender;
use pocketmine\player\Player;
use pocketmine\world\Position;
use RyzeMCBE\HardCoreFactions\faction\FactionManager;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;
use RyzeMCBE\HardCoreFactions\storage\StateStore;

final class KothManager{
    private array $arenas;
    private array $cooldowns;
    private KothState $state;
    public function __construct(private HardCoreFactions $core, private StateStore $storage){
        $this->arenas = $storage->collection("koths");
        $events = $storage->collection("events");
        $this->cooldowns = $events["koth-start-cooldowns"] ?? [];
        $this->state = new KothState($events["koth"] ?? null);
        // Offline time is not time holding a hill, even if a player reconnects fast.
        $this->state->resetCapture(); $this->stage(); $storage->flush();
    }
    private function stage() : void{
        $events = $this->storage->collection("events");
        if($this->state->active() === null){unset($events["koth"]);}else{$events["koth"] = $this->state->active();}
        $events["koth-start-cooldowns"] = $this->cooldowns;
        $this->storage->replace("events", $events); $this->storage->replace("koths", $this->arenas);
    }
    public function display() : ?array{
        $active = $this->state->active();
        if($active===null || !isset($this->arenas[$active['arena']])){return null;}
        $uuid=$active['capturer'];$state=$this->core->getFactionManager()->state();$team=$uuid===null?null:$state->getFactionId($uuid);
        return ['name'=>$this->arenas[$active['arena']]['name'],'time'=>$this->state->remaining(time()),
            'status'=>$uuid===null?'Esperando':'Capturando','capturer'=>$uuid===null?null:($state->snapshot()['users'][$uuid]['name']??$uuid),
            'faction'=>$team===null?'':$state->info($team,time())['name']];
    }
    public static function duration(string $input) : int{
        if(preg_match('/^([1-9][0-9]{0,6})([smhd])$/D', strtolower($input), $m) !== 1){throw new DomainException("The time format you enter is invalid!");}
        $seconds = (int) $m[1] * ["s" => 1, "m" => 60, "h" => 3600, "d" => 86400][$m[2]];
        if($seconds > 31536000){throw new DomainException("Duracion demasiado grande.");}
        return $seconds;
    }
    private static function contains(array $arena, Position $p) : bool{
        return $arena["world"] === $p->getWorld()->getFolderName() && $p->x >= $arena["x1"] && $p->x <= $arena["x2"] &&
            $p->y >= $arena["y1"] && $p->y <= $arena["y2"] && $p->z >= $arena["z1"] && $p->z <= $arena["z2"];
    }
    public function execute(CommandSender $sender, array $args) : bool{
        $sub = strtolower($args[0] ?? ""); $name = $args[1] ?? ""; $id = strtolower($name);
        $op = $sender instanceof Player ? $this->core->getServer()->isOp($sender->getName()) : $sender->hasPermission("hardcorefactions.events.admin");
        try{
            if($sub === "list"){
                $sender->sendMessage($this->core->getMessages()->get($this->arenas === [] ? "koth_not_have_arenas" : "koth_list_of_arenas"));
                foreach($this->arenas as $key => $arena){$sender->sendMessage($this->core->getMessages()->get("koth_list", ["kothName" => $arena["name"],
                    "position" => $arena["x1"] . ", " . $arena["y1"] . ", " . $arena["z1"], "worldName" => $arena["world"],
                    "status" => ($this->state->active()["arena"] ?? null) === $key ? "§aRUNNING" : "§cIDLE"]));}
                return true;
            }
            if($sub === "create"){
                if(!$op || !$sender instanceof Player){throw new DomainException("You have not permissions to use this command");}
                if($name === ""){$this->core->getClaimManager()->start($sender, true, "koth"); return true;}
                if(isset($this->arenas[$id])){throw new DomainException("koth_alredy_exists");}
                $points = $this->core->getClaimManager()->finishKoth($sender); $a = $points[1]; $b = $points[2];
                $this->arenas[$id] = ["name" => $name, "world" => $a["world"], "x1" => min($a["x"], $b["x"]), "x2" => max($a["x"], $b["x"]),
                    "y1" => min($a["y"], $b["y"]), "y2" => max($a["y"], $b["y"]), "z1" => min($a["z"], $b["z"]), "z2" => max($a["z"], $b["z"])];
                $this->stage(); $this->storage->flush();
                $sender->sendMessage($this->core->getMessages()->get("koth_create_correctly", ["kothName" => $name])); return true;
            }
            if(!in_array($sub, ["delete", "start", "stop"], true)){
                $sender->sendMessage("§e/koth create [name], delete <name>, start <name> [5m], stop <name>, list"); return true;
            }
            if(!isset($this->arenas[$id])){throw new DomainException("koth_not_exists");}
            if($sub === "start"){
                if(!$sender->hasPermission("koth.start")){throw new DomainException("You have not permissions to use this command");}
                if(!$this->core->getCrateManager()->exists("KOTH")){throw new DomainException("Crea la crate KOTH antes de iniciar el evento.");}
                $uuid = $sender instanceof Player ? FactionManager::uuid($sender) : "console";
                if(!$op && ($this->cooldowns[$uuid]["until"] ?? 0) > time()){
                    throw new DomainException("You need to wait " . \RyzeMCBE\HardCoreFactions\presentation\ScoreRows::time($this->cooldowns[$uuid]["until"] - time(), true) . " to use this command again!");
                }
                $this->state->start($id, isset($args[2]) ? self::duration($args[2]) : 301);
                $this->cooldowns[$uuid] = ["until" => time() + 86400]; $this->stage();
                $this->storage->afterCommit(function() use ($name) : void{
                    if($this->core->isReady()){$this->core->getServer()->broadcastMessage($this->core->getMessages()->get("koth_was_started", ["kothName" => $name]));}
                });
            }else{
                if(!$op){throw new DomainException("You have not permissions to use this command");}
                if(($this->state->active()["arena"] ?? null) === $id){$this->state->stop();}
                elseif($sub === "stop"){throw new DomainException("koth_is_not_activated");}
                if($sub === "delete"){unset($this->arenas[$id]); $sender->sendMessage($this->core->getMessages()->get("koth_delete_correctly", ["kothName" => $name]));}
                $this->stage(); $this->storage->flush();
            }
        }catch(DomainException $e){$sender->sendMessage($this->core->getMessages()->get($e->getMessage(), ["kothName" => $name]));}
        return true;
    }
    public function tick() : void{
        $active = $this->state->active(); if($active === null){return;}
        $arena = $this->arenas[$active["arena"]] ?? null;
        if($arena === null){$this->state->stop(); $this->stage(); $this->storage->flush(); return;}
        $players = [];
        foreach($this->core->getServer()->getOnlinePlayers() as $player){
            if($player->isConnected() && $player->isAlive() && $player->isSurvival() &&
                !$this->core->getClaimManager()->isGod($player) && !$this->core->getClaimManager()->isSpawn($player->getPosition()) &&
                !$this->core->getGameplayManager()->sotw() && !$this->core->getLoggerManager()->isPending($player) &&
                !$this->core->getDeliveryManager()->pending($player) && self::contains($arena, $player->getPosition()) &&
                $this->core->getCombatManager()->pvpRemaining($player) === 0){$players[FactionManager::uuid($player)] = $player;}
        }
        $result = $this->state->step(array_keys($players), time());
        $this->stage();
        if(isset($result["winner"])){
            $winner = $players[$result["winner"]];
            $this->core->getFactionManager()->state()->addPoints($result["winner"], 5, true);
            $this->core->getFactionManager()->flush(false);
            $keys = $this->core->getCrateManager()->key("KOTH", random_int(1, 3));
            $this->core->getDeliveryManager()->queue($result["winner"], [$keys]);
            $this->storage->afterCommit(function() use ($arena, $winner) : void{
                if($this->core->isReady()){$this->core->getServer()->broadcastMessage($this->core->getMessages()->get("koth_is_captured", ["kothName" => $arena["name"], "playerName" => $winner->getName()]));}
            });
        }else{
            $this->storage->flush();
            if(isset($result["capturer"])){$this->core->getServer()->broadcastMessage($this->core->getMessages()->get("koth_is_capturing",
                ["kothName" => $arena["name"], "playerName" => $players[$result["capturer"]]->getName()]));}
        }
    }
}
