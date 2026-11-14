<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\command;

use pocketmine\command\Command;
use pocketmine\command\CommandOverloadProvider;
use pocketmine\command\CommandSender;
use pocketmine\network\mcpe\protocol\types\command\CommandHardEnum;
use pocketmine\network\mcpe\protocol\types\command\CommandOverload;
use pocketmine\network\mcpe\protocol\types\command\CommandParameter;
use pocketmine\player\Player;
use pocketmine\plugin\Plugin;
use pocketmine\plugin\PluginOwned;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;

/**
 * Experimental opt-in control group that bypasses Commando and HcfCommand.
 * Both probes are processed by RyzeMP's CommandMetadata / packet serializer.
 */
final class CrateProbeNative extends Command implements CommandOverloadProvider, PluginOwned{
    public function __construct(private HardCoreFactions $core){
        parent::__construct('crateprobenative', 'Diagnostic: direct RyzeMP command enum path');
        $this->setPermission('hardcorefactions.crate.admin');
    }

    public function getOwningPlugin() : Plugin{
        return $this->core;
    }

    public function testPermissionSilent(CommandSender $target, ?string $permission = null) : bool{
        return parent::testPermissionSilent($target, $permission) &&
            (!$target instanceof Player || $this->core->getServer()->isOp($target->getName()));
    }

    public function getNetworkOverloads(CommandSender $sender) : array{
        if(!$this->core->isEnabled() || !$this->testPermissionSilent($sender)){return [];}
        return [new CommandOverload(false, [
            CommandParameter::enum('namecrate',
                new CommandHardEnum('hcf:crateprobe:native:namecrate', ['King', 'Zeus']), 0),
            CommandParameter::enum('effect',
                new CommandHardEnum('hcf:crateprobe:native:effect', ['NONE', 'HEART']), 0)
        ])];
    }

    public function execute(CommandSender $sender, string $commandLabel, array $args) : bool{
        if(!$this->core->isEnabled() || !$this->testPermission($sender)){return true;}
        if(count($args) !== 2 ||
            !in_array(strtolower($args[0]), ['king', 'zeus'], true) ||
            !in_array(strtoupper($args[1]), ['NONE', 'HEART'], true)){
            $sender->sendMessage('§cUsage: /crateprobenative <King|Zeus> <NONE|HEART>');
            return true;
        }
        $sender->sendMessage('§aCrateProbe Native OK: ' . $args[0] . ' ' . $args[1]);
        return true;
    }
}
