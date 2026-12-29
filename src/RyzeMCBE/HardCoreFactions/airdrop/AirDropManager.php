<?php
declare(strict_types=1);
namespace RyzeMCBE\HardCoreFactions\airdrop;

use DomainException;
use pocketmine\block\inventory\DispenserInventory;
use pocketmine\block\VanillaBlocks;
use pocketmine\block\tile\TileFactory;
use pocketmine\block\utils\DyeColor;
use pocketmine\command\CommandSender;
use pocketmine\command\ConsoleCommandSender;
use pocketmine\entity\Location;
use pocketmine\event\Listener;
use pocketmine\event\block\BlockBreakEvent;
use pocketmine\event\block\BlockPlaceEvent;
use pocketmine\event\inventory\InventoryOpenEvent;
use pocketmine\event\inventory\InventoryTransactionEvent;
use pocketmine\event\inventory\HopperTransferItemEvent;
use pocketmine\event\player\PlayerInteractEvent;
use pocketmine\event\world\ChunkLoadEvent;
use pocketmine\inventory\Inventory;
use pocketmine\inventory\transaction\action\SlotChangeAction;
use pocketmine\item\Item;
use pocketmine\item\FireworkRocketExplosion;
use pocketmine\item\FireworkRocketType;
use pocketmine\item\enchantment\EnchantmentInstance;
use pocketmine\item\enchantment\VanillaEnchantments;
use pocketmine\utils\Config;
use pocketmine\player\Player;
use pocketmine\world\Position;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;
use RyzeMCBE\HardCoreFactions\faction\FactionManager;
use RyzeMCBE\HardCoreFactions\item\ItemCodec;
use RyzeMCBE\HardCoreFactions\storage\StateStore;

final class AirDropManager implements Listener{
    private const TOKEN='HCF_AirDrop';
    private array $settings;
    private array $loot;
    private array $drops;
    private array $pending=[];
    private array $byPosition=[];
    private array $visuals=[];
    private array $fireworks=[];
    private array $holograms=[];
    private bool $stopped=false;
    public function __construct(private HardCoreFactions $core,private StateStore $storage){
        $core->saveResource('airdrops.yml');$this->settings=AirDropConfig::validate((new Config($core->getDataFolder().'airdrops.yml',Config::YAML))->getAll());
        $savedLoot=$storage->collection('airdrop-loot');
        $this->loot=$savedLoot['default']??['version'=>'','entries'=>[]];
        if(!array_key_exists('default',$savedLoot) && ($this->settings['initial-loot']??[])!==[]){
            $items=[];
            foreach($this->settings['initial-loot'] as $slot=>$definition){
                $item=\RyzeMCBE\HardCoreFactions\catalogue\DefaultCatalogue::material($definition['item'])->setCount($definition['amount']);
                $item->getNamedTag()->setInt(AirDropLoot::CHANCE,$definition['chance']);
                $items[$slot]=$item;
            }
            $this->loot=['version'=>bin2hex(random_bytes(12)),'entries'=>AirDropLoot::entries($items)];
            $storage->replace('airdrop-loot',['default'=>$this->loot]);
            $storage->flush();
        }
        if(!is_string($this->loot['version']??null)||!is_array($this->loot['entries']??null)){throw new \RuntimeException('Loot AirDrop SQL invalido.');}
        // Decode and validate operational data at startup, without drawing or executing commands.
        AirDropLoot::entries(AirDropLoot::editor($this->loot['entries']));
        $this->drops=$storage->collection('airdrops');
        foreach($this->drops as $id=>$drop){
            if(!is_string($id)||!is_string($drop['owner']??null)||!is_array($drop['position']??null)||
                !in_array($drop['phase']??null,['pending','descending','ready'],true)||!is_array($drop['contents']??null)||
                !is_array($drop['commands']??null)||!is_array($drop['settings']??null)){
                throw new \RuntimeException('Despliegue AirDrop SQL invalido.');
            }
            foreach(['x','y','z'] as $axis){if(!is_int($drop['position'][$axis]??null)){throw new \RuntimeException('Posicion AirDrop invalida.');}}
            if(!is_string($drop['position']['world']??null)||!is_numeric($drop['started']??null)||!is_bool($drop['commands-claimed']??null)||
                (($drop['busy']??null)!==null&&!is_string($drop['busy']))){throw new \RuntimeException('Estado AirDrop invalido.');}
            AirDropConfig::validate($drop['settings']);ItemCodec::decodeAll($drop['contents']);
            foreach($drop['commands'] as $cmd){AirDropLoot::command($cmd);}
            $key=self::positionKey($drop['position']);if(isset($this->byPosition[$key])){throw new \RuntimeException('AirDrops superpuestos en SQL.');}$this->byPosition[$key]=$id;
        }
    }
    public static function registerTile() : void{
        $factory=TileFactory::getInstance();if(!$factory->isRegistered(AirDropTile::class)){$factory->register(AirDropTile::class,['HCFAirDrop']);}
    }
    /** @notHandler */
    public function applyConfiguration(array $settings) : void{$this->settings=AirDropConfig::validate($settings);}
    public static function isToken(Item $item) : bool{return $item->getNamedTag()->getString(self::TOKEN,'')==='1';}
    private static function positionKey(array $p) : string{return json_encode([$p['world'],$p['x'],$p['y'],$p['z']],JSON_THROW_ON_ERROR);}
    private static function coordinates(Position $p) : array{return ['world'=>$p->getWorld()->getFolderName(),'x'=>$p->getFloorX(),'y'=>$p->getFloorY(),'z'=>$p->getFloorZ()];}
    private function position(array $p) : ?Position{
        $world=$this->core->getServer()->getWorldManager()->getWorldByName($p['world']);
        return $world!==null&&$world->isLoaded()&&$world->isChunkLoaded($p['x']>>4,$p['z']>>4)?new Position($p['x'],$p['y'],$p['z'],$world):null;
    }
    public function at(Position $p) : ?string{return $p->isValid()?($this->byPosition[self::positionKey(self::coordinates($p))]??null):null;}
    private function message(CommandSender $sender,string $key,array $parameters=[]) : void{$sender->sendMessage($this->core->getMessages()->get($key,$parameters));}
    private function available(Player $p) : bool{return $this->core->isReady()&&$p->isConnected()&&$p->isAlive()&&!$p->isSpectator()&&
        !$this->core->getLoggerManager()->isPending($p)&&!$this->core->getDeliveryManager()->pending($p);}
    private function admin(CommandSender $sender) : bool{return $sender->hasPermission('airdrops.command');}
    public function token(int $count=1) : Item{
        $item=VanillaBlocks::DISPENSER()->asItem()->setCount($count)->setCustomName(str_replace('&','§',$this->settings['item-name']));
        $item->setLore(array_map(static fn(string $line):string=>str_replace('&','§',$line),$this->settings['item-lore']));
        $item->getNamedTag()->setString(self::TOKEN,'1');$item->addEnchantment(new EnchantmentInstance(VanillaEnchantments::PROTECTION(),1));return $item;
    }
    private function stage(string $id) : void{
        $this->storage->replace('airdrops',$this->drops);$this->pending[$id]=true;
        $this->storage->afterCommit(function() use($id):void{unset($this->pending[$id]);},enqueue:false);
    }
    private function remove(string $id) : void{
        $key=isset($this->drops[$id])?self::positionKey($this->drops[$id]['position']):null;
        unset($this->drops[$id]);
        $this->stage($id);
        $this->storage->afterCommit(function() use($id,$key):void{
            if($key!==null&&($this->byPosition[$key]??null)===$id){unset($this->byPosition[$key]);}
        },enqueue:false);
    }
    public function execute(CommandSender $sender,array $args) : bool{
        try{
            if(!$this->admin($sender)){throw new DomainException('command_no_permission');}
            $sub=strtolower($args[0]??'');
            if($sub==='give'||$sub==='giveall'){
                $all=$sub==='giveall';$countIndex=$all?1:2;
                if(count($args)!==$countIndex+1){throw new DomainException('airdrop_usage');}
                $amount=\RyzeMCBE\HardCoreFactions\faction\FactionState::amount($args[$countIndex]);
                if($amount>2304){throw new DomainException('airdrop_count_invalid');}
                $targets=$all?$this->core->getServer()->getOnlinePlayers():[$this->core->getServer()->getPlayerExact($args[1])];
                $targets=array_filter($targets,static fn($p):bool=>$p instanceof Player&&$p->isConnected());
                if(!$all&&$targets===[]){throw new DomainException('player_not_is_online');}
                $items=[];for($remaining=$amount;$remaining>0;$remaining-=64){$items[]=$this->token(min(64,$remaining));}
                foreach($targets as $target){$this->core->getDeliveryManager()->queue(FactionManager::uuid($target),$items,enqueue:false,messages:[
                    $this->core->getMessages()->get('airdrop_received',['amount'=>$amount])]);}
                if($targets!==[]){$this->core->getDeliveryManager()->commitPending();}
                $this->message($sender,'airdrop_given',['amount'=>$amount,'players'=>count($targets)]);return true;
            }
            if(!$sender instanceof Player){throw new DomainException('command_requires_player');}
            if($sub==='loot'&&count($args)===1){$this->editor($sender);return true;}
            if($sub==='item'&&isset($args[1])){
                $item=$sender->getInventory()->getItemInHand();if($item->isNull()){throw new DomainException('airdrop_hand_empty');}
                $item=clone $item;
                if(strtolower($args[1])==='chance'&&count($args)===3){$chance=AirDropLoot::percentage($args[2]);$item->getNamedTag()->setInt(AirDropLoot::CHANCE,$chance);
                    $this->message($sender,'airdrop_chance_set',['chance'=>$chance]);
                }elseif(strtolower($args[1])==='command'&&count($args)>=3){$commands=AirDropLoot::commands($item);if(count($commands)>=32){throw new DomainException('airdrop_commands_invalid');}
                    $command=AirDropLoot::command(implode(' ',array_slice($args,2)));$commands[]=$command;
                    $item->getNamedTag()->setString(AirDropLoot::COMMANDS,json_encode($commands,JSON_THROW_ON_ERROR));$this->message($sender,'airdrop_command_set',['command'=>$command]);
                }else{throw new DomainException('airdrop_usage');}
                $sender->getInventory()->setItemInHand($item);return true;
            }
            $this->message($sender,'airdrop_usage');
        }catch(DomainException $e){$this->message($sender,$e->getMessage());}
        return true;
    }
    private function editor(Player $player) : void{
        $version=$this->loot['version'];
        $this->core->getMenuManager()->editDoubleChest($player,str_replace('&','§',$this->settings['loot-title']),AirDropLoot::editor($this->loot['entries']),
            fn(Player $p):bool=>$this->admin($p)&&$this->available($p),
            function(Player $p,array $items) use($version):void{
                try{
                    if($this->loot['version']!==$version){throw new DomainException('airdrop_loot_changed');}
                    $entries=AirDropLoot::entries($items);$this->loot=['version'=>bin2hex(random_bytes(12)),'entries'=>$entries];
                    $this->storage->replace('airdrop-loot',['default'=>$this->loot]);
                    $this->storage->afterCommit(function() use($p):void{if($p->isConnected()){$this->message($p,'airdrop_loot_saved');}});
                }catch(DomainException $e){$this->message($p,$e->getMessage());}
            });
    }
    public function activate(Player $player,Position $clicked) : void{
        if(!$this->available($player)){throw new DomainException('airdrop_player_pending');}
        if($this->core->getGameplayManager()->cooldown($player,'AntiTrapperTarget')>0){throw new DomainException('airdrop_zone_denied');}
        $held=$player->getInventory()->getItemInHand();if(!self::isToken($held)){throw new DomainException('airdrop_hand_empty');}
        $settings=$this->settings;$world=$clicked->getWorld();$p=self::coordinates($clicked);++$p['y'];
        $target=new Position($p['x'],$p['y'],$p['z'],$world);
        if(!$this->core->getClaimManager()->canBuild($player,$clicked)||!$this->core->getClaimManager()->canBuild($player,$target)||
            !$this->core->getSubclaimManager()->canModify($player,$clicked)||!$this->core->getSubclaimManager()->canModify($player,$target)||
            !$this->territoryStillAllowed(['owner'=>FactionManager::uuid($player)],$target)||
            $this->core->isProtectedFixture($clicked)||$this->at($target)!==null){throw new DomainException('airdrop_zone_denied');}
        if($world->getSafeSpawn()->distance($clicked)<$settings['minimum-spawn-distance']){throw new DomainException('airdrop_spawn_distance');}
        if(!$world->isInWorld($p['x'],$p['y']+$settings['clearance-blocks']-1,$p['z'])){throw new DomainException('airdrop_no_space');}
        for($y=$p['y'];$y<$p['y']+$settings['clearance-blocks'];++$y){if($world->getBlockAt($p['x'],$y,$p['z'])->getTypeId()!==VanillaBlocks::AIR()->getTypeId()||$world->getTile(new Position($p['x'],$y,$p['z'],$world))!==null){throw new DomainException('airdrop_no_space');}}
        $selected=AirDropLoot::draw($this->loot['entries']);$id=bin2hex(random_bytes(16));
        $this->drops[$id]=['owner'=>FactionManager::uuid($player),'position'=>$p,'phase'=>'pending','started'=>0.0,
            'contents'=>$selected['items'],'commands'=>$selected['commands'],'commands-claimed'=>false,'settings'=>$settings,'busy'=>null];
        $this->byPosition[self::positionKey($p)]=$id;$this->stage($id);
        $this->core->getDeliveryManager()->queue(FactionManager::uuid($player),[],debitItems:[(clone $held)->setCount(1)],
            action:['type'=>'airdrop-activate','id'=>$id]);
    }
    /** SQL-only continuation, invoked while staging the same revision as the native inventory receipt. @notHandler */
    public function deliveryOutcome(array $action,bool $success) : void{
        $id=$action['id'];$drop=$this->drops[$id]??null;
        if($drop===null){throw new \RuntimeException('Continuacion AirDrop sin despliegue.');}
        if($action['type']==='airdrop-activate'){
            if($drop['phase']!=='pending'){throw new \RuntimeException('Activacion AirDrop duplicada.');}
            if(!$success){$this->remove($id);return;}
            $this->drops[$id]['phase']='descending';$this->drops[$id]['started']=microtime(true);
        }elseif($action['type']==='airdrop-transfer'){
            if($drop['phase']!=='ready'||($drop['busy']??null)!==($action['transfer']??null)){throw new \RuntimeException('Transferencia AirDrop obsoleta.');}
            if($success&&!empty($action['remove'])){$this->remove($id);}
            else{
                if($success){$this->drops[$id]['contents']=$action['contents'];}
                $this->drops[$id]['busy']=null;
            }
            $position=$drop['position'];$this->stage($id);
            $this->storage->afterCommit(function() use($id,$position):void{
                if($this->stopped||!$this->core->isReady()){return;}
                if(($p=$this->position($position))!==null){$this->syncTile($id,$p);}
            },enqueue:false);
            return;
        }else{throw new \RuntimeException('Tipo de continuacion AirDrop invalido.');}
        $this->stage($id);
    }
    private function tile(Position $p) : ?AirDropTile{
        if(!$p->isValid()){return null;}
        $tile=$p->getWorld()->getTile($p);return $tile instanceof AirDropTile?$tile:null;
    }
    private function syncTile(string $id,Position $p) : void{
        if(!$p->isValid()||isset($this->pending[$id])){return;}
        $drop=$this->drops[$id]??null;$tile=$this->tile($p);$world=$p->getWorld();
        if($drop===null){
            if($tile!==null&&$tile->getAirDropId()===$id){$tile->getInventory()->clearAll();$world->setBlock($p,VanillaBlocks::AIR());}
            $this->closeEffects($id);return;
        }
        if($drop['phase']!=='ready'){return;}
        if($tile===null){
            // Reconstruct only in empty space; an unrelated player block is never overwritten.
            if($world->getBlock($p)->getTypeId()!==VanillaBlocks::AIR()->getTypeId()||$world->getTile($p)!==null){return;}
            $world->setBlock($p,VanillaBlocks::DISPENSER());
            $old=$world->getTile($p);if($old!==null){$old->close();}
            $tile=new AirDropTile($world,$p);$tile->bind($id);$world->addTile($tile);
        }
        if($tile->getAirDropId()!==$id){return;}
        $contents=ItemCodec::decodeAll($drop['contents']);
        if(ItemCodec::encodeAll($tile->getInventory()->getContents())!==ItemCodec::encodeAll($contents)){$tile->getInventory()->setContents($contents);}
    }
    private function cancelDeployment(string $id) : void{
        $drop=$this->drops[$id];$this->remove($id);
        $this->core->getDeliveryManager()->queue($drop['owner'],[$this->token()],messages:[$this->core->getMessages()->get('airdrop_refunded')]);
        $this->closeEffects($id);
    }
    public function tick() : void{
        if($this->stopped||!$this->core->isReady()){return;}
        foreach($this->drops as $id=>$drop){
            if(isset($this->pending[$id])||$drop['phase']!=='ready'){continue;}
            if(($p=$this->position($drop['position']))!==null){$this->syncTile($id,$p);}
            if(!$drop['commands-claimed']){$this->claimCommands($id);}
        }
    }
    private function claimCommands(string $id) : void{
        $drop=$this->drops[$id];$this->drops[$id]['commands-claimed']=true;$this->stage($id);
        $this->storage->afterCommit(function() use($id,$drop):void{
            if($this->stopped||!$this->core->isReady()){
                if($this->storage->isReady()&&isset($this->drops[$id])){$this->drops[$id]['commands-claimed']=false;$this->stage($id);$this->storage->flush();}return;
            }
            if($drop['commands']===[]){return;}
            $server=$this->core->getServer();$console=new ConsoleCommandSender($server,$server->getLanguage());
            foreach($drop['commands'] as $command){
                try{if(!$server->dispatchCommand($console,$command)){$this->core->getLogger()->warning('AirDrop '.$id.': comando rechazado: '.$command);}}
                catch(\Throwable $e){$this->core->getLogger()->warning('AirDrop '.$id.': '.$e->getMessage());}
            }
        });
    }
    public function tickEffects() : void{
        if($this->stopped||!$this->core->isReady()){return;}
        $now=microtime(true);
        foreach($this->drops as $id=>$drop){
            if(isset($this->pending[$id])||$drop['phase']==='pending'){continue;}
            if($drop['phase']==='ready' && ($now-$drop['started'])*20 >= $drop['settings']['hologram-duration-ticks']){$this->closeEffects($id);continue;}
            $p=$this->position($drop['position']);
            if($p===null){$this->closeEffects($id);continue;}
            $elapsed=max(0,($now-$drop['started'])*20);$s=$drop['settings'];
            if($drop['phase']==='descending'){
                if($elapsed>=$s['deploy-delay-ticks']+$s['fall-ticks']){
                    if($p->getWorld()->getBlock($p)->getTypeId()!==VanillaBlocks::AIR()->getTypeId()||$p->getWorld()->getTile($p)!==null||
                        !$this->territoryStillAllowed($drop,$p)){$this->cancelDeployment($id);continue;}
                    $this->drops[$id]['phase']='ready';$this->claimCommands($id);
                    $this->storage->afterCommit(function() use($id,$p):void{if(!$this->stopped&&$this->core->isReady()){$this->syncTile($id,$p);}});
                    if(isset($this->visuals[$id])){$this->visuals[$id]->close();unset($this->visuals[$id]);}
                }elseif($elapsed>=$s['deploy-delay-ticks']){
                    $visual=$this->visuals[$id]??null;
                    if($visual===null||$visual->isClosed()){
                        $visual=new AirDropVisual(Location::fromObject($p->add(0.5,$s['fall-height'],0.5),$p->getWorld()),VanillaBlocks::DISPENSER());
                        $visual->setCanSaveWithChunk(false);$visual->spawnToAll();$this->visuals[$id]=$visual;
                    }
                    $height=$s['fall-height']*(1-min(1,($elapsed-$s['deploy-delay-ticks'])/$s['fall-ticks']));
                    $visual->teleport($p->add(0.5,$height,0.5));
                }
                if(!isset($this->fireworks[$id])&&$elapsed<20){
                    $rocket=new AirDropFirework(Location::fromObject($p->add(0.5,-0.5,0.5),$p->getWorld()),25,
                        [new FireworkRocketExplosion(FireworkRocketType::STAR,[DyeColor::ORANGE])]);
                    $rocket->setCanSaveWithChunk(false);$rocket->spawnToAll();$this->fireworks[$id]=$rocket;
                }
            }
            if($elapsed<$s['hologram-duration-ticks']){
                if(!isset($this->holograms[$id])){$this->holograms[$id]=$this->core->getHologramService()->createAt('airdrop:'.$id,new Position($p->x+0.5,$p->y+1.5,$p->z+0.5,$p->getWorld()),[]);}
                $text=($this->drops[$id]['phase']??'ready')==='ready'?$s['deployed-text']:$s['deploying-text'];
                $this->holograms[$id]->setLines([strtr($text,['{seconds}'=>(string)max(1,(int)ceil(($s['deploy-delay-ticks']+$s['fall-ticks']-$elapsed)/20))])]);
            }elseif(isset($this->holograms[$id])){$this->holograms[$id]->remove();unset($this->holograms[$id]);}
        }
    }
    private function territoryStillAllowed(array $drop,Position $p) : bool{
        $state=$this->core->getFactionManager()->state();
        // Preserve ownership rules after a claim changes during the delay; OP god is not an offline identity.
        return $state->canBuild($drop['owner'],$p->getWorld()->getFolderName(),$p->getFloorX(),$p->getFloorY(),$p->getFloorZ(),time(),
            $this->core->getServer()->getWorldManager()->getDefaultWorld()?->getFolderName()??'',
            (string)(new Config($this->core->getDataFolder().'hcf.yml',Config::YAML))->get('end-world','End'));
    }
    private function closeEffects(string $id) : void{
        foreach(['visuals','fireworks'] as $kind){if(isset($this->{$kind}[$id])){if(!$this->{$kind}[$id]->isClosed()){$this->{$kind}[$id]->close();}unset($this->{$kind}[$id]);}}
        if(isset($this->holograms[$id])){$this->holograms[$id]->remove();unset($this->holograms[$id]);}
    }
    private function containerId(Inventory $inventory) : ?string{
        // InvMenu implements BlockInventory with a worldless holder. Only a
        // native dispenser can belong to our AirDropTile.
        if(!$inventory instanceof DispenserInventory){return null;}
        $tile=$this->tile($inventory->getHolder());return $tile!==null&&$tile->getInventory()===$inventory?$tile->getAirDropId():null;
    }
    private function accessible(Player $player,string $id,Position $p) : bool{
        return $this->available($player)&&isset($this->drops[$id])&&$this->drops[$id]['phase']==='ready'&&
            !isset($this->pending[$id])&&$this->drops[$id]['busy']===null&&$player->getWorld()===$p->getWorld()&&
            $player->getPosition()->distanceSquared($p)<=64&&$this->core->getClaimManager()->canBuild($player,$p)&&$this->core->getSubclaimManager()->canAccess($player,$p);
    }
    private function transfer(Player $player,string $id,array $after,bool $remove=false) : void{
        $drop=$this->drops[$id];$before=ItemCodec::decodeAll($drop['contents']);[$give,$take]=AirDropLoot::movement($before,$after);
        ksort($after);
        if(!$remove&&ItemCodec::encodeAll($after)===$drop['contents']){return;}
        if($remove){$give[]=VanillaBlocks::DISPENSER()->asItem();}
        $transfer=bin2hex(random_bytes(16));$this->drops[$id]['busy']=$transfer;$this->stage($id);
        $this->core->getDeliveryManager()->queue(FactionManager::uuid($player),$give,debitItems:$take,
            action:['type'=>'airdrop-transfer','id'=>$id,'transfer'=>$transfer,'contents'=>ItemCodec::encodeAll($after),'remove'=>$remove]);
    }
    /** @priority HIGHEST */
    public function onInteract(PlayerInteractEvent $event) : void{
        if($event->isCancelled()||!$this->core->isReady()||$event->getAction()!==PlayerInteractEvent::RIGHT_CLICK_BLOCK||!self::isToken($event->getItem())){return;}
        $event->cancel();try{$this->activate($event->getPlayer(),$event->getBlock()->getPosition());}catch(DomainException $e){$this->message($event->getPlayer(),$e->getMessage());}
    }
    /** @priority HIGHEST */
    public function onOpen(InventoryOpenEvent $event) : void{
        $id=$this->containerId($event->getInventory());if($id===null){return;}
        $p=$event->getInventory()->getHolder();
        if(!$this->core->isReady()||!$this->accessible($event->getPlayer(),$id,$p)){$event->cancel();return;}
        $this->syncTile($id,$p);
    }
    /** @priority HIGHEST */
    public function onTransaction(InventoryTransactionEvent $event) : void{
        if($event->isCancelled()||!$this->core->isReady()){return;}
        $player=$event->getTransaction()->getSource();$actions=[];$id=null;$inventory=null;
        foreach($event->getTransaction()->getActions() as $action){
            if(!$action instanceof SlotChangeAction||($found=$this->containerId($action->getInventory()))===null){continue;}
            if($id!==null&&$id!==$found){$event->cancel();return;}
            $id=$found;$inventory=$action->getInventory();$actions[]=$action;
        }
        if($id===null){return;}$event->cancel();
        if(!$this->accessible($player,$id,$inventory->getHolder())){return;}
        $after=ItemCodec::decodeAll($this->drops[$id]['contents']);$seen=[];
        foreach($actions as $action){$slot=$action->getSlot();
            if($slot<0||$slot>=9||isset($seen[$slot])||ItemCodec::encode($action->getSourceItem())!==ItemCodec::encode($inventory->getItem($slot))){return;}
            $seen[$slot]=true;$target=$action->getTargetItem();
            if($target->isNull()){unset($after[$slot]);}else{
                if($target->getCount()>$target->getMaxStackSize()||$target->getCount()<1||\RyzeMCBE\HardCoreFactions\claim\ClaimManager::isTool($target)){return;}
                $after[$slot]=clone $target;
            }
        }
        try{$this->transfer($player,$id,$after);}catch(DomainException $e){$this->message($player,$e->getMessage());}
    }
    /** @priority HIGHEST */
    public function onBreak(BlockBreakEvent $event) : void{
        if($event->isCancelled()||!$this->core->isReady()){return;}$p=$event->getBlock()->getPosition();$id=$this->at($p);
        if($id===null){return;}$event->cancel();
        if($this->core->getGameplayManager()->cooldown($event->getPlayer(),'AntiTrapperTarget')===0&&$this->accessible($event->getPlayer(),$id,$p)){$this->transfer($event->getPlayer(),$id,[],true);}
    }
    /** @priority HIGHEST */
    public function onPlace(BlockPlaceEvent $event) : void{
        if(!$this->core->isReady()){return;}
        if(self::isToken($event->getItem())){$event->cancel();return;}
        $world=$event->getBlockAgainst()->getPosition()->getWorld();
        foreach($event->getTransaction()->getBlocks() as [$x,$y,$z,$block]){if($this->at(new Position($x,$y,$z,$world))!==null){$event->cancel();return;}}
    }
    /** @priority HIGHEST */
    public function onHopper(HopperTransferItemEvent $event) : void{
        if($this->containerId($event->getSourceInventory())!==null||$this->containerId($event->getDestinationInventory())!==null){$event->cancel();}
    }
    public function onChunk(ChunkLoadEvent $event) : void{
        if(!$this->core->isReady()){return;}
        foreach($event->getChunk()->getTiles() as $tile){if($tile instanceof AirDropTile){$this->syncTile($tile->getAirDropId(),$tile->getPosition());}}
    }
    public function shutdown() : void{
        $this->stopped=true;foreach(array_unique([...array_keys($this->visuals),...array_keys($this->fireworks),...array_keys($this->holograms)]) as $id){$this->closeEffects($id);}
    }
}
