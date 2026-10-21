<?php
declare(strict_types=1);
namespace RyzeMCBE\HardCoreFactions\ability;

use Closure;
use pocketmine\entity\Location;
use pocketmine\entity\Skin;

/** Compatibility name; all behavior belongs to the shared NPC entity. */
final class AbilityNpc extends \RyzeMCBE\HardCoreFactions\npc\NpcEntity{
    public function __construct(Location $location, Skin $skin, Closure $open){parent::__construct($location, $skin, $open, 'Abilities');}
}
