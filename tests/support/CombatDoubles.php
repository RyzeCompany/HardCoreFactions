<?php

declare(strict_types=1);

// Narrow event doubles with signatures checked against RyzeMCBE/RyzeMP.
namespace pocketmine\event{
    interface Listener{}
    trait TestCancellation{
        public function call() : void{}
        private bool $cancelled = false;
        public function cancel() : void{$this->cancelled = true;}
        public function isCancelled() : bool{return $this->cancelled;}
    }
}
namespace pocketmine\scheduler{
    class ClosureTask{public function __construct(public \Closure $closure){}}
}
namespace pocketmine\event\entity{
    use pocketmine\event\TestCancellation;
    use pocketmine\world\Position;
    class EntityDamageEvent{
        use TestCancellation;
        public const CAUSE_CONTACT=0, CAUSE_ENTITY_ATTACK=1, CAUSE_PROJECTILE=2, CAUSE_SUFFOCATION=3, CAUSE_FALL=4,
            CAUSE_FIRE=5, CAUSE_FIRE_TICK=6, CAUSE_LAVA=7, CAUSE_DROWNING=8, CAUSE_BLOCK_EXPLOSION=9,
            CAUSE_ENTITY_EXPLOSION=10, CAUSE_VOID=11, CAUSE_SUICIDE=12, CAUSE_MAGIC=13, CAUSE_CUSTOM=14,
            CAUSE_STARVATION=15, CAUSE_FALLING_BLOCK=16;
        public function __construct(private object $entity, private int $cause = self::CAUSE_FALL){}
        private float $damage = 2;
        public function getBaseDamage() : float{return $this->damage;}
        private array $modifiers=[];
        public function getModifier(int $type) : float{return $this->modifiers[$type]??0.0;}
        public function setModifier(float $damage,int $type) : void{$this->modifiers[$type]=$damage;}
        public function getFinalDamage() : float{return $this->damage+array_sum($this->modifiers);}
        public function setBaseDamage(float $damage) : void{$this->damage=$damage;}
        public function getEntity() : object{return $this->entity;}
        public function getCause() : int{return $this->cause;}
    }
    class EntityDamageByEntityEvent extends EntityDamageEvent{
        public function __construct(private ?object $damager, object $entity, int $cause = self::CAUSE_ENTITY_ATTACK,float $damage=2){parent::__construct($entity, $cause);$this->setBaseDamage($damage);}
        public function getDamager() : ?object{return $this->damager;}
    }
    class EntityDamageByChildEntityEvent extends EntityDamageByEntityEvent{public ?object $child=null; public function getChild() : ?object{return $this->child;}}
    class EntityCombustByEntityEvent{
        use TestCancellation;
        public function __construct(private object $combuster, private object $entity){}
        public function getCombuster() : object{return $this->combuster;}
        public function getEntity() : object{return $this->entity;}
    }
    class ProjectileLaunchEvent{
        use TestCancellation;
        public function __construct(private object $entity){}
        public function getEntity() : object{return $this->entity;}
    }
    class EntityTeleportEvent{
        use TestCancellation;
        public function __construct(private object $entity, private Position $from, private Position $to){}
        public function getEntity() : object{return $this->entity;}
        public function getFrom() : Position{return $this->from;}
        public function getTo() : Position{return $this->to;}
    }
    class EntityItemPickupEvent{
        use TestCancellation;
        public function __construct(private object $entity, private object $origin){}
        public function getEntity() : object{return $this->entity;}
        public function getOrigin() : object{return $this->origin;}
    }
}
namespace pocketmine\entity\object{class ItemEntity{}}
namespace pocketmine\entity\projectile{
    class EnderPearl extends Projectile{}
    class Projectile{
        public function __construct(private ?object $owner){}
        public function getOwningEntity() : ?object{return $this->owner;}
    }
}
namespace pocketmine\event\player{
    use pocketmine\event\TestCancellation;
    use pocketmine\player\Player;
    use pocketmine\world\Position;
    class PlayerJoinEvent{
        private string $joinMessage = "native join";
        public function __construct(private Player $player){}
        public function getPlayer() : Player{return $this->player;}
        public function setJoinMessage(string $message) : void{$this->joinMessage = $message;}
        public function getJoinMessage() : string{return $this->joinMessage;}
    }
    class PlayerQuitEvent extends PlayerJoinEvent{
        private string $quitMessage = "native quit";
        public function setQuitMessage(string $message) : void{$this->quitMessage = $message;}
        public function getQuitMessage() : string{return $this->quitMessage;}
    }
    class PlayerLoginEvent extends PlayerJoinEvent{
        use TestCancellation;
        private string $kickMessage = "Plugin reason";
        public function setKickMessage(string $message) : void{$this->kickMessage = $message;}
        public function getKickMessage() : string{return $this->kickMessage;}
    }
    class PlayerDeathEvent extends PlayerJoinEvent{
        private string $deathMessage = "native death";
        public function setDeathMessage(string $message) : void{$this->deathMessage = $message;}
        public function getDeathMessage() : string{return $this->deathMessage;}
    }
    class PlayerItemUseEvent extends PlayerJoinEvent{
        use TestCancellation;
        public function __construct(Player $player, private \pocketmine\item\Item $item){parent::__construct($player);}
        public function getItem() : \pocketmine\item\Item{return $this->item;}
    }
    class PlayerItemConsumeEvent extends PlayerJoinEvent{
        use TestCancellation;
        public function __construct(Player $player, private \pocketmine\item\Item $item){parent::__construct($player);}
        public function getItem() : \pocketmine\item\Item{return $this->item;}
    }
    class PlayerRespawnEvent extends PlayerJoinEvent{
        public function __construct(Player $player, private Position $position){parent::__construct($player);}
        public function getRespawnPosition() : Position{return $this->position;}
    }
    class PlayerMoveEvent extends PlayerJoinEvent{
        use TestCancellation;
        public function __construct(Player $player, private Position $from, private Position $to){parent::__construct($player);}
        public function getFrom() : Position{return $this->from;}
        public function getTo() : Position{return $this->to;}
    }
}
