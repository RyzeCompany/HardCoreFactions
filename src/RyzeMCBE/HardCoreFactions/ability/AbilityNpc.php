<?php
declare(strict_types=1);
namespace RyzeMCBE\HardCoreFactions\ability;

use Closure;
use pocketmine\entity\Human;
use pocketmine\entity\Location;
use pocketmine\entity\NeverSavedWithChunkEntity;
use pocketmine\entity\Skin;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\math\Vector3;
use pocketmine\player\Player;

/** One SQL-owned NPC. The hologram is rendered separately, line by line. */
final class AbilityNpc extends Human implements NeverSavedWithChunkEntity{
    public function __construct(Location $location, Skin $skin, private Closure $open){
        parent::__construct($location, $skin); $this->setCanSaveWithChunk(false);
        $this->setNameTag("Abilities"); $this->setHasGravity(false); $this->setNoClientPredictions(); $this->setNameTagVisible(false);
    }
    public function onInteract(Player $player, Vector3 $clickPos) : bool{($this->open)($player); return true;}
    public function attack(EntityDamageEvent $source) : void{
        $source->cancel(); $source->call(); $source->cancel();
        if($source instanceof EntityDamageByEntityEvent && $source->getCause() === EntityDamageEvent::CAUSE_ENTITY_ATTACK && $source->getDamager() instanceof Player){($this->open)($source->getDamager());}
    }
    public function getDrops() : array{return [];}
    public function getXpDropAmount() : int{return 0;}
}
