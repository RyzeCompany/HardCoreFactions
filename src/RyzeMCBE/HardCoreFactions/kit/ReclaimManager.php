<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\kit;

use DomainException;
use pocketmine\command\CommandSender;
use pocketmine\player\Player;
use RyzeMCBE\HardCoreFactions\claim\ClaimManager;
use RyzeMCBE\HardCoreFactions\faction\FactionManager;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;
use RyzeMCBE\HardCoreFactions\item\ItemCodec;
use RyzeMCBE\HardCoreFactions\storage\StateStore;
use RyzeMCBE\HardCoreFactions\ui\FormDialog;

final class ReclaimManager{
    private array $reclaims;
    private array $timers;
    public function __construct(private HardCoreFactions $core, private StateStore $storage){
        $this->reclaims = $storage->collection("reclaims"); $this->timers = $storage->collection("reclaim-cooldowns");
    }
    public function execute(CommandSender $sender, array $args) : bool{
        if(!$sender instanceof Player){$sender->sendMessage("§cEste comando requiere un jugador."); return true;}
        try{
            $uuid = FactionManager::uuid($sender);
            if($args === []){
                foreach($this->reclaims as $reclaim){
                    if(!$sender->hasPermission($reclaim["permission"])){continue;}
                    $remaining = max(0, ($this->timers[$uuid] ?? 0) - time());
                    if($remaining > 0){throw new DomainException("Reclaim cooldown: " . \RyzeMCBE\HardCoreFactions\presentation\ScoreRows::time($remaining, true));}
                    $this->timers[$uuid] = time() + $reclaim["time"];
                    $this->storage->replace("reclaim-cooldowns", $this->timers);
                    $this->core->getDeliveryManager()->queue($uuid, array_values(ItemCodec::decodeAll($reclaim["items"])));
                    $this->storage->afterCommit(function() use ($sender, $reclaim) : void{$this->core->getServer()->broadcastMessage($this->core->getMessages()->get("player_reclaim_correctly", ["playerName" => $sender->getName(), "rank" => $reclaim["name"]]));});
                    return true;
                }
                throw new DomainException("You have not permissions to reclaim!");
            }
            if(!$this->core->getServer()->isOp($sender->getName())){throw new DomainException("You have not permissions to use this command");}
            $sub = strtolower($args[0]); $id = strtolower($args[1] ?? "");
            if($sub === "create"){
                $sender->sendForm(new FormDialog(["type" => "custom_form", "title" => "§6Reclaim Create", "content" => [
                    ["type" => "input", "text" => "Reclaim Name", "placeholder" => "Here"],
                    ["type" => "input", "text" => "Reclaim Time", "placeholder" => "3600 = 1h"],
                    ["type" => "input", "text" => "Reclaim Permission", "placeholder" => "reclaim."]]],
                    function(Player $p, array $data) : void{
                        if(!$this->core->isReady() || !$this->core->getServer()->isOp($p->getName())){return;}
                        try{
                            foreach($data as $value){if(!is_string($value) || trim($value) === ""){throw new DomainException("Completa todos los campos.");}}
                            $id = strtolower(trim($data[0])); $seconds = filter_var($data[1], FILTER_VALIDATE_INT);
                            if($seconds === false || $seconds < 1 || $seconds > 31536000){throw new DomainException("Tiempo invalido (1..31536000 segundos).");}
                            if(isset($this->reclaims[$id])){throw new DomainException("Reclaim already exists!");}
                            $this->reclaims[$id] = ["name" => trim($data[0]), "time" => $seconds, "permission" => trim($data[2]),
                                "items" => ItemCodec::encodeAll(array_filter($p->getInventory()->getContents(), static fn($item) => !ClaimManager::isTool($item)))];
                            $this->storage->replace("reclaims", $this->reclaims); $this->storage->flush(); $p->sendMessage($this->core->getMessages()->get("reclaim_created", ["reclaimName" => $this->reclaims[$id]["name"]]));
                        }catch(DomainException $e){$p->sendMessage("§c" . $e->getMessage());}
                    }));
            }elseif($sub === "list"){$sender->sendMessage($this->core->getMessages()->get("reclaim_list", ["reclaims" => implode("\n", array_column($this->reclaims, "name"))]));}
            else{
                $r = $this->reclaims[$id] ?? null; if($r === null){throw new DomainException("Does not exist reclaim " . $id);}
                if($sub === "delete"){unset($this->reclaims[$id]); $this->storage->replace("reclaims", $this->reclaims); $this->storage->flush();}
                elseif($sub === "get"){$this->core->getDeliveryManager()->queue($uuid, array_values(ItemCodec::decodeAll($r["items"])));}
                elseif($sub === "info"){$sender->sendForm(new FormDialog(["type" => "form", "title" => "§6Reclaim Info", "content" => "§6Reclaim Name: §7" . $r["name"] . "\n§6Reclaim Time: §7" . $r["time"] . "\n§6Reclaim Permission: §7" . $r["permission"], "buttons" => [["text" => "§cExit"]]], static function() : void{}));}
                else{throw new DomainException("Use: /reclaim [create|delete|list|get|info]");}
            }
        }catch(DomainException $e){$sender->sendMessage("§c" . $e->getMessage());}
        return true;
    }
}
