<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\command;

use pocketmine\command\CommandSender;
use pocketmine\command\CommandMetadata;

use pocketmine\plugin\PluginOwned;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;

final class CommandRegistry{
    /** @var list<HcfCommand> */
    private array $commands = [];
    /** @var list<\pocketmine\command\Command> */
    private array $probeCommands = [];
    private ?string $fingerprint = null;
    public function __construct(private HardCoreFactions $core){
        $map = $core->getServer()->getCommandMap(); $seen = [];
        // Replace only this plugin's manifest routes, preserving other plugins.
        foreach($map->getCommands() as $command){
            $id = spl_object_id($command);
            if(!isset($seen[$id]) && $command instanceof PluginOwned && $command->getOwningPlugin() === $core){$map->unregister($command);}
            $seen[$id] = true;
        }
        $definitions = CommandCatalog::definitions();
        foreach($core->getDescription()->getCommands() as $name => $metadata){
            if(!isset($definitions[$name])){throw new \LogicException("Comando HCF sin esquema: " . $name);}
            $command = new HcfCommand($core, $this, $name, $definitions[$name], $metadata);
            $map->register($core->getName(), $command); $this->commands[] = $command;
        }
        // Diagnostic B is opt-in and enabled only when the marker exists at startup.
        // Register a Commando-based probe and a direct native API control group.
        // Both are operator-only, independent of all crate records, and temporary.
        if(is_file($core->getDataFolder() . 'crate-autocomplete-probe.flag')){
            foreach([new CrateProbeCommando($core), new CrateProbeNative($core)] as $probe){
                $map->register($core->getName(), $probe);
                $this->probeCommands[] = $probe;
            }
        }
    }
    public function suggestions(string $type, ?CommandSender $sender = null) : array{
        $values = match($type){
            "npc_emote" => \RyzeMCBE\HardCoreFactions\npc\NpcEffectRegistry::emotes(),
            "npc_particle" => \RyzeMCBE\HardCoreFactions\npc\NpcEffectRegistry::particles(),
            "online_all" => ["all", ...$this->core->getCommandNames("online")],
            "amount_all" => ["all"], "zone" => ["Spawn", "Nether_Spawn", ...$this->core->getCommandNames("faction"), ...$this->core->getCommandNames("zone")],
            "faction_player" => [...$this->core->getCommandNames("faction"), ...$this->core->getCommandNames("player")],
            "key_target" => ["all", ...$this->core->getCommandNames("player"), ...$this->core->getCommandNames("crate")],
            "key_value" => $this->core->getCommandNames("crate"),
            default => $this->core->getCommandNames($type)
        };
        return array_values(array_unique($values));
    }
    public function tick() : void{
        if(!$this->core->isReady()){return;}
        $names = [];
        foreach(["player", "online", "ability", "faction", "zone", "kit", "category", "crate", "rank", "koth", "conquest", "reclaim"] as $kind){$names[$kind] = $this->core->getCommandNames($kind);}
        $fingerprint = hash("sha256", json_encode($names, JSON_THROW_ON_ERROR));
        if($fingerprint !== $this->fingerprint){$this->fingerprint = $fingerprint; CommandMetadata::refresh($this->core->getServer());}
    }
    public function shutdown() : void{
        $map = $this->core->getServer()->getCommandMap();
        foreach($this->commands as $command){$map->unregister($command);}
        foreach($this->probeCommands as $probe){$map->unregister($probe);}
        $this->commands = [];
        $this->probeCommands = [];
    }
}
