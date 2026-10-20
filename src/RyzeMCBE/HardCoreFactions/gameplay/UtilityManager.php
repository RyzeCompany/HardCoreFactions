<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\gameplay;

use DomainException;
use pocketmine\block\VanillaBlocks;
use pocketmine\block\tile\Chest;
use pocketmine\command\CommandSender;
use pocketmine\entity\effect\EffectInstance;
use pocketmine\entity\effect\VanillaEffects;
use pocketmine\entity\Human;
use pocketmine\entity\Living;
use pocketmine\entity\object\ItemEntity;
use pocketmine\entity\object\ExperienceOrb;
use pocketmine\item\Durable;
use pocketmine\item\Armor;
use pocketmine\item\Tool;
use pocketmine\item\PotionType;
use pocketmine\item\VanillaItems;
use pocketmine\player\Player;
use pocketmine\utils\Config;
use pocketmine\world\Position;
use RyzeMCBE\HardCoreFactions\combat\CombatLoggerEntity;
use RyzeMCBE\HardCoreFactions\faction\FactionManager;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;
use RyzeMCBE\HardCoreFactions\item\ItemCodec;
use RyzeMCBE\HardCoreFactions\storage\StateStore;

final class UtilityManager{
    public const COMMANDS = ["spawn", "tpa", "players", "endplayers", "netherplayers", "near", "tl", "feed", "autofeed", "fix", "rename", "craft", "enderchest", "brewer", "geffects", "clearentitys", "rb"];
    public function __construct(private HardCoreFactions $core, private StateStore $storage){}
    private function op(Player $p) : void{if(!$this->core->getServer()->isOp($p->getName())){throw new DomainException("You have not permissions to use this command");}}
    private function permission(Player $p, string $permission) : void{if(!$p->hasPermission($permission)){throw new DomainException("You have not permissions to use this command");}}
    public function tick() : void{
        $prefs = $this->storage->collection("events")["autofeed"] ?? [];
        foreach($this->core->getServer()->getOnlinePlayers() as $p){
            if(!empty($prefs[FactionManager::uuid($p)]) && $p->hasPermission("autofeed.command.use") && $p->isAlive()){$p->getHungerManager()->setFood(20); $p->getHungerManager()->setSaturation(20);}
        }
    }
    public function execute(CommandSender $sender, string $command, array $args) : bool{
        try{
            $server = $this->core->getServer();
            if($command === "players"){$sender->sendMessage($this->core->getMessages()->get("player_connected_count", ["players" => count($server->getOnlinePlayers())])); return true;}
            if(!$sender instanceof Player){throw new DomainException("Este comando requiere un jugador.");}
            $p = $sender; $uuid = FactionManager::uuid($p); $factions = $this->core->getFactionManager(); $state = $factions->state();
            switch($command){
                case "spawn":
                    if(!$this->core->getClaimManager()->isSpawn($p->getPosition())){$this->op($p);}
                    $target = $p;
                    if($args !== []){$this->op($p); $target = $server->getPlayerExact(implode(" ", $args)); if($target === null){throw new DomainException("player_not_is_online");}}
                    $world = $server->getWorldManager()->getDefaultWorld();
                    if($world === null){throw new DomainException("Mundo principal no disponible.");}
                    $target->teleport($world->getSafeSpawn()); break;
                case "tpa":
                    $this->op($p); if($args !== ["all"]){throw new DomainException("Use: /tpa all");}
                    foreach($server->getOnlinePlayers() as $target){$target->teleport($p->getLocation());} break;
                case "endplayers":
                case "netherplayers":
                    $this->permission($p, $command . ".command.use");
                    $settings = new Config($this->core->getDataFolder() . "hcf.yml", Config::YAML);
                    $name = (string) $settings->get($command === "endplayers" ? "end-world" : "nether-world", $command === "endplayers" ? "End" : "Nether");
                    $world = $server->getWorldManager()->getWorldByName($name);
                    if($world === null){throw new DomainException("player_current_world_is_disable");}
                    $p->sendMessage($this->core->getMessages()->get("player_current_player_in_a_world", ["players" => count($world->getPlayers()), "worldName" => $name])); break;
                case "near":
                    $this->permission($p, "near.command.use");
                    $p->sendMessage($this->core->getMessages()->get("player_near_header"));
                    foreach($p->getWorld()->getNearbyEntities($p->getBoundingBox()->expandedCopy(200, 200, 200), $p) as $target){
                        if($target instanceof Player){$p->sendMessage($this->core->getMessages()->get("player_near_entry", ["playerName" => $target->getName(), "distance" => (int) $target->getPosition()->distance($p->getPosition())]));}
                    } break;
                case "tl":
                    $id = $state->getFactionId($uuid); if($id === null){throw new DomainException("sender_not_in_faction");}
                    $pos = $p->getPosition();
                    foreach($server->getOnlinePlayers() as $target){if($state->getFactionId(FactionManager::uuid($target)) === $id){$target->sendMessage($this->core->getMessages()->get("faction_player_chat", ["playerName" => $p->getName(), "message" => "World: " . $p->getWorld()->getFolderName() . " [X: " . $pos->getFloorX() . " Y: " . $pos->getFloorY() . " Z: " . $pos->getFloorZ() . "]"]));}} break;
                case "feed":
                    $this->permission($p, "feed.command.use"); $p->getHungerManager()->setFood(20); $p->getHungerManager()->setSaturation(20); $p->sendMessage($this->core->getMessages()->get("player_fill_food_correctly")); break;
                case "autofeed":
                    $this->permission($p, "autofeed.command.use");
                    $events = $this->storage->collection("events"); $enabled = empty($events["autofeed"][$uuid]);
                    $events["autofeed"][$uuid] = $enabled; $this->storage->replace("events", $events); $this->storage->flush();
                    $p->sendMessage($this->core->getMessages()->get($enabled ? "player_autofeed_enable_correctly" : "player_autofeed_disable_correctly")); break;
                case "fix":
                    $all = ($args[0] ?? "") === "all"; $this->permission($p, $all ? "fixall.command.use" : "fixhand.command.use");
                    $target = $p;
                    if(count($args) > 1){$this->permission($p, "fixallother.command.use"); $target = $server->getPlayerExact(implode(" ", array_slice($args, 1))); if($target === null){throw new DomainException("player_not_is_online");}}
                    if($all){foreach([$target->getInventory(), $target->getArmorInventory()] as $inv){foreach($inv->getContents() as $slot => $item){if($item instanceof Durable){$inv->setItem($slot, $item->setDamage(0));}}}}
                    else{$item = $p->getInventory()->getItemInHand(); if(!$item instanceof Durable){throw new DomainException("player_item_not_repairable");} $p->getInventory()->setItemInHand($item->setDamage(0));}
                    $p->sendMessage($this->core->getMessages()->get($all ? ($target === $p ? "player_fixall_correctly" : "player_fixall_other_player_correctly") : "player_fixhand_correctly", ["playerName" => $target->getName()])); break;
                case "rename":
                    $this->permission($p, "rename.command.use"); if($args === []){throw new DomainException("Use: /rename <name> | /rename lore <text>");}
                    $item = $p->getInventory()->getItemInHand(); if($item->isNull()){break;}
                    if($args[0] === "lore"){$this->op($p); $item->setLore(explode("_n", str_replace("&", "§", implode(" ", array_slice($args, 1)))));}
                    else{if(!$item instanceof Tool && !$item instanceof Armor && !$server->isOp($p->getName())){throw new DomainException("player_not_rename_other_item");} $item->setCustomName(str_replace("&", "§", implode(" ", $args)));}
                    $p->getInventory()->setItemInHand($item); $p->sendMessage($this->core->getMessages()->get("player_rename_correctly", ["itemName" => $item->getName()])); break;
                case "craft":
                    $this->permission($p, "craft.command.use"); $this->core->getMenuManager()->portable($p, true); break;
                case "enderchest":
                    $this->core->getMenuManager()->portable($p); break;
                case "geffects":
                    $this->op($p);
                    foreach($server->getOnlinePlayers() as $target){foreach([VanillaEffects::FIRE_RESISTANCE(), VanillaEffects::SPEED(), VanillaEffects::NIGHT_VISION(), VanillaEffects::INVISIBILITY(), VanillaEffects::STRENGTH()] as $effect){$target->getEffects()->add(new EffectInstance($effect, 1000000, 1));}}
                    $p->sendMessage($this->core->getMessages()->get("player_global_effects_applied", ["players" => count($server->getOnlinePlayers())])); break;
                case "clearentitys":
                    $this->op($p); $count = 0;
                    foreach($server->getWorldManager()->getWorlds() as $world){foreach($world->getEntities() as $entity){
                        if($entity instanceof CombatLoggerEntity || $entity instanceof Human){continue;}
                        if($entity instanceof ItemEntity || $entity instanceof ExperienceOrb || $entity instanceof Living){$entity->flagForDespawn(); ++$count;}
                    }} $p->sendMessage($this->core->getMessages()->get("player_entities_cleaned", ["entities" => $count])); break;
                case "rb":
                    $this->permission($p, "rb.command.use"); $target = $state->findUuid(implode(" ", $args));
                    if($target === null){throw new DomainException("Use: /rb <playerName>");}
                    $backup = $this->core->getStatsManager()->takeBackup($target);
                    $this->core->getDeliveryManager()->queue($uuid, array_values(ItemCodec::decodeAll($backup["items"])), ItemCodec::decodeAll($backup["armor"]));
                    $p->sendMessage($this->core->getMessages()->get("player_roollback_correctly", ["playerName" => $state->getPlayerName($target)])); break;
                case "brewer": $this->brewer($p); break;
            }
        }catch(DomainException $e){$sender->sendMessage($this->core->getMessages()->get($e->getMessage()));}
        return true;
    }
    private function brewer(Player $player) : void{
        $state = $this->core->getFactionManager()->state(); $id = $state->getFactionId(FactionManager::uuid($player)); $pos = $player->getPosition();
        if($id === null || ($state->regionAt($player->getWorld()->getFolderName(), $pos->getFloorX(), $pos->getFloorZ())["id"] ?? null) !== $id){throw new DomainException("player_is_not_in_your_zone");}
        $game = $this->core->getGameplayManager(); if($game->cooldown($player, "Brewer") > 0){throw new DomainException($this->core->getMessages()->get("function_cooldown", ["time" => \RyzeMCBE\HardCoreFactions\presentation\ScoreRows::time($game->cooldown($player, "Brewer"), true)]));}
        $positions = []; $world = $player->getWorld();
        foreach([[0,0],[1,0],[0,1],[1,1],[0,2],[1,2]] as [$dx, $dy]){
            $p = new Position($pos->getFloorX() + $dx, $pos->getFloorY() + $dy, $pos->getFloorZ(), $world);
            if($p->y >= $world->getMaxY() || !$world->getBlock($p)->isAir() || ($state->regionAt($world->getFolderName(), (int) $p->x, (int) $p->z)["id"] ?? null) !== $id){throw new DomainException("brewer_no_space");}
            $positions[] = $p;
        }
        $game->setCooldown($player, "Brewer", 14400);
        $types = [PotionType::STRONG_HEALING, PotionType::STRONG_HEALING, PotionType::STRONG_HEALING, PotionType::STRONG_SWIFTNESS, PotionType::LONG_FIRE_RESISTANCE, PotionType::LONG_INVISIBILITY];
        foreach($positions as $i => $p){
            $world->setBlock($p, VanillaBlocks::CHEST()); $tile = $world->getTile($p);
            if($tile instanceof Chest){$item = ($i < 3 ? VanillaItems::SPLASH_POTION() : VanillaItems::POTION())->setType($types[$i]); $tile->getInventory()->setContents(array_fill(0, 27, $item));}
        }
        $player->sendMessage($this->core->getMessages()->get("brewer_created"));
    }
}
