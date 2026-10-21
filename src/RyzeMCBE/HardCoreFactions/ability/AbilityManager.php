<?php
declare(strict_types=1);
namespace RyzeMCBE\HardCoreFactions\ability;

use DomainException;
use pocketmine\command\CommandSender;
use pocketmine\entity\Location;
use pocketmine\entity\Skin;
use pocketmine\event\Listener;
use pocketmine\event\player\PlayerQuitEvent;
use pocketmine\item\Item;
use pocketmine\item\StringToItemParser;
use pocketmine\player\Player;
use RyzeMCBE\HardCoreFactions\faction\FactionManager;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;
use RyzeMCBE\HardCoreFactions\storage\StateStore;

final class AbilityManager implements Listener{
    private ?array $record;
    private ?AbilityNpc $npc = null;
    private bool $busy = false;
    private array $settings;
    private ?\RyzeMCBE\HardCoreFactions\hologram\Hologram $hologram = null;
    private array $opened = [];
    private bool $stopped = false;
    private ?int $effectEntityId = null;
    private int $nextEmoteTick = 0;
    private int $nextParticleTick = 0;
    public function __construct(private HardCoreFactions $core, private StateStore $storage){
        $this->record = $storage->collection('holograms')['abilities-npc'] ?? null;
        $this->settings = self::prepare($core, $core->getSpecialItemManager()->settings());
    }
    public static function prepare(HardCoreFactions $core, array $config) : array{
        $r=$core->getResource('special-items.yml');try{$defaults=yaml_parse(stream_get_contents($r));}finally{fclose($r);}
        $menu=array_replace($defaults['menu'],$config['menu'] ?? []);
        foreach(['border','info','close'] as $key){$menu[$key]=array_replace($defaults['menu'][$key],$config['menu'][$key] ?? []);}
        $npc=array_replace($defaults['npc']['hologram'],$config['npc']['hologram'] ?? []);
        if(!is_string($menu['title']) || !is_string($menu['border']['name']) || !is_array($npc['lines']) || !array_is_list($npc['lines']) || count(array_filter($npc['lines'],'is_string'))!==count($npc['lines']) || count($npc['lines'])>20){throw new DomainException('special-items.yml: menu / npc.hologram.lines invalidos.');}
        $lines=[];foreach($npc['lines'] as $line){foreach(explode("\n",str_replace("\r\n","\n",$line)) as $row){$lines[]=$row;}}if(count($lines)>20){throw new DomainException('special-items.yml: npc.hologram.lines excede 20 lineas.');}$npc['lines']=$lines;
        foreach(['height','line-spacing'] as $key){if(!is_numeric($npc[$key]) || !is_finite((float)$npc[$key]) || $npc[$key]<=0 || $npc[$key]>10){throw new DomainException('special-items.yml: npc.hologram.'.$key.' invalido.');}$npc[$key]=(float)$npc[$key];}
        foreach(['border','info','close'] as $key){
            if(!is_string($menu[$key]['name'] ?? null) || !is_array($menu[$key]['lore'] ?? []) || count(array_filter($menu[$key]['lore'] ?? [],'is_string'))!==count($menu[$key]['lore'] ?? [])){throw new DomainException('special-items.yml: menu.'.$key.' invalido.');}
        }
        foreach([$menu['border']['item'],$menu['info']['item'],$menu['close']['item']] as $name){$item=StringToItemParser::getInstance()->parse($name);if($item===null || $item->isNull()){throw new DomainException('special-items.yml: material de menu invalido: '.$name);}}
        $effects=[];
        foreach(['emote'=>[20,72000], 'particle'=>[2,1200]] as $kind=>[$min,$max]){
            $data=$config['npc']['effects'][$kind] ?? [];
            if(!is_array($data)){throw new DomainException('special-items.yml: npc.effects.'.$kind.' debe ser un mapa.');}
            $interval=$data['interval-ticks'] ?? $defaults['npc']['effects'][$kind]['interval-ticks'];
            if(!is_int($interval) || $interval<$min || $interval>$max){throw new DomainException('special-items.yml: npc.effects.'.$kind.'.interval-ticks debe estar entre '.$min.' y '.$max.'.');}
            $effects[$kind]=['interval-ticks'=>$interval];
        }
        return ['menu'=>$menu,'hologram'=>$npc,'effects'=>$effects];
    }
    public function configure(array $settings) : void{
        $this->settings = $settings; $this->core->getMenuManager()->closeCatalogues();
        $now=$this->core->getServer()->getTick();
        $this->nextEmoteTick=$now+$settings['effects']['emote']['interval-ticks'];
        $this->nextParticleTick=$now;
        if($this->hologram !== null && !$this->hologram->isRemoved()){
            $this->hologram->setLines($settings['hologram']['lines'])->setHeight($settings['hologram']['height'])
                ->setSpacing($settings['hologram']['line-spacing']);
        }
    }
    private function message(CommandSender $p,string $key,array $fields=[]) : void{$p->sendMessage($this->core->getMessages()->get($key,$fields));}
    private function admin(CommandSender $sender) : void{
        if(!$sender->hasPermission('hardcorefactions.abilities.admin') && !($sender instanceof Player && $this->core->getServer()->isOp($sender->getName()))){throw new DomainException('command_no_permission');}
    }
    public function execute(CommandSender $sender,array $args) : bool{
        try{
            if($args===[]){if(!$sender instanceof Player){throw new DomainException('command_requires_player');}$this->open($sender);return true;}
            $this->admin($sender);$sub=strtolower(array_shift($args));
            if($sub==='npc'){
                if(!$sender instanceof Player){throw new DomainException('command_requires_player');}
                $action=strtolower($args[0] ?? '');
                if($action==='list'){
                    if(count($args)>2 || (isset($args[1]) && !in_array(strtolower($args[1]),['emotes','particles'],true))){throw new DomainException('abilities_npc_list_usage');}
                    $this->listEffects($sender,isset($args[1])?strtolower($args[1]):null);return true;
                }
                if(in_array($action,['setemote','setparticle'],true)){
                    if(count($args)>2){throw new DomainException('abilities_usage');}
                    $kind=$action==='setemote'?'emote':'particle';
                    if(!isset($args[1])){$this->listEffects($sender,$kind==='emote'?'emotes':'particles');return true;}
                    $this->setEffect($sender,$kind,NpcEffectRegistry::normalize($args[1]));return true;
                }
                if(count($args)!==1 || !in_array($action,['spawn','despawn','tp','teleport'],true)){throw new DomainException('abilities_usage');}
                $this->npcCommand($sender,$action);return true;
            }
            if($sub==='giveall'){
                if(count($args)>2){throw new DomainException('abilities_usage');}
                $target=$args[0] ?? ($sender instanceof Player?$sender->getName():'');$count=$this->count($args[1] ?? '1');$ids=$this->core->getSpecialItemManager()->names();
            }elseif($sub==='give'){
                if(count($args)<2 || count($args)>3){throw new DomainException('abilities_usage');}
                $ids=[strtolower($args[0])];$target=$args[1];$count=$this->count($args[2] ?? '1');
            }else{throw new DomainException('abilities_usage');}
            $items=[];foreach($ids as $id){array_push($items,...$this->core->getSpecialItemManager()->create($id,$count));}
            if($sub==='giveall' && strtolower($target)==='all'){$players=array_filter($this->core->getServer()->getOnlinePlayers(),static fn(Player $p)=>$p->isConnected());}
            else{$p=$this->core->getServer()->getPlayerExact($target);if($p===null || !$p->isConnected()){throw new DomainException('player_not_is_online');}$players=[$p];}
            foreach($players as $p){$this->core->getDeliveryManager()->queue(FactionManager::uuid($p),$items);}
            $this->message($sender,'abilities_queued',['players'=>count($players),'count'=>$count,'abilities'=>count($ids)]);
        }catch(DomainException $e){$this->message($sender,$e->getMessage());}
        return true;
    }
    private function count(string $value) : int{
        if(!ctype_digit($value) || strlen($value)>4 || (int)$value<1 || (int)$value>2304){throw new DomainException('abilities_count');}return (int)$value;
    }
    private function selectedEffect(string $kind) : string{
        $value=$this->record[$kind] ?? NpcEffectRegistry::NONE;
        if(!is_string($value)){return NpcEffectRegistry::NONE;}
        $value=NpcEffectRegistry::normalize($value);
        return ($kind==='emote'?NpcEffectRegistry::isEmote($value):NpcEffectRegistry::isParticle($value))?$value:NpcEffectRegistry::NONE;
    }
    private function listEffects(CommandSender $sender, ?string $category=null) : void{
        foreach($category===null?['emotes','particles']:[$category] as $name){
            $emote=$name==='emotes';$values=$emote?NpcEffectRegistry::emotes():NpcEffectRegistry::particles();
            $this->message($sender,'abilities_npc_effect_list_title',['category'=>$this->core->getMessages()->get('abilities_npc_category_'.$name),'count'=>count($values)-1]);
            foreach(array_chunk($values,6) as $row){$this->message($sender,'abilities_npc_effect_list_values',['values'=>implode(', ',$row)]);}
            $this->message($sender,$this->record===null?'abilities_npc_effect_list_missing':'abilities_npc_effect_list_current',['value'=>$this->selectedEffect($emote?'emote':'particle')]);
            $this->message($sender,'abilities_npc_effect_list_usage',['action'=>$emote?'setemote':'setparticle','argument'=>$emote?'emote':'particle']);
        }
    }
    private function setEffect(Player $sender, string $kind, string $value) : void{
        if(!($kind==='emote'?NpcEffectRegistry::isEmote($value):NpcEffectRegistry::isParticle($value))){
            $this->message($sender,'abilities_npc_invalid_'.$kind);$this->listEffects($sender,$kind==='emote'?'emotes':'particles');return;
        }
        if($this->busy){throw new DomainException('abilities_npc_busy');}
        if($this->record===null){throw new DomainException('abilities_npc_missing');}
        $next=$this->record;$next[$kind]=$value;
        $records=$this->storage->collection('holograms');$records['abilities-npc']=$next;
        $this->busy=true;$this->storage->replace('holograms',$records);
        $this->storage->afterCommit(function() use($sender,$kind,$value,$next) : void{
            // The displayed selection and runtime effects advance only after COMMIT.
            $this->record=$next;$this->busy=false;
            if($this->stopped){return;}
            if($kind==='emote'){$this->nextEmoteTick=0;}else{$this->nextParticleTick=0;}
            $this->tickEffects();
            if($sender->isConnected()){$this->message($sender,'abilities_npc_'.$kind.'_set',['value'=>$value]);}
        });
    }
    private function decoration(array $data) : Item{
        $item=StringToItemParser::getInstance()->parse($data['item']);$item->setCustomName(str_replace('&','§',$data['name']));
        $item->setLore(array_map(static fn(string $s)=>str_replace('&','§',$s),$data['lore'] ?? []));return $item;
    }
    public function open(Player $p) : void{
        if(!$p->hasPermission('hardcorefactions.abilities.use')){$this->message($p,'command_no_permission');return;}
        if(!$this->core->isReady() || !$p->isConnected() || !$p->isAlive() || $this->core->getDeliveryManager()->pending($p) || $this->core->getLoggerManager()->isPending($p)){return;}
        $now=$this->core->getServer()->getTick();$id=$p->getId();if(($this->opened[$id] ?? -20)>$now-10){return;}$this->opened[$id]=$now;
        $items=[];$menu=$this->settings['menu'];$border=$this->decoration($menu['border']);
        for($slot=0;$slot<54;++$slot){$items[$slot]=clone $border;}
        foreach(array_chunk($this->core->getSpecialItemManager()->names(),7) as $row=>$abilities){
            if($row>=4){break;}$start=intdiv(9-count($abilities),2);
            foreach($abilities as $col=>$ability){$items[($row+1)*9+$start+$col]=$this->core->getSpecialItemManager()->create($ability)[0];}
        }
        $items[45]=$this->decoration($menu['info']);$items[49]=$this->decoration($menu['close']);
        $this->core->getMenuManager()->catalogue($p,str_replace('&','§',$menu['title']),$items);
    }
    private function npcCommand(Player $p,string $action) : void{
        if($this->busy){throw new DomainException('abilities_npc_busy');}
        if($action==='spawn' && $this->record!==null){throw new DomainException('abilities_npc_exists');}
        if($action!=='spawn' && $this->record===null){throw new DomainException('abilities_npc_missing');}
        $next=$action==='despawn'?null:($this->record ?? []);
        if($next!==null){
            $at=$p->getLocation();$next=array_replace($next,['world'=>$at->getWorld()->getFolderName(),'x'=>$at->x,'y'=>$at->y,'z'=>$at->z,'yaw'=>$at->yaw,'pitch'=>$at->pitch]);
            if($action==='spawn'){
                $skin=$p->getSkin();$next['skin']=['id'=>$skin->getSkinId(),'data'=>base64_encode($skin->getSkinData()),'cape'=>base64_encode($skin->getCapeData()),'geometry'=>$skin->getGeometryName(),'geometryData'=>base64_encode($skin->getGeometryData())];
                $next['emote']=NpcEffectRegistry::NONE;$next['particle']=NpcEffectRegistry::NONE;
            }
        }
        if(in_array($action,['tp','teleport'],true) && $this->npc!==null && !$this->npc->isClosed()){
            $this->hologram?->hide();
            if(!$this->npc->teleport($p->getLocation())){throw new DomainException('abilities_npc_teleport_cancelled');}
            $at=$this->npc->getLocation();$next=array_replace($next,['world'=>$at->getWorld()->getFolderName(),'x'=>$at->x,'y'=>$at->y,'z'=>$at->z,'yaw'=>$at->yaw,'pitch'=>$at->pitch]);
        }
        $records=$this->storage->collection('holograms');if($next===null){unset($records['abilities-npc']);}else{$records['abilities-npc']=$next;}
        $this->busy=true;$this->storage->replace('holograms',$records);
        $this->storage->afterCommit(function() use($p,$next,$action) : void{
            $this->hologram?->hide();$this->record=$next;$this->busy=false;
            if($this->stopped){return;}
            if($next===null){$this->removeEntity();}
            $this->tick();if($p->isConnected()){$this->message($p,$action==='despawn'?'abilities_npc_removed':($action==='spawn'?'abilities_npc_spawned':'abilities_npc_moved'));}
        });
    }
    private function removeEntity() : void{$this->hologram?->remove(); $this->hologram = null;if($this->npc!==null && !$this->npc->isClosed()){$this->npc->close();}$this->npc=null;$this->effectEntityId=null;$this->nextEmoteTick=$this->nextParticleTick=0;}
    public function tick() : void{
        if($this->stopped || !$this->core->isReady()){return;}
        if($this->record!==null && ($this->npc===null || $this->npc->isClosed())){
            $this->hologram?->remove(); $this->hologram = null;
            $r=$this->record;$wm=$this->core->getServer()->getWorldManager();$world=$wm->getWorldByName($r['world']);
            if($world===null){return;}
            $interested=false;foreach($this->core->getServer()->getOnlinePlayers() as $viewer){if($viewer->isConnected() && $viewer->getWorld()===$world && $viewer->hasReceivedChunk(((int)floor($r['x']))>>4,((int)floor($r['z']))>>4)){$interested=true;break;}}
            if(!$interested){return;}
            $cx=((int)floor($r['x']))>>4;$cz=((int)floor($r['z']))>>4;
            if(!$world->isChunkLoaded($cx,$cz) && $world->loadChunk($cx,$cz)===null){return;}
            $s=$r['skin'];$skin=new Skin($s['id'],base64_decode($s['data'],true),base64_decode($s['cape'],true),$s['geometry'],base64_decode($s['geometryData'],true));
            $this->npc=new AbilityNpc(new Location($r['x'],$r['y'],$r['z'],$world,$r['yaw'],$r['pitch']),$skin,function(Player $p) : void{
                if($this->npc!==null && !$this->npc->isClosed() && $p->getWorld()===$this->npc->getWorld() && $p->getPosition()->distanceSquared($this->npc->getPosition())<=36){$this->open($p);}
            });$this->npc->spawnToAll();
        }
        if($this->npc !== null && !$this->npc->isClosed()){
            if($this->hologram === null || $this->hologram->isRemoved()){
                $this->hologram = $this->core->getHologramService()->attachTo('abilities:npc', $this->npc,
                    $this->settings['hologram']['lines'], height: $this->settings['hologram']['height'])
                    ->setSpacing($this->settings['hologram']['line-spacing']);
            }
            $this->hologram->refresh();
        }
    }
    /** Driven by the core's existing one-tick loop, never a task per effect. */
    public function tickEffects() : void{
        $npc=$this->npc;
        if($this->stopped || !$this->core->isReady() || $this->record===null || $npc===null || $npc->isClosed() || !$npc->getWorld()->isLoaded()){return;}
        if($this->effectEntityId!==$npc->getId()){
            $this->effectEntityId=$npc->getId();$this->nextEmoteTick=$this->nextParticleTick=0;
        }
        $at=$npc->getPosition();$cx=$at->getFloorX()>>4;$cz=$at->getFloorZ()>>4;
        $viewers=array_values(array_filter($npc->getViewers(),static fn(Player $p)=>$p->isConnected() && $p->getWorld()===$npc->getWorld() && $p->hasReceivedChunk($cx,$cz)));
        if($viewers===[]){$this->nextEmoteTick=$this->nextParticleTick=0;return;}
        $now=$this->core->getServer()->getTick();
        $emote=NpcEffectRegistry::emoteId($this->selectedEffect('emote'));
        if($emote!==null && $now>=$this->nextEmoteTick){$npc->emote($emote);$this->nextEmoteTick=$now+$this->settings['effects']['emote']['interval-ticks'];}
        $particle=$this->selectedEffect('particle');
        if($particle!==NpcEffectRegistry::NONE && $now>=$this->nextParticleTick){
            NpcParticleDesign::render($npc,$particle,$now,$viewers);$this->nextParticleTick=$now+$this->settings['effects']['particle']['interval-ticks'];
        }
    }
    public function onQuit(PlayerQuitEvent $event) : void{unset($this->opened[$event->getPlayer()->getId()]);}
    public function shutdown() : void{$this->stopped=true;$this->removeEntity();}
}
