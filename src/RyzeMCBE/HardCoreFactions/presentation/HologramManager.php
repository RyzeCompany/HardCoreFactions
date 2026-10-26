<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\presentation;

use pocketmine\command\CommandSender;
use pocketmine\player\Player;
use pocketmine\utils\Config;
use pocketmine\world\Position;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;
use RyzeMCBE\HardCoreFactions\storage\StateStore;

final class HologramManager{
    private ?array $record;
    private array $lines = [];
    private float $spacing;
    private int $maxMembers;
    private \RyzeMCBE\HardCoreFactions\hologram\Hologram $hologram;

    public function applyConfiguration(array $settings,array $hcf) : void{
        $this->lines=[];
        foreach($settings["welcome-hologram"] as $line){foreach(explode("\n",str_replace("\r\n","\n",$line)) as $text){$this->lines[]=$text;}}
        $this->spacing=(float)$settings["welcome-hologram-line-spacing"]; $this->maxMembers=$hcf["maximum-faction-members"];
        $this->hologram->setLines($this->lines)->setSpacing($this->spacing);
    }
    public function __construct(private HardCoreFactions $core, private StateStore $storage){
        $this->record = $storage->collection("holograms")["welcome"] ?? null;
        $core->saveResource("presentation.yml");
        $config = new Config($core->getDataFolder() . "presentation.yml", Config::YAML);
        $settings = $config->getAll();
        $resource = $core->getResource("presentation.yml");
        $defaults = yaml_parse(stream_get_contents($resource)); fclose($resource);
        $lines = $settings["welcome-hologram"] ?? $defaults["welcome-hologram"];
        // Replace only the exact old shipped greeting; preserve every customized list.
        if($lines === ["&6&lHCF", "&eWelcome!"]){
            $lines = $defaults["welcome-hologram"];
            $config->set("welcome-hologram", $lines);
            $config->set("welcome-hologram-line-spacing", $settings["welcome-hologram-line-spacing"] ?? 0.22); $config->save();
        }
        foreach(is_array($lines) ? $lines : [] as $line){
            foreach(explode("\n", str_replace("\r\n", "\n", (string) $line)) as $text){$this->lines[] = $text;}
        }
        $spacing = (float) ($settings["welcome-hologram-line-spacing"] ?? 0.22);
        $this->spacing = is_finite($spacing) && $spacing > 0 ? $spacing : 0.22;
        $this->maxMembers = (int) (new Config($core->getDataFolder() . "hcf.yml", Config::YAML))->get("maximum-faction-members", 8);
        $this->registerHologram();
    }

    public function execute(CommandSender $sender, array $args) : bool{
        if(!$sender instanceof Player || !$this->core->getServer()->isOp($sender->getName())){$sender->sendMessage("§cYou have not permissions to use this command"); return true;}
        if($args !== ["tphere"]){$sender->sendMessage("§cUsage: /holo tphere"); return true;}
        $this->hologram->hide(); $p = $sender->getPosition();
        // The persisted point remains at eye height, now anchoring the bottom row.
        $this->record = ["world" => $p->getWorld()->getFolderName(), "x" => $p->getFloorX() + 0.5, "y" => $p->getFloorY() + 1.5, "z" => $p->getFloorZ() + 0.5];
        $records = $this->storage->collection("holograms"); $records["welcome"] = $this->record;
        $this->storage->replace("holograms", $records); $this->storage->flush();
        $this->hologram->refresh();
        $sender->sendMessage("§aWelcome hologram moved."); return true;
    }

    private function duration(int $seconds) : string{
        if($seconds <= 0){return "§7Inactivo";}
        $days = intdiv($seconds, 86400); $hours = intdiv($seconds % 86400, 3600); $minutes = intdiv($seconds % 3600, 60);
        return ($days > 0 ? $days . "d " : "") . ($hours > 0 || $days > 0 ? $hours . "h " : "") .
            ($minutes > 0 || $hours > 0 || $days > 0 ? $minutes . "m " : "") . ($seconds % 60) . "s";
    }

    private function variables(Player $player) : array{
        $game = $this->core->getGameplayManager();
        return ["{{player}}" => $player->getName(), "{{online}}" => (string) count($this->core->getServer()->getOnlinePlayers()),
            "{{max-members}}" => (string) $this->maxMembers, "{{sotw}}" => $this->duration($game->eventRemaining("sotw")),
            "{{eotw}}" => $this->duration($game->eventRemaining("eotw"))];
    }

    private function registerHologram() : void{
        $service = $this->core->getHologramService();
        $this->hologram = $service->createAt('welcome', function() use ($service) : ?Position{
            $r = $this->record;
            return $r === null ? null : $service->resolvePosition($r['world'], $r['x'], $r['y'], $r['z']);
        }, $this->lines)->setSpacing($this->spacing)->setRenderer(fn(Player $player, string $line) : string => strtr($line, $this->variables($player)));
    }
    public function tick() : void{$this->hologram->refresh();}
    public function shutdown() : void{if(isset($this->hologram)){$this->hologram->remove();}}
}
