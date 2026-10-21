<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions;

use pocketmine\plugin\PluginBase;
use pocketmine\utils\Config;

final class Messages{
    // Upgrade only the shipped beta.25 layout in memory; keep custom templates and files.
    private const LEGACY_FACTION_INFORMATION = '&r&7-----------------------------------%n%&9{factionName} &7[{players}&e/&7{maxPlayers}]&r &3- &eHQ: &7{home}%n% &6Leader&f: &a{leader}%n% &6Co-Leader&f: &7{co_leader}%n% &6Faction Members&f:&r &7{onlinePlayers}%n% &6Balance&f: &9{balance}$%n% &6Points&f: &c{points}%n% &6Koth Captures&f: &9{kothCaptures}%n% &6Time Until Regen&f: &a{timeRegen}%n% &6Deaths until Raidable&f: &a{dtr}%n%&r&7-----------------------------------';

    private const ERROR_KEYS = [
        "You have not permissions to use this command" => "command_no_permission",
        "Este comando requiere un jugador." => "command_requires_player",
        "Jugador desconocido." => "command_unknown_player",
        "Jugador desconocido; debe conectarse al menos una vez." => "command_unknown_player",
        "La faccion no existe." => "faction_not_exists", "No tienes faccion." => "sender_not_in_faction",
        "Ese jugador no tiene faccion." => "player_is_not_in_faction", "No tienes invitacion vigente." => "player_has_not_pending_invitations",
        "El jugador no pertenece a tu faccion." => "sender_not_kick_other_player",
        "Solo el lider puede disolver." => "sender_not_is_leader", "Solo el lider puede cambiar co-lideres." => "sender_not_is_leader",
        "El lider debe transferir el liderazgo o disolver." => "sender_leave_of_faction_is_leader",
        "Ese jugador ya pertenece a una faccion." => "player_is_already_in_faction",
        "La faccion alcanzo su limite de miembros." => "faction_is_full",
        "The crate already exists!" => "crate_alredy_exists", "The crate does not exist!" => "crate_not_exists"
    ];
    private array $messages;

    public function applyConfiguration(self $candidate) : void{$this->messages = $candidate->messages;}
    public function __construct(PluginBase $plugin, ?array $configured = null){
        $plugin->saveResource("messages.yml");
        $stream = $plugin->getResource("messages.yml");
        if($stream === null){throw new \RuntimeException("Faltan los mensajes del nucleo.");}
        try{$defaults = yaml_parse(stream_get_contents($stream));}finally{fclose($stream);}
        $configured ??= (new Config($plugin->getDataFolder() . "messages.yml", Config::YAML))->getAll();
        if(($configured["faction_information"] ?? null) === self::LEGACY_FACTION_INFORMATION){
            unset($configured["faction_information"]);
        }
        $this->messages = array_replace(is_array($defaults) ? $defaults : [], $configured);
    }

    public function get(string $key, array $parameters = []) : string{
        $key = self::ERROR_KEYS[$key] ?? $key;
        $text = (string) ($this->messages[$key] ?? "§c" . $key);
        $replacements = ["&" => "§", "%n%" => "\n"];
        foreach($parameters as $name => $value){$replacements["{" . $name . "}"] = (string) $value;}
        return strtr($text, $replacements);
    }
}
