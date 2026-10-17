<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions;

use pocketmine\plugin\PluginBase;
use pocketmine\utils\Config;

final class Messages{
    private array $messages;

    public function __construct(PluginBase $plugin){
        $plugin->saveResource("messages.yml");
        $this->messages = (new Config($plugin->getDataFolder() . "messages.yml", Config::YAML))->getAll();
    }

    public function get(string $key, array $parameters = []) : string{
        $text = (string) ($this->messages[$key] ?? "§c" . $key);
        $replacements = ["&" => "§", "%n%" => "\n"];
        foreach($parameters as $name => $value){$replacements["{" . $name . "}"] = (string) $value;}
        return strtr($text, $replacements);
    }
}
