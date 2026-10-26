<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\ui;

use pocketmine\block\inventory\BlockInventory;
use pocketmine\inventory\SimpleInventory;
use pocketmine\world\Position;

/** Native RyzeMP container protocol without tile animations or world mutations. */
final class ChestMenuInventory extends SimpleInventory implements BlockInventory{
    public function __construct(private Position $holder){parent::__construct(27);}
    public function getHolder() : Position{return $this->holder;}
}
