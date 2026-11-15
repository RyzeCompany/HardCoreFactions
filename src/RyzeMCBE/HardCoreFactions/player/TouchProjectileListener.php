<?php
declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\player;

use pocketmine\event\server\DataPacketReceiveEvent;
use pocketmine\network\mcpe\protocol\PlayerAuthInputPacket;
use pocketmine\event\Listener;
use pocketmine\event\player\PlayerInteractEvent;
use pocketmine\event\player\PlayerItemUseEvent;
use pocketmine\event\player\PlayerMissSwingEvent;
use pocketmine\event\player\PlayerQuitEvent;
use pocketmine\item\EnderPearl;
use pocketmine\item\Item;
use pocketmine\item\SplashPotion;
use pocketmine\network\mcpe\protocol\types\InputMode;
use pocketmine\player\Player;
use RyzeMCBE\HardCoreFactions\faction\FactionManager;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;

/**
 * Mobile-only single-tap projectile controls. Uses Player::useHeldItem(),
 * so the native item lifecycle performs cooldowns, event cancellation,
 * projectile physics, inventory consumption and resynchronization.
 */
final class TouchProjectileListener implements Listener{
    private const CROSS_EVENT_SECONDS = 0.15;
    private const REPEAT_EVENT_SECONDS = 0.045;

    /** @var array<string, array{key:string,source:string,at:float}> */
    private array $gestures=[];
    /** @var array<string, bool> */
    private array $emitting=[];
    /** @var array<string, array{mode:int,at:float}> */
    private array $inputModes=[];

    public function __construct(private HardCoreFactions $core){}

    private function supported(Item $item) : ?string{
        // Named abilities, special items and renamed projectiles keep their own behaviour.
        if($item->getCustomName()!==''){return null;}
        if($item instanceof EnderPearl){return 'one-tap-pearl';}
        if($item instanceof SplashPotion){return 'one-tap-potion';}
        return null;
    }

    private function mobileTouch(Player $player) : bool{
        $data=$player->getPlayerInfo()->getExtraData();
        if(!in_array((int)($data['DeviceOS']??0),[1,2,4,14],true)){return false;}
        $frame=$this->inputModes[FactionManager::uuid($player)]??null;
        return $frame!==null && $frame["mode"]===InputMode::TOUCHSCREEN
            && microtime(true)-$frame["at"]>=0
            && microtime(true)-$frame["at"]<=2.0;
    }

    /** Do not steal chests, menus, claim tools, buttons or non-vanilla blocks. */
    private static function passiveBlock(PlayerInteractEvent $event) : bool{
        $block=$event->getBlock();
        if(!str_starts_with(get_class($block),'pocketmine\\block\\')){return false;}
        if($block->getPosition()->getWorld()->getTile($block->getPosition())!==null){return false;}
        $name=strtolower($block->getName());
        foreach(['chest','barrel','door','trapdoor','button','gate','sign','bed','furnace','smoker','anvil',
            'hopper','dispenser','dropper','crafter','crafting','enchant','smithing','cartography','loom',
            'stonecutter','grindstone','brewing','lever','bell','beacon','lectern','composter','cauldron',
            'detector','jukebox','note block','cake','campfire','flower pot','dragon egg','respawn anchor',
            'shulker','redstone repeater','redstone comparator'] as $interactive){
            if(str_contains($name,$interactive)){return false;}
        }
        return true;
    }

    private function duplicate(string $uuid,string $key,string $source) : bool{
        $last=$this->gestures[$uuid]??null;
        if($last===null || $last['key']!==$key){return false;}
        $elapsed=microtime(true)-$last['at'];
        return $elapsed>=0 && $elapsed<($last['source']===$source?self::REPEAT_EVENT_SECONDS:self::CROSS_EVENT_SECONDS);
    }
    private function remember(string $uuid,string $key,string $source) : void{
        $this->gestures[$uuid]=['key'=>$key,'source'=>$source,'at'=>microtime(true)];
    }

    private function launch(Player $player,string $source) : bool{
        if(!$this->core->isReady() || !$player->isConnected() || !$player->isAlive() || $player->isSpectator()
            || $this->core->isStaff($player) || $this->core->getLoggerManager()->isPending($player)
            || $this->core->getDeliveryManager()->pending($player) || !$this->mobileTouch($player)){return false;}
        $key=$this->supported($player->getInventory()->getItemInHand());
        if($key===null || !$this->core->preference($player,$key)){return false;}
        $uuid=FactionManager::uuid($player);
        if($this->duplicate($uuid,$key,$source)){return true;}
        // The inner native PlayerItemUseEvent must not be mistaken for an echo.
        $this->emitting[$uuid]=true;
        try{$success=$player->useHeldItem();}
        finally{unset($this->emitting[$uuid]);}
        if(!$success){return false;}
        $this->remember($uuid,$key,$source);
        return true;
    }

    /** Use input modes supported by RyzeMP multiversion; do not rely on internal anticheat state. */
    public function onPacketReceive(DataPacketReceiveEvent $event) : void{
        $packet=$event->getPacket();
        if(!$packet instanceof PlayerAuthInputPacket){return;}
        $player=$event->getOrigin()->getPlayer();
        if($player===null){return;}
        $this->inputModes[FactionManager::uuid($player)]=["mode"=>$packet->getInputMode(),"at"=>microtime(true)];
    }
    /** @priority NORMAL */
    public function onPunchAir(PlayerMissSwingEvent $event) : void{
        if(!$event->isCancelled() && $this->launch($event->getPlayer(),'punch-air')){$event->cancel();}
    }
    /** @priority NORMAL */
    public function onInteract(PlayerInteractEvent $event) : void{
        if($event->isCancelled() || !$this->passiveBlock($event)){return;}
        $source=match($event->getAction()){
            PlayerInteractEvent::LEFT_CLICK_BLOCK=>'punch-block',
            PlayerInteractEvent::RIGHT_CLICK_BLOCK=>'block-use',
            default=>null
        };
        if($source!==null && $this->launch($event->getPlayer(),$source)){$event->cancel();}
    }
    /** @priority NORMAL */
    public function onNativeUse(PlayerItemUseEvent $event) : void{
        if($event->isCancelled()){return;}
        $p=$event->getPlayer();$uuid=FactionManager::uuid($p);
        if(isset($this->emitting[$uuid]) || !$this->mobileTouch($p)){return;}
        $key=$this->supported($event->getItem());
        if($key===null || !$this->core->preference($p,$key)){return;}
        if($this->duplicate($uuid,$key,'native')){$event->cancel();return;}
        $this->remember($uuid,$key,'native');
    }
    public function onQuit(PlayerQuitEvent $event) : void{
        $uuid=FactionManager::uuid($event->getPlayer());
        unset($this->gestures[$uuid],$this->emitting[$uuid],$this->inputModes[$uuid]);
    }
}
