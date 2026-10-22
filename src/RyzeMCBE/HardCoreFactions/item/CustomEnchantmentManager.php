<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\item;

use pocketmine\block\BlockTypeIds;
use pocketmine\crafting\FurnaceType;
use pocketmine\entity\effect\EffectInstance;
use pocketmine\entity\effect\VanillaEffects;
use pocketmine\event\Listener;
use pocketmine\event\block\BlockBreakEvent;
use pocketmine\event\entity\EntityDamageByChildEntityEvent;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\event\entity\EntityTeleportEvent;
use pocketmine\event\player\PlayerDeathEvent;
use pocketmine\event\player\PlayerMoveEvent;
use pocketmine\event\player\PlayerQuitEvent;
use pocketmine\item\Item;
use pocketmine\item\VanillaItems;
use pocketmine\player\Player;
use pocketmine\scheduler\ClosureTask;
use pocketmine\utils\Config;
use RyzeMCBE\HardCoreFactions\faction\FactionManager;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;

final class CustomEnchantmentManager implements Listener{
    private array $settings;
    private array $lastMove = [];
    private array $walking = [];
    /** @var \WeakMap<EntityDamageByEntityEvent, Item> */
    private \WeakMap $weapons;
    /** @var \WeakMap<EntityDamageByEntityEvent, bool> */
    private \WeakMap $acceptedHits;
    /** @var \WeakMap<PlayerDeathEvent, bool> */
    private \WeakMap $resolvedDeaths;

    public function applyConfiguration(array $settings) : void{$this->settings=$settings;}
    public function __construct(private HardCoreFactions $core){
        $core->saveResource("enchants.yml");
        $this->settings = (new Config($core->getDataFolder() . "enchants.yml", Config::YAML))->getAll();
        $this->weapons = new \WeakMap();
        $this->acceptedHits = new \WeakMap();
        $this->resolvedDeaths = new \WeakMap();
    }

    private function active(Player $player) : bool{
        return $this->core->isReady() && $player->isConnected() && $player->isAlive() && !$player->isSpectator() &&
            !$this->core->getLoggerManager()->isPending($player) && !$this->core->getDeliveryManager()->pending($player);
    }

    public function hasHelmet(Player $player, string $key) : bool{
        if(!$this->active($player)){return false;}
        $helmet = $player->getArmorInventory()->getHelmet();
        return $helmet->getEnchantments() !== [] && CustomEnchantment::level($helmet, $key) > 0;
    }

    /** Merged into ClassManager's effect leases so unequipping preserves other potions. */
    public function passiveEffects(Player $player) : array{
        $effects = [];
        if($this->hasHelmet($player, "glowing")){$effects["night_vision"] = 0;}
        if($this->hasHelmet($player, "water_breathing")){$effects["water_breathing"] = 0;}
        return $effects;
    }

    /** @priority MONITOR */
    public function onMove(PlayerMoveEvent $event) : void{
        $player = $event->getPlayer();
        if($event->isCancelled() || !$this->hasHelmet($player, "implants") || !$player->isOnGround() || $player->isFlying()) {return;}
        $from = $event->getFrom(); $to = $event->getTo();
        if($from->getWorld() === $to->getWorld() && ($from->x - $to->x) ** 2 + ($from->z - $to->z) ** 2 > 0.0001){
            $this->lastMove[FactionManager::uuid($player)] = ["tick" => $this->core->getServer()->getTick(), "event" => $event];
        }
    }

    public function tick() : void{
        $tick = $this->core->getServer()->getTick();
        $interval = max(1, (int) ($this->settings["implants"]["interval-seconds"] ?? 5)) * 20;
        foreach($this->core->getServer()->getOnlinePlayers() as $player){
            $uuid = FactionManager::uuid($player);
            $move = $this->lastMove[$uuid] ?? null;
            if(!$this->hasHelmet($player, "implants") || $move === null || $move["tick"] < $tick - 20 || $move["event"]->isCancelled()){
                unset($this->walking[$uuid], $this->lastMove[$uuid]); continue;
            }
            $this->walking[$uuid] = ($this->walking[$uuid] ?? 0) + 20;
            if($this->walking[$uuid] >= $interval){
                $this->walking[$uuid] = 0;
                $this->feed($player, max(0, (float) ($this->settings["implants"]["food-points"] ?? 1)));
            }
        }
    }

    private function feed(Player $player, float $points) : void{
        $hunger = $player->getHungerManager();
        if($hunger->isHungry()){$hunger->setFood(min($hunger->getMaxFood(), $hunger->getFood() + $points));}
    }

    /**
     * Capture before class abilities can consume or replace the weapon.
     * @priority LOWEST
     */
    public function captureWeapon(EntityDamageByEntityEvent $event) : void{
        $attacker = $event->getDamager();
        if($attacker instanceof Player && $this->active($attacker) && !$event instanceof EntityDamageByChildEntityEvent &&
            $event->getCause() === EntityDamageEvent::CAUSE_ENTITY_ATTACK){
            $this->weapons[$event] = clone $attacker->getInventory()->getItemInHand();
        }
    }

    /** @priority MONITOR */
    public function onHit(EntityDamageByEntityEvent $event) : void{
        $attacker = $event->getDamager(); $victim = $event->getEntity();
        if($event->isCancelled() || $event->getFinalDamage() <= 0 || !$attacker instanceof Player ||
            !$victim instanceof Player || !$this->active($attacker) || !$this->active($victim) ||
            $event instanceof EntityDamageByChildEntityEvent || $event->getCause() !== EntityDamageEvent::CAUSE_ENTITY_ATTACK ||
            !$this->core->getClassManager()->validPvp($attacker, $victim)){return;}
        $this->acceptedHits[$event] = true;
        if(!$this->hasHelmet($attacker, "nutrition") || !$attacker->getHungerManager()->isHungry()){return;}
        $chance = max(0, min(100, (float) ($this->settings["nutrition"]["chance-percent"] ?? 20)));
        if(random_int(1, 10000) > $chance * 100){return;}
        $points = max(0, (float) ($this->settings["nutrition"]["food-points"] ?? 1));
        // MONITOR is still inside damage dispatch: defer until later cancellations are final.
        $this->core->getScheduler()->scheduleTask(new ClosureTask(function() use ($event, $attacker, $points) : void{
            if(!$event->isCancelled() && $event->getFinalDamage() > 0 && $this->active($attacker)){$this->feed($attacker, $points);}
        }));
    }

    /** @priority MONITOR */
    public function onDeath(PlayerDeathEvent $event) : void{
        $victim = $event->getPlayer(); $this->clear($victim);
        if(isset($this->resolvedDeaths[$event])){return;}
        $this->resolvedDeaths[$event] = true;
        $cause = $victim->getLastDamageCause();
        if(!$cause instanceof EntityDamageByEntityEvent || $cause->isCancelled() || $cause->getFinalDamage() <= 0 ||
            !isset($this->acceptedHits[$cause], $this->weapons[$cause])){return;}
        $killer = $cause->getDamager();
        if(!$killer instanceof Player || $killer === $victim || !$this->active($killer)){return;}
        $weapon = $this->weapons[$cause];
        if(CustomEnchantment::level($weapon, "recover") > 0){
            foreach(["regeneration" => [2, 5], "absorption" => [1, 120]] as $name => [$level, $seconds]){
                $level = max(1, min(255, (int) ($this->settings["recover"][$name . "-level"] ?? $level)));
                $seconds = max(0, min(86400, (int) ($this->settings["recover"][$name . "-seconds"] ?? $seconds)));
                if($seconds > 0){$this->effect($killer, $name, $seconds * 20, $level - 1);}
            }
        }
        $rage = CustomEnchantment::level($weapon, "rage");
        $gears = CustomEnchantment::level($weapon, "gears");
        if($rage > 0){$this->effect($killer, "strength", 200, $rage - 1);}
        if($gears > 0){$this->effect($killer, "speed", 600, $gears - 1);}
    }

    private function effect(Player $player, string $name, int $ticks, int $amplifier) : void{
        $method = strtoupper($name);
        $player->getEffects()->add(new EffectInstance(VanillaEffects::$method(), $ticks, $amplifier));
    }

    /**
     * Change the native drop list; RyzeMP still owns breaking, drops and durability.
     * @priority HIGHEST
     */
    public function onBreak(BlockBreakEvent $event) : void{
        if($event->isCancelled() || !$this->active($event->getPlayer()) || CustomEnchantment::level($event->getItem(), "smelting_touch") === 0){return;}
        if(!in_array($event->getBlock()->getTypeId(), [BlockTypeIds::IRON_ORE, BlockTypeIds::DEEPSLATE_IRON_ORE,
            BlockTypeIds::GOLD_ORE, BlockTypeIds::DEEPSLATE_GOLD_ORE, BlockTypeIds::COPPER_ORE, BlockTypeIds::DEEPSLATE_COPPER_ORE,
            BlockTypeIds::COAL_ORE, BlockTypeIds::DEEPSLATE_COAL_ORE, BlockTypeIds::DIAMOND_ORE, BlockTypeIds::DEEPSLATE_DIAMOND_ORE,
            BlockTypeIds::EMERALD_ORE, BlockTypeIds::DEEPSLATE_EMERALD_ORE, BlockTypeIds::LAPIS_LAZULI_ORE, BlockTypeIds::DEEPSLATE_LAPIS_LAZULI_ORE,
            BlockTypeIds::REDSTONE_ORE, BlockTypeIds::DEEPSLATE_REDSTONE_ORE, BlockTypeIds::NETHER_QUARTZ_ORE, BlockTypeIds::NETHER_GOLD_ORE,
            BlockTypeIds::ANCIENT_DEBRIS], true)){return;}
        $recipes = $this->core->getServer()->getCraftingManager()->getFurnaceRecipeManager(FurnaceType::FURNACE);
        $minerals = [VanillaItems::IRON_INGOT()->getTypeId(), VanillaItems::GOLD_INGOT()->getTypeId(), VanillaItems::COPPER_INGOT()->getTypeId(),
            VanillaItems::COAL()->getTypeId(), VanillaItems::DIAMOND()->getTypeId(), VanillaItems::EMERALD()->getTypeId(),
            VanillaItems::LAPIS_LAZULI()->getTypeId(), VanillaItems::REDSTONE_DUST()->getTypeId(), VanillaItems::NETHER_QUARTZ()->getTypeId(),
            VanillaItems::NETHERITE_SCRAP()->getTypeId()];
        $drops = $event->getDrops();
        foreach($drops as $slot => $drop){
            $recipe = $recipes->match($drop);
            if($recipe !== null && in_array($recipe->getResult()->getTypeId(), $minerals, true)){
                $result = $recipe->getResult();
                $drops[$slot] = $result->setCount($result->getCount() * $drop->getCount());
            }
        }
        $event->setDrops($drops);
    }

    private function clear(Player $player) : void{unset($this->lastMove[FactionManager::uuid($player)], $this->walking[FactionManager::uuid($player)]);}
    public function onQuit(PlayerQuitEvent $event) : void{$this->clear($event->getPlayer());}
    /** @priority MONITOR */
    public function onTeleport(EntityTeleportEvent $event) : void{
        if(!$event->isCancelled() && $event->getEntity() instanceof Player){$this->clear($event->getEntity());}
    }
    public function shutdown() : void{
        $this->lastMove = $this->walking = [];
        $this->weapons = new \WeakMap(); $this->acceptedHits = new \WeakMap(); $this->resolvedDeaths = new \WeakMap();
    }
}
