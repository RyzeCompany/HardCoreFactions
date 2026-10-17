<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\claim;

use DomainException;
use pocketmine\command\CommandSender;
use pocketmine\player\Player;
use pocketmine\Server;
use RyzeMCBE\HardCoreFactions\faction\FactionManager;
use RyzeMCBE\HardCoreFactions\faction\FactionState;
use RyzeMCBE\HardCoreFactions\Messages;

final class TerritoryCommandHandler{
    public function __construct(private FactionManager $factions, private ClaimManager $claims,
        private Server $server, private Messages $messages){}

    public function execute(CommandSender $sender, string $command, array $args) : bool{
        try{
            if(!$sender instanceof Player){throw new DomainException("Este comando requiere un jugador.");}
            $uuid = FactionManager::uuid($sender);
            switch($command){
                case "opclaim":
                    if(!$sender->hasPermission("faction.command.use")){throw new DomainException("You have not permissions to use this command");}
                    if(count($args) > 1){throw new DomainException("Uso: /opclaim [nombre]");}
                    if($args === []){$this->claims->start($sender, true);}
                    else{$this->claims->confirmAdministrative($sender, $args[0]);}
                    break;
                case "god":
                    $this->claims->toggleGod($sender);
                    break;
                case "money":
                    $sender->sendMessage($this->messages->get("player_total_money", ["money" => $this->factions->state()->balance($uuid)]));
                    break;
                case "pay":
                    if(count($args) < 2){throw new DomainException("Uso: /pay <jugador> <cantidad>");}
                    $amount = FactionState::amount((string) array_pop($args));
                    $target = $this->server->getPlayerExact(implode(" ", $args));
                    if($target === null){throw new DomainException("player_not_is_online");}
                    $this->factions->observe($target);
                    $this->factions->state()->pay($uuid, FactionManager::uuid($target), $amount);
                    $sender->sendMessage($this->messages->get("player_pay_money_correctly", ["playerName" => $target->getName(), "money" => $amount]));
                    break;
                default:
                    return false;
            }
        }catch(DomainException $e){$sender->sendMessage($this->messages->get($e->getMessage()));}
        finally{$this->factions->flush();}
        return true;
    }
}
