<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\command;

use CortexPE\Commando\BaseCommand;
use CortexPE\Commando\BaseSubCommand;
use pocketmine\command\CommandSender;
use pocketmine\network\mcpe\protocol\types\command\CommandOverload;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;

final class HcfCommand extends BaseCommand{
    public function __construct(private HardCoreFactions $core, private CommandRegistry $registry, string $name, private array $definition, private object $metadata){
        parent::__construct($core, $name, $metadata->getDescription() ?? "", $metadata->getAliases());
        $this->setPermissionMessage($core->getMessages()->get("command_no_permission"));
        $this->setErrorFormats([
            self::ERR_INVALID_ARG_VALUE => $core->getMessages()->get("command_invalid_argument"),
            self::ERR_TOO_MANY_ARGUMENTS => $core->getMessages()->get("command_too_many_arguments"),
            self::ERR_INSUFFICIENT_ARGUMENTS => $core->getMessages()->get("command_missing_arguments"),
            self::ERR_NO_ARGUMENTS => $core->getMessages()->get("command_no_arguments")
        ]);
    }
    protected function prepare() : void{
        $this->setPermission($this->metadata->getPermission());
        $this->addConstraint(new HcfConstraint($this, $this->core, $this->definition));
        foreach($this->definition["args"] as $position => $argument){$this->registerArgument($position, new HcfArgument($this->registry, $argument));}
        foreach($this->definition["subs"] as $name => $definition){$this->registerSubCommand(new HcfSubCommand($this->core, $this->registry, $this->getName(), $name, $definition));}
    }
    public function onRun(CommandSender $sender, string $aliasUsed, array $args) : void{
        $this->core->dispatchHcfCommand($sender, $this->getName(), $this->getRawArguments());
    }
    /** Keep native visibility/permissions, with a separate suggestion set for each NPC action. */
    public function getNetworkOverloads(CommandSender $sender) : array{
        $result=[];
        foreach(parent::getNetworkOverloads($sender) as $overload){
            $parameters=$overload->getParameters();$prefix=$parameters[0] ?? null;
            $name=$prefix?->enum?->getValues()[0] ?? null;
            $variants=$this->definition['subs'][$name]['variants'] ?? null;
            if($variants===null){$result[]=$overload;continue;}
            foreach($variants as $arguments){
                $branch=[clone $prefix];
                foreach($arguments as $spec){$branch[]=(new HcfArgument($this->registry,$spec))->getNetworkParameterDataFor($sender);}
                $result[]=new CommandOverload(false,$branch);
            }
        }
        return $result;
    }
}

final class HcfSubCommand extends BaseSubCommand{
    public function __construct(private HardCoreFactions $core, private CommandRegistry $registry, private string $rootName, string $name, private array $definition){
        parent::__construct($name, "", $definition["aliases"]);
    }
    protected function prepare() : void{
        if($this->definition["permission"] !== null){$this->setPermission($this->definition["permission"]);}
        $this->addConstraint(new HcfConstraint($this, $this->core, $this->definition));
        foreach($this->definition["args"] as $position => $argument){$this->registerArgument($position, new HcfArgument($this->registry, $argument));}
    }
    public function onRun(CommandSender $sender, string $aliasUsed, array $args) : void{
        $this->core->dispatchHcfCommand($sender, $this->rootName, $this->parent->getRawArguments());
    }
}
