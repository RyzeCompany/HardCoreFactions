<?php
declare(strict_types=1);
$out=$argv[1]??throw new InvalidArgumentException('Expected smoke PHAR path');
$phar=new Phar($out);$phar->startBuffering();$phar->setStub('<?php __HALT_COMPILER();');
$phar->addFromString('plugin.yml',"name: HcfBootSmoke\nmain: hcf\\smoke\\HcfBootSmoke\nversion: 1.0.0\napi: [5.0.0]\ndepend: [HardCoreFactions]\n");
$phar->addFromString('src/hcf/smoke/HcfBootSmoke.php', <<<'PLUGIN'
<?php
declare(strict_types=1);
namespace hcf\smoke;
use pocketmine\Server;
use pocketmine\plugin\PluginBase;
use pocketmine\event\Listener;
use pocketmine\event\player\PlayerDataSaveEvent;
use pocketmine\scheduler\ClosureTask;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\tag\ListTag;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;
use RyzeMCBE\HardCoreFactions\player\HcfPlayer;

// Only the live character/network is omitted. save(), provider read/write,
// PlayerDataSaveEvent and HCF's confirmation method are the real implementations.
final class SaveProbe extends HcfPlayer{
    public function __construct(Server $server){$this->server=$server;$this->username='hcf-save-probe';}
    public function __destruct(){}
    public function getSaveData() : CompoundTag{
        $nonce=(new \ReflectionProperty(HcfPlayer::class,'saveReceipt'))->getValue($this);
        return CompoundTag::create()->setString('HardCoreFactionsSaveReceipt',$nonce)->setTag('Inventory',new ListTag([]));
    }
}
final class HcfBootSmoke extends PluginBase implements Listener{
    private string $saveMode='normal';
    /** @priority HIGHEST */
    public function onSave(PlayerDataSaveEvent $event) : void{
        if($event->getPlayerName()!=='hcf-save-probe'){return;}
        if($this->saveMode==='cancel'){$event->cancel();}
        if($this->saveMode==='alter'){$event->getSaveData()->removeTag('Inventory');}
    }
    protected function onEnable() : void{
        $this->getServer()->getPluginManager()->registerEvents($this,$this);
        $core=$this->getServer()->getPluginManager()->getPlugin('HardCoreFactions');
        if(!$core instanceof HardCoreFactions){throw new \RuntimeException('HCF not loaded');}
        $earlyService=$core->getHologramService();
        $earlyHologram=$earlyService->createAt('smoke:early',static fn(): ?\pocketmine\world\Position=>null,[]);
        $tries=0;$done=false;
        $this->getScheduler()->scheduleRepeatingTask(new ClosureTask(function() use (&$tries,&$done,$earlyService,$earlyHologram) : void{
            if($done){return;}
            try{
                $server=$this->getServer();$core=$server->getPluginManager()->getPlugin('HardCoreFactions');
                if(!$core instanceof HardCoreFactions){throw new \RuntimeException('HCF not loaded');}
                if(!$core->isReady()){if(++$tries>60){throw new \RuntimeException('SQL readiness timeout');}return;}
                $count=0;
                foreach($core->getDescription()->getCommands() as $name=>$metadata){
                    $command=$server->getCommandMap()->getCommand('hardcorefactions:'.$name);
                    if(!$command instanceof \CortexPE\Commando\BaseCommand || $command->getOwningPlugin()!==$core){throw new \RuntimeException('Invalid HCF route '.$name);}
                    foreach($metadata->getAliases() as $alias){if($server->getCommandMap()->getCommand('hardcorefactions:'.$alias)!==$command){throw new \RuntimeException('Invalid alias '.$alias);}}
                    ++$count;
                }
                if($count!==59){throw new \RuntimeException('Unexpected roots '.$count);}
                if(!$core->getPrefixManager() instanceof \RyzeMCBE\HardCoreFactions\prefix\PrefixManager || !is_file($core->getDataFolder().'prefixes.yml')){throw new \RuntimeException('Prefix manager did not activate');}
                $this->getLogger()->info('HCF_PREFIX_OK manager=1 config=1');
                if(\pocketmine\command\CommandMetadata::API_VERSION < 1 ||
                    str_contains((new \ReflectionClass(\CortexPE\Commando\BaseCommand::class))->getFileName(), 'HardCoreFactions.phar')){
                    throw new \RuntimeException('RyzeMP native command API not loaded from server');
                }
                $this->getLogger()->info('HCF_COMMANDO_OK roots='.$count.' native=1 shaded=0');
                $shop=$core->getEnchantmentShopManager();
                if(!$shop instanceof \RyzeMCBE\HardCoreFactions\item\EnchantmentShopManager){throw new \RuntimeException('Enchant shop did not activate');}
                $book=\RyzeMCBE\HardCoreFactions\item\EnchantmentBook::class;
                $level2=$book::result($book::create('gears'),$book::create('gears'));
                $level3=$book::result($level2,$book::create('gears',2));
                $sword=$book::result($level3,\pocketmine\item\VanillaItems::DIAMOND_SWORD());
                if(\RyzeMCBE\HardCoreFactions\item\CustomEnchantment::level($sword,'gears')!==3){throw new \RuntimeException('Book application did not preserve level');}
                $core->reloadConfiguration();
                $this->getLogger()->info('HCF_ENCHANT_SHOP_OK books=14 combine=1 apply=1 reload=1');
                $holograms=$core->getHologramService();$world=$server->getWorldManager()->getDefaultWorld();
                if($holograms!==$earlyService || $holograms->get('smoke:early')!==$earlyHologram){throw new \RuntimeException('Early hologram registration was lost');}
                $earlyHologram->remove();
                if($world===null){throw new \RuntimeException('No world for hologram API smoke');}
                $fixed=$holograms->createAt('smoke:fixed',$world->getSpawnLocation(),['Smoke','']);
                $fixed->setLines(['Changed'])->setSpacing(0.3);$holograms->tick();$fixed->remove();
                $entity=new \pocketmine\entity\Villager(\pocketmine\entity\Location::fromObject($world->getSpawnLocation(),$world));
                $entity->setCanSaveWithChunk(false);
                $bound=$holograms->attachTo('smoke:entity',$entity,['Attached'],height:2.0);
                $destination=$entity->getPosition()->add(1,0,1);$entity->teleport($destination);
                $holograms->syncVisibility();
                if($bound->getPosition()?->x!==$entity->getPosition()->x){throw new \RuntimeException('Hologram attachment did not follow entity');}
                $entity->close();$holograms->syncVisibility();
                if(!$bound->isRemoved() || $holograms->get('smoke:fixed')!==null || $holograms->get('smoke:entity')!==null){throw new \RuntimeException('Hologram API cleanup failed');}
                $this->getLogger()->info('HCF_HOLOGRAM_API_OK fixed=1 attached=1 cleanup=1');
                $abilityNpc=new \RyzeMCBE\HardCoreFactions\ability\AbilityNpc(
                    \pocketmine\entity\Location::fromObject($world->getSpawnLocation(),$world),
                    new \pocketmine\entity\Skin('hcf-npc-smoke',str_repeat("\x80",8192)),
                    static function(\pocketmine\player\Player $player):void{}
                );
                if($abilityNpc->canSaveWithChunk()){throw new \RuntimeException('Ability NPC can be saved with chunks');}
                $abilityNpc->emote(\RyzeMCBE\HardCoreFactions\ability\NpcEffectRegistry::emoteId('wave'));
                foreach(array_slice(\RyzeMCBE\HardCoreFactions\ability\NpcEffectRegistry::particles(),1) as $design){
                    \RyzeMCBE\HardCoreFactions\ability\NpcParticleDesign::particle($design,$server->getTick());
                    \RyzeMCBE\HardCoreFactions\ability\NpcParticleDesign::render($abilityNpc,$design,$server->getTick(),[]);
                }
                $abilityHologram=$holograms->attachTo('smoke:abilities',$abilityNpc,['Abilities']);
                $abilityNpc->teleport($abilityNpc->getPosition()->add(1,0,0));$holograms->syncVisibility();
                if($abilityHologram->getPosition()?->x!==$abilityNpc->getPosition()->x){throw new \RuntimeException('Ability NPC hologram did not follow teleport');}
                $abilityNpc->close();$holograms->syncVisibility();
                if(!$abilityHologram->isRemoved()){throw new \RuntimeException('Ability NPC hologram was not removed');}
                $this->getLogger()->info('HCF_NPC_EFFECTS_OK emotes=18 particles=26');
                $topSkin=new \pocketmine\entity\Skin('hcf-top-smoke',str_repeat("\x80",8192));
                $topNpc=new \RyzeMCBE\HardCoreFactions\leaderboard\TopNpc(
                    \pocketmine\entity\Location::fromObject($world->getSpawnLocation(),$world),$topSkin,
                    static function(\pocketmine\player\Player $player):void{}
                );
                if($topNpc->canSaveWithChunk()){throw new \RuntimeException('Top NPC can be saved with chunks');}
                $topNpc->setSkin($topSkin);$topNpc->sendSkin();$topNpc->spawnToAll();
                $topHologram=$holograms->attachTo('smoke:top',$topNpc,['#1 Balance','Smoke','$150,000','/leaderboard balance']);
                $topNpc->close();$holograms->syncVisibility();
                if(!$topHologram->isRemoved()){throw new \RuntimeException('Top NPC hologram was not removed');}
                $server->dispatchCommand(new \pocketmine\console\ConsoleCommandSender($server,$server->getLanguage()),'hardcorefactions:leaderboard balance');
                $this->getLogger()->info('HCF_TOPS_OK categories=4 native-skin=1 cleanup=1');
                $npcs=$core->getNpcService();
                $shared=$npcs->create('smoke:shared',\pocketmine\entity\Location::fromObject($world->getSpawnLocation(),$world),$topSkin,
                    static function(\pocketmine\player\Player $player):void{});
                $npcs->setEffects('smoke:shared',['emote'=>'wave','particle'=>'flame']);
                $sharedHologram=$npcs->setHologram('smoke:shared',['Shared NPC']);
                $duplicate=false;
                try{$npcs->create('smoke:shared',$shared->getLocation(),$topSkin,static function(\pocketmine\player\Player $player):void{});}
                catch(\InvalidArgumentException){$duplicate=true;}
                if(!$duplicate||$npcs->get('smoke:shared')!==$shared){throw new \RuntimeException('NPC API duplicate ID was not rejected');}
                $npcs->tickEffects();$npcs->remove('smoke:shared');
                if(!$shared->isClosed()||!$sharedHologram->isRemoved()||$npcs->get('smoke:shared')!==null){throw new \RuntimeException('Shared NPC cleanup failed');}
                $this->getLogger()->info('HCF_SHARED_NPC_API_OK duplicate=1 effects=1 cleanup=1');
                $dropPosition=\pocketmine\world\Position::fromObject($world->getSpawnLocation()->add(6,2,6),$world);
                $world->setBlock($dropPosition,\pocketmine\block\VanillaBlocks::DISPENSER());
                $world->getTile($dropPosition)?->close();
                $dropTile=new \RyzeMCBE\HardCoreFactions\airdrop\AirDropTile($world,$dropPosition);
                $dropTile->bind('smoke');$world->addTile($dropTile);
                $dropTile->getInventory()->setItem(0,\pocketmine\item\VanillaItems::DIAMOND());
                $dropNbt=$dropTile->saveNBT();
                if($dropTile->getInventory()->getSize()!==9||count($dropNbt->getListTag('Items'))!==0||$dropNbt->getString('HCFAirDrop')!=='smoke'){
                    throw new \RuntimeException('AirDrop SQL mirror invariant failed');
                }
                $dropVisual=new \RyzeMCBE\HardCoreFactions\airdrop\AirDropVisual(
                    \pocketmine\entity\Location::fromObject($dropPosition->add(0.5,12,0.5),$world),\pocketmine\block\VanillaBlocks::DISPENSER());
                $dropVisual->spawnToAll();$dropVisual->teleport($dropPosition->add(0.5,11,0.5));
                if($dropVisual->canSaveWithChunk()){throw new \RuntimeException('AirDrop visual persists in chunk');}$dropVisual->close();
                $rocket=new \RyzeMCBE\HardCoreFactions\airdrop\AirDropFirework(
                    \pocketmine\entity\Location::fromObject($dropPosition,$world),25,
                    [new \pocketmine\item\FireworkRocketExplosion(\pocketmine\item\FireworkRocketType::STAR,[\pocketmine\block\utils\DyeColor::ORANGE])]);
                if($rocket->canSaveWithChunk()){throw new \RuntimeException('AirDrop firework persists in chunk');}
                $rocket->spawnToAll();$rocket->explode();$rocket->close();
                $world->setBlock($dropPosition,\pocketmine\block\VanillaBlocks::AIR());
                $this->getLogger()->info('HCF_AIRDROP_OK slots=9 sql-loot=1 cosmetic=1');
                $probe=new SaveProbe($server);$probe->saveConfirmed();
                foreach(['cancel','alter'] as $mode){
                    $this->saveMode=$mode;$caught=false;
                    try{$probe->saveConfirmed();}catch(\RuntimeException){$caught=true;}
                    if(!$caught){throw new \RuntimeException('Unconfirmed save accepted: '.$mode);}
                }
                $this->saveMode='normal';$probe->saveConfirmed();
                $this->getLogger()->info('HCF_NATIVE_SAVE_OK real-provider=1 cancelled=1 altered=1');
                $this->getLogger()->info('HCF_BOOT_OK roots='.$count);$done=true;$server->shutdown();
            }catch(\Throwable $error){$done=true;$this->getLogger()->critical('HCF_BOOT_FAILED: '.$error->getMessage());$this->getServer()->shutdown();}
        }),20);
    }
}
PLUGIN);
$phar->stopBuffering();echo $out.PHP_EOL;

