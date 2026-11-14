<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\combat;

use Closure;
use pocketmine\command\CommandSender;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\event\entity\EntityCombustByEntityEvent;
use pocketmine\entity\projectile\Projectile;
use pocketmine\player\Player;
use pocketmine\Server;
use pocketmine\world\Position;
use RyzeMCBE\HardCoreFactions\claim\ClaimManager;
use RyzeMCBE\HardCoreFactions\faction\FactionManager;
use RyzeMCBE\HardCoreFactions\Messages;
use RyzeMCBE\HardCoreFactions\storage\StateStore;

final class CombatManager{
    private ?Closure $staffGuard=null;
    public function setStaffGuard(Closure $guard) : void{$this->staffGuard=$guard;}
    private CombatState $state;
    private Closure $clock;
    private array $noticeAt = [];

    public function applyConfiguration(array $settings) : void{$this->state->configure($settings["pvp-timer-seconds"],$settings["combat-tag-seconds"]);}
    public function __construct(private StateStore $storage, private FactionManager $factions,
        private ClaimManager $claims, private Server $server, private Messages $messages,
        int $pvpSeconds = 3600, int $tagSeconds = 25, ?Closure $clock = null){
        $this->state = new CombatState($storage->collection("combat"), $pvpSeconds, $tagSeconds);
        $this->clock = $clock ?? static fn() : int => time();
    }

    private function now() : int{return ($this->clock)();}
    public function state() : CombatState{return $this->state;}

    public function connect(Player $player) : void{
        $this->state->connect(FactionManager::uuid($player), !$player->hasPlayedBefore(), $this->now(),
            $this->claims->isSpawn($player->getPosition()));
        $this->flush();
    }

    public function disconnect(Player $player) : void{
        $uuid = FactionManager::uuid($player);
        $this->state->disconnect($uuid, $this->now());
        unset($this->noticeAt[$uuid]);
        $this->flush();
    }

    public function location(Player $player, Position $destination) : void{
        $this->state->location(FactionManager::uuid($player), $this->now(), $this->claims->isSpawn($destination));
    }

    public function pvpRemaining(Player $player) : int{return $this->state->pvpRemaining(FactionManager::uuid($player), $this->now());}
    public function tagRemaining(Player $player) : int{return $this->state->tagRemaining(FactionManager::uuid($player), $this->now());}

    public function death(Player $player) : void{
        $this->state->death(FactionManager::uuid($player));
        $this->flush();
    }

    public function respawn(Player $player, Position $position) : void{
        $this->state->respawn(FactionManager::uuid($player), $this->now(), $this->claims->isSpawn($position));
        $this->flush();
    }

    /** Called once per second; SQL writes stay on the libasynql worker. */
    public function tick() : void{
        foreach($this->server->getOnlinePlayers() as $player){$this->location($player, $player->getPosition());}
        $this->flush();
    }

    public function flush() : void{
        if($this->storage->isReady() && $this->state->consumeDirty()){
            $this->storage->replace("combat", $this->state->snapshot());
            $this->storage->flush();
        }
    }

    public function execute(CommandSender $sender, array $args) : bool{
        if(!$sender instanceof Player){$sender->sendMessage("§cEste comando requiere un jugador."); return true;}
        if(count($args) !== 1 || strtolower($args[0]) !== "enable"){
            $sender->sendMessage("§e/pvp enable §7(To deactivate your invincibility)"); return true;
        }
        $disabled = $this->state->enablePvp(FactionManager::uuid($sender), $this->now());
        $sender->sendMessage($this->messages->get($disabled ? "player_invisibility_enable_correnctly" : "player_invincibility_is_enable"));
        $this->flush();
        return true;
    }

    private function notice(Player $player, string $key, array $parameters = []) : void{
        $uuid = FactionManager::uuid($player); $now = $this->now();
        if(($this->noticeAt[$uuid] ?? 0) > $now){return;}
        $this->noticeAt[$uuid] = $now + 3;
        $player->sendMessage($this->messages->get($key, $parameters));
    }

    /** No blanket command bans: future home teleports share this destination check. */
    public function canEnter(Player $player, Position $from, Position $to) : bool{
        $reason=$this->entryRestriction($player,$from,$to);
        if($reason!==null){$this->notice($player,$reason);return false;}return true;
    }
    /** Shared, side-effect-free rule for movement and client-only barriers. */
    public function entryRestriction(Player $player,Position $from,Position $to) : ?string{
        if($this->staffGuard!==null&&($this->staffGuard)($player)){return null;}
        $state=$this->factions->state();
        $destination=$state->regionAt($to->getWorld()->getFolderName(),$to->getFloorX(),$to->getFloorZ());
        if($destination===null){return null;}
        $origin=$state->regionAt($from->getWorld()->getFolderName(),$from->getFloorX(),$from->getFloorZ());
        if($from->getWorld()===$to->getWorld()&&($origin['id']??null)===$destination['id']){return null;}
        if($destination['type']==='spawn'&&$this->tagRemaining($player)>0){return 'player_is_in_combatTag';}
        if($destination['type']==='faction'&&$this->pvpRemaining($player)>0&&!$state->info($destination['id'],$this->now())['raidable']){return 'player_not_enter_zone_with_invincibility';}
        return null;
    }

    public function protectDamage(EntityDamageEvent $event) : void{
        if($event->isCancelled()){return;}
        $victim = $event->getEntity();
        $attacker = $event instanceof EntityDamageByEntityEvent ? $event->getDamager() : null;
        if($attacker instanceof Projectile){$attacker=$attacker->getOwningEntity();}
        if($victim instanceof Player && $attacker instanceof Player && $this->pvpRemaining($attacker) > 0){
            $event->cancel();
            if(!$this->claims->isSpawn($attacker->getPosition())){$this->notice($attacker, "player_have_invincibility");}
        }
        if($victim instanceof Player && $this->pvpRemaining($victim) > 0){
            $event->cancel();
            if($attacker instanceof Player && !$this->claims->isSpawn($victim->getPosition())){
                $this->notice($attacker, "other_player_have_invincibility", ["playerName" => $victim->getName(),
                    "time" => self::formatTime($this->pvpRemaining($victim))]);
            }
        }
    }

    public function acceptedHit(EntityDamageByEntityEvent $event) : void{
        if($event->isCancelled() || !in_array($event->getCause(), [EntityDamageEvent::CAUSE_ENTITY_ATTACK, EntityDamageEvent::CAUSE_PROJECTILE], true)){return;}
        $a = $event->getDamager(); $b = $event->getEntity();
        if($a instanceof Projectile){$a=$a->getOwningEntity();}
        if(!$a instanceof Player || !$b instanceof Player || $a === $b || ($this->factions->sameFaction($a,$b) &&
            !$this->factions->state()->canFriendlyFire(FactionManager::uuid($a),FactionManager::uuid($b))) ||
            $this->claims->isSpawn($a->getPosition()) || $this->claims->isSpawn($b->getPosition()) ||
            $this->claims->isGod($a) || $this->claims->isGod($b)){return;}
        $this->state->tag(FactionManager::uuid($a), FactionManager::uuid($b), $this->now());
        $this->flush();
    }

    /** RyzeMP applies a flaming projectile's fire separately from its damage. */
    public function protectCombust(EntityCombustByEntityEvent $event) : void{
        $victim = $event->getEntity();
        if(!$victim instanceof Player){return;}
        $source = $event->getCombuster();
        $attacker = $source instanceof Projectile ? $source->getOwningEntity() : $source;
        if($this->pvpRemaining($victim) > 0 || $this->claims->isSpawn($victim->getPosition()) || $this->claims->isGod($victim) ||
            ($attacker instanceof Player && ($this->pvpRemaining($attacker) > 0 ||
                $this->claims->isSpawn($attacker->getPosition()) || ($this->factions->sameFaction($attacker,$victim) &&
                !$this->factions->state()->canFriendlyFire(FactionManager::uuid($attacker),FactionManager::uuid($victim)))))){
            $event->cancel();
        }
    }

    public function canPickup(Player $player) : bool{
        return $this->claims->isSpawn($player->getPosition()) || $this->pvpRemaining($player) === 0;
    }

    private static function formatTime(int $seconds) : string{
        return \RyzeMCBE\HardCoreFactions\presentation\ScoreRows::time($seconds, true);
    }
}
