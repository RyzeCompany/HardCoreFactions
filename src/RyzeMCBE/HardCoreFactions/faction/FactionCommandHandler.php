<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\faction;

use DomainException;
use pocketmine\command\CommandSender;
use pocketmine\player\Player;
use pocketmine\Server;
use RyzeMCBE\HardCoreFactions\claim\ClaimManager;
use RyzeMCBE\HardCoreFactions\Messages;
use RyzeMCBE\HardCoreFactions\player\StatsManager;
use RyzeMCBE\HardCoreFactions\presentation\ScoreRows;

final class FactionCommandHandler{

    public function __construct(private FactionManager $manager, private Server $server,
        private ClaimManager $claims, private Messages $messages, private ?\RyzeMCBE\HardCoreFactions\gameplay\GameplayManager $gameplay = null,
        private ?StatsManager $stats = null){}

    private function reply(CommandSender $sender, string $key, array $parameters = []) : void{
        $sender->sendMessage($this->messages->get($key, $parameters));
    }

    private function notice(string $factionId, string $key, array $parameters, ?Player $except = null) : void{
        foreach($this->server->getOnlinePlayers() as $member){
            if($member !== $except && $member->isConnected() && $this->manager->state()->getFactionId(FactionManager::uuid($member)) === $factionId){
                $this->reply($member, $key, $parameters);
            }
        }
    }

    private function findUuid(string $name) : ?string{
        return $this->manager->state()->findUuid($name);
    }

    private function information(CommandSender $sender, array $info) : void{
        $state = $this->manager->state(); $online = [];
        foreach($this->server->getOnlinePlayers() as $player){if($player->isConnected()){$online[FactionManager::uuid($player)] = true;}}
        $member = function(string $uuid) use ($state, $online) : string{
            return (isset($online[$uuid]) ? "§a" : "§7") . $state->getPlayerName($uuid) . "§e[§a" . ($this->stats?->data($uuid)["kills"] ?? 0) . "§e]";
        };
        $home = $info["home"] ?? null;
        $seconds = $info["dtr"] < $info["maxDtr"] ? max(0, (int) ($info["recoveryTo"] ?? 0) - time()) : 0;
        $sender->sendMessage($this->messages->get("faction_information", [
            "factionName" => $info["name"], "players" => count(array_intersect($info["members"], array_keys($online))),
            "maxPlayers" => count($info["members"]),
            "home" => $home === null ? $this->messages->get("faction_home_unset") : "X: " . $home["x"] . " Y: " . $home["y"] . " Z: " . $home["z"],
            "homeWorld" => $home["world"] ?? "", "leader" => $member($info["leader"]),
            "co_leader" => ($info["coLeaders"] ?? []) === [] ? $this->messages->get("faction_no_co_leader") : implode(", ", array_map($member, $info["coLeaders"])),
            "onlinePlayers" => implode(", ", array_map($member, $info["members"])), "balance" => $state->factionBalance($info["id"]),
            "points" => $info["points"] ?? 0, "kothCaptures" => $info["kothCaptures"] ?? 0,
            "timeRegen" => $seconds > 0 ? ScoreRows::time($seconds, true) : "00:00", "regenSeconds" => $seconds,
            "dtr" => ($info["raidable"] ? "§4" : ($info["dtr"] >= $info["maxDtr"] ? "§a" : "§e")) . number_format($info["dtr"], 2),
            "maxDtr" => number_format($info["maxDtr"], 2)
        ]));
    }

    public function execute(CommandSender $sender, array $args) : bool{
        $state = $this->manager->state();
        $sub = strtolower((string) array_shift($args));
        try{
            if($sub === "setbalance"){
                if(!$sender->hasPermission("faction.command.use")){throw new DomainException("You have not permissions to use this command");}
                if(count($args) !== 2){throw new DomainException("Uso: /f setbalance <faccion> <cantidad>");}
                $state->setFactionBalance($args[0], $args[1] === "0" ? 0 : FactionState::amount($args[1]));
                $this->reply($sender, "faction_admin_balance_updated");
                return true;
            }
            if(in_array($sub, ["setdtr", "setpoints", "dtrall", "freezeall", "disbandall", "forcedisband", "forceleave", "save"], true)){
                if(!$sender->hasPermission("faction.command.use")){throw new DomainException("You have not permissions to use this command");}
                if(in_array($sub, ["setdtr", "setpoints"], true)){
                    if(count($args) !== 2 || !is_numeric($args[1])){throw new DomainException("Uso: /f " . $sub . " <faccion> <valor>");}
                    if($sub === "setdtr"){$state->setDtr($args[0], (float) $args[1]);}
                    else{
                        $n = filter_var($args[1], FILTER_VALIDATE_INT);
                        if($n === false){throw new DomainException("Los puntos deben ser un entero valido.");}
                        $state->setPoints($args[0], $n);
                    }
                }elseif($sub === "forcedisband"){
                    if(count($args) !== 1){throw new DomainException("Uso: /f forcedisband <faccion>");}
                    $state->forceDisband($args[0]);
                }elseif($sub === "forceleave"){
                    $id = $this->findUuid(implode(" ", $args));
                    if($id === null){throw new DomainException("Jugador desconocido.");}
                    $state->forceLeave($id, time());
                }elseif($sub === "disbandall"){
                    foreach($state->factions() as $id){$state->forceDisband($id);}
                }elseif($sub !== "save"){$state->resetDtr($sub === "dtrall", time());}
                $this->reply($sender, "faction_admin_updated"); return true;
            }
            if($sub === "list" || $sub === "top"){
                $online = [];
                foreach($this->server->getOnlinePlayers() as $p){$id = $state->getFactionId(FactionManager::uuid($p)); if($id !== null){$online[$id] = ($online[$id] ?? 0) + 1;}}
                $rows = [];
                foreach($state->factions() as $id){$f = $state->info($id, time()); $rows[$id] = $sub === "top" ? (int) ($f["points"] ?? 0) : ($online[$id] ?? 0);}
                arsort($rows); $page = max(1, (int) ($args[0] ?? 1)); $pages = max(1, (int) ceil(count($rows) / 10));
                $page = min($page, $pages); $this->reply($sender, "faction_list_header", ["type" => $sub, "page" => $page, "pages" => $pages]);
                foreach(array_slice($rows, ($page - 1) * 10, 10, true) as $id => $value){
                    $f = $state->info($id, time()); $this->reply($sender, $sub === "top" ? "faction_top_entry" : "faction_list_entry", ["factionName" => $f["name"], "points" => $value, "online" => $value, "members" => count($f["members"]), "dtr" => number_format($f["dtr"], 2)]);
                }
                return true;
            }
            if(in_array($sub, ["info", "show", "who", "i"], true)){
                $name = trim(implode(" ", $args));
                if($name === "" && $sender instanceof Player){
                    $name = $state->getFactionId(FactionManager::uuid($sender)) ?? "";
                }
                if($name === ""){
                    throw new DomainException("Uso: /f info <faccion>");
                }
                $targetUuid = $state->findUuid($name);
                if($targetUuid !== null){$name = $state->getFactionId($targetUuid) ?? $name;}
                $info = $state->info($name, time());
                $this->information($sender, $info);
                return true;
            }
            if(!($sender instanceof Player)){
                $this->reply($sender, "command_requires_player");
                return true;
            }
            $uuid = FactionManager::uuid($sender);
            switch($sub){
                case "sethome":
                    $p = $sender->getPosition();
                    $state->setHome($uuid, ["world" => $p->getWorld()->getFolderName(), "x" => $p->getFloorX() + 0.5, "y" => $p->getFloorY(), "z" => $p->getFloorZ() + 0.5]);
                    $sender->sendMessage($this->messages->get("faction_place_home", ["playerName" => $sender->getName()]));
                    break;
                case "home":
                case "stuck":
                    if($this->gameplay === null){throw new DomainException("Teletransportes no disponibles.");}
                    $this->gameplay->request($sender, $sub); break;
                case "chat":
                case "c":
                    if($state->getFactionId($uuid) === null){throw new DomainException("sender_not_in_faction");}
                    $channel = strtolower($args[0] ?? "");
                    if(!in_array($channel, ["public", "p", "faction", "f"], true)){throw new DomainException("Use /f chat <public:faction>");}
                    $factionChat = in_array($channel, ["faction", "f"], true);
                    $this->manager->setFactionChat($sender, $factionChat);
                    $sender->sendMessage($this->messages->get("sender_change_chat", ["currentChat" => $factionChat ? "Faction" : "Public"]));
                    break;
                case "focus":
                    if(count($args) !== 1){throw new DomainException("Use /f focus <factionName>");}
                    $this->manager->focus($sender, $args[0]);
                    break;
                case "unfocus":
                    if($this->manager->focused($sender) === null){throw new DomainException("sender_did_not_focus_faction");}
                    $this->manager->focus($sender, null);
                    break;
                case "map":
                    if($args !== []){throw new DomainException("Uso: /f map");}
                    $this->claims->toggleMap($sender);
                    break;
                case "claim":
                    if($args !== []){throw new DomainException("Uso: /f claim");}
                    $this->claims->start($sender);
                    break;
                case "unclaim":
                    if($args !== []){
                        if(count($args) !== 1 || !$this->server->isOp($sender->getName())){
                            throw new DomainException("You have not permissions to use this command");
                        }
                        $state->administrativeUnclaim($args[0]);
                    }else{
                        $state->unclaim($uuid, time());
                    }
                    $sender->sendMessage($this->messages->get("faction_zone_delete_correctly"));
                    break;
                case "d":
                case "deposit":
                case "w":
                case "withdraw":
                    if(count($args) !== 1){throw new DomainException("Uso: /f " . $sub . " <cantidad|all>");}
                    $deposit = $sub === "deposit" || $sub === "d";
                    $amount = $deposit ? $state->deposit($uuid, $args[0]) : $state->withdraw($uuid, $args[0]);
                    $message = $this->messages->get($deposit ? "faction_player_deposit_money" : "faction_player_withdraw_money",
                        ["playerName" => $sender->getName(), "money" => $amount]);
                    foreach($this->server->getOnlinePlayers() as $member){
                        if($state->getFactionId(FactionManager::uuid($member)) === $state->getFactionId($uuid)){$member->sendMessage($message);}
                    }
                    break;
                case "create":
                    if(count($args) !== 1){throw new DomainException("Uso: /f create <nombre>");}
                    $name = $state->create($uuid, $args[0], time());
                    $this->reply($sender, "faction_create", ["factionName" => $state->info($name, time())["name"]]);
                    break;
                case "invite":
                    if(count($args) < 1){throw new DomainException("Uso: /f invite <jugador>");}
                    $name = implode(" ", $args);
                    $target = $this->server->getPlayerExact($name);
                    if($target === null){throw new DomainException("player_not_is_online");}
                    $this->manager->observe($target);
                    $state->invite($uuid, FactionManager::uuid($target), time());
                    $this->reply($sender, "faction_invite_sent", ["playerName" => $target->getName()]);
                    $target->sendMessage($this->messages->get("player_invite_correctly", ["factionName" => $state->info($state->getFactionId($uuid), time())["name"]]));
                    break;
                case "accept":
                case "join":
                    if(count($args) !== 1){throw new DomainException("Uso: /f accept <faccion>");}
                    $state->join($uuid, $args[0], time());
                    $this->notice($state->getFactionId($uuid), "faction_player_join_to_faction_correctly", ["playerName" => $sender->getName()], $sender);
                    $this->reply($sender, "sender_join_faction_correctly", ["factionName" => $state->info($args[0], time())["name"]]);
                    break;
                case "invites":
                    $pending = $state->pendingInvites($uuid, time());
                    $this->reply($sender, $pending === [] ? "player_has_not_pending_invitations" : "faction_invites_list", ["factions" => implode(", ", $pending)]);
                    break;
                case "deny":
                    if(count($args) !== 1){throw new DomainException("Uso: /f deny <faccion>");}
                    $state->deny($uuid, $args[0], time());
                    $this->reply($sender, "player_decline_invitation_correctly", ["factionName" => $args[0]]);
                    break;
                case "leave":
                    $oldId = $state->getFactionId($uuid);
                    if($oldId === null){throw new DomainException("sender_not_in_faction");}
                    $oldName = $state->info($oldId, time())["name"];
                    $state->leave($uuid, time());
                    $this->notice($oldId, "faction_player_leave_to_faction_correctly", ["playerName" => $sender->getName()]);
                    $this->claims->clear($sender);
                    $this->reply($sender, "sender_leave_of_faction_correctly", ["factionName" => $oldName]);
                    break;
                case "disband":
                    $oldId = $state->getFactionId($uuid);
                    if($oldId === null){throw new DomainException("sender_not_in_faction");}
                    $oldName = $state->info($oldId, time())["name"];
                    $state->disband($uuid);
                    $this->claims->clear($sender);
                    $this->reply($sender, "faction_delete_correctly", ["factionName" => $oldName]);
                    break;
                case "kick":
                case "promote":
                case "demote":
                    if(count($args) < 1){throw new DomainException("Uso: /f " . $sub . " <jugador>");}
                    $name = implode(" ", $args);
                    $targetUuid = $this->findUuid($name);
                    if($targetUuid === null){throw new DomainException("Jugador desconocido; debe conectarse al menos una vez.");}
                    if($sub === "kick"){
                        $state->kick($uuid, $targetUuid, time());
                    }else{
                        $state->setCoLeader($uuid, $targetUuid, $sub === "promote");
                    }
                    $this->reply($sender, "faction_member_changed", ["playerName" => $name]);
                    break;
                default:
                    $this->reply($sender, "faction_help");
            }
        }catch(DomainException $e){
            $sender->sendMessage($this->messages->get($e->getMessage(),
                ["money" => $sender instanceof Player ? $state->balance(FactionManager::uuid($sender)) : 0, "factionName" => $args[0] ?? "", "playerName" => $args[0] ?? ""]));
        }finally{
            $this->manager->flush();
            $this->claims->reconcileMaps();
        }
        return true;
    }
}

