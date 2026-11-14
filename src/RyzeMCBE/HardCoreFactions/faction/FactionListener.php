<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\faction;

use pocketmine\event\Listener;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\entity\projectile\Projectile;
use pocketmine\event\player\PlayerDeathEvent;
use pocketmine\event\player\PlayerJoinEvent;
use pocketmine\event\player\PlayerLoginEvent;
use pocketmine\event\player\PlayerQuitEvent;
use RyzeMCBE\HardCoreFactions\player\StatsManager;
use pocketmine\player\Player;

final class FactionListener implements Listener{

    public function __construct(private FactionManager $factions, private ?StatsManager $stats = null, private ?\RyzeMCBE\HardCoreFactions\HardCoreFactions $core = null){}

    public function onJoin(PlayerJoinEvent $event) : void{
        $this->factions->observe($event->getPlayer());
    }

    /** @priority MONITOR */
    public function onLogin(PlayerLoginEvent $event) : void{
        // RyzeMP adds accepted logins to getOnlinePlayers() before chunks and
        // PlayerJoinEvent. Periodic managers must already know their identity.
        if(!$event->isCancelled()){$this->factions->observe($event->getPlayer());}
    }

    public function onDeath(PlayerDeathEvent $event) : void{
        $player = $event->getPlayer();
        $newDtr = $this->factions->death($player, $this->stats === null);
        if($this->stats !== null){$this->stats->playerDeath($player, $event);}
        if($newDtr !== null){
            if($this->core !== null){
                foreach($this->core->getServer()->getOnlinePlayers() as $member){
                    if($member->isConnected() && $this->factions->sameFaction($member, $player)){
                        $member->sendMessage($this->core->getMessages()->get("faction_player_death", ["playerName" => $player->getName(), "currentDtr" => number_format($newDtr, 2)]));
                    }
                }
            }
        }
    }

    public function onQuit(PlayerQuitEvent $event) : void{$this->factions->forgetSession($event->getPlayer());}

    public function onDamage(EntityDamageByEntityEvent $event) : void{
        if($event->isCancelled()){
            return;
        }
        $victim = $event->getEntity();
        $damager = $event->getDamager();
        if($damager instanceof Projectile){$damager = $damager->getOwningEntity();}
        if($victim instanceof Player && $damager instanceof Player && $this->factions->sameFaction($victim, $damager) &&
            !$this->factions->state()->canFriendlyFire(FactionManager::uuid($damager),FactionManager::uuid($victim))){
            $event->cancel();
            if($this->core !== null){$damager->sendMessage($this->core->getMessages()->get("faction_not_damage_member", ["playerName" => $victim->getName()]));}
        }
    }
}

