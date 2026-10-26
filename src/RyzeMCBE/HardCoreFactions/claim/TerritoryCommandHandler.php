<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\claim;

use DomainException;
use pocketmine\command\CommandSender;
use pocketmine\command\ConsoleCommandSender;
use pocketmine\player\Player;
use pocketmine\Server;
use RyzeMCBE\HardCoreFactions\faction\FactionManager;
use RyzeMCBE\HardCoreFactions\faction\FactionState;
use RyzeMCBE\HardCoreFactions\Messages;
use RyzeMCBE\HardCoreFactions\storage\StateStore;

final class TerritoryCommandHandler{
    public function __construct(private FactionManager $factions, private ClaimManager $claims,
        private Server $server, private Messages $messages, private StateStore $store){}

    public function execute(CommandSender $sender, string $command, array $args) : bool{
        if($command === 'money'){return $this->money($sender, $args);}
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

    private function money(CommandSender $sender, array $args) : bool{
        try{
            if(!$this->store->isReady()){return true;}
            if($args === []){
                if(!$sender instanceof Player){throw new DomainException('money_admin_usage');}
                $sender->sendMessage($this->messages->get('player_total_money', ['money' => $this->factions->state()->balance(FactionManager::uuid($sender))]));
                return true;
            }
            if($sender instanceof Player ? !$this->server->isOp($sender->getName()) : !$sender instanceof ConsoleCommandSender){
                throw new DomainException('command_no_permission');
            }
            $action = strtolower($args[0]);
            if(count($args) !== 3 || !in_array($action, ['give', 'take'], true)){throw new DomainException('money_admin_usage');}
            $amount = FactionState::amount($args[2]);
            $target = $this->server->getPlayerExact($args[1]);
            if($target === null || !$target->isConnected()){throw new DomainException('player_not_is_online');}
            $this->factions->observe($target);
            $uuid = FactionManager::uuid($target); $state = $this->factions->state();
            $state->adjustBalance($uuid, $action === 'give' ? $amount : -$amount);
            $balance = $state->balance($uuid); $name = $target->getName();
            $this->factions->flush(false);
            $this->store->afterCommit(function() use ($sender, $action, $amount, $balance, $name) : void{
                if($sender instanceof Player && !$sender->isConnected()){return;}
                $sender->sendMessage($this->messages->get('money_admin_' . $action, ['player' => $name, 'amount' => $amount, 'balance' => $balance]));
            });
        }catch(DomainException $e){$sender->sendMessage($this->messages->get($e->getMessage()));}
        return true;
    }
}
