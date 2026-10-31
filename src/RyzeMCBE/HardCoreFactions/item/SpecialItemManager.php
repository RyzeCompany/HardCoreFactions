<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\item;

use DomainException;
use pocketmine\block\EndPortalFrame;
use pocketmine\block\Door;
use pocketmine\block\Fence;
use pocketmine\block\FenceGate;
use pocketmine\block\VanillaBlocks;
use pocketmine\world\dimension\portal\block\EndPortal;
use pocketmine\command\CommandSender;
use pocketmine\entity\effect\EffectInstance;
use pocketmine\entity\effect\VanillaEffects;
use pocketmine\entity\Location;
use pocketmine\entity\projectile\Egg;
use pocketmine\entity\projectile\EnderPearl;
use pocketmine\entity\projectile\Snowball;
use pocketmine\event\Listener;
use pocketmine\event\block\BlockBreakEvent;
use pocketmine\event\block\BlockPlaceEvent;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\event\entity\EntityDamageByChildEntityEvent;
use pocketmine\event\entity\ProjectileLaunchEvent;
use pocketmine\event\player\PlayerDeathEvent;
use pocketmine\event\player\PlayerInteractEvent;
use pocketmine\event\player\PlayerItemUseEvent;
use pocketmine\event\player\PlayerQuitEvent;
use pocketmine\event\server\DataPacketSendEvent;
use pocketmine\item\Item;
use pocketmine\item\Potion;
use pocketmine\item\SplashPotion;
use pocketmine\item\PotionType;
use pocketmine\item\StringToItemParser;
use pocketmine\item\VanillaItems;
use pocketmine\network\mcpe\protocol\MobArmorEquipmentPacket;
use pocketmine\network\mcpe\protocol\types\inventory\ItemStackWrapper;
use pocketmine\player\Player;
use pocketmine\scheduler\ClosureTask;
use pocketmine\utils\Config;
use RyzeMCBE\HardCoreFactions\faction\FactionManager;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;
use RyzeMCBE\HardCoreFactions\presentation\ScoreRows;

final class SpecialItemManager implements Listener{
    private array $settings;
    private array $lastHit = [];
    private array $pearls = [];
    private array $guardian = [];
    private array $hits = [];
    private array $activation = [];
    private array $invisible = [];
    private array $bards = [];
    private \WeakMap $eggs;
    public function __construct(private HardCoreFactions $core, ?array $settings = null){
        $core->saveResource("special-items.yml"); $this->settings = $settings ?? (new Config($core->getDataFolder() . "special-items.yml", Config::YAML))->getAll();
        $stream = $core->getResource("special-items.yml");
        if($stream === null){throw new \RuntimeException("Falta special-items.yml en el nucleo.");}
        try{$defaults = yaml_parse(stream_get_contents($stream));}finally{fclose($stream);}
        foreach($this->settings["items"] as $id => &$data){
            // Fill only missing presentation data; do not restore removed items or gameplay settings.
            $lore = array_key_exists("lore", $data) ? $data["lore"] : ($defaults["items"][$id]["lore"] ?? []);
            if(!is_array($lore) || !array_is_list($lore) || count(array_filter($lore, "is_string")) !== count($lore)){
                throw new \RuntimeException("special-items.yml: items." . $id . ".lore debe ser una lista de textos (o []).");
            }
            $data["lore"] = $lore;
        }unset($data);
        $this->eggs = new \WeakMap();
    }
    public function names() : array{return array_values(array_unique([...array_keys($this->settings["items"]),...$this->core->getRewardAbilityManager()->names()]));}
    public function settings() : array{return $this->settings;}
    /** @notHandler */
    public function applyConfiguration(self $candidate) : void{$this->settings = $candidate->settings;}
    public function create(string $id, int $count = 1) : array{
        $id = strtolower($id); $data = $this->settings["items"][$id] ?? null;
        if($data === null){
            if($this->core->getRewardAbilityManager()->has($id)){
                if($count<1 || $count>2304){throw new DomainException('abilities_count');}$items=[];$prototype=$this->core->getRewardAbilityManager()->create($id);
                while($count>0){$take=min($count,$prototype->getMaxStackSize());$items[]=(clone $prototype)->setCount($take);$count-=$take;}return $items;
            }
            throw new DomainException("abilities_unknown");
        }
        if($count < 1 || $count > 2304){throw new DomainException("abilities_count");}
        $item = StringToItemParser::getInstance()->parse($data["item"]);
        if($item === null || $item->isNull()){throw new DomainException("Item especial invalido: " . $id);}
        $item->setCustomName(str_replace("&", "§", $data["name"]));
        $item->getNamedTag()->setString("HCF_Special", $id)->setInt("HCF_Uses", (int) $data["uses"]);
        $this->applyLore($item, $id); $result = [];
        while($count > 0){$take = min($count, $item->getMaxStackSize()); $result[] = (clone $item)->setCount($take); $count -= $take;}
        return $result;
    }
    private function id(Item $item) : string{return $item->getNamedTag()->getString("HCF_Special", "");}
    private function applyLore(Item $item, string $id) : void{
        $data = $this->settings["items"][$id];
        $fields = ["{name}" => (string) $data["name"], "{uses}" => (string) $item->getNamedTag()->getInt("HCF_Uses", 0),
            "{cooldown}" => (string) (int) ($data["cooldown"] ?? 0),
            "{global_cooldown}" => (string) (int) ($this->settings["global-cooldown-seconds"] ?? 15)];
        $item->setLore(array_map(static fn(string $line) : string => str_replace("&", "§", strtr($line, $fields)), $data["lore"]));
    }
    public function execute(CommandSender $sender) : bool{
        if(!$sender instanceof Player || !$this->core->getServer()->isOp($sender->getName())){$sender->sendMessage("§cYou have not permissions to use this command"); return true;}
        $items = [];
        foreach($this->names() as $id){array_push($items, ...$this->create($id));}
        $this->core->getDeliveryManager()->queue(FactionManager::uuid($sender), $items); return true;
    }
    private function ready(Player $player, string $id, bool $global = true) : bool{
        $game = $this->core->getGameplayManager(); $remaining = $game->cooldown($player, "Special:" . $id);
        if($global){$remaining = max($remaining, $game->cooldown($player, "SpecialItem"));}
        if($remaining > 0){
            $key = $global && $game->cooldown($player, "SpecialItem") >= $remaining ? "specialitem_cooldown" : match($id){
                "stormbreaker" => "stormbreaker_cooldown", "ninjashear" => "ninjashear_cooldown", "eggports" => "eggport_cooldown",
                "antitrapper" => "antitrapper_cooldown", "potioncounter" => "potioncounter_cooldown", default => "special_item_cooldown"
            };
            $player->sendTip($this->core->getMessages()->get($key, ["itemName" => $this->settings["items"][$id]["name"] ?? $id, "time" => ScoreRows::time($remaining, true)])); return false;
        }
        return !$this->core->getDeliveryManager()->pending($player) && !$this->core->getLoggerManager()->isPending($player);
    }
    private function spend(Player $player, string $id, bool $global = true) : void{
        $item = $player->getInventory()->getItemInHand(); if($this->id($item) !== $id){return;}
        $uses = $item->getNamedTag()->getInt("HCF_Uses", 0);
        $remainder = null;
        if($uses > 1 && $item->getCount() > 1){$remainder = (clone $item)->setCount($item->getCount() - 1); $item->setCount(1);}
        if($uses > 1){$item->getNamedTag()->setInt("HCF_Uses", $uses - 1);}
        else{$item->pop();}
        if(!$item->isNull()){$this->applyLore($item, $id);}
        $player->getInventory()->setItemInHand($item);
        if($remainder !== null){foreach($player->getInventory()->addItem($remainder) as $left){$player->getWorld()->dropItem($player->getPosition(), $left);}}
        $this->cooldown($player, $id, $global);
    }
    private function cooldown(Player $player, string $id, bool $global) : void{
        $game = $this->core->getGameplayManager(); $seconds = (int) ($this->settings["items"][$id]["cooldown"] ?? 0);
        if($seconds > 0){$game->setCooldown($player, "Special:" . $id, $seconds);}
        if($global){$game->setCooldown($player, "SpecialItem", (int) ($this->settings["global-cooldown-seconds"] ?? 15));}
    }
    private function effects(Player $player, array $effects) : void{
        foreach($effects as [$name, $ticks, $amp]){$player->getEffects()->add(new EffectInstance(VanillaEffects::$name(), $ticks, $amp));}
    }
    private function delayed(Player $player, int $ticks, \Closure $callback) : void{
        $this->core->getScheduler()->scheduleDelayedTask(new ClosureTask(function() use ($player, $callback) : void{
            if($this->core->isReady() && $player->isConnected() && $player->isAlive() && !$this->core->getLoggerManager()->isPending($player)){$callback();}
        }), $ticks);
    }
    private function activate(Player $p, Item $item) : bool{
        if(!$this->core->isReady() || !$p->isConnected() || !$p->isAlive() || $p->isSpectator() || $p->hasItemCooldown($item)){return false;}
        $id = $this->id($item); if(!isset($this->settings["items"][$id])){return false;}
        if(in_array($id, ["stormbreaker", "antitrapper", "potioncounter", "scrambler", "hunger", "debuff", "crowbar"], true)){return true;}
        if($id === "eggports"){return !$this->ready($p, $id);}
        $uuid = FactionManager::uuid($p); $tick = $this->core->getServer()->getTick();
        if(($this->activation[$uuid] ?? -1) === $tick){return true;}
        $this->activation[$uuid] = $tick;
        $global = !in_array($id, ["guardian", "invisible", "portablebard"], true);
        if(!$this->ready($p, $id, $global)){return true;}
        if($id === "secondchance" && $this->core->getGameplayManager()->cooldown($p, "EnderPearl") === 0){
            $p->sendMessage($this->core->getMessages()->get("secondchance_no_cooldown")); return true;
        }
        if($id === "ninjashear" && (($this->lastHit[$uuid]["until"] ?? 0) <= time())){$p->sendMessage($this->core->getMessages()->get("ninjashear_have_no_hit_registered")); return true;}
        if($id === "timewarp" && (($this->pearls[$uuid]["until"] ?? 0) < time())){$p->sendMessage($this->core->getMessages()->get("timewarp_no_pearl")); return true;}
        if($id === "portablebard"){
            $entity = new PortableBardEntity($p->getLocation(), $uuid); $entity->spawnToAll(); $this->bards[] = ["entity" => $entity, "until" => time() + 20, "pulse" => time() + 6];
        }elseif($id === "guardian"){$this->guardian[$uuid] = true; $p->sendMessage($this->core->getMessages()->get("guardian_activated"));}
        elseif($id === "invisible"){
            $effect = new EffectInstance(VanillaEffects::INVISIBILITY(), 3600, 1);
            if(!$p->getEffects()->add($effect)){$p->sendMessage("§cYou already have a stronger invisibility effect."); return true;}
            $this->invisible[$p->getId()] = ["player" => $p, "until" => time() + 180, "effect" => $effect]; $this->armor($p, true);
        }elseif($id === "ninjashear"){
            $p->sendMessage($this->core->getMessages()->get("ninjashear_was_used_correctly", ["time" => 1]));
            $destination = clone $this->lastHit[$uuid]["position"]; $this->delayed($p, 20, static fn() => $p->teleport($destination));
        }elseif($id === "prepearl" || $id === "timewarp"){
            $position = $id === "prepearl" ? clone $p->getPosition() : clone $this->pearls[$uuid]["position"];
            $delay = $id === "prepearl" ? 15 : 5; $p->sendMessage($this->core->getMessages()->get("special_return_countdown", ["time" => $delay]));
            $this->delayed($p, $delay * 20, function() use ($p, $position) : void{
                if($p->teleport($position)){$p->sendMessage($this->core->getMessages()->get("special_return_complete"));}
            });
        }elseif($id === "secondchance"){$this->core->getGameplayManager()->setCooldown($p, "EnderPearl", 0); $p->resetItemCooldown(VanillaItems::ENDER_PEARL(), 1);}
        elseif($id === "firework"){$d = $p->getDirectionVector(); $p->knockBack($d->x, $d->z, 2.1, 2.1);}
        else{
            $effects = match($id){
                "strength" => [["STRENGTH",150,1]], "resistance" => [["RESISTANCE",150,2]],
                "ragemode" => [["STRENGTH",150,1],["SLOWNESS",150,1]],
                "pocketbard" => [["STRENGTH",150,1],["RESISTANCE",150,2],["REGENERATION",150,2]],
                "melonite" => [["SPEED",150,2],["RESISTANCE",150,4],["REGENERATION",150,2]],
                "cocaina" => [["SPEED",240,2],["STRENGTH",100,0],["NAUSEA",100,0]], default => []
            };
            $this->effects($p, $effects);
            if(in_array($id, ["strength", "resistance", "cocaina"], true)){
                foreach($this->core->getServer()->getOnlinePlayers() as $target){
                    if($target !== $p && $target->getWorld() === $p->getWorld() && $this->core->getFactionManager()->sameFaction($p, $target) && $target->getPosition()->distanceSquared($p->getPosition()) < 30){$this->effects($target, $id === "cocaina" ? [["REGENERATION",80,1]] : $effects);}
                }
            }
        }
        $this->spend($p, $id, $global); return true;
    }
    /** @priority HIGHEST */
    public function onUse(PlayerItemUseEvent $event) : void{if($this->core->isReady() && $this->activate($event->getPlayer(), $event->getItem())){$event->cancel();}}
    /**
     * @priority HIGHEST
     * @handleCancelled
     */
    public function onInteract(PlayerInteractEvent $event) : void{
        if(!$this->core->isReady() || $event->getAction() !== PlayerInteractEvent::RIGHT_CLICK_BLOCK){return;}
        $p = $event->getPlayer(); $item = $event->getItem(); $block = $event->getBlock();
        if(!$p->isConnected() || !$p->isAlive() || $p->isSpectator() || $p->hasItemCooldown($item) ||
            $this->core->getDeliveryManager()->pending($p) || $this->core->getLoggerManager()->isPending($p)){return;}
        if($this->antiTrapped($p) && ($block instanceof Door || $block instanceof Fence || $block instanceof FenceGate)){$event->cancel(); $this->antiTrapperNotice($p); return;}
        if($this->id($item) === "crowbar"){
            if($event->isCancelled()){return;}
            $event->cancel(); $pos = $block->getPosition(); $state = $this->core->getFactionManager()->state();
            $id = $state->getFactionId(FactionManager::uuid($p)); $default = $this->core->getServer()->getWorldManager()->getDefaultWorld();
            if($id !== null && $p->getWorld() === $default && ($block instanceof EndPortal || $block instanceof EndPortalFrame) && ($state->regionAt($p->getWorld()->getFolderName(), $pos->getFloorX(), $pos->getFloorZ())["id"] ?? null) === $id && $this->core->getClaimManager()->canBuild($p, $pos)){
                $p->getWorld()->setBlock($pos, VanillaBlocks::AIR()); $this->spend($p, "crowbar", false);
            }else{$p->sendMessage("§cYou cannot use the crowbar in that territory.");}
            return;
        }
        if($this->activate($p, $item)){$event->cancel();}
    }
    /** @priority HIGHEST */
    public function onDamage(EntityDamageEvent $event) : void{
        if($event->isCancelled() || !$this->core->isReady()){return;}
        $p = $event->getEntity();
        if($p instanceof PortableBardEntity && $event instanceof EntityDamageByEntityEvent){
            $a = $event->getDamager();
            if($a instanceof Player && ($this->core->getCombatManager()->pvpRemaining($a) > 0 || $this->core->getClaimManager()->isSpawn($a->getPosition()) || FactionManager::uuid($a) === $p->owner)){$event->cancel();}
        }
        if(!$p instanceof Player){return;}
        $uuid = FactionManager::uuid($p);
        if(isset($this->guardian[$uuid]) && !$this->core->getGameplayManager()->sotw() && $p->getHealth() - $event->getFinalDamage() <= 3){
            unset($this->guardian[$uuid]); $event->cancel(); $p->setHealth($p->getMaxHealth()); $p->sendMessage($this->core->getMessages()->get("guardian_triggered"));
        }
        if($event instanceof EntityDamageByEntityEvent && ($a = $event->getDamager()) instanceof Player){
            $id = $this->id($a->getInventory()->getItemInHand());
            if(in_array($id, ["stormbreaker", "antitrapper", "potioncounter"], true) && $event->getCause() === EntityDamageEvent::CAUSE_ENTITY_ATTACK && !$this->ready($a, $id, $id !== "potioncounter")){$event->cancel();}
        }
    }
    /** @priority MONITOR */
    public function onHit(EntityDamageByEntityEvent $event) : void{
        if(!$this->core->isReady() || $event->isCancelled()){return;}
        $a = $event->getDamager(); $b = $event->getEntity();
        if(!$a instanceof Player || !$b instanceof Player || !$this->core->getClassManager()->validPvp($a, $b) || $this->core->getDeliveryManager()->pending($b)){return;}
        $this->reveal($a); $this->reveal($b); $this->lastHit[FactionManager::uuid($b)] = ["position" => clone $a->getPosition(), "until" => time() + 30];
        if($event instanceof EntityDamageByChildEntityEvent){
            $child = $event->getChild();
            if($child instanceof Egg && isset($this->eggs[$child])){
                $origin = clone $a->getPosition(); $destination = clone $b->getPosition();
                if($b->teleport($origin) && !$a->teleport($destination)){$b->teleport($destination);}
            }elseif($child instanceof Snowball && $a->hasPermission("use.egg.item")){$this->effects($b, [["SLOWNESS",100,0],["BLINDNESS",100,0]]);}
            return;
        }
        if($event->getCause() !== EntityDamageEvent::CAUSE_ENTITY_ATTACK){return;}
        $id = $this->id($a->getInventory()->getItemInHand()); $uuid = FactionManager::uuid($a);
        if(in_array($id, ["scrambler", "hunger", "debuff"], true)){
            if(!$this->ready($a, $id, false)){return;}
            $target = FactionManager::uuid($b); $key = $uuid . ":" . $id;
            $hit = $this->hits[$key] ?? ["target" => $target, "count" => 0]; if($hit["target"] !== $target){$hit = ["target" => $target, "count" => 0];}
            ++$hit["count"]; $this->hits[$key] = $hit; if($hit["count"] < 3){return;} unset($this->hits[$key]);
            if($id === "scrambler"){$items = []; for($i=0;$i<9;++$i){$items[]=$b->getInventory()->getItem($i);} shuffle($items); foreach($items as $slot=>$item){$b->getInventory()->setItem($slot,$item);}}
            elseif($id === "hunger"){$b->getHungerManager()->setFood(1);}
            else{$this->effects($b, [["BLINDNESS",100,2],["POISON",300,0]]);}
            $this->spend($a, $id, false); return;
        }
        if(!in_array($id, ["stormbreaker", "antitrapper", "potioncounter"], true)){return;}
        if($id === "stormbreaker"){
            $a->sendMessage($this->core->getMessages()->get("stormbreaker_was_used_correctly", ["playerName" => $b->getName(), "time" => 2]));
            $this->delayed($b, 40, function() use ($a, $b) : void{
                if(!$a->isConnected() || $this->core->getDeliveryManager()->pending($b) || !$this->core->getClassManager()->validPvp($a, $b)){return;}
                $helmet = $b->getArmorInventory()->getHelmet(); $b->getArmorInventory()->setHelmet(VanillaItems::AIR());
                foreach($b->getInventory()->addItem($helmet) as $left){$b->getWorld()->dropItem($b->getPosition(), $left);}
            });
        }elseif($id === "antitrapper"){$this->core->getGameplayManager()->setCooldown($b, "AntiTrapperTarget", 20);}
        else{
            foreach(["inventory" => $b->getInventory(), "enderchest" => $b->getEnderInventory()] as $label => $inventory){
                $count=0; foreach($inventory->getContents() as $item){if($item instanceof SplashPotion && $item->getType() === PotionType::STRONG_HEALING){$count += $item->getCount();}}
                $a->sendMessage($this->core->getMessages()->get($label === "inventory" ? "potioncounter_count_target_inventory_potion" : "potioncounter_count_target_enderchest_potion", ["playerName" => $b->getName(), "potionsTotal" => $count]));
            }
        }
        $this->spend($a, $id, $id !== "potioncounter");
    }
    /** @priority MONITOR */
    public function onHurt(EntityDamageEvent $event) : void{if(!$event->isCancelled() && $event->getEntity() instanceof Player){$this->reveal($event->getEntity());}}
    /** @priority HIGHEST */
    public function onLaunching(ProjectileLaunchEvent $event) : void{
        if(!$this->core->isReady()){$event->cancel(); return;}
        $entity = $event->getEntity(); $p = $entity->getOwningEntity();
        if($entity instanceof Egg && $p instanceof Player && $this->id($p->getInventory()->getItemInHand()) === "eggports" && !$this->ready($p, "eggports")){$event->cancel();}
    }
    /** @priority MONITOR */
    public function onLaunch(ProjectileLaunchEvent $event) : void{
        if(!$this->core->isReady() || $event->isCancelled()){return;}
        $entity=$event->getEntity(); $p=$entity->getOwningEntity(); if(!$p instanceof Player){return;}
        if($entity instanceof EnderPearl){$this->pearls[FactionManager::uuid($p)] = ["position" => clone $p->getPosition(), "until" => time()+30];}
        if($entity instanceof Egg && $this->id($p->getInventory()->getItemInHand()) === "eggports"){$this->eggs[$entity]=true; $this->cooldown($p,"eggports",true);}
    }
    private function antiTrapped(Player $player) : bool{return $this->core->getGameplayManager()->cooldown($player, "AntiTrapperTarget") > 0;}
    private function antiTrapperNotice(Player $player) : void{
        $player->sendMessage($this->core->getMessages()->get("antitrapper_target_cooldown", ["time" => ScoreRows::time($this->core->getGameplayManager()->cooldown($player, "AntiTrapperTarget"), true)]));
    }
    /** @priority HIGHEST */
    public function onPlace(BlockPlaceEvent $event) : void{
        if(!$this->core->isReady()){return;}
        if($this->antiTrapped($event->getPlayer())){$event->cancel(); $this->antiTrapperNotice($event->getPlayer());}
        elseif($this->id($event->getItem()) !== ""){$event->cancel();}
    }
    /** @priority HIGHEST */
    public function onBreak(BlockBreakEvent $event) : void{
        if($this->core->isReady() && $this->antiTrapped($event->getPlayer())){$event->cancel(); $this->antiTrapperNotice($event->getPlayer());}
    }
    private function armor(Player $player, bool $hide) : void{
        foreach($player->getViewers() as $viewer){
            $convert=$viewer->getNetworkSession()->getTypeConverter(); $parts=[];
            foreach([0,1,2,3] as $slot){$parts[]=new ItemStackWrapper(0,$convert->coreItemStackToNet($hide ? VanillaItems::AIR() : $player->getArmorInventory()->getItem($slot)));}
            $parts[]=new ItemStackWrapper(0,$convert->coreItemStackToNet(VanillaItems::AIR()));
            $viewer->getNetworkSession()->sendDataPacket(MobArmorEquipmentPacket::create($player->getId(), ...$parts));
        }
    }
    private function reveal(Player $player) : void{
        $id=$player->getId(); $r=$this->invisible[$id]??null; if($r===null){return;} unset($this->invisible[$id]);
        if($player->getEffects()->get(VanillaEffects::INVISIBILITY()) === $r["effect"]){$player->getEffects()->remove(VanillaEffects::INVISIBILITY());}
        $this->armor($player,false);
    }
    public function onPackets(DataPacketSendEvent $event) : void{
        if($this->invisible===[]){return;} $packets=$event->getPackets(); $changed=false;
        foreach($packets as $i=>$packet){if($packet instanceof MobArmorEquipmentPacket && isset($this->invisible[$packet->actorRuntimeId])){
            $copy=clone $packet; $null=new ItemStackWrapper(0,\pocketmine\network\mcpe\protocol\types\inventory\ItemStack::null());
            $copy->head=$copy->chest=$copy->legs=$copy->feet=$copy->body=$null; $packets[$i]=$copy; $changed=true;
        }} if($changed){$event->setPackets($packets);}
    }
    public function tick() : void{
        foreach($this->invisible as $r){if($r["until"]<=time() || !$r["player"]->isAlive()){$this->reveal($r["player"]);}}
        foreach($this->bards as $i=>&$r){
            $entity=$r["entity"]; if($entity->isClosed() || !$entity->isAlive() || $r["until"]<=time()){if(!$entity->isClosed()){$entity->flagForDespawn();} unset($this->bards[$i]); continue;}
            foreach($this->core->getServer()->getOnlinePlayers() as $p){if(FactionManager::uuid($p)===$entity->owner && $p->getWorld()===$entity->getWorld() && $p->getPosition()->distanceSquared($entity->getPosition())<=100){
                $this->effects($p, [["REGENERATION",100,0],["STRENGTH",100,0],["RESISTANCE",100,0]]);
                if($r["pulse"]<=time()){$this->effects($p, [[["REGENERATION",100,2],["STRENGTH",100,1],["RESISTANCE",50,2]][random_int(0,2)]]);}
            }} if($r["pulse"]<=time()){$r["pulse"]=time()+6;}
        } unset($r);
    }
    private function clear(Player $p) : void{$this->reveal($p); $uuid=FactionManager::uuid($p); unset($this->lastHit[$uuid],$this->pearls[$uuid],$this->guardian[$uuid],$this->activation[$uuid]); foreach(array_keys($this->hits) as $key){if(str_starts_with($key,$uuid.":")){unset($this->hits[$key]);}}}
    public function onQuit(PlayerQuitEvent $event) : void{$this->clear($event->getPlayer());}
    public function onDeath(PlayerDeathEvent $event) : void{$this->clear($event->getPlayer());}
    public function shutdown() : void{foreach($this->invisible as $r){$this->reveal($r["player"]);} foreach($this->bards as $r){if(!$r["entity"]->isClosed()){$r["entity"]->flagForDespawn();}} $this->bards=[];}
}
