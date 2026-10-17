<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions;

use pocketmine\command\Command;
use pocketmine\command\CommandSender;
use pocketmine\plugin\PluginBase;
use pocketmine\scheduler\ClosureTask;
use RyzeMCBE\HardCoreFactions\faction\FactionCommandHandler;
use RyzeMCBE\HardCoreFactions\faction\FactionListener;
use RyzeMCBE\HardCoreFactions\faction\FactionManager;
use RyzeMCBE\HardCoreFactions\rank\RankCommandHandler;
use RyzeMCBE\HardCoreFactions\rank\RankListener;
use RyzeMCBE\HardCoreFactions\rank\RankManager;
use RyzeMCBE\HardCoreFactions\storage\LibasynqlExecutor;
use RyzeMCBE\HardCoreFactions\storage\StateStore;
use Throwable;
use pocketmine\utils\Config;
use RyzeMCBE\HardCoreFactions\claim\ClaimManager;
use RyzeMCBE\HardCoreFactions\claim\TerritoryListener;
use RyzeMCBE\HardCoreFactions\claim\TerritoryCommandHandler;
use RyzeMCBE\HardCoreFactions\claim\SubclaimManager;
use RyzeMCBE\HardCoreFactions\claim\SubclaimListener;
use RyzeMCBE\HardCoreFactions\combat\CombatManager;
use RyzeMCBE\HardCoreFactions\combat\CombatListener;

final class HardCoreFactions extends PluginBase{

    private FactionManager $factionManager;
    private FactionCommandHandler $factionCommands;
    private RankManager $rankManager;
    private RankCommandHandler $rankCommands;
    private StateStore $storage;
    private bool $ready = false;
    private bool $stopping = false;
    private ClaimManager $claimManager;
    private SubclaimManager $subclaimManager;
    private Messages $messages;
    private TerritoryCommandHandler $territoryCommands;
    private CombatManager $combatManager;

    protected function onEnable() : void{
        $this->stopping = false;
        $this->messages = new Messages($this);
        $this->getServer()->getPluginManager()->registerEvents(new TerritoryListener($this), $this);
        $this->getServer()->getPluginManager()->registerEvents(new SubclaimListener($this), $this);
        $this->storage = new StateStore(new LibasynqlExecutor($this), $this->storageError(...));
        $this->storage->open(function() : void{
            try{
                $this->activate();
            }catch(Throwable $e){
                $this->storageError($e);
            }
        });
    }

    private function activate() : void{
        $this->factionManager = new FactionManager($this, $this->storage);
        $settings = new Config($this->getDataFolder() . "hcf.yml", Config::YAML);
        $this->claimManager = new ClaimManager($this->factionManager, $this->getServer(), $this->messages,
            (string) $settings->get("end-world", "End"), (bool) $settings->get("spread-water", true));
        $this->subclaimManager = new SubclaimManager($this->factionManager);
        $this->combatManager = new CombatManager($this->storage, $this->factionManager, $this->claimManager,
            $this->getServer(), $this->messages, (int) $settings->get("pvp-timer-seconds", 3600),
            (int) $settings->get("combat-tag-seconds", 25));
        $this->territoryCommands = new TerritoryCommandHandler($this->factionManager, $this->claimManager, $this->getServer(), $this->messages);
        $this->factionCommands = new FactionCommandHandler($this->factionManager, $this->getServer(), $this->claimManager, $this->messages);
        $this->rankManager = new RankManager($this, $this->storage);
        $this->rankCommands = new RankCommandHandler($this->rankManager);
        $this->getServer()->getPluginManager()->registerEvents(new RankListener($this->rankManager), $this);
        $this->getServer()->getPluginManager()->registerEvents(new FactionListener($this->factionManager), $this);
        $this->getServer()->getPluginManager()->registerEvents(new CombatListener($this->combatManager), $this);

        foreach($this->getServer()->getOnlinePlayers() as $player){
            $this->claimManager->clear($player, true);
            $this->rankManager->attach($player);
            $this->factionManager->observe($player);
            $this->combatManager->connect($player);
        }
        $this->ready = true;
        $this->getScheduler()->scheduleRepeatingTask(new ClosureTask(function() : void{
            if($this->isReady()){$this->combatManager->tick();}
        }), 20);
        $this->getLogger()->info("SQLite cargado con libasynql: rangos y facciones listos (RyzeMP API 5).");
    }

    private function storageError(Throwable $e) : void{
        $this->ready = false;
        $this->getLogger()->critical("Persistencia HCF no disponible: " . $e->getMessage());
        if(!$this->stopping){
            // Leave the current libasynql callback before draining its queue.
            $this->getScheduler()->scheduleTask(new ClosureTask(function() : void{
                $this->getServer()->getPluginManager()->disablePlugin($this);
            }));
        }
    }

    protected function onDisable() : void{
        $this->stopping = true;
        $this->ready = false;
        if(isset($this->combatManager) && $this->storage->isReady()){
            foreach($this->getServer()->getOnlinePlayers() as $player){$this->combatManager->disconnect($player);}
            $this->combatManager->flush();
        }
        if(isset($this->claimManager)){
            foreach($this->getServer()->getOnlinePlayers() as $player){$this->claimManager->clear($player, true);}
        }
        if(isset($this->rankManager)){
            foreach($this->getServer()->getOnlinePlayers() as $player){
                $this->rankManager->detach($player);
            }
        }
        if(isset($this->factionManager) && $this->storage->isReady()){
            $this->factionManager->flush();
        }
        if(isset($this->storage)){
            $this->storage->close();
        }
    }

    public function onCommand(CommandSender $sender, Command $command, string $label, array $args) : bool{
        if(!$this->ready || !$this->storage->isReady()){
            $sender->sendMessage("§cLos datos de HCF aun no estan disponibles.");
            return true;
        }
        if(strtolower($command->getName()) === "f"){
            return $this->factionCommands->execute($sender, $args);
        }
        if(strtolower($command->getName()) === "pvp"){
            return $this->combatManager->execute($sender, $args);
        }
        if(in_array(strtolower($command->getName()), ["opclaim", "god", "money", "pay"], true)){
            return $this->territoryCommands->execute($sender, strtolower($command->getName()), $args);
        }
        return $this->rankCommands->execute($sender, strtolower($command->getName()), $args);
    }

    public function getFactionManager() : FactionManager{
        return $this->factionManager;
    }

    public function isReady() : bool{return $this->ready && isset($this->storage) && $this->storage->isReady();}
    public function getSubclaimManager() : SubclaimManager{return $this->subclaimManager;}
    public function getClaimManager() : ClaimManager{return $this->claimManager;}
    public function getMessages() : Messages{return $this->messages;}
    public function getCombatManager() : CombatManager{return $this->combatManager;}

    public function getRankManager() : RankManager{
        return $this->rankManager;
    }
}

