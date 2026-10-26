<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\rank;

use DomainException;
use pocketmine\command\CommandSender;

final class RankCommandHandler{

    private const HEADER = "§8[§6HCF§8] §r";

    public function __construct(private RankManager $ranks){}

    private static function boolValue(string $text) : bool{
        return match(strtolower($text)){
            "true", "yes", "1", "allow" => true,
            "false", "no", "0", "deny" => false,
            default => throw new DomainException("Utiliza true o false.")
        };
    }

    private static function respond(CommandSender $sender, string $message) : void{
        $sender->sendMessage(self::HEADER . $message);
    }

    public function execute(CommandSender $sender, string $command, array $args) : bool{
        try{
            switch($command){
                case "rank":
                    $target = trim(implode(" ", $args));
                    if($target === ""){
                        $target = $sender->getName();
                    }
                    self::respond($sender, "§e" . $target . "§7: §f" . $this->ranks->getRank($target));
                    return true;

                case "listranks":
                    self::respond($sender, "§eRangos: §f" . implode(", ", array_keys($this->ranks->listRanks())));
                    return true;
            }

            if(!$sender->hasPermission("hardcorefactions.rank.admin")){
                self::respond($sender, "§cNo tienes permiso.");
                return true;
            }

            switch($command){
                case "setrank":
                    if(count($args) < 2){
                        self::respond($sender, "§cUso: /setrank <jugador> <rango>");
                        break;
                    }
                    $rank = (string) array_pop($args);
                    $name = implode(" ", $args);
                    $this->ranks->setRank($name, $rank);
                    self::respond($sender, "§aRango " . $rank . " asignado a " . $name . ".");
                    break;

                case "addrank":
                    if(count($args) < 1){
                        self::respond($sender, "§cUso: /addrank <rango> [prefijo]");
                        break;
                    }
                    $rank = (string) array_shift($args);
                    $this->ranks->addRank($rank, implode(" ", $args));
                    self::respond($sender, "§aRango creado: " . $rank);
                    break;

                case "delrank":
                    if(count($args) !== 1){
                        self::respond($sender, "§cUso: /delrank <rango>");
                        break;
                    }
                    $this->ranks->deleteRank($args[0]);
                    self::respond($sender, "§aRango eliminado: " . $args[0]);
                    break;

                case "setgperm":
                    if(count($args) !== 3){
                        self::respond($sender, "§cUso: /setgperm <rango> <permiso> <true|false>");
                        break;
                    }
                    $this->ranks->setGroupPermission($args[0], $args[1], self::boolValue($args[2]));
                    self::respond($sender, "§aPermiso de grupo actualizado.");
                    break;

                case "unsetgperm":
                    if(count($args) !== 2){
                        self::respond($sender, "§cUso: /unsetgperm <rango> <permiso>");
                        break;
                    }
                    $this->ranks->unsetGroupPermission($args[0], $args[1]);
                    self::respond($sender, "§aPermiso de grupo retirado.");
                    break;

                case "setuperm":
                    if(count($args) < 3){
                        self::respond($sender, "§cUso: /setuperm <jugador> <permiso> <true|false>");
                        break;
                    }
                    $grant = self::boolValue((string) array_pop($args));
                    $node = (string) array_pop($args);
                    $name = implode(" ", $args);
                    $this->ranks->setPlayerPermission($name, $node, $grant);
                    self::respond($sender, "§aPermiso individual actualizado.");
                    break;

                case "unsetuperm":
                    if(count($args) < 2){
                        self::respond($sender, "§cUso: /unsetuperm <jugador> <permiso>");
                        break;
                    }
                    $node = (string) array_pop($args);
                    $name = implode(" ", $args);
                    $this->ranks->unsetPlayerPermission($name, $node);
                    self::respond($sender, "§aPermiso individual retirado.");
                    break;

                default:
                    self::respond($sender, "§cComando desconocido.");
            }
        }catch(DomainException $e){
            self::respond($sender, "§c" . $e->getMessage());
        }
        return true;
    }
}
