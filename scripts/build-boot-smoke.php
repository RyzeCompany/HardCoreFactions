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
        $tries=0;$done=false;
        $this->getScheduler()->scheduleRepeatingTask(new ClosureTask(function() use (&$tries,&$done) : void{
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
