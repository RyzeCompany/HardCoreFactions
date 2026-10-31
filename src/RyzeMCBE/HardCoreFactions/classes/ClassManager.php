<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\classes;

use pocketmine\entity\effect\EffectInstance;
use pocketmine\entity\effect\VanillaEffects;
use pocketmine\entity\projectile\Arrow;
use pocketmine\event\entity\EntityDamageByChildEntityEvent;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\item\Item;
use pocketmine\item\VanillaItems;
use pocketmine\player\Player;
use pocketmine\scheduler\ClosureTask;
use pocketmine\utils\Config;
use RyzeMCBE\HardCoreFactions\faction\FactionManager;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;

final class ClassManager{
    private ClassRules $rules;
    private array $settings;
    private array $itemNames = [];
    private array $equipped = [];
    private array $energy = [];
    private array $leases = [];
    private array $passiveNames = [];
    private array $archerMarks = [];
    private array $rogueUntil = [];
    private array $ninja = [];
    private array $activationTick = [];
    private array $noticeAt = [];

    public function applyConfiguration(self $candidate) : void{
        $this->settings=$candidate->settings; $this->rules=$candidate->rules; $this->itemNames=$candidate->itemNames;
    }
    public function __construct(private HardCoreFactions $core, ?array $settings = null){
        $core->saveResource("classes.yml");
        $this->settings = $settings ?? (new Config($core->getDataFolder() . "classes.yml", Config::YAML))->getAll();
        $this->rules = new ClassRules($this->settings["classes"] ?? []);
        foreach($this->rules->definitions() as $definition){
            foreach(array_merge($definition["armor"], array_keys($definition["abilities"] ?? []), array_keys($definition["held"] ?? [])) as $name){
                // Existing classes.yml uses Minecraft aliases, while RyzeMP's
                // leather factories are named CAP, TUNIC and PANTS.
                $method = match($name){
                    "leather_helmet" => "LEATHER_CAP",
                    "leather_chestplate" => "LEATHER_TUNIC",
                    "leather_leggings" => "LEATHER_PANTS",
                    default => strtoupper($name)
                };
                if(!is_callable([VanillaItems::class, $method])){
                    throw new \RuntimeException("Objeto de clase no compatible con RyzeMP en classes.yml: " . $name);
                }
                $item = VanillaItems::$method();
                $this->itemNames[$item->getTypeId()] = $name;
            }
        }
        // Legacy 351 split into these item types in RyzeMP's modern item API.
        foreach([VanillaItems::INK_SAC(), VanillaItems::BONE_MEAL(), VanillaItems::COCOA_BEANS(), VanillaItems::LAPIS_LAZULI()] as $dye){
            $this->itemNames[$dye->getTypeId()] = "dye";
        }
    }

    public function classOf(Player $player) : ?string{
        if(!$player->isAlive() || $this->core->isStaff($player)){return null;}
        $a = $player->getArmorInventory();
        return $this->rules->detect(array_map(fn(Item $item) => $this->itemNames[$item->getTypeId()] ?? "",
            [$a->getHelmet(), $a->getChestplate(), $a->getLeggings(), $a->getBoots()]));
    }
    public function energy(Player $player) : int{return $this->energy[FactionManager::uuid($player)][$this->classOf($player) ?? ""] ?? 0;}
    public function maxEnergy(Player $player) : int{return (int)($this->settings['classes'][$this->classOf($player)??'']['max-energy']??0);}
    public function archerRemaining(Player $player) : int{return max(0, ($this->archerMarks[FactionManager::uuid($player)] ?? 0) - time());}
    public function rogueRemaining(Player $player) : int{return max(0, ($this->rogueUntil[FactionManager::uuid($player)] ?? 0) - time());}

    private function syncClass(Player $player) : ?string{
        $uuid = FactionManager::uuid($player); $class = $this->classOf($player);
        $old = $this->equipped[$uuid] ?? null;
        if($old === $class){return $class;}
        foreach(array_keys($this->leases[$uuid] ?? []) as $name){$this->release($player, $name);}
        $this->equipped[$uuid] = $class;
        if($old !== null){$player->sendMessage($this->core->getMessages()->get("class_deactivated", ["class" => ucfirst($old)]));}
        if($class !== null){$player->sendMessage($this->core->getMessages()->get("class_activated", ["class" => ucfirst($class)]));}
        return $class;
    }

    private function notice(Player $player, string $key, array $parameters = []) : void{
        $uuid = FactionManager::uuid($player);
        if(($this->noticeAt[$uuid] ?? 0) > time()){return;}
        $this->noticeAt[$uuid] = time() + 3;
        $player->sendMessage($this->core->getMessages()->get($key, $parameters));
    }

    private function effect(string $name, int $ticks, int $amplifier) : EffectInstance{
        $method = strtoupper($name);
        return new EffectInstance(VanillaEffects::$method(), $ticks, $amplifier);
    }

    /** Own only effects we actually installed; never erase somebody else's potion. */
    private function ownEffect(Player $player, string $name, int $ticks, int $amplifier) : void{
        $uuid = FactionManager::uuid($player); $effects = $player->getEffects();
        $new = $this->effect($name, $ticks, $amplifier); $current = $effects->get($new->getType());
        $lease = $this->leases[$uuid][$name] ?? null;
        if(!$effects->canAdd($new)){return;}
        $previous = $lease !== null && $current === $lease["instance"] ? $lease["previous"] : ($current === null ? null : clone $current);
        $at = $lease !== null && $current === $lease["instance"] ? $lease["at"] : microtime(true);
        if($effects->add($new)){$this->leases[$uuid][$name] = ["instance" => $new, "previous" => $previous, "at" => $at];}
    }

    private function release(Player $player, string $name) : void{
        $uuid = FactionManager::uuid($player); $lease = $this->leases[$uuid][$name] ?? null;
        if($lease === null){return;}
        unset($this->leases[$uuid][$name]);
        $effects = $player->getEffects();
        if($effects->get($lease["instance"]->getType()) !== $lease["instance"]){return;}
        $effects->remove($lease["instance"]->getType());
        $previous = $lease["previous"];
        if($previous !== null){
            $previous->decreaseDuration((int) ((microtime(true) - $lease["at"]) * 20));
            if(!$previous->hasExpired()){$effects->add($previous);}
        }
    }

    public function clear(Player $player, bool $quit = false) : void{
        $uuid = FactionManager::uuid($player);
        if(!$quit && ($class = $this->equipped[$uuid] ?? null) !== null){
            $player->sendMessage($this->core->getMessages()->get("class_deactivated", ["class" => ucfirst($class)]));
        }
        foreach(array_keys($this->leases[$uuid] ?? []) as $name){$this->release($player, $name);}
        unset($this->equipped[$uuid], $this->archerMarks[$uuid], $this->passiveNames[$uuid]);
        if($quit){unset($this->energy[$uuid], $this->rogueUntil[$uuid], $this->ninja[$uuid], $this->leases[$uuid], $this->activationTick[$uuid], $this->noticeAt[$uuid]);}
    }

    public function miningSteps() : array{return $this->rules->definition('miner')['progression']??MiningProgression::DEFAULTS;}
    public function refreshMiner(Player $player) : void{
        if($this->classOf($player)!=='miner'){return;}
        $base=$this->rules->definition('miner')['passive']??[];
        $count=(int)($this->core->getStatsManager()->data(FactionManager::uuid($player))['diamonds']??0);
        foreach(MiningProgression::effects($base,$count,$this->miningSteps()) as $name=>$amplifier){$this->ownEffect($player,$name,240,$amplifier);}
    }
    public function tick() : void{
        foreach($this->core->getServer()->getOnlinePlayers() as $player){
            $uuid = FactionManager::uuid($player); $class = $this->syncClass($player);
            $definition = $class === null ? [] : $this->rules->definition($class);
            $max = (int) ($definition["max-energy"] ?? 0);
            if($max > 0){$this->energy[$uuid][$class] = min($max, ($this->energy[$uuid][$class] ?? 0) + 1);}
            $passive = $definition["passive"] ?? [];
            if($class==='miner'){$passive=MiningProgression::effects($passive,(int)($this->core->getStatsManager()->data($uuid)['diamonds']??0),$this->miningSteps());}
            if($class === "miner" && $player->getPosition()->y < 40){$passive["invisibility"] = 1;}
            if($player->isAlive()){
                foreach($player->getArmorInventory()->getContents() as $armor){foreach($armor->getEnchantments() as $enchantment){
                    $type = $enchantment->getType();
                    if($type instanceof \RyzeMCBE\HardCoreFactions\item\ArmorEnchantment && $enchantment->getLevel() > 0){
                        $amplifier = min($type->getMaxLevel(), $enchantment->getLevel()) - 1;
                        $passive[$type->effect] = max($amplifier, $passive[$type->effect] ?? -1);
                    }
                }}
                foreach($this->core->getCustomEnchantmentManager()->passiveEffects($player) as $effect => $amplifier){
                    $passive[$effect] = max($amplifier, $passive[$effect] ?? -1);
                }
            }
            foreach($this->passiveNames[$uuid] ?? [] as $name){if(!array_key_exists($name, $passive)){$this->release($player, $name);}}
            $this->passiveNames[$uuid] = array_keys($passive);
            foreach($passive as $name => $amplifier){$this->ownEffect($player, $name, 240, $amplifier);}
            if($class === "bard" && $this->core->getFactionManager()->state()->getFactionId($uuid) !== null &&
                !$this->core->getClaimManager()->isSpawn($player->getPosition())){
                $name = $this->itemNames[$player->getInventory()->getItemInHand()->getTypeId()] ?? "";
                $held = $definition["held"][$name] ?? null;
                if($held !== null){
                    foreach($this->targets($player, "allies", 250) as $target){
                        $target->getEffects()->add($this->effect($held["effect"], 200, $held["amplifier"]));
                    }
                }
            }
            if(isset($this->ninja[$uuid]) && $this->ninja[$uuid]["activeUntil"] > 0 && $this->ninja[$uuid]["activeUntil"] <= time()){
                $this->ninja[$uuid]["activeUntil"] = 0; $this->ninja[$uuid]["super"] = false;
                $player->sendTitle("§cKatana Ability", "§eNinja cooldowns has been increased");
            }
        }
    }

    private function targets(Player $source, string $scope, float $radiusSquared) : array{
        if($scope === "self"){return [$source];}
        $targets = []; $factions = $this->core->getFactionManager();
        foreach($this->core->getServer()->getOnlinePlayers() as $target){
            if(!$target->isAlive() || $target->getWorld() !== $source->getWorld() ||
                $target->getPosition()->distanceSquared($source->getPosition()) >= $radiusSquared ||
                ($scope === "enemies" && $this->core->getClaimManager()->isSpawn($target->getPosition()))){continue;}
            $same = $target === $source || $factions->sameFaction($source, $target);
            if(($scope === "allies" && $same) || ($scope === "enemies" && !$same && $this->validPvp($source, $target))){$targets[] = $target;}
        }
        return $targets;
    }

    public function useItem(Player $player, Item $item) : bool{
        if(!$this->core->isReady() || !$player->isConnected() || !$player->isAlive() || $player->isSpectator() ||
            $player->hasItemCooldown($item) || $this->core->getLoggerManager()->isPending($player) || $this->core->getDeliveryManager()->pending($player)){return false;}
        if($item->getNamedTag()->getString("HCF_Special", "") !== "" || $item->getNamedTag()->getString("HCF_Crate", "") !== ""){return false;}
        $class = $this->syncClass($player);
        if($class === null){return false;}
        $name = $this->itemNames[$item->getTypeId()] ?? "";
        $ability = $this->rules->definition($class)["abilities"][$name] ?? null;
        if($ability === null){return false;}
        if($this->core->getClaimManager()->isSpawn($player->getPosition()) && !($class === "bard" && $ability["targets"] === "allies")){
            $this->notice($player, "class_ability_in_spawn"); return true;
        }
        if($ability["targets"] === "enemies" && $this->core->getGameplayManager()->sotw()){$this->notice($player, "class_ability_sotw"); return true;}
        if($ability["targets"] === "enemies" && $this->core->getClaimManager()->isGod($player)){$this->notice($player, "class_ability_god"); return true;}
        if($ability["targets"] === "enemies" && $this->core->getCombatManager()->pvpRemaining($player) > 0){
            $player->sendMessage($this->core->getMessages()->get("player_have_invincibility")); return true;
        }
        $uuid = FactionManager::uuid($player); $energy = $this->energy[$uuid][$class] ?? 0;
        $tick = $this->core->getServer()->getTick();
        if(($this->activationTick[$uuid] ?? -1) === $tick){return true;}
        if($energy < $ability["cost"]){
            $player->sendMessage($this->core->getMessages()->get($class . "_not_enough_energy", ["currentEnergy" => $energy, "needEnergy" => $ability["cost"]]));
            return true;
        }
        $this->energy[$uuid][$class] = $energy - $ability["cost"];
        $this->activationTick[$uuid] = $tick;
        $held = $player->getInventory()->getItemInHand(); $held->pop(); $player->getInventory()->setItemInHand($held);
        $effectName = ucwords(str_replace("_", " ", $ability["effect"]));
        $player->sendMessage($this->core->getMessages()->get($class === "mage" ? "mage_use_spell" : $class . "_give_effects",
            ["effectName" => $effectName, "effectLevel" => $ability["amplifier"], "effect" => $effectName]));
        $targets = $this->targets($player, $ability["targets"], (float) ($ability["radius-squared"] ?? 0));
        if($ability["targets"] === "enemies" && $targets === []){$this->notice($player, "class_ability_no_targets");}
        foreach($targets as $target){
            if($target === $player){$this->ownEffect($player, $ability["effect"], $ability["ticks"], $ability["amplifier"]);}
            else{$target->getEffects()->add($this->effect($ability["effect"], $ability["ticks"], $ability["amplifier"]));}
            if($class === "bard" && $target !== $player){$target->sendMessage($this->core->getMessages()->get("bard_global_give_effects",
                ["playerName" => $player->getName(), "effectName" => $effectName, "effectLevel" => $ability["amplifier"]]));}
        }
        return true;
    }

    public function validPvp(Player $a, Player $b) : bool{
        return $this->core->isReady() && $a->isConnected() && $b->isConnected() && $a->isAlive() && $b->isAlive() &&
            !$this->core->isStaff($a) && !$this->core->isStaff($b) && !$this->core->getLoggerManager()->isPending($a) && !$this->core->getLoggerManager()->isPending($b) &&
            !$this->core->getDeliveryManager()->pending($a) && !$this->core->getDeliveryManager()->pending($b) &&
            !$this->core->getGameplayManager()->sotw() && $a !== $b && !$this->core->getFactionManager()->sameFaction($a, $b) &&
            !$this->core->getClaimManager()->isSpawn($a->getPosition()) && !$this->core->getClaimManager()->isSpawn($b->getPosition()) &&
            !$this->core->getClaimManager()->isGod($a) && !$this->core->getClaimManager()->isGod($b) &&
            $this->core->getCombatManager()->pvpRemaining($a) === 0 && $this->core->getCombatManager()->pvpRemaining($b) === 0;
    }

    private function archerHit(EntityDamageByEntityEvent $event) : bool{
        return $event instanceof EntityDamageByChildEntityEvent && $event->getChild() instanceof Arrow &&
            $event->getDamager() instanceof Player && $event->getEntity() instanceof Player &&
            $this->classOf($event->getDamager()) === "archer" && $this->classOf($event->getEntity()) !== "archer";
    }

    public function damage(EntityDamageByEntityEvent $event) : void{
        $a = $event->getDamager(); $b = $event->getEntity();
        if($event->isCancelled() || !$a instanceof Player || !$b instanceof Player || !$this->validPvp($a, $b)){return;}
        if($this->archerRemaining($b) > 0 || $this->archerHit($event)){
            $event->setBaseDamage($event->getBaseDamage() + (float) $this->settings["archer-mark-extra-damage"]);
        }
    }

    public function acceptedHit(EntityDamageByEntityEvent $event) : void{
        $a = $event->getDamager(); $b = $event->getEntity();
        if(!$a instanceof Player || !$b instanceof Player){return;}
        if($event->isCancelled() || !$this->validPvp($a, $b)){
            $abilityHit = ($this->classOf($a) === "rogue" && $event->getCause() === EntityDamageEvent::CAUSE_ENTITY_ATTACK &&
                $a->getInventory()->getItemInHand()->getTypeId() === VanillaItems::GOLDEN_SWORD()->getTypeId()) ||
                ($this->classOf($a) === "archer" && $event instanceof EntityDamageByChildEntityEvent && $event->getChild() instanceof Arrow);
            if($abilityHit){
                if($this->core->getClaimManager()->isSpawn($a->getPosition()) || $this->core->getClaimManager()->isSpawn($b->getPosition())){$this->notice($a,"class_ability_in_spawn");}
                elseif($this->core->getClaimManager()->isGod($a) || $this->core->getClaimManager()->isGod($b)){$this->notice($a,"class_ability_god");}
                elseif($this->core->getGameplayManager()->sotw()){$this->notice($a,"class_ability_sotw");}
            }
            return;
        }
        if($this->archerHit($event)){
            $this->archerMarks[FactionManager::uuid($b)] = time() + (int) $this->settings["archer-mark-seconds"];
            $a->sendMessage($this->core->getMessages()->get("archer_tag_mark_target", ["playerName" => $b->getName(), "playerHealth" => $b->getHealth()]));
        }elseif($event instanceof EntityDamageByChildEntityEvent && $event->getChild() instanceof Arrow && $this->classOf($a) === "archer" && $this->classOf($b) === "archer"){
            $this->notice($a, "archer_cannot_mark_archer");
        }
        if($event->getCause() !== EntityDamageEvent::CAUSE_ENTITY_ATTACK){return;}
        $uuid = FactionManager::uuid($a); $class = $this->classOf($a);
        if($class === "rogue" && $a->getInventory()->getItemInHand()->getTypeId() === VanillaItems::GOLDEN_SWORD()->getTypeId()){
            if($this->rogueRemaining($a) > 0){$this->notice($a, "rogue_ability_cooldown", ["time" => $this->rogueRemaining($a)]); return;}
            if(ClassRules::cardinal($a->getLocation()->yaw) !== ClassRules::cardinal($b->getLocation()->yaw)){$this->notice($a, "rogue_ability_direction"); return;}
            $this->rogueUntil[$uuid] = time() + (int) $this->settings["rogue-cooldown-seconds"];
            $a->getInventory()->setItemInHand(VanillaItems::AIR());
            $this->ownEffect($a, "slowness", 30, 3); $this->ownEffect($a, "blindness", 30, 3);
            $this->trueDamage($a, $b, (float) $this->settings["rogue-backstab-damage"], $event, true);
        }
        if($class === "ninja"){
            $n = $this->ninja[$uuid] ?? ["hits" => 0, "readyAt" => 0, "activeUntil" => 0, "super" => false];
            if($n["activeUntil"] > time() && $n["super"]){$this->trueDamage($a, $b, 1.0, $event);}
            if($a->getInventory()->getItemInHand()->getTypeId() === VanillaItems::STONE_SWORD()->getTypeId() && $n["readyAt"] <= time()){
                if(++$n["hits"] >= 15){
                    $n = ["hits" => 0, "readyAt" => time() + 30, "activeUntil" => time() + 15, "super" => random_int(1, 100) <= 10];
                    $this->ownEffect($a, "strength", 300, 0);
                    $a->sendTitle("§6Katana Ability", "§eNinja cooldowns has been reduced");
                }else{$a->sendMessage("§eYou are missing " . (15 - $n["hits"]) . " hits");}
            }
            $this->ninja[$uuid] = $n;
        }
    }

    private function trueDamage(Player $attacker, Player $victim, float $damage, EntityDamageByEntityEvent $source, bool $backstab = false) : void{
        // Apply after RyzeMP finishes the accepted hit, so lethal backstabs retain
        // that hit's killer/cause instead of firing a death inside an unfinished event.
        $this->core->getScheduler()->scheduleTask(new ClosureTask(function() use ($attacker, $victim, $damage, $source, $backstab) : void{
            if(!$source->isCancelled() && $this->core->isReady() && $victim->isConnected() && $victim->isAlive() && $this->validPvp($attacker, $victim)){
                $victim->setLastDamageCause($source);
                $victim->setHealth(max(0.0, $victim->getHealth() - $damage));
                if($backstab){$attacker->sendMessage($this->core->getMessages()->get("rogue_made_backstab_target", ["playerName" => $victim->getName(), "playerHealth" => $victim->getHealth()]));}
            }
        }));
    }
}
