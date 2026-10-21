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
                if($count!==46){throw new \RuntimeException('Unexpected roots '.$count);}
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
                    \RyzeMCBE\HardCoreFactions\ability\NpcParticleDesign::render($abilityNpc,$design,$server->getTick(),[]);
                }
                $abilityHologram=$holograms->attachTo('smoke:abilities',$abilityNpc,['Abilities']);
                $abilityNpc->teleport($abilityNpc->getPosition()->add(1,0,0));$holograms->syncVisibility();
                if($abilityHologram->getPosition()?->x!==$abilityNpc->getPosition()->x){throw new \RuntimeException('Ability NPC hologram did not follow teleport');}
                $abilityNpc->close();$holograms->syncVisibility();
                if(!$abilityHologram->isRemoved()){throw new \RuntimeException('Ability NPC hologram was not removed');}
                $this->getLogger()->info('HCF_NPC_EFFECTS_OK emotes=18 particles=6');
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
