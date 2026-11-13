<?php
declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\ui\dynamic;

use Closure;
use pocketmine\item\Item;

/**
 * Immutable logical screen of a fixed-size virtual inventory.
 * Bedrock can't reliably change the native window title without reopening.
 */
final class DynamicMenuPage{
    /**
     * @param array<int, Item> $items
     * @param (Closure(\pocketmine\player\Player, int): void)|null $onSelect
     */
    public function __construct(
        public readonly string $title,
        public readonly array $items,
        public readonly ?Closure $onSelect = null,
        public readonly ?int $exitSlot = 49
    ){}
}
