<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\presentation;

use pocketmine\player\chat\ChatFormatter;

final class HcfChatFormatter implements ChatFormatter{
    public function __construct(private string $layout){}
    public function format(string $username, string $message) : string{
        return strtr($this->layout, ["{{msg}}" => $message, "{message}" => $message, "{playerName}" => $username]);
    }
}
