<?php
declare(strict_types=1);
namespace RyzeMCBE\HardCoreFactions\item;

use pocketmine\inventory\Inventory;
use pocketmine\inventory\transaction\action\SlotChangeAction;
use pocketmine\item\VanillaItems;

/** Accept only a balanced two-slot swap owned by this player's main/cursor inventories. */
final class EnchantmentBookTransaction{
    public static function plan(array $actions, Inventory $main, Inventory $cursor) : ?array{
        $actions = array_values($actions);
        if(count($actions) !== 2){return null;}
        foreach($actions as $action){
            if(!$action instanceof SlotChangeAction || !in_array($action->getInventory(), [$main, $cursor], true)){return null;}
        }
        [$a, $b] = $actions;
        if($a->getInventory() === $b->getInventory() && $a->getSlot() === $b->getSlot()){return null;}
        if($a->getSourceItem()->isNull() || $b->getSourceItem()->isNull() ||
            !$a->getSourceItem()->equalsExact($b->getTargetItem()) || !$b->getSourceItem()->equalsExact($a->getTargetItem())){return null;}
        if(!EnchantmentBook::marked($a->getSourceItem()) && !EnchantmentBook::marked($b->getSourceItem())){return null;}
        foreach($actions as $action){
            if(!$action->getInventory()->getItem($action->getSlot())->equalsExact($action->getSourceItem())){return null;}
        }
        if(!EnchantmentBook::marked($a->getSourceItem())){[$a, $b] = [$b, $a];}
        $result = EnchantmentBook::result($a->getSourceItem(), $b->getSourceItem());
        // Never leave the result on the temporary cursor: the native character save owns it.
        if($b->getInventory() === $cursor){[$a, $b] = [$b, $a];}
        return [[$a->getInventory(), $a->getSlot(), VanillaItems::AIR()], [$b->getInventory(), $b->getSlot(), $result]];
    }
}
