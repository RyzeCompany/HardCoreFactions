<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\ui;

use pocketmine\block\inventory\BlockInventory;
use pocketmine\inventory\DelegateInventory;
use pocketmine\inventory\Inventory;
use pocketmine\world\Position;

/** Writes directly to the native personal inventory, including during autosaves. */
final class PersonalChestInventory extends DelegateInventory implements BlockInventory{
    public function __construct(private Position $holder, Inventory $inventory){parent::__construct($inventory);}
    public function getHolder() : Position{return $this->holder;}
}
