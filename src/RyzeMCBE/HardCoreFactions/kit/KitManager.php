<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\kit;

use DomainException;
use pocketmine\command\CommandSender;
use pocketmine\player\Player;
use RyzeMCBE\HardCoreFactions\faction\FactionManager;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;
use RyzeMCBE\HardCoreFactions\item\ItemCodec;
use RyzeMCBE\HardCoreFactions\storage\StateStore;
use RyzeMCBE\HardCoreFactions\ui\FormDialog;

final class KitManager{
    private array $kits;
    private array $cooldowns;
    public function __construct(private HardCoreFactions $core, private StateStore $storage){
        $this->kits = $storage->collection("kits"); $this->cooldowns = $storage->collection("kit-cooldowns");
    }
    private function message(Player $player, string $key, string $name) : void{
        $player->sendMessage($this->core->getMessages()->get($key, ["kitName" => $name]));
    }
    private function save() : void{
        $this->storage->replace("kits", $this->kits); $this->storage->replace("kit-cooldowns", $this->cooldowns); $this->storage->flush();
    }
    private function claim(Player $player, string $id) : void{
        if(!$this->core->isReady() || $this->core->getDeliveryManager()->pending($player) || $this->core->getLoggerManager()->isPending($player)){return;}
        $kit = $this->kits[$id] ?? null;
        if($kit === null){$this->message($player, "kit_not_exists", $id); return;}
        if(!$player->hasPermission($kit["permission"])){$player->sendMessage("§cYou have not permissions to use this kit!"); return;}
        $uuid = FactionManager::uuid($player); $until = $this->cooldowns[$uuid][$id] ?? 0;
        if($until > time() && !$this->core->getClaimManager()->isGod($player)){
            $player->sendMessage($this->core->getMessages()->get("function_cooldown", ["time" => \RyzeMCBE\HardCoreFactions\presentation\ScoreRows::time($until - time(), true)])); return;
        }
        $items = ItemCodec::decodeAll($kit["items"]); $armor = ItemCodec::decodeAll($kit["armor"]);
        $this->cooldowns[$uuid][$id] = time() + 14400;
        $this->storage->replace("kit-cooldowns", $this->cooldowns);
        $this->core->getDeliveryManager()->queue($uuid, $items, $armor);
    }

    public function execute(CommandSender $sender, string $command, array $args) : bool{
        if(!$sender instanceof Player){$sender->sendMessage("§cEste comando requiere un jugador."); return true;}
        if($command === "gkit"){
            $ids = array_keys($this->kits); $buttons = [];
            foreach($this->kits as $kit){$buttons[] = ["text" => str_replace("&", "§", $kit["format"]) . "§r\n§8Click to get!"];}
            $sender->sendForm(new FormDialog(["type" => "form", "title" => "§6§lKIT SELECTOR!", "content" => "", "buttons" => $buttons],
                function(Player $player, int $selected) use ($ids) : void{if(isset($ids[$selected])){$this->claim($player, $ids[$selected]);}}));
            return true;
        }
        if(!$this->core->getServer()->isOp($sender->getName())){$sender->sendMessage("§cYou have not permissions to use this command"); return true;}
        $sub = strtolower($args[0] ?? ""); $name = $args[1] ?? ""; $id = strtolower($name);
        try{
            if($sub === "create"){
                if(count($args) < 4){throw new DomainException("Use: /kit create <kitName> <permission> <format>");}
                if(isset($this->kits[$id])){$this->message($sender, "kit_alredy_exists", $name); return true;}
                $this->kits[$id] = ["name" => $name, "permission" => $args[2], "format" => implode(" ", array_slice($args, 3)),
                    "items" => ItemCodec::encodeAll(array_filter($sender->getInventory()->getContents(), static fn($item) => !\RyzeMCBE\HardCoreFactions\claim\ClaimManager::isTool($item))), "armor" => ItemCodec::encodeAll($sender->getArmorInventory()->getContents())];
                $this->save(); $this->message($sender, "kit_create_correctly", $name);
            }elseif($sub === "delete" || $sub === "edit"){
                if(!isset($this->kits[$id])){$this->message($sender, "kit_not_exists", $name); return true;}
                if($sub === "delete"){
                    unset($this->kits[$id]);
                    foreach($this->cooldowns as &$timers){unset($timers[$id]);} unset($timers);
                    $this->save(); $this->message($sender, "kit_delete_correctly", $name);
                }else{
                    $field = $args[2] ?? "";
                    if($field === "items"){
                        $this->kits[$id]["items"] = ItemCodec::encodeAll(array_filter($sender->getInventory()->getContents(), static fn($item) => !\RyzeMCBE\HardCoreFactions\claim\ClaimManager::isTool($item)));
                        $this->kits[$id]["armor"] = ItemCodec::encodeAll($sender->getArmorInventory()->getContents());
                    }elseif(in_array($field, ["permission", "format"], true) && isset($args[3])){
                        $this->kits[$id][$field] = implode(" ", array_slice($args, 3));
                    }else{throw new DomainException("Use: /kit edit <kitName> <items|permission|format> [value]");}
                    $this->save(); $this->message($sender, "kit_edit_" . $field . "_correctly", $name);
                }
            }else{$sender->sendMessage("§e/kit create <kitName> <permission> <format>\n/kit delete <kitName>\n/kit edit <kitName> <items|permission|format> [value]");}
        }catch(DomainException $e){$sender->sendMessage("§c" . $e->getMessage());}
        return true;
    }
}
