<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\faction;

use DomainException;
use pocketmine\command\CommandSender;
use pocketmine\player\Player;
use pocketmine\Server;

final class FactionCommandHandler{

    public function __construct(private FactionManager $manager, private Server $server){}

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
            if($sub === "list"){
                self::reply($sender, "§eFacciones: §f" . implode(", ", $state->factions()));
                return true;
            }
            if($sub === "info" || $sub === "show"){
                $name = trim(implode(" ", $args));
                if($name === "" && $sender instanceof Player){
                    $name = $state->getFactionId(FactionManager::uuid($sender)) ?? "";
                }
                if($name === ""){
                    throw new DomainException("Uso: /f info <faccion>");
                }
                $info = $state->info($name, time());
                $memberNames = array_map(fn(string $id) : string => $state->getPlayerName($id), $info["members"]);
                $leader = $state->getPlayerName($info["leader"]);
                self::reply($sender, "§6" . $info["name"] . " §7| Lider: §f" . $leader .
                    " §7| DTR: §f" . number_format($info["dtr"], 2) . "/" . number_format($info["maxDtr"], 2) .
                    ($info["raidable"] ? " §cRAIDABLE" : " §aProtegida"));
                self::reply($sender, "§7Miembros: §f" . implode(", ", $memberNames));
                return true;
            }
            if(!($sender instanceof Player)){
                self::reply($sender, "§cEste comando requiere un jugador.");
                return true;
            }
            $uuid = FactionManager::uuid($sender);
            switch($sub){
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
                    self::reply($sender, "§eAbandonaste tu faccion.");
                    break;
                case "disband":
                    $state->disband($uuid);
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
                    self::reply($sender, "§eComandos: §f/f create, invite, invites, accept, join, deny, info, list, leave, kick, promote, demote, disband");
            }
        }catch(DomainException $e){
            self::reply($sender, "§c" . $e->getMessage());
        }finally{
            $this->manager->flush();
        }
        return true;
    }
}

