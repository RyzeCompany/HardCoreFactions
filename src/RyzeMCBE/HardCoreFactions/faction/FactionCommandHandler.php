<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\faction;

use DomainException;
use pocketmine\command\CommandSender;
use pocketmine\player\Player;
use pocketmine\Server;
use RyzeMCBE\HardCoreFactions\claim\ClaimManager;
use RyzeMCBE\HardCoreFactions\Messages;

final class FactionCommandHandler{

    public function __construct(private FactionManager $manager, private Server $server,
        private ClaimManager $claims, private Messages $messages, private ?\RyzeMCBE\HardCoreFactions\gameplay\GameplayManager $gameplay = null){}

    private static function reply(CommandSender $sender, string $message) : void{
        $sender->sendMessage("§8[§6HCF§8] §r" . $message);
    }

    private function findUuid(string $name) : ?string{
        return $this->manager->state()->findUuid($name);
    }

    public function execute(CommandSender $sender, array $args) : bool{
        $state = $this->manager->state();
        $sub = strtolower((string) array_shift($args));
        try{
            if($sub === "setbalance"){
                if(!$sender->hasPermission("faction.command.use")){throw new DomainException("You have not permissions to use this command");}
                if(count($args) !== 2){throw new DomainException("Uso: /f setbalance <faccion> <cantidad>");}
                $state->setFactionBalance($args[0], $args[1] === "0" ? 0 : FactionState::amount($args[1]));
                self::reply($sender, "§aSaldo de faccion actualizado.");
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
                self::reply($sender, "§aCambio aplicado; persistencia SQL en curso."); return true;
            }
            if($sub === "list" || $sub === "top"){
                $online = [];
                foreach($this->server->getOnlinePlayers() as $p){$id = $state->getFactionId(FactionManager::uuid($p)); if($id !== null){$online[$id] = ($online[$id] ?? 0) + 1;}}
                $rows = [];
                foreach($state->factions() as $id){$f = $state->info($id, time()); $rows[$id] = $sub === "top" ? (int) ($f["points"] ?? 0) : ($online[$id] ?? 0);}
                arsort($rows); $page = max(1, (int) ($args[0] ?? 1)); $pages = max(1, (int) ceil(count($rows) / 10));
                $page = min($page, $pages); self::reply($sender, "§eFactions " . $sub . " (" . $page . "/" . $pages . ")");
                foreach(array_slice($rows, ($page - 1) * 10, 10, true) as $id => $value){
                    $f = $state->info($id, time()); self::reply($sender, "§6" . $f["name"] . " §7| §f" . ($sub === "top" ? $value . " points" : $value . "/" . count($f["members"]) . " online") . " §7| DTR §f" . number_format($f["dtr"], 2));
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
                $memberNames = array_map(fn(string $id) : string => $state->getPlayerName($id), $info["members"]);
                $leader = $state->getPlayerName($info["leader"]);
                self::reply($sender, "§6" . $info["name"] . " §7| Lider: §f" . $leader .
                    " §7| DTR: §f" . number_format($info["dtr"], 2) . "/" . number_format($info["maxDtr"], 2) .
                    ($info["raidable"] ? " §cRAIDABLE" : " §aProtegida"));
                self::reply($sender, "§7Miembros: §f" . implode(", ", $memberNames));
                self::reply($sender, "§6Balance: §f$" . $state->factionBalance($info["id"]));
                self::reply($sender, "§7Points: §f" . ($info["points"] ?? 0) . " §7| KOTH: §f" . ($info["kothCaptures"] ?? 0));
                return true;
            }
            if(!($sender instanceof Player)){
                self::reply($sender, "§cEste comando requiere un jugador.");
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
                    self::reply($sender, "§aFaccion creada: §f" . $name);
                    break;
                case "invite":
                    if(count($args) < 1){throw new DomainException("Uso: /f invite <jugador>");}
                    $name = implode(" ", $args);
                    $target = $this->server->getPlayerExact($name);
                    if($target === null){throw new DomainException("El jugador debe estar conectado.");}
                    $this->manager->observe($target);
                    $state->invite($uuid, FactionManager::uuid($target), time());
                    self::reply($sender, "§aInvitacion enviada a §f" . $target->getName());
                    $target->sendMessage("§6Invitacion HCF: §e/f accept " . $state->getFactionId($uuid));
                    break;
                case "accept":
                case "join":
                    if(count($args) !== 1){throw new DomainException("Uso: /f accept <faccion>");}
                    $state->join($uuid, $args[0], time());
                    self::reply($sender, "§aEntraste a la faccion.");
                    break;
                case "invites":
                    $pending = $state->pendingInvites($uuid, time());
                    self::reply($sender, "§eInvitaciones: §f" . ($pending === [] ? "Ninguna" : implode(", ", $pending)));
                    break;
                case "deny":
                    if(count($args) !== 1){throw new DomainException("Uso: /f deny <faccion>");}
                    $state->deny($uuid, $args[0], time());
                    self::reply($sender, "§eInvitacion rechazada.");
                    break;
                case "leave":
                    $state->leave($uuid, time());
                    $this->claims->clear($sender);
                    self::reply($sender, "§eAbandonaste tu faccion.");
                    break;
                case "disband":
                    $state->disband($uuid);
                    $this->claims->clear($sender);
                    self::reply($sender, "§cFaccion disuelta.");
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
                    self::reply($sender, "§aCambio aplicado a §f" . $name);
                    break;
                default:
                    self::reply($sender, "§eComandos: §f/f create, invite, invites, accept, join, deny, info, list, leave, kick, promote, demote, disband, claim, unclaim, map, deposit, withdraw");
            }
        }catch(DomainException $e){
            $sender->sendMessage($this->messages->get($e->getMessage(),
                ["money" => $sender instanceof Player ? $state->balance(FactionManager::uuid($sender)) : 0]));
        }finally{
            $this->manager->flush();
            $this->claims->reconcileMaps();
        }
        return true;
    }
}

