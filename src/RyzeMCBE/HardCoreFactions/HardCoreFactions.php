<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions;

use pocketmine\command\Command;
use pocketmine\command\CommandSender;
use pocketmine\plugin\PluginBase;
use RyzeMCBE\HardCoreFactions\rank\RankCommandHandler;
use RyzeMCBE\HardCoreFactions\rank\RankListener;
use RyzeMCBE\HardCoreFactions\rank\RankManager;

final class HardCoreFactions extends PluginBase{

    private RankManager $rankManager;
    private RankCommandHandler $rankCommands;

    protected function onEnable() : void{
        $this->rankManager = new RankManager($this);
        $this->rankCommands = new RankCommandHandler($this->rankManager);
        $this->getServer()->getPluginManager()->registerEvents(new RankListener($this->rankManager), $this);

        foreach($this->getServer()->getOnlinePlayers() as $player){
            $this->rankManager->attach($player);
        }
        $this->getLogger()->info("Rangos globales inicializados (fase 1, RyzeMP API 5).");
    }

    protected function onDisable() : void{
        if(isset($this->rankManager)){
            foreach($this->getServer()->getOnlinePlayers() as $player){
                $this->rankManager->detach($player);
            }
        }
    }

    public function onCommand(CommandSender $sender, Command $command, string $label, array $args) : bool{
        return $this->rankCommands->execute($sender, strtolower($command->getName()), $args);
    }

    public function getRankManager() : RankManager{
        return $this->rankManager;
    }
}
