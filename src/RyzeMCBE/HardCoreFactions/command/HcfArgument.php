<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\command;

use CortexPE\Commando\args\RawStringArgument;
use pocketmine\command\CommandSender;
use pocketmine\network\mcpe\protocol\AvailableCommandsPacket;
use pocketmine\network\mcpe\protocol\types\command\CommandHardEnum;
use pocketmine\network\mcpe\protocol\types\command\CommandParameter;
use pocketmine\network\mcpe\protocol\types\command\CommandSoftEnum;
use RyzeMCBE\HardCoreFactions\faction\FactionState;
use RyzeMCBE\HardCoreFactions\koth\KothManager;

final class HcfArgument extends RawStringArgument{
    public function __construct(private CommandRegistry $registry, private array $spec){parent::__construct($spec["name"], $spec["optional"]);}
    public function getSpanLength() : int{return $this->spec["type"] === "text" ? PHP_INT_MAX : 1;}
    public function getTypeName() : string{return $this->spec["type"];}
    public function getNetworkType() : int{
        return match($this->spec["type"]){"integer", "amount", "balance", "key_amount" => AvailableCommandsPacket::ARG_TYPE_INT,
            "number" => AvailableCommandsPacket::ARG_TYPE_FLOAT, "text" => AvailableCommandsPacket::ARG_TYPE_RAWTEXT, default => AvailableCommandsPacket::ARG_TYPE_STRING};
    }
    public function canParse(string $testString, CommandSender $sender) : bool{
        if($testString === ""){return false;}
        $type = $this->spec["type"];
        if($type === "enum"){return in_array(strtolower($testString), array_map("strtolower", $this->spec["values"]), true);}
        if($type === "duration"){try{KothManager::duration($testString); return true;}catch(\DomainException){return false;}}
        if($type === "number"){return is_numeric($testString) && is_finite((float) $testString);}
        if($type === "integer"){return (new \CortexPE\Commando\args\IntegerArgument($this->name))->canParse($testString, $sender);}
        if(in_array($type, ["amount", "amount_all", "balance", "key_amount"], true)){
            if(($type === "amount_all" && strtolower($testString) === "all") || ($type === "balance" && $testString === "0")){return true;}
            try{$amount = FactionState::amount($testString); return $type !== "key_amount" || $amount <= 2304;}catch(\DomainException){return false;}
        }
        return true;
    }
    public function getNetworkParameterData() : CommandParameter{return $this->getNetworkParameterDataFor();}
    public function getNetworkParameterDataFor(?CommandSender $sender = null) : CommandParameter{
        if($this->spec["type"] === "enum"){
            return CommandParameter::enum($this->name, new CommandHardEnum("hcf:" . $this->name . ":" . substr(hash("sha256", implode("\0", $this->spec["values"])), 0, 12), $this->spec["values"]), 0, $this->optional);
        }
        // Bedrock sometimes treats a soft enum as a free-text slot and stops
        // offering values for subsequent arguments. Advertise actual crate names
        // as a hard enum across ALL crate routes (place, info, edit, remove, etc.).
        // CommandRegistry::tick() refreshes the packet when the list changes.
        if(in_array($this->spec["type"], ["crate", "crate_choice"], true)){
            $values = $this->registry->suggestions("crate", $sender);
            if($values !== []){
                $id = substr(hash("sha256", implode("\0", $values)), 0, 12);
                return CommandParameter::enum($this->name, new CommandHardEnum("hcf:crate_choice:" . $id, $values), 0, $this->optional);
            }
            return CommandParameter::standard($this->name, $this->getNetworkType(), 0, $this->optional);
        }
        $values = $this->registry->suggestions($this->spec["type"], $sender);
        if($values !== []){
            return CommandParameter::softEnum($this->name, new CommandSoftEnum("hcf:" . $this->spec["type"], $values), 0, $this->optional);
        }
        return CommandParameter::standard($this->name, $this->getNetworkType(), 0, $this->optional);
    }
}
