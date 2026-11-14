<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\command;

use CortexPE\Commando\BaseCommand;
use CortexPE\Commando\args\RawStringArgument;
use pocketmine\command\CommandSender;
use pocketmine\network\mcpe\protocol\types\command\CommandHardEnum;
use pocketmine\network\mcpe\protocol\types\command\CommandParameter;
use pocketmine\player\Player;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;

/**
 * Experimental opt-in command using RyzeMP's embedded Commando builder.
 * No crates, database, or gameplay state are ever touched.
 */
final class CrateProbeCommando extends BaseCommand{
    public function __construct(private HardCoreFactions $core){
        parent::__construct($core, 'crateprobe', 'Diagnostic: Commando command enum path');
    }

    protected function prepare() : void{
        $this->setPermission('hardcorefactions.crate.admin');
        $this->registerArgument(0, new CrateProbeArgument('namecrate', ['King', 'Zeus']));
        $this->registerArgument(1, new CrateProbeArgument('effect', ['NONE', 'HEART']));
    }

    public function testPermissionSilent(CommandSender $target, ?string $permission = null) : bool{
        return parent::testPermissionSilent($target, $permission) &&
            (!$target instanceof Player || $this->core->getServer()->isOp($target->getName()));
    }

    public function onRun(CommandSender $sender, string $aliasUsed, array $args) : void{
        $sender->sendMessage('§aCrateProbe Commando OK: ' . $args['namecrate'] . ' ' . $args['effect']);
    }
}

/** Simple hard-enum argument: deliberately independent of HcfArgument/CommandCatalog. */
final class CrateProbeArgument extends RawStringArgument{
    /** @param list<string> $values */
    public function __construct(string $name, private array $values){
        parent::__construct($name);
    }

    public function canParse(string $testString, CommandSender $sender) : bool{
        foreach($this->values as $value){
            if(strcasecmp($value, $testString) === 0){return true;}
        }
        return false;
    }

    public function getNetworkParameterDataFor(CommandSender $sender) : CommandParameter{
        return CommandParameter::enum($this->getName(),
            new CommandHardEnum('hcf:crateprobe:commando:' . $this->getName(), $this->values), 0);
    }
}
