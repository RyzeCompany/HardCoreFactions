<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\command;

use RyzeMCBE\HardCoreFactions\libs\commando\constraint\BaseConstraint;
use RyzeMCBE\HardCoreFactions\libs\commando\IRunnable;
use pocketmine\command\CommandSender;
use pocketmine\player\Player;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;

final class HcfConstraint extends BaseConstraint{
    public function __construct(IRunnable $context, private HardCoreFactions $core, private array $definition){parent::__construct($context);}
    public function isVisibleTo(CommandSender $sender) : bool{
        return (!$this->definition["player"] || $sender instanceof Player) &&
            (!$this->definition["op"] || ($sender instanceof Player ? $this->core->getServer()->isOp($sender->getName()) : $sender->hasPermission("hardcorefactions.events.admin")));
    }
    public function test(CommandSender $sender, string $aliasUsed, array $args) : bool{return $this->isVisibleTo($sender);}
    public function onFailure(CommandSender $sender, string $aliasUsed, array $args) : void{
        $sender->sendMessage($this->core->getMessages()->get($this->definition["player"] && !$sender instanceof Player ? "command_requires_player" : "command_no_permission"));
    }
}
