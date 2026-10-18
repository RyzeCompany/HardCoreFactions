<?php

declare(strict_types=1);

// Framework and Command classes are loaded from the paired RyzeMP source.
// These narrow server/protocol doubles do not replace its parser or routing.
namespace pocketmine\utils{abstract class TextFormat{public const RED="§c",GRAY="§7",ITALIC="§o";}}
namespace pocketmine\plugin{interface PluginOwned{public function getOwningPlugin() : Plugin;}}
namespace pocketmine\permission{
    class PermissionManager{
        private static ?self $instance = null;
        public static function getInstance() : self{return self::$instance ??= new self();}
        public function getPermission(string $permission) : object{return new \stdClass();}
    }
}
namespace pocketmine\network\mcpe\protocol{
    class AvailableCommandsPacket{
        // Only the types exercised here. Native encoding/conversion is tested in RyzeMP PHPUnit.
        public const ARG_TYPE_INT=1, ARG_TYPE_FLOAT=3, ARG_TYPE_STRING=56, ARG_TYPE_RAWTEXT=70;
        public static function convertArg(int $protocol, int $type) : int{return $protocol<=649 ? match($type){self::ARG_TYPE_STRING=>44,self::ARG_TYPE_RAWTEXT=>58,default=>$type}:$type;}
    }
}
namespace pocketmine\network\mcpe\protocol\types\command{
    class CommandHardEnum{
        public function __construct(private string $name, private array $values){}
        public function getName() : string{return $this->name;}
        public function getValues() : array{return $this->values;}
    }
    class CommandSoftEnum extends CommandHardEnum{}
    class CommandParameter{
        public string $paramName;public int $paramType;public bool $isOptional;
        public int $flags=0;public CommandHardEnum|CommandSoftEnum|null $enum=null;public ?string $postfix=null;
        public static function standard(string $name,int $type,int $flags=0,bool $optional=false) : self{$p=new self();$p->paramName=$name;$p->paramType=$type;$p->flags=$flags;$p->isOptional=$optional;return $p;}
        public static function enum(string $name,CommandHardEnum $enum,int $flags,bool $optional=false) : self{$p=self::standard($name,0,$flags,$optional);$p->enum=$enum;return $p;}
        public static function softEnum(string $name,CommandSoftEnum $enum,int $flags,bool $optional=false) : self{return self::enum($name,$enum,$flags,$optional);}
    }
    class CommandOverload{
        public function __construct(private bool $chaining,private array $parameters){}
        public function isChaining() : bool{return $this->chaining;}
        public function getParameters() : array{return $this->parameters;}
    }
}
namespace {
    class TestCommandDescription{
        public function getCommands() : array{
            $data=yaml_parse_file(__DIR__."/../../plugin.yml")["commands"];$commands=[];
            foreach($data as $name=>$definition){$commands[$name]=new class($definition){
                public function __construct(private array $definition){}
                public function getDescription() : string{return $this->definition["description"]??"";}
                public function getAliases() : array{return $this->definition["aliases"]??[];}
                public function getPermission() : string{return $this->definition["permission"];}
            };}return $commands;
        }
    }
    class TestCommandMap implements \pocketmine\command\CommandMap{
        private array $commands=[];
        public function getCommands() : array{return $this->commands;}
        public function getCommand(string $name) : ?\pocketmine\command\Command{return $this->commands[strtolower($name)]??null;}
        public function registerAll(string $fallbackPrefix,array $commands) : void{foreach($commands as $command){$this->register($fallbackPrefix,$command);}}
        public function register(string $fallbackPrefix,\pocketmine\command\Command $command,?string $label=null) : bool{
            foreach([$label??$command->getName(),...$command->getAliases()] as $name){$this->commands[strtolower($name)]=$command;$this->commands[strtolower($fallbackPrefix).":".strtolower($name)]=$command;}
            $command->register($this);return true;
        }
        public function unregister(\pocketmine\command\Command $command) : bool{foreach($this->commands as $name=>$candidate){if($candidate===$command){unset($this->commands[$name]);}}return $command->unregister($this);}
        public function clearCommands() : void{$this->commands=[];}
        public function dispatch(\pocketmine\command\CommandSender $sender,string $cmdLine) : bool{
            $args=str_getcsv($cmdLine," ",'"',"\\");$name=array_shift($args);$command=$this->getCommand($name);if($command===null){return false;}$command->execute($sender,$name,$args);return true;
        }
    }
}
