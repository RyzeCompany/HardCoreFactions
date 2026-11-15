<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\command;

use RyzeMCBE\HardCoreFactions\libs\commando\args\RawStringArgument;
use pocketmine\command\CommandSender;
use pocketmine\command\parameter\CommandParameter as VanillaCommandParameter;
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
    /**
     * Bedrock 1.26.x renders lower-case hard-enum alternatives reliably.
     * Only normalize the network values; preserve display/persistent names,
     * and keep soft enums (players, factions, etc.) unchanged.
     *
     * @param list<string> $values
     * @return list<string>
     */
    public static function wireValues(array $values) : array{
        $result = [];
        foreach($values as $value){
            $value = strtolower(trim($value));
            if($value !== "" && !in_array($value, $result, true)){$result[] = $value;}
        }
        return $result;
    }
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
        if($type === "integer"){return (new \RyzeMCBE\HardCoreFactions\libs\commando\args\IntegerArgument($this->name))->canParse($testString, $sender);}
        if(in_array($type, ["amount", "amount_all", "balance", "key_amount"], true)){
            if(($type === "amount_all" && strtolower($testString) === "all") || ($type === "balance" && $testString === "0")){return true;}
            try{$amount = FactionState::amount($testString); return $type !== "key_amount" || $amount <= 2304;}catch(\DomainException){return false;}
        }
        return true;
    }
    /** API-5 parameter objects supported directly by VanillaMine 5.48.x. */
    public function getVanillaParameter() : VanillaCommandParameter{
        $name=$this->spec["name"];
        $optional=(bool)$this->spec["optional"];
        $type=$this->spec["type"];
        if($type==="enum"){
            $values=self::wireValues($this->spec["values"]);
            return $values!==[] ? VanillaCommandParameter::enum($name,"hcf:".$name.":".substr(hash("sha256",implode("\0",$values)),0,12),$values,$optional)
                : VanillaCommandParameter::string($name,$optional);
        }
        if(in_array($type,["crate","crate_choice"],true)){
            $values=self::wireValues($this->registry->suggestions("crate"));
            if($values!==[]){
                return VanillaCommandParameter::enum($name,"hcf:crate_choice:".substr(hash("sha256",implode("\0",$values)),0,12),$values,$optional);
            }
        }
        $values=$this->registry->suggestions($type);
        if($values!==[]){return VanillaCommandParameter::softEnum($name,"hcf:".$type,$values,$optional);}
        return match($type){
            "integer","amount","balance","key_amount"=>VanillaCommandParameter::int($name,$optional),
            "number"=>VanillaCommandParameter::float($name,$optional),
            "text"=>VanillaCommandParameter::rawText($name,$optional),
            default=>VanillaCommandParameter::string($name,$optional)
        };
    }
    public function getNetworkParameterData() : CommandParameter{return $this->getNetworkParameterDataFor();}
    public function getNetworkParameterDataFor(?CommandSender $sender = null) : CommandParameter{
        if($this->spec["type"] === "enum"){
            $values = self::wireValues($this->spec["values"]);
            if($values === []){return CommandParameter::standard($this->name, $this->getNetworkType(), 0, $this->optional);}
            return CommandParameter::enum($this->name, new CommandHardEnum("hcf:" . $this->name . ":" . substr(hash("sha256", implode("\0", $values)), 0, 12), $values), 0, $this->optional);
        }
        // Bedrock sometimes treats a soft enum as a free-text slot and stops
        // offering values for subsequent arguments. Advertise actual crate names
        // as a hard enum across ALL crate routes (place, info, edit, remove, etc.).
        // CommandRegistry::tick() refreshes the packet when the list changes.
        if(in_array($this->spec["type"], ["crate", "crate_choice"], true)){
            $values = self::wireValues($this->registry->suggestions("crate", $sender));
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
