<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\presentation;

use pocketmine\command\CommandSender;
use pocketmine\event\Listener;
use pocketmine\event\entity\EntityTeleportEvent;
use pocketmine\event\player\PlayerPostChunkSendEvent;
use pocketmine\event\player\PlayerQuitEvent;
use pocketmine\player\Player;
use pocketmine\utils\Config;
use pocketmine\world\particle\FloatingTextParticle;
use pocketmine\world\Position;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;
use RyzeMCBE\HardCoreFactions\storage\StateStore;

final class HologramManager implements Listener{
    private ?array $record;
    private array $lines = [];
    private float $spacing;
    private int $maxMembers;
    /** One particle per line AND per session: personalized text must never leak between players. */
    private array $views = [];

    public function applyConfiguration(array $settings,array $hcf) : void{
        $this->shutdown();$this->lines=[];
        foreach($settings["welcome-hologram"] as $line){foreach(explode("\n",str_replace("\r\n","\n",$line)) as $text){$this->lines[]=$text;}}
        $this->spacing=(float)$settings["welcome-hologram-line-spacing"]; $this->maxMembers=$hcf["maximum-faction-members"];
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
    }

    public function execute(CommandSender $sender, array $args) : bool{
        if(!$sender instanceof Player || !$this->core->getServer()->isOp($sender->getName())){$sender->sendMessage("§cYou have not permissions to use this command"); return true;}
        if($args !== ["tphere"]){$sender->sendMessage("§cUsage: /holo tphere"); return true;}
        $this->hide(); $p = $sender->getPosition();
        // The persisted point remains at eye height, now anchoring the bottom row.
        $this->record = ["world" => $p->getWorld()->getFolderName(), "x" => $p->getFloorX() + 0.5, "y" => $p->getFloorY() + 1.5, "z" => $p->getFloorZ() + 0.5];
        $records = $this->storage->collection("holograms"); $records["welcome"] = $this->record;
        $this->storage->replace("holograms", $records); $this->storage->flush();
        foreach($this->core->getServer()->getOnlinePlayers() as $player){$this->show($player);}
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

    private function canView(Player $player) : bool{
        $r = $this->record;
        return $r !== null && $player->isConnected() && $player->getWorld()->getFolderName() === $r["world"] &&
            $player->hasReceivedChunk(((int) floor($r["x"])) >> 4, ((int) floor($r["z"])) >> 4);
    }

    private function show(Player $player, bool $force = false) : void{
        if(!$this->canView($player)){$this->hideView($player); return;}
        $r = $this->record;
        $id = $player->getId();
        $this->views[$id] ??= ["player" => $player, "particles" => [], "text" => [], "positions" => [], "visible" => false];
        $view = &$this->views[$id]; $variables = $this->variables($player);
        foreach($this->lines as $line => $template){
            $text = str_replace("&", "§", strtr($template, $variables));
            // Blank rows reserve their spacing without creating invisible actors.
            if($text === ""){continue;}
            if(!$force && $view["visible"] && ($view["text"][$line] ?? null) === $text){continue;}
            $particle = $view["particles"][$line] ??= new FloatingTextParticle($text);
            $particle->setText($text); $particle->setInvisible(false);
            $position = new Position($r["x"], $r["y"] + (count($this->lines) - 1 - $line) * $this->spacing, $r["z"], $player->getWorld());
            $player->getWorld()->addParticle($position, $particle, [$player]);
            $view["text"][$line] = $text; $view["positions"][$line] = $position;
        }
        $view["visible"] = true;
    }

    private function hideView(Player $player) : void{
        $id = $player->getId(); $view = $this->views[$id] ?? null;
        if($view === null || !$view["visible"]){return;}
        if($player->isConnected()){
            foreach($view["particles"] as $line => $particle){
                $particle->setInvisible(true);
                // World::addParticle filters out players who already lost this chunk.
                // Encoding an invisible RyzeMP particle emits only its RemoveActorPacket;
                // send it to this session even after chunk unload or a world change.
                foreach($particle->encode($view["positions"][$line]) as $packet){$player->getNetworkSession()->sendDataPacket($packet);}
            }
        }
        // Keep the same particle/runtime IDs until this session ends.
        $this->views[$id]["visible"] = false;
    }

    private function forget(Player $player) : void{$this->hideView($player); unset($this->views[$player->getId()]);}

    private function hide() : void{foreach($this->views as $view){$this->hideView($view["player"]);}}

    /** Check only existing views each tick; text updates remain once per second. */
    public function syncVisibility() : void{
        if(!$this->core->isReady()){return;}
        foreach($this->views as $view){
            $player = $view["player"];
            if(!$player->isConnected()){$this->forget($player);}
            elseif($view["visible"] && !$this->canView($player)){$this->hideView($player);}
        }
    }

    public function tick() : void{
        if(!$this->core->isReady()){return;}
        $online = [];
        foreach($this->core->getServer()->getOnlinePlayers() as $player){$online[$player->getId()] = true; $this->show($player);}
        foreach($this->views as $id => $view){if(!isset($online[$id])){$this->forget($view["player"]);}}
    }

    public function onChunk(PlayerPostChunkSendEvent $event) : void{
        if($this->core->isReady() && $this->record !== null && (((int) floor($this->record["x"])) >> 4) === $event->getChunkX() &&
            (((int) floor($this->record["z"])) >> 4) === $event->getChunkZ()){$this->show($event->getPlayer(), true);}
    }

    /** @priority MONITOR */
    public function onTeleport(EntityTeleportEvent $event) : void{
        if(!$event->isCancelled() && $event->getEntity() instanceof Player){$this->hideView($event->getEntity());}
    }
    public function onQuit(PlayerQuitEvent $event) : void{$this->forget($event->getPlayer());}
    public function shutdown() : void{$this->hide(); $this->views = [];}
}
