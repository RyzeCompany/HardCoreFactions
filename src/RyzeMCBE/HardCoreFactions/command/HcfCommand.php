<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\command;

use RyzeMCBE\HardCoreFactions\libs\commando\BaseCommand;
use RyzeMCBE\HardCoreFactions\libs\commando\BaseSubCommand;
use pocketmine\command\CommandSender;
use pocketmine\player\Player;
use pocketmine\network\mcpe\protocol\types\command\CommandOverload;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;

final class HcfCommand extends BaseCommand{
    private array $rawArguments = [];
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
        foreach($this->definition["subs"] as $name => $definition){$this->registerSubCommand(new HcfSubCommand($this->core, $this->registry, $this->getName(), $name, $definition, $this->definition));}
    }
    public function rememberArguments(array $arguments) : void{$this->rawArguments = $arguments;}
    public function testPermissionSilent(CommandSender $target, ?string $permission = null) : bool{
        if(in_array($this->getName(), ['prefix', 'money'], true) && $target instanceof Player && $this->core->getServer()->isOp($target->getName())){return true;}
        return parent::testPermissionSilent($target, $permission);
    }
    public function getRawArguments() : array{return $this->rawArguments;}
    public function parseArguments(array $rawArgs, CommandSender $sender) : array{
        $this->rememberArguments($rawArgs);
        return parent::parseArguments($rawArgs, $sender);
    }
    public function onRun(CommandSender $sender, string $aliasUsed, array $args) : void{
        if($args === []){$this->rawArguments = [];}
        $this->core->dispatchHcfCommand($sender, $this->getName(), $this->rawArguments);
    }
    /** Metadata adapter for packaged Commando; execution uses the original virion parser. */
    public function getNetworkOverloads(CommandSender $sender) : array{
        if(!$this->testPermissionSilent($sender)){return [];}
        foreach($this->getConstraints() as $constraint){if(!$constraint->isVisibleTo($sender)){return [];}}
        $result = [];
        foreach($this->definition['subs'] as $name => $definition){
            $sub = $this->getSubCommands()[$name];
            if(!$sub->testPermissionSilent($sender)){continue;}
            foreach($sub->getConstraints() as $constraint){if(!$constraint->isVisibleTo($sender)){continue 2;}}
            $prefix = \pocketmine\network\mcpe\protocol\types\command\CommandParameter::enum('subcommand',
                new \pocketmine\network\mcpe\protocol\types\command\CommandHardEnum('hcf:' . $this->getName() . ':' . $name, [$name, ...$definition['aliases']]), 0);
            foreach($definition['variants'] ?? [$definition['args']] as $arguments){
                $parameters = [clone $prefix];
                foreach($arguments as $spec){$parameters[] = (new HcfArgument($this->registry, $spec))->getNetworkParameterDataFor($sender);}
                $result[] = new CommandOverload(false, $parameters);
            }
        }
        $parameters = [];
        foreach($this->definition['args'] as $spec){$parameters[] = (new HcfArgument($this->registry, $spec))->getNetworkParameterDataFor($sender);}
        $result[] = new CommandOverload(false, $parameters);
        return $result;
    }
}

final class HcfSubCommand extends BaseSubCommand{
    private array $rawArguments = [];
    public function __construct(private HardCoreFactions $core, private CommandRegistry $registry, private string $rootName, string $name, private array $definition, private array $rootDefinition){
        parent::__construct($name, "", $definition["aliases"]);
    }
    protected function prepare() : void{
        if($this->definition["permission"] !== null){$this->setPermission($this->definition["permission"]);}
        $this->addConstraint(new HcfConstraint($this, $this->core, $this->rootDefinition));
        $this->addConstraint(new HcfConstraint($this, $this->core, $this->definition));
        foreach($this->definition["args"] as $position => $argument){$this->registerArgument($position, new HcfArgument($this->registry, $argument));}
    }
    public function parseArguments(array $rawArgs, CommandSender $sender) : array{
        $this->parent->rememberArguments([$this->getName(), ...$rawArgs]);
        return parent::parseArguments($rawArgs, $sender);
    }
    public function onRun(CommandSender $sender, string $aliasUsed, array $args) : void{
        $this->core->dispatchHcfCommand($sender, $this->rootName, $this->parent->getRawArguments());
    }
}
