<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\presentation;

use pocketmine\event\Listener;
use pocketmine\event\player\PlayerJoinEvent;
use pocketmine\event\player\PlayerQuitEvent;
use pocketmine\player\Player;
use RyzeMCBE\HardCoreFactions\faction\FactionManager;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;

final class SessionMessages implements Listener{
    private array $joined = [];
    public function __construct(private HardCoreFactions $core){}

    private function factionNotice(Player $player, string $key) : void{
        $state = $this->core->getFactionManager()->state(); $id = $state->getFactionId(FactionManager::uuid($player));
        if($id === null){return;}
        foreach($this->core->getServer()->getOnlinePlayers() as $member){
            if($member !== $player && $member->isConnected() && $state->getFactionId(FactionManager::uuid($member)) === $id){
                $member->sendMessage($this->core->getMessages()->get($key, ["playerName" => $player->getName()]));
            }
        }
    }

    /** @priority HIGHEST */
    public function onJoin(PlayerJoinEvent $event) : void{
        $player = $event->getPlayer();
        if(!$this->core->isReady() || !$player->isConnected() || !$this->core->getLoggerManager()->hasJoined($player)){return;}
        $uuid = FactionManager::uuid($player);
        if(isset($this->joined[$uuid])){return;}
        $this->joined[$uuid] = true;
        $event->setJoinMessage($this->core->getMessages()->get("player_join_server", ["playerName" => $player->getName()]));
        $this->factionNotice($player, "faction_player_connect");
    }

    /** @priority HIGHEST */
    public function onQuit(PlayerQuitEvent $event) : void{
        $player = $event->getPlayer(); $uuid = FactionManager::uuid($player);
        if(!isset($this->joined[$uuid])){return;}
        unset($this->joined[$uuid]);
        if(!$this->core->isReady()){return;}
        $event->setQuitMessage($this->core->getMessages()->get("player_quit_server", ["playerName" => $player->getName()]));
        $this->factionNotice($player, "faction_player_desconnect");
    }
}
