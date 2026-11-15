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
use RyzeMCBE\HardCoreFactions\combat\LoggerManager;
use RyzeMCBE\HardCoreFactions\combat\LoggerListener;
use RyzeMCBE\HardCoreFactions\classes\ClassManager;
use RyzeMCBE\HardCoreFactions\classes\ClassListener;
use RyzeMCBE\HardCoreFactions\item\DeliveryManager;
use RyzeMCBE\HardCoreFactions\ui\MenuManager;
use RyzeMCBE\HardCoreFactions\kit\KitManager;
use RyzeMCBE\HardCoreFactions\crate\CrateManager;
use RyzeMCBE\HardCoreFactions\crate\CrateListener;
use RyzeMCBE\HardCoreFactions\koth\KothManager;
use RyzeMCBE\HardCoreFactions\player\StatsManager;
use RyzeMCBE\HardCoreFactions\presentation\PresentationManager;

final class HardCoreFactions extends PluginBase{

    private \RyzeMCBE\HardCoreFactions\player\PreferenceManager $preferenceManager;
    private \RyzeMCBE\HardCoreFactions\staff\StaffManager $staffManager;
    private \RyzeMCBE\HardCoreFactions\gameplay\ChestShopManager $shopManager;
    private \RyzeMCBE\HardCoreFactions\claim\BarrierManager $barrierManager;
    private FactionManager $factionManager;
    private FactionCommandHandler $factionCommands;
    private RankManager $rankManager;
    private \RyzeMCBE\HardCoreFactions\prefix\PrefixManager $prefixManager;
    private RankCommandHandler $rankCommands;
    private StateStore $storage;
    private \RyzeMCBE\HardCoreFactions\airdrop\AirDropManager $airDropManager;
    private \RyzeMCBE\HardCoreFactions\npc\NpcService $npcService;
    private bool $ready = false;
    private \RyzeMCBE\HardCoreFactions\ability\AbilityManager $abilityManager;
    private \RyzeMCBE\HardCoreFactions\hologram\HologramService $hologramService;
    private \RyzeMCBE\HardCoreFactions\gameplay\WorldRules $worldRules;
    private bool $stopping = false;
    private ClaimManager $claimManager;
    private SubclaimManager $subclaimManager;
    private Messages $messages;
    private TerritoryCommandHandler $territoryCommands;
    private CombatManager $combatManager;
    private LoggerManager $loggerManager;
    private ClassManager $classManager;
    private DeliveryManager $deliveryManager;
    private MenuManager $menuManager;
    private KitManager $kitManager;
    private \RyzeMCBE\HardCoreFactions\item\RewardAbilityManager $rewardAbilityManager;
    private \RyzeMCBE\HardCoreFactions\item\PartnerPackageManager $partnerPackageManager;
    private \RyzeMCBE\HardCoreFactions\kit\ReclaimManager $reclaimManager;
    private \RyzeMCBE\HardCoreFactions\item\PouchManager $pouchManager;
    private \RyzeMCBE\HardCoreFactions\player\PrizesManager $prizesManager;
    private CrateManager $crateManager;
    private KothManager $kothManager;
    private \RyzeMCBE\HardCoreFactions\conquest\ConquestManager $conquestManager;
    private StatsManager $statsManager;
    private \RyzeMCBE\HardCoreFactions\leaderboard\LeaderboardManager $leaderboardManager;
    private \RyzeMCBE\HardCoreFactions\gameplay\SignManager $signManager;
    private \RyzeMCBE\HardCoreFactions\item\SpecialItemManager $specialItemManager;
    private \RyzeMCBE\HardCoreFactions\gameplay\UtilityManager $utilityManager;
    private PresentationManager $presentationManager;
    private \RyzeMCBE\HardCoreFactions\presentation\HologramManager $hologramManager;
    private \RyzeMCBE\HardCoreFactions\gameplay\GameplayManager $gameplayManager;
    private \RyzeMCBE\HardCoreFactions\item\CustomEnchantmentManager $customEnchantmentManager;
    private \RyzeMCBE\HardCoreFactions\item\EnchantmentShopManager $enchantmentShopManager;

    private \RyzeMCBE\HardCoreFactions\command\CommandRegistry $commandRegistry;

    protected function onLoad() : void{
        if(!interface_exists(\pocketmine\command\parameter\ParameterizedCommand::class) ||
            !class_exists(\RyzeMCBE\HardCoreFactions\libs\commando\BaseCommand::class)){
            throw new \RuntimeException("HardCoreFactions requiere VanillaMine 5.48+ y Commando integrado.");
        }
        \RyzeMCBE\HardCoreFactions\airdrop\AirDropManager::registerTile();
        \RyzeMCBE\HardCoreFactions\item\ArmorEnchantment::register();
        \RyzeMCBE\HardCoreFactions\item\CustomEnchantment::register();
    }

    /**
     * Remains OFF even if an experimental HopperTransferItemEvent is available.
     * Only a subsequent reviewed change may enable this after an official
     * Composer API release, official matching PHAR, and regression tests.
     */
    public const HOPPER_TRANSFER_PROTECTION_ENABLED = false;

    protected function onEnable() : void{
        $this->getLogger()->warning("Proteccion HCF de transferencias automaticas por tolvas entre claims/subclaims y AirDrops DESACTIVADA. Las tolvas de VanillaMine siguen funcionando; no usar esta build en produccion con claims protegidos.");
        $this->stopping = false;
        $this->messages = new Messages($this);
        $this->commandRegistry = new \RyzeMCBE\HardCoreFactions\command\CommandRegistry($this);
        if(!\RyzeMCBE\HardCoreFactions\libs\invmenu\InvMenuHandler::isRegistered()){
            \RyzeMCBE\HardCoreFactions\libs\invmenu\InvMenuHandler::register($this);
        }
        $this->getServer()->getPluginManager()->registerEvents(new TerritoryListener($this), $this);
        $this->getServer()->getPluginManager()->registerEvents(new SubclaimListener($this), $this);
        $this->getServer()->getPluginManager()->registerEvents(new LoggerListener($this), $this);
        $this->getServer()->getPluginManager()->registerEvents(new ClassListener($this), $this);
        $this->getServer()->getPluginManager()->registerEvents(new CrateListener($this), $this);
        $this->storage = new StateStore(new LibasynqlExecutor($this), $this->storageError(...));
        $this->storage->open(function() : void{
            try{
                $this->activate();
                $this->installDefaultCatalogue();
            }catch(Throwable $e){
                $this->storageError($e);
            }
        });
    }

    private function activate() : void{
        $this->getServer()->getPluginManager()->registerEvents($this->getHologramService(), $this);
        $this->factionManager = new FactionManager($this, $this->storage);
        $this->preferenceManager = new \RyzeMCBE\HardCoreFactions\player\PreferenceManager($this,$this->storage);
        $this->getServer()->getPluginManager()->registerEvents(new \RyzeMCBE\HardCoreFactions\player\TouchProjectileListener($this),$this);
        $this->statsManager = new StatsManager($this, $this->storage);
        $this->utilityManager = new \RyzeMCBE\HardCoreFactions\gameplay\UtilityManager($this, $this->storage);
        $settings = new Config($this->getDataFolder() . "hcf.yml", Config::YAML);
        $this->claimManager = new ClaimManager($this->factionManager, $this->getServer(), $this->messages,
            (string) $settings->get("end-world", "End"), (bool) $settings->get("spread-water", true));
        $this->subclaimManager = new SubclaimManager($this->factionManager);
        $this->combatManager = new CombatManager($this->storage, $this->factionManager, $this->claimManager,
            $this->getServer(), $this->messages, (int) $settings->get("pvp-timer-seconds", 3600),
            (int) $settings->get("combat-tag-seconds", 25));
        $this->loggerManager = new LoggerManager($this->storage, $this->factionManager, $this->combatManager,
            $this->claimManager, $this->getServer(), $this->messages, (int) $settings->get("logout-seconds", 30), $this->statsManager);
        $this->gameplayManager = new \RyzeMCBE\HardCoreFactions\gameplay\GameplayManager($this, $this->storage);
        $this->getServer()->getPluginManager()->registerEvents($this->gameplayManager, $this);
        $this->worldRules = new \RyzeMCBE\HardCoreFactions\gameplay\WorldRules($this);
        $this->getServer()->getPluginManager()->registerEvents($this->worldRules, $this);
        $this->classManager = new ClassManager($this);
        $this->deliveryManager = new DeliveryManager($this, $this->storage);
        $this->customEnchantmentManager = new \RyzeMCBE\HardCoreFactions\item\CustomEnchantmentManager($this);
        $this->getServer()->getPluginManager()->registerEvents($this->customEnchantmentManager, $this);
        $this->menuManager = new MenuManager($this);
        $this->staffManager=new \RyzeMCBE\HardCoreFactions\staff\StaffManager($this,$this->storage);
        $this->loggerManager->setStaffGuard($this->isStaff(...));
        $this->combatManager->setStaffGuard($this->isStaff(...));
        $this->claimManager->setStaffBuilder($this->staffManager->canBuild(...));
        $this->getServer()->getPluginManager()->registerEvents(new \RyzeMCBE\HardCoreFactions\staff\StaffListener($this,$this->staffManager),$this);
        $this->getServer()->getPluginManager()->registerEvents(new \RyzeMCBE\HardCoreFactions\classes\MiningListener($this),$this);
        $this->shopManager=new \RyzeMCBE\HardCoreFactions\gameplay\ChestShopManager($this,$this->storage);
        $this->barrierManager=new \RyzeMCBE\HardCoreFactions\claim\BarrierManager($this);
        $this->getServer()->getPluginManager()->registerEvents($this->barrierManager,$this);
        $this->airDropManager = new \RyzeMCBE\HardCoreFactions\airdrop\AirDropManager($this, $this->storage);
        $this->getServer()->getPluginManager()->registerEvents($this->airDropManager, $this);
        $this->kitManager = new KitManager($this, $this->storage);
        $this->reclaimManager = new \RyzeMCBE\HardCoreFactions\kit\ReclaimManager($this, $this->storage);
        $this->crateManager = new CrateManager($this, $this->storage);
        $this->prizesManager=new \RyzeMCBE\HardCoreFactions\player\PrizesManager($this,$this->storage);
        $this->getServer()->getPluginManager()->registerEvents($this->prizesManager,$this);
        $this->kothManager = new KothManager($this, $this->storage);
        $this->conquestManager = new \RyzeMCBE\HardCoreFactions\conquest\ConquestManager($this, $this->storage);
        $this->getServer()->getPluginManager()->registerEvents(new \RyzeMCBE\HardCoreFactions\conquest\ConquestListener($this), $this);
        $this->getServer()->getPluginManager()->registerEvents($this->menuManager, $this);
        $this->signManager = new \RyzeMCBE\HardCoreFactions\gameplay\SignManager($this, $this->storage);
        $this->getServer()->getPluginManager()->registerEvents($this->signManager, $this);
        $this->territoryCommands = new TerritoryCommandHandler($this->factionManager, $this->claimManager, $this->getServer(), $this->messages, $this->storage);
        $this->factionCommands = new FactionCommandHandler($this->factionManager, $this->getServer(), $this->claimManager, $this->messages, $this->gameplayManager, $this->statsManager, $this->preferenceManager, $this->conquestManager);
        $this->rankManager = new RankManager($this, $this->storage);
        $this->rankCommands = new RankCommandHandler($this->rankManager);
        $this->prefixManager = new \RyzeMCBE\HardCoreFactions\prefix\PrefixManager($this, $this->storage);
        $this->getServer()->getPluginManager()->registerEvents(new RankListener($this->rankManager), $this);
        $this->getServer()->getPluginManager()->registerEvents(new FactionListener($this->factionManager, $this->statsManager, $this), $this);
        $this->getServer()->getPluginManager()->registerEvents(new \RyzeMCBE\HardCoreFactions\presentation\SessionMessages($this), $this);
        $this->getServer()->getPluginManager()->registerEvents(new CombatListener($this->combatManager), $this);
        $this->specialItemManager = new \RyzeMCBE\HardCoreFactions\item\SpecialItemManager($this);
        $this->getServer()->getPluginManager()->registerEvents($this->specialItemManager, $this);
        $catalogue=new \RyzeMCBE\HardCoreFactions\catalogue\DefaultCatalogue($this);
        $this->rewardAbilityManager=new \RyzeMCBE\HardCoreFactions\item\RewardAbilityManager($this,$catalogue->data['abilities']);
        $this->partnerPackageManager=new \RyzeMCBE\HardCoreFactions\item\PartnerPackageManager($this,$this->storage);
        $this->pouchManager=new \RyzeMCBE\HardCoreFactions\item\PouchManager($this);
        $this->getServer()->getPluginManager()->registerEvents($this->pouchManager,$this);
        $this->getServer()->getPluginManager()->registerEvents($this->rewardAbilityManager,$this);
        $this->getServer()->getPluginManager()->registerEvents($this->partnerPackageManager,$this);
        $this->abilityManager = new \RyzeMCBE\HardCoreFactions\ability\AbilityManager($this, $this->storage);
        $this->getServer()->getPluginManager()->registerEvents($this->abilityManager, $this);
        $this->enchantmentShopManager = new \RyzeMCBE\HardCoreFactions\item\EnchantmentShopManager($this, $this->storage);
        $this->getServer()->getPluginManager()->registerEvents($this->enchantmentShopManager, $this);
        $this->getServer()->getPluginManager()->registerEvents(new \RyzeMCBE\HardCoreFactions\item\EnchantmentBookListener($this, $this->storage), $this);
        $this->presentationManager = new PresentationManager($this);
        $this->getServer()->getPluginManager()->registerEvents($this->presentationManager, $this);
        $this->hologramManager = new \RyzeMCBE\HardCoreFactions\presentation\HologramManager($this, $this->storage);
        $this->leaderboardManager = new \RyzeMCBE\HardCoreFactions\leaderboard\LeaderboardManager($this, $this->storage);
        $this->getServer()->getPluginManager()->registerEvents($this->leaderboardManager, $this);

        foreach($this->getServer()->getOnlinePlayers() as $player){
            $this->claimManager->clear($player, true);
            $this->rankManager->attach($player);
            $this->factionManager->observe($player);
            $this->combatManager->connect($player);
            if(!$this->loggerManager->login($player)){$player->kick("§cVuelve a conectar para cargar tu estado HCF."); continue;}
            $this->loggerManager->joined($player);
        }
        $this->ready = true;
        $this->prizesManager->startOnline();
        foreach($this->getServer()->getOnlinePlayers() as $player){$this->staffManager->join($player);}
        $this->getScheduler()->scheduleRepeatingTask(new ClosureTask(function() : void{
            try{
                $this->hologramService->syncVisibility();
                $this->getNpcService()->tickEffects();
                $this->airDropManager->tickEffects();
                $this->crateManager->tickEffects();
                $this->presentationManager->scheduledTick($this->getServer()->getTick());
                if($this->getServer()->getTick()%5===0){$this->barrierManager->tick();}
            }catch(Throwable $e){$this->storageError($e);}
        }), 1);
        $this->getScheduler()->scheduleRepeatingTask(new ClosureTask(function() : void{
            foreach([$this->factionManager, $this->staffManager, $this->combatManager, $this->loggerManager, $this->classManager, $this->deliveryManager,
                $this->abilityManager, $this->enchantmentShopManager, $this->prizesManager, $this->prefixManager, $this->airDropManager, $this->leaderboardManager, $this->kothManager, $this->conquestManager, $this->gameplayManager, $this->utilityManager, $this->specialItemManager, $this->rewardAbilityManager, $this->crateManager, $this->customEnchantmentManager, $this->hologramService] as $manager){
                if(!$this->isReady()){break;}
                try{$manager->tick();}catch(Throwable $e){$this->storageError($e); break;}
            }
            if($this->isReady() && isset($this->commandRegistry)){
                try{$this->commandRegistry->tick();}catch(Throwable $e){$this->storageError($e);}
            }
        }), 20);
        $this->getLogger()->info("SQLite cargado con libasynql: rangos y facciones listos (PocketMine RyzeMCBE API 5).");
    }

    private function storageError(Throwable $e) : void{
        $this->ready = false;
        $this->getLogger()->critical("Nucleo HCF detenido: " . $e->getMessage() . " (" . basename($e->getFile()) . ":" . $e->getLine() . ")");
        // Keep registered protection/login listeners active in the failed state.
        // Disabling the plugin here would remove claim protection from a live server.

    }

    protected function onDisable() : void{
        $this->stopping = true;
        if(isset($this->staffManager)&&$this->storage->isReady()){$this->staffManager->shutdown();}
        if(isset($this->barrierManager)){$this->barrierManager->shutdown();}
        if(isset($this->prizesManager)){$this->prizesManager->shutdown();}
        if(isset($this->commandRegistry)){$this->commandRegistry->shutdown();}
        if(isset($this->airDropManager)){$this->airDropManager->shutdown();}
        if(isset($this->abilityManager)){$this->abilityManager->shutdown();}
        if(isset($this->enchantmentShopManager)){$this->enchantmentShopManager->shutdown();}
        if(isset($this->prefixManager)){$this->prefixManager->shutdown();}
        if(isset($this->leaderboardManager)){$this->leaderboardManager->shutdown();}
        if(isset($this->menuManager)){$this->menuManager->shutdown();}
        if(isset($this->crateManager)){$this->crateManager->shutdown();}
        if(isset($this->rewardAbilityManager)){$this->rewardAbilityManager->shutdown();}
        if(isset($this->specialItemManager)){$this->specialItemManager->shutdown();}
        if(isset($this->hologramManager)){$this->hologramManager->shutdown();}
        if(isset($this->npcService)){$this->npcService->shutdown();}
        if(isset($this->hologramService)){$this->hologramService->shutdown();}
        if(isset($this->presentationManager)){$this->presentationManager->shutdown();}
        if(isset($this->gameplayManager)){$this->gameplayManager->shutdown();}
        if(isset($this->customEnchantmentManager)){$this->customEnchantmentManager->shutdown();}
        if(isset($this->conquestManager) && $this->storage->isReady()){$this->conquestManager->shutdown();}
        $this->ready = false;
        if(isset($this->loggerManager)){$this->loggerManager->shutdown();}
        if(isset($this->classManager)){
            foreach($this->getServer()->getOnlinePlayers() as $player){$this->classManager->clear($player, true);}
        }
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
        return $this->dispatchHcfCommand($sender, strtolower($command->getName()), $args);
    }

    public function dispatchHcfCommand(CommandSender $sender, string $name, array $args) : bool{
        if(!$this->ready || !$this->storage->isReady()){
            $sender->sendMessage("§cLos datos de HCF aun no estan disponibles.");
            return true;
        }
        if($sender instanceof \pocketmine\player\Player && ($this->staffPending($sender) || $this->loggerManager->isPending($sender) || $this->deliveryManager->pending($sender))){
            $sender->sendMessage("§cSe esta confirmando tu estado HCF."); return true;
        }
        if(in_array($name,['staff','staffbuild','freeze','sc'],true)){return $this->staffManager->execute($sender,$name,$args);}
        if(in_array($name,['settings','scoreboard'],true)){
            if($name==='scoreboard' && $args!==[]){return $this->reloadCommand($sender,$args);}
            if($sender instanceof \pocketmine\player\Player){$this->preferenceManager->open($sender,$name);}return true;
        }
        if(in_array($name,['shop','sell'],true)){return $this->shopManager->execute($sender,$name,$args);}
        if(in_array($name, ["sotw", "eotw", "keyall"], true)){return $this->gameplayManager->execute($sender, $name, $args);}
        if(in_array($name, \RyzeMCBE\HardCoreFactions\gameplay\UtilityManager::COMMANDS, true)){return $this->utilityManager->execute($sender, $name, $args);}
        if($name === "holo"){return $this->hologramManager->execute($sender, $args);}
        if($name === "airdrops"){return $this->airDropManager->execute($sender, $args);}
        if($name === "abilities"){return $this->abilityManager->execute($sender, $args);}
        if($name === "prefix"){return $this->prefixManager->execute($sender, $args);}
        if($name === "ceshop"){return $this->enchantmentShopManager->execute($sender, $args);}
        if($name === "hcf"){return $this->reloadCommand($sender, $args);}
        if(in_array($name, ['leaderboard', 'tops'], true)){return $this->leaderboardManager->execute($sender, $name, $args);}
        if($name === "reclaim"){return $this->reclaimManager->execute($sender, $args);}
        if($name === "logout"){return $this->loggerManager->execute($sender, $args);}
        if(in_array($name, ["kit", "gkit", "kitadmin"], true)){return $this->kitManager->execute($sender, $name, $args);}
        if(in_array($name, ["crate", "key", "crateitem"], true)){return $this->crateManager->execute($sender, $name, $args);}
        if($name==='prizes'){if($sender instanceof \pocketmine\player\Player){$this->prizesManager->open($sender);}return true;}
        if($name==='pouch'){return $this->pouchManager->execute($sender,$args);}
        if($name==='ppackage'){return $this->partnerPackageManager->execute($sender,$args);}
        if($name === "koth"){return $this->kothManager->execute($sender, $args);}
        if($name === "conquest"){return $this->conquestManager->execute($sender, $args);}
        if($name === "f"){
            return $this->factionCommands->execute($sender, $args);
        }
        if($name === "pvp"){
            return $this->combatManager->execute($sender, $args);
        }
        if(in_array($name, ["opclaim", "god", "money", "pay"], true)){
            return $this->territoryCommands->execute($sender, $name, $args);
        }
        return $this->rankCommands->execute($sender, $name, $args);
    }

    private function reloadCommand(CommandSender $sender,array $args) : bool{
        if(!$sender->hasPermission('hardcorefactions.reload') && !($sender instanceof \pocketmine\player\Player && $this->getServer()->isOp($sender->getName()))){$sender->sendMessage($this->messages->get('command_no_permission'));return true;}
        if($args!==['reload']){$sender->sendMessage($this->messages->get('hcf_reload_usage'));return true;}
        try{$this->reloadConfiguration();}
        catch(\Throwable $e){$sender->sendMessage($this->messages->get('hcf_reload_error',['error'=>$e->getMessage()]));return true;}
        $this->storage->afterCommit(fn()=>$sender->sendMessage($this->messages->get('hcf_reload_success',['files'=>count(\RyzeMCBE\HardCoreFactions\config\ConfigSnapshot::FILES)])));
        return true;
    }
    public function reloadConfiguration() : void{
        if(!$this->isReady()){throw new \RuntimeException('HCF no esta disponible.');}
        // All parsing and semantic validation happen before the first mutation.
        $c=\RyzeMCBE\HardCoreFactions\config\ConfigSnapshot::load($this);
        $messages=new Messages($this,$c['messages.yml']);
        $classes=new ClassManager($this,$c['classes.yml']);
        $special=new \RyzeMCBE\HardCoreFactions\item\SpecialItemManager($this,$c['special-items.yml']);
        $ability=\RyzeMCBE\HardCoreFactions\ability\AbilityManager::prepare($this,$special->settings());
        $enchantPrices=\RyzeMCBE\HardCoreFactions\item\EnchantmentShopManager::prepare($c['enchants.yml']);
        $airdrops=\RyzeMCBE\HardCoreFactions\airdrop\AirDropConfig::validate($c['airdrops.yml']);
        $ranks=$this->rankManager->prepareConfiguration($c['ranks.yml']);
        $prefixes=\RyzeMCBE\HardCoreFactions\prefix\PrefixManager::prepare($c['prefixes.yml']);
        $prefixMenu=\RyzeMCBE\HardCoreFactions\prefix\PrefixManager::prepareMenu($c['prefixes.yml']);
        $conquest=\RyzeMCBE\HardCoreFactions\conquest\ConquestState::rules($c['conquest.yml']);
        $this->messages->applyConfiguration($messages);
        $this->staffManager->applyConfiguration($c['staff.yml']);
        $this->factionManager->state()->configure($c['hcf.yml']);
        $this->claimManager->applyConfiguration($c['hcf.yml']);$this->combatManager->applyConfiguration($c['hcf.yml']);$this->loggerManager->applyConfiguration($c['hcf.yml']);
        $this->gameplayManager->applyConfiguration($c['gameplay.yml']);$this->worldRules->applyConfiguration($c['gameplay.yml']);
        $this->classManager->applyConfiguration($classes);$this->specialItemManager->applyConfiguration($special);
        $this->customEnchantmentManager->applyConfiguration($c['enchants.yml']);$this->conquestManager->applyConfiguration($conquest);
        $this->enchantmentShopManager->applyConfiguration($enchantPrices);
        $this->prefixManager->applyConfiguration($prefixes,$prefixMenu);
        $this->crateManager->applyConfiguration($c['crates.yml']);$this->presentationManager->applyConfiguration($c['presentation.yml']);
        $this->hologramManager->applyConfiguration($c['presentation.yml'],$c['hcf.yml']);$this->abilityManager->configure($ability);
        $this->rankManager->applyConfiguration($ranks);$this->airDropManager->applyConfiguration($airdrops);
        if(isset($this->commandRegistry)){$this->commandRegistry=new \RyzeMCBE\HardCoreFactions\command\CommandRegistry($this);$this->commandRegistry->tick();}
        $this->storage->flush();
    }

    /** Public names for command suggestions; authoritative records remain in their managers. */
    public function getCommandNames(string $kind) : array{
        if(!$this->isReady()){return [];}
        $state = $this->factionManager->state();
        if($kind === "ability"){return $this->specialItemManager->names();}
        if($kind === "online"){return array_values(array_map(static fn($p) => $p->getName(), array_filter($this->getServer()->getOnlinePlayers(), static fn($p) => $p->isConnected())));}
        if($kind === "player"){
            $names = array_column($state->snapshot()["users"], "name");
            foreach($this->getServer()->getOnlinePlayers() as $player){if($player->isConnected()){$names[] = $player->getName();}}
        }elseif($kind === "faction"){
            $names = [];
            foreach($state->factions() as $id){$names[] = $state->info($id, time())["name"];}
        }elseif($kind === "zone"){$names = array_column($state->snapshot()["system-claims"], "name");}
        elseif($kind === "rank"){$names = array_keys($this->rankManager->listRanks());}
        elseif($kind==='category'){$names=array_keys($this->kitManager->categories());}
        elseif($kind==='kit_choice'){$names=[...array_keys($this->kitManager->kits()),...array_keys($this->kitManager->categories())];}
        elseif($kind==='crate_field'){$names=\RyzeMCBE\HardCoreFactions\crate\CrateManager::EDIT_FIELDS;}
        elseif(in_array($kind, ["kit", "crate", "koth", "conquest", "reclaim"], true)){$names = array_column($this->storage->collection(["kit" => "kits", "crate" => "crates", "koth" => "koths", "conquest" => "conquests", "reclaim" => "reclaims"][$kind]), "name");}
        else{return [];}
        $names = array_values(array_unique($names)); sort($names, SORT_NATURAL | SORT_FLAG_CASE); return $names;
    }

    public function getFactionManager() : FactionManager{
        return $this->factionManager;
    }

    public function isReady() : bool{return $this->ready && isset($this->storage) && $this->storage->isReady();}
    public function getSpecialItemManager() : \RyzeMCBE\HardCoreFactions\item\SpecialItemManager{return $this->specialItemManager;}
    public function getAbilityManager() : \RyzeMCBE\HardCoreFactions\ability\AbilityManager{return $this->abilityManager;}
    public function getSubclaimManager() : SubclaimManager{return $this->subclaimManager;}
    public function getClaimManager() : ClaimManager{return $this->claimManager;}
    public function getMessages() : Messages{return $this->messages;}
    public function getCombatManager() : CombatManager{return $this->combatManager;}
    public function getLoggerManager() : LoggerManager{return $this->loggerManager;}
    public function getClassManager() : ClassManager{return $this->classManager;}
    public function getCustomEnchantmentManager() : \RyzeMCBE\HardCoreFactions\item\CustomEnchantmentManager{return $this->customEnchantmentManager;}
    public function getDeliveryManager() : DeliveryManager{return $this->deliveryManager;}
    public function getAirDropManager() : \RyzeMCBE\HardCoreFactions\airdrop\AirDropManager{return $this->airDropManager;}
    public function isProtectedFixture(\pocketmine\world\Position $position) : bool{
        return (isset($this->airDropManager) && $this->airDropManager->at($position) !== null) || (isset($this->crateManager) && $this->crateManager->at($position) !== null) ||
            (isset($this->signManager) && $this->signManager->isShop($position));
    }
    public function isVirtualInventory(\pocketmine\inventory\Inventory $inventory) : bool{return isset($this->menuManager) && $this->menuManager->owns($inventory);}
    public function preference(\pocketmine\player\Player $p,string $key) : bool|string{return isset($this->preferenceManager)?$this->preferenceManager->get($p,$key):\RyzeMCBE\HardCoreFactions\player\PreferenceManager::DEFAULTS[$key];}
    public function isStaff(\pocketmine\player\Player $p) : bool{return isset($this->staffManager)&&($this->staffManager->active($p)||$this->staffManager->pending($p));}
    public function staffPending(\pocketmine\player\Player $p) : bool{return isset($this->staffManager)&&$this->staffManager->pending($p);}
    public function getEnchantmentShopManager() : \RyzeMCBE\HardCoreFactions\item\EnchantmentShopManager{return $this->enchantmentShopManager;}
    public function getStaffManager() : \RyzeMCBE\HardCoreFactions\staff\StaffManager{return $this->staffManager;}
    public function getPreferenceManager() : \RyzeMCBE\HardCoreFactions\player\PreferenceManager{return $this->preferenceManager;}
    public function getShopManager() : \RyzeMCBE\HardCoreFactions\gameplay\ChestShopManager{return $this->shopManager;}
    public function getWorldRules() : \RyzeMCBE\HardCoreFactions\gameplay\WorldRules{return $this->worldRules;}
    public function getMenuManager() : MenuManager{return $this->menuManager;}
    public function getKitManager() : KitManager{return $this->kitManager;}
    public function getRewardAbilityManager() : \RyzeMCBE\HardCoreFactions\item\RewardAbilityManager{return $this->rewardAbilityManager;}
    public function getPartnerPackageManager() : \RyzeMCBE\HardCoreFactions\item\PartnerPackageManager{return $this->partnerPackageManager;}
    public function installDefaultCatalogue() : void{
        $catalogue=new \RyzeMCBE\HardCoreFactions\catalogue\DefaultCatalogue($this);
        $this->kitManager->installDefaults($catalogue);
        $this->crateManager->installDefaults($catalogue);
        $this->partnerPackageManager->installDefaults();
        $this->reclaimManager->installDefaults();
        $this->shopManager->installDefaults();
    }
    public function getCrateManager() : CrateManager{return $this->crateManager;}
    public function getGameplayManager() : \RyzeMCBE\HardCoreFactions\gameplay\GameplayManager{return $this->gameplayManager;}
    public function getKothManager() : KothManager{return $this->kothManager;}
    public function getConquestManager() : \RyzeMCBE\HardCoreFactions\conquest\ConquestManager{return $this->conquestManager;}
    public function getStatsManager() : StatsManager{return $this->statsManager;}
    public function getLeaderboardManager() : \RyzeMCBE\HardCoreFactions\leaderboard\LeaderboardManager{return $this->leaderboardManager;}
    public function getNpcService() : \RyzeMCBE\HardCoreFactions\npc\NpcService{
        return $this->npcService ??= new \RyzeMCBE\HardCoreFactions\npc\NpcService(
            $this->getServer(), $this->getHologramService(), fn() : bool => $this->isReady());
    }
    public function getHologramService() : \RyzeMCBE\HardCoreFactions\hologram\HologramService{
        return $this->hologramService ??= new \RyzeMCBE\HardCoreFactions\hologram\HologramService($this->getServer(), $this->isReady(...));
    }
    public function getHologramManager() : \RyzeMCBE\HardCoreFactions\presentation\HologramManager{return $this->hologramManager;}

    public function getPrefixManager() : \RyzeMCBE\HardCoreFactions\prefix\PrefixManager{return $this->prefixManager;}

    public function getRankManager() : RankManager{
        return $this->rankManager;
    }
}

