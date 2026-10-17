<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions;

use pocketmine\command\Command;
use pocketmine\command\CommandSender;
use pocketmine\plugin\PluginBase;
use RyzeMCBE\HardCoreFactions\faction\FactionCommandHandler;
use RyzeMCBE\HardCoreFactions\faction\FactionListener;
use RyzeMCBE\HardCoreFactions\faction\FactionManager;
use RyzeMCBE\HardCoreFactions\rank\RankCommandHandler;
use RyzeMCBE\HardCoreFactions\rank\RankListener;
use RyzeMCBE\HardCoreFactions\rank\RankManager;

final class HardCoreFactions extends PluginBase{

    private FactionManager $factionManager;
    private FactionCommandHandler $factionCommands;
    private RankManager $rankManager;
    private RankCommandHandler $rankCommands;

    protected function onEnable() : void{
        $this->factionManager = new FactionManager($this);
        $this->factionCommands = new FactionCommandHandler($this->factionManager, $this->getServer());
        $this->rankManager = new RankManager($this);
        $this->rankCommands = new RankCommandHandler($this->rankManager);
        $this->getServer()->getPluginManager()->registerEvents(new RankListener($this->rankManager), $this);
        $this->getServer()->getPluginManager()->registerEvents(new FactionListener($this->factionManager), $this);

        foreach($this->getServer()->getOnlinePlayers() as $player){
            $this->rankManager->attach($player);
            $this->factionManager->observe($player);
        }
        $this->getLogger()->info("Rangos globales inicializados (fase 1, RyzeMP API 5).");
    }

    protected function onDisable() : void{
        if(isset($this->rankManager)){
            foreach($this->getServer()->getOnlinePlayers() as $player){
                $this->rankManager->detach($player);
            }
        }
        if(isset($this->factionManager)){
            $this->factionManager->flush();
        }
    }

    public function onCommand(CommandSender $sender, Command $command, string $label, array $args) : bool{
        if(strtolower($command->getName()) === "f"){
            return $this->factionCommands->execute($sender, $args);
        }
        return $this->rankCommands->execute($sender, strtolower($command->getName()), $args);
    }

    public function getFactionManager() : FactionManager{
        return $this->factionManager;
    }

    public function getRankManager() : RankManager{
        return $this->rankManager;
    }
}
