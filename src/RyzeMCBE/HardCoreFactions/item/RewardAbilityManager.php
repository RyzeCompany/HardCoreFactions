<?php
declare(strict_types=1);
namespace RyzeMCBE\HardCoreFactions\item;

use DomainException;
use pocketmine\entity\effect\EffectInstance;
use pocketmine\entity\effect\VanillaEffects;
use pocketmine\entity\projectile\EnderPearl;
use pocketmine\event\Listener;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\event\entity\EntityDamageByChildEntityEvent;
use pocketmine\event\entity\ProjectileLaunchEvent;
use pocketmine\event\inventory\InventoryTransactionEvent;
use pocketmine\event\player\PlayerItemUseEvent;
use pocketmine\event\player\PlayerInteractEvent;
use pocketmine\event\player\PlayerDropItemEvent;
use pocketmine\event\player\PlayerJoinEvent;
use pocketmine\event\player\PlayerQuitEvent;
use pocketmine\event\player\PlayerDeathEvent;
use pocketmine\inventory\transaction\action\SlotChangeAction;
use pocketmine\item\Item;
use pocketmine\player\Player;
use pocketmine\scheduler\ClosureTask;
use RyzeMCBE\HardCoreFactions\catalogue\DefaultCatalogue;
use RyzeMCBE\HardCoreFactions\faction\FactionManager;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;

/** Native implementations of the fifteen abilities referenced by the imported inventories. */
final class RewardAbilityManager implements Listener{
    public const TAG='HCF_RewardAbility';
    private array $opponents=[];
    private array $focus=[];
    private array $steal=[];
    private array $bards=[];
    private array $pumpkins=[];
    private array $activation=[];
    private array $armed=[];
    private bool $reflecting=false;
    public function __construct(private HardCoreFactions $core,private array $definitions){}
    public function names() : array{return array_keys($this->definitions);}
    public function has(string $id) : bool{return isset($this->definitions[$id]);}
    public function create(string $id,int $amount=1) : Item{
        $r=$this->definitions[$id]??throw new DomainException('Ability no disponible: '.$id);
        $item=DefaultCatalogue::material($r['item'])->setCount($amount);$item->getNamedTag()->setString(self::TAG,$id)->setInt('HCF_RewardAbilityVersion',1)->setInt('HCF_RewardUses',(int)$r['uses']);$this->lore($item,$r);return $item;
    }
    private function id(Item $item) : string{return $item->getNamedTag()->getInt('HCF_RewardAbilityVersion',0)===1?$item->getNamedTag()->getString(self::TAG,''):'';}
    private function lore(Item $item,array $r) : void{
        $uses=$item->getNamedTag()->getInt('HCF_RewardUses',0);$item->setCustomName(DefaultCatalogue::text($r['name']));$lines=[];
        foreach($r['lore'] as $line){foreach(explode("\n",strtr($line,['{name}'=>$r['name'],'{description}'=>'','{uses}'=>(string)$uses,'{usage}'=>$r['uses']>0?'Usos: '.$uses:'Uso unico','{cooldown}'=>(string)$r['cooldown-seconds'],'{global_cooldown}'=>'15'])) as $row){$lines[]=DefaultCatalogue::text($row);}}$item->setLore($lines);
    }
    private function actor(Player $p) : bool{return $this->core->isReady() && $p->isConnected() && $p->isAlive() && !$p->isSpectator() && !$this->core->isStaff($p) && !$this->core->getLoggerManager()->isPending($p) && !$this->core->getDeliveryManager()->pending($p) && !$this->core->getGameplayManager()->sotw() && $this->core->getCombatManager()->pvpRemaining($p)===0 && !$this->core->getClaimManager()->isSpawn($p->getPosition());}
    private function ready(Player $p,string $id) : bool{
        if(!$this->actor($p)){return false;}$game=$this->core->getGameplayManager();$left=max($game->cooldown($p,'Reward:'.$id),$game->cooldown($p,'SpecialItem'));
        if($left>0){$p->sendTip('§cDebes esperar '.$left.'s para usar esta ability.');return false;}
        $item=$p->getInventory()->getItemInHand();return $this->id($item)===$id && ($this->definitions[$id]['uses']===0 || $item->getNamedTag()->getInt('HCF_RewardUses',0)>0);
    }
    private function cooldown(Player $p,string $id) : void{$game=$this->core->getGameplayManager();$game->setCooldown($p,'Reward:'.$id,$this->definitions[$id]['cooldown-seconds']);$game->setCooldown($p,'SpecialItem',15);}
    private function spend(Player $p,string $id) : void{
        $item=$p->getInventory()->getItemInHand();if($this->id($item)!==$id){return;}$uses=$item->getNamedTag()->getInt('HCF_RewardUses',0);$rest=null;
        if($uses>1){if($item->getCount()>1){$rest=(clone $item)->setCount($item->getCount()-1);$item->setCount(1);}$item->getNamedTag()->setInt('HCF_RewardUses',$uses-1);$this->lore($item,$this->definitions[$id]);}else{$item->pop();}
        $p->getInventory()->setItemInHand($item);if($rest!==null){foreach($p->getInventory()->addItem($rest) as $left){$p->getWorld()->dropItem($p->getPosition(),$left);}}$this->cooldown($p,$id);$p->sendMessage('§aUsaste '.DefaultCatalogue::text($this->definitions[$id]['name']).'§a.');
    }
    private function effect(Player $p,string $name,int $seconds,int $amplifier) : void{$p->getEffects()->add(new EffectInstance(VanillaEffects::$name(),$seconds*20,$amplifier));}
    private function use(Player $p,Item $item) : bool{
        $id=$this->id($item);if(!$this->has($id)){return false;}
        if(in_array($id,['anti_trapper','switch_stick','zap','pumpkin'],true)){return true;}
        $uuid=FactionManager::uuid($p);$tick=$this->core->getServer()->getTick();if(($this->activation[$uuid]??-1)===$tick){return $id!=='aggressive_pearl' || !isset($this->armed[$uuid]);}$this->activation[$uuid]=$tick;
        if(!$this->ready($p,$id)){return true;}$r=$this->definitions[$id];$duration=(int)($r['duration-seconds']??8);
        if($id==='aggressive_pearl'){$this->armed[$uuid]=microtime(true)+2;return false;}
        if($id==='strength'){$this->effect($p,'STRENGTH',$duration,$r['amplifier']);}
        elseif($id==='tank_mode'){$this->effect($p,'RESISTANCE',$duration,$r['amplifier']);}
        elseif($id==='weird_luck'){if(random_int(0,1)===1){$this->effect($p,'REGENERATION',$duration,2);$this->effect($p,'STRENGTH',$duration,1);}else{$this->effect($p,'BLINDNESS',$duration,5);$this->effect($p,'SLOWNESS',$duration,4);}}
        elseif($id==='rocket'){$direction=$p->getDirectionVector()->multiply($r['forward-motion']);$p->setMotion($direction->add(0,$r['upward-motion'],0));}
        elseif($id==='close_call'){if($p->getHealth()>$r['maximum-health']){$p->sendMessage('§cSolo puedes usar Close Call con 4 corazones o menos.');return true;}$this->effect($p,'RESISTANCE',$duration,2);$this->effect($p,'REGENERATION',$duration,4);$this->effect($p,'STRENGTH',$duration,1);}
        elseif($id==='life_steal'){$this->steal[$uuid]=time()+$duration;}
        elseif($id==='ball_of_rage'){
            foreach($this->core->getServer()->getOnlinePlayers() as $target){if($target->getWorld()!==$p->getWorld() || !$target->isAlive() || $target->getPosition()->distanceSquared($p->getPosition())>$r['radius']**2){continue;}
                if($target===$p || $this->core->getFactionManager()->sameFaction($p,$target)){$this->effect($target,'STRENGTH',$r['self-duration-seconds'],1);$this->effect($target,'RESISTANCE',$r['self-duration-seconds'],2);}
                elseif($this->core->getClassManager()->validPvp($p,$target)){$this->effect($target,'WEAKNESS',$r['enemy-duration-seconds'],1);$this->effect($target,'WITHER',$r['enemy-duration-seconds'],1);}}
        }elseif($id==='focus_mode' || $id==='ninja_star'){
            $opponent=$this->opponents[$uuid]??null;$target=$opponent['player']??null;
            if($opponent===null || $opponent['until']<=time() || !$target instanceof Player || !$this->core->getClassManager()->validPvp($p,$target)){$p->sendMessage('§cNo tienes un atacante reciente disponible.');return true;}
            if($id==='focus_mode'){$this->focus[$uuid]=['target'=>FactionManager::uuid($target),'until'=>time()+$duration,'multiplier'=>$r['damage-multiplier']];}
            else{$world=$p->getWorld();$this->core->getScheduler()->scheduleDelayedTask(new ClosureTask(function() use($p,$target,$world):void{if($this->actor($p) && $p->getWorld()===$world && $this->core->getClassManager()->validPvp($p,$target)){$p->teleport($target->getPosition());}}),$r['delay-seconds']*20);$p->sendMessage('§eTeletransporte en '.$r['delay-seconds'].'s.');}
        }elseif($id==='portable_bard'){
            $entity=new PortableBardEntity($p->getLocation(),$uuid);$entity->setScale(.5);$entity->setNameTag('§d'.$p->getName()."'s Portable Bard");$entity->spawnToAll();
            $this->bards[]=['entity'=>$entity,'owner'=>$p,'until'=>time()+$r['duration-seconds'],'pulse'=>0,'strong'=>time()+$r['strong-pulse-seconds']];
        }else{return true;}$this->spend($p,$id);return true;
    }
    /** @priority HIGHEST */
    public function onUse(PlayerItemUseEvent $event) : void{if($this->use($event->getPlayer(),$event->getItem())){$event->cancel();}}
    /** @priority LOW */
    public function onInteract(PlayerInteractEvent $event) : void{if($event->getAction()===PlayerInteractEvent::RIGHT_CLICK_BLOCK && $this->use($event->getPlayer(),$event->getItem())){$event->cancel();}}
    /** @priority MONITOR */
    public function onLaunch(ProjectileLaunchEvent $event) : void{
        if($event->isCancelled() || !$event->getEntity() instanceof EnderPearl){return;}$p=$event->getEntity()->getOwningEntity();if(!$p instanceof Player){return;}$uuid=FactionManager::uuid($p);
        if(($this->armed[$uuid]??0)<microtime(true) || $this->id($p->getInventory()->getItemInHand())!=='aggressive_pearl'){unset($this->armed[$uuid]);return;}unset($this->armed[$uuid]);if(!$this->actor($p)){return;}$r=$this->definitions['aggressive_pearl'];$this->effect($p,'STRENGTH',$r['strength-seconds'],$r['strength-amplifier']);$this->cooldown($p,'aggressive_pearl');
    }
    /** @priority HIGHEST */
    public function onDamage(EntityDamageByEntityEvent $event) : void{
        if($event->isCancelled() || $this->reflecting){return;}$p=$event->getDamager();$target=$event->getEntity();if(!$p instanceof Player || !$target instanceof Player || !$this->core->getClassManager()->validPvp($p,$target)){return;}
        $state=$this->focus[FactionManager::uuid($p)]??null;if($state!==null && $state['until']>time() && $state['target']===FactionManager::uuid($target)){$event->setModifier($event->getModifier(1001)+$event->getFinalDamage()*($state['multiplier']-1),1001);}
        if($event instanceof EntityDamageByChildEntityEvent || $event->getCause()!==EntityDamageEvent::CAUSE_ENTITY_ATTACK){return;}
        $id=$this->id($p->getInventory()->getItemInHand());if(!in_array($id,['anti_trapper','switch_stick','zap','pumpkin'],true) || !$this->ready($p,$id)){return;}$r=$this->definitions[$id];
        if($id==='anti_trapper'){$this->core->getGameplayManager()->setCooldown($target,'AntiTrapperTarget',$r['tag-seconds']);}
        elseif($id==='switch_stick'){$location=$target->getLocation();$location->yaw=fmod($location->yaw+180,360);if(!$target->teleport($location)){return;}}
        elseif($id==='zap'){
            $lightning=new RewardLightning($target->getLocation());$lightning->spawnToAll();
            $event->setModifier($event->getModifier(1002)+$r['damage'],1002);$this->effect($target,'BLINDNESS',$r['duration-seconds'],0);$this->effect($target,'NAUSEA',$r['duration-seconds'],0);
        }
        else{
            $helmet=$target->getArmorInventory()->getHelmet();if($helmet->getNamedTag()->getTag('HCF_PumpkinOriginal')!==null){return;}
            $pumpkin=DefaultCatalogue::material('carved_pumpkin');$pumpkin->getNamedTag()->setString('HCF_PumpkinOriginal',ItemCodec::encode($helmet));$target->getArmorInventory()->setHelmet($pumpkin);$this->pumpkins[FactionManager::uuid($target)]=['player'=>$target,'until'=>time()+$r['duration-seconds']];
        }$this->spend($p,$id);
    }
    /** @priority MONITOR */
    public function onHit(EntityDamageByEntityEvent $event) : void{
        if($event->isCancelled() || $this->reflecting){return;}$p=$event->getDamager();$target=$event->getEntity();if(!$p instanceof Player || !$target instanceof Player || !$this->core->getClassManager()->validPvp($p,$target)){return;}
        $uuid=FactionManager::uuid($target);$this->opponents[$uuid]=['player'=>$p,'until'=>time()+30];
        if(($this->steal[$uuid]??0)>time()){$damage=max(0,$event->getFinalDamage()*$this->definitions['life_steal']['damage-ratio']);$this->reflecting=true;
            try{$p->attack(new EntityDamageByEntityEvent($target,$p,EntityDamageEvent::CAUSE_CUSTOM,$damage));}finally{$this->reflecting=false;}
            $target->setHealth(min($target->getMaxHealth(),$target->getHealth()+$damage));$this->effect($p,'POISON',$this->definitions['life_steal']['poison-seconds'],0);}
    }
    private function restore(Player $p) : void{
        foreach([$p->getArmorInventory(),$p->getInventory()] as $inventory){foreach($inventory->getContents() as $slot=>$item){$old=$item->getNamedTag()->getString('HCF_PumpkinOriginal','');if($old!==''){$inventory->setItem($slot,ItemCodec::decode($old));}}}unset($this->pumpkins[FactionManager::uuid($p)]);
    }
    /** @priority LOWEST */
    public function onDeath(PlayerDeathEvent $event) : void{
        $p=$event->getPlayer();$drops=[];foreach($event->getDrops() as $item){$old=$item->getNamedTag()->getString('HCF_PumpkinOriginal','');$drops[]=$old===''?$item:ItemCodec::decode($old);}$event->setDrops($drops);$this->clear($p);
    }
    public function onJoin(PlayerJoinEvent $event) : void{$this->restore($event->getPlayer());}
    public function onQuit(PlayerQuitEvent $event) : void{$this->clear($event->getPlayer());}
    /** @priority HIGHEST */
    public function onTransaction(InventoryTransactionEvent $event) : void{foreach($event->getTransaction()->getActions() as $a){if($a instanceof SlotChangeAction && ($a->getSourceItem()->getNamedTag()->getTag('HCF_PumpkinOriginal')!==null || $a->getTargetItem()->getNamedTag()->getTag('HCF_PumpkinOriginal')!==null)){$event->cancel();return;}}}
    public function onDrop(PlayerDropItemEvent $event) : void{if($event->getItem()->getNamedTag()->getTag('HCF_PumpkinOriginal')!==null){$event->cancel();}}
    private function clear(Player $p) : void{
        $this->restore($p);$uuid=FactionManager::uuid($p);unset($this->opponents[$uuid],$this->focus[$uuid],$this->steal[$uuid],$this->activation[$uuid],$this->armed[$uuid]);
        foreach($this->opponents as $id=>$r){if($r['player']===$p){unset($this->opponents[$id]);}}
        foreach($this->bards as $id=>$r){if($r['owner']===$p){if(!$r['entity']->isClosed()){$r['entity']->flagForDespawn();}unset($this->bards[$id]);}}
    }
    public function tick() : void{
        $now=time();foreach($this->opponents as $id=>$r){if($r['until']<=$now){unset($this->opponents[$id]);}}foreach($this->focus as $id=>$r){if($r['until']<=$now){unset($this->focus[$id]);}}foreach($this->steal as $id=>$until){if($until<=$now){unset($this->steal[$id]);}}
        foreach($this->pumpkins as $r){if($r['until']<=$now){$this->restore($r['player']);}}
        foreach($this->bards as $id=>&$r){$entity=$r['entity'];$owner=$r['owner'];if($r['until']<=$now || $entity->isClosed() || !$entity->isAlive() || !$owner->isConnected() || !$owner->isAlive() || $owner->getWorld()!==$entity->getWorld()){if(!$entity->isClosed()){$entity->flagForDespawn();}unset($this->bards[$id]);continue;}
            if($r['pulse']>$now){continue;}$strong=$r['strong']<=$now;$options=$strong?[['STRENGTH',6,1],['RESISTANCE',6,2],['REGENERATION',6,2],['FIRE_RESISTANCE',45,0]]:[['STRENGTH',5,0],['RESISTANCE',5,0],['REGENERATION',5,0]];
            foreach($this->core->getServer()->getOnlinePlayers() as $p){if($p->getWorld()===$entity->getWorld() && $p->isAlive() && ($p===$owner || $this->core->getFactionManager()->sameFaction($owner,$p)) && $p->getPosition()->distanceSquared($entity->getPosition())<=100){[$name,$seconds,$amp]=$options[random_int(0,count($options)-1)];$this->effect($p,$name,$seconds,$amp);}}
            $r['pulse']=$now+1;if($strong){$r['strong']=$now+10;}
        }unset($r);
    }
    public function shutdown() : void{foreach($this->core->getServer()->getOnlinePlayers() as $p){$this->clear($p);}$this->opponents=$this->focus=$this->steal=$this->activation=$this->armed=[];}
}
