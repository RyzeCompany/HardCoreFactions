<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\presentation;

use pocketmine\command\CommandSender;
use pocketmine\event\Listener;
use pocketmine\event\player\PlayerPostChunkSendEvent;
use pocketmine\player\Player;
use pocketmine\utils\Config;
use pocketmine\world\particle\FloatingTextParticle;
use pocketmine\world\Position;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;
use RyzeMCBE\HardCoreFactions\storage\StateStore;

final class HologramManager implements Listener{
    private ?array $record;
    private ?FloatingTextParticle $particle = null;
    private string $text;
    public function __construct(private HardCoreFactions $core, private StateStore $storage){
        $this->record = $storage->collection("holograms")["welcome"] ?? null;
        $settings = (new Config($core->getDataFolder() . "presentation.yml", Config::YAML))->getAll();
        $this->text = str_replace("&", "§", implode("\n", $settings["welcome-hologram"] ?? ["&6&lHCF", "&eWelcome!"]));
    }
    public function execute(CommandSender $sender, array $args) : bool{
        if(!$sender instanceof Player || !$this->core->getServer()->isOp($sender->getName())){$sender->sendMessage("§cYou have not permissions to use this command"); return true;}
        if($args !== ["tphere"]){$sender->sendMessage("§cUsage: /holo tphere"); return true;}
        $this->hide(); $p = $sender->getPosition();
        $this->record = ["world" => $p->getWorld()->getFolderName(), "x" => $p->getFloorX() + 0.5, "y" => $p->getFloorY() + 1.5, "z" => $p->getFloorZ() + 0.5];
        $this->particle = null; $this->storage->replace("holograms", ["welcome" => $this->record]); $this->storage->flush();
        foreach($this->core->getServer()->getOnlinePlayers() as $p){$this->show($p);}
        $sender->sendMessage("§aWelcome hologram moved."); return true;
    }
    private function show(Player $player) : void{
        $r = $this->record;
        if($r === null || !$player->isConnected() || $player->getWorld()->getFolderName() !== $r["world"] || !$player->hasReceivedChunk(((int)floor($r["x"])) >> 4, ((int)floor($r["z"])) >> 4)){return;}
        $this->particle ??= new FloatingTextParticle($this->text); $this->particle->setInvisible(false);
        $player->getWorld()->addParticle(new Position($r["x"], $r["y"], $r["z"], $player->getWorld()), $this->particle, [$player]);
    }
    private function hide() : void{
        if($this->particle === null || $this->record === null){return;}
        $this->particle->setInvisible(true); $r = $this->record;
        foreach($this->core->getServer()->getOnlinePlayers() as $p){if($p->getWorld()->getFolderName() === $r["world"]){$p->getWorld()->addParticle(new Position($r["x"], $r["y"], $r["z"], $p->getWorld()), $this->particle, [$p]);}}
    }
    public function onChunk(PlayerPostChunkSendEvent $event) : void{
        if($this->core->isReady() && $this->record !== null && (((int)floor($this->record["x"])) >> 4) === $event->getChunkX() && (((int)floor($this->record["z"])) >> 4) === $event->getChunkZ()){$this->show($event->getPlayer());}
    }
    public function shutdown() : void{$this->hide();}
}
