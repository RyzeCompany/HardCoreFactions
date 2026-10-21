<?php
declare(strict_types=1);
namespace RyzeMCBE\HardCoreFactions\ability;

use DomainException;
use pocketmine\command\CommandSender;
use pocketmine\entity\Location;
use pocketmine\entity\Skin;
use pocketmine\event\Listener;
use pocketmine\event\entity\EntityTeleportEvent;
use pocketmine\event\player\PlayerPostChunkSendEvent;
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
    private NpcHologram $hologram;
    private array $opened = [];
    public function __construct(private HardCoreFactions $core, private StateStore $storage){
        $this->record = $storage->collection('holograms')['abilities-npc'] ?? null;
        $this->settings = self::prepare($core, $core->getSpecialItemManager()->settings());
        $this->hologram = new NpcHologram($core);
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
        return ['menu'=>$menu,'hologram'=>$npc];
    }
    public function configure(array $settings) : void{$this->hologram->hide(null,true);$this->settings=$settings;$this->core->getMenuManager()->closeCatalogues();}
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
                if(count($args)!==1 || !in_array(strtolower($args[0]),['spawn','despawn','tp','teleport'],true)){throw new DomainException('abilities_usage');}
                $this->npcCommand($sender,strtolower($args[0]));return true;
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
            }
        }
        if(in_array($action,['tp','teleport'],true) && $this->npc!==null && !$this->npc->isClosed()){
            $this->hologram->hide();
            if(!$this->npc->teleport($p->getLocation())){throw new DomainException('abilities_npc_teleport_cancelled');}
            $at=$this->npc->getLocation();$next=array_replace($next,['world'=>$at->getWorld()->getFolderName(),'x'=>$at->x,'y'=>$at->y,'z'=>$at->z,'yaw'=>$at->yaw,'pitch'=>$at->pitch]);
        }
        $records=$this->storage->collection('holograms');if($next===null){unset($records['abilities-npc']);}else{$records['abilities-npc']=$next;}
        $this->busy=true;$this->storage->replace('holograms',$records);
        $this->storage->afterCommit(function() use($p,$next,$action) : void{
            $this->hologram->hide(null,true);$this->record=$next;$this->busy=false;
            if($next===null){$this->removeEntity();}
            $this->tick();if($p->isConnected()){$this->message($p,$action==='despawn'?'abilities_npc_removed':($action==='spawn'?'abilities_npc_spawned':'abilities_npc_moved'));}
        });
    }
    private function removeEntity() : void{if($this->npc!==null && !$this->npc->isClosed()){$this->npc->close();}$this->npc=null;}
    public function tick() : void{
        if(!$this->core->isReady()){return;}
        if($this->record!==null && ($this->npc===null || $this->npc->isClosed())){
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
        $this->syncVisibility();
    }
    public function syncVisibility() : void{if($this->core->isReady()){$this->hologram->sync($this->npc,$this->settings['hologram']);}}
    public function onChunk(PlayerPostChunkSendEvent $event) : void{
        if($this->npc===null || $this->npc->isClosed()){return;}$at=$this->npc->getPosition();
        if($event->getPlayer()->getWorld()===$at->getWorld() && ($at->getFloorX()>>4)===$event->getChunkX() && ($at->getFloorZ()>>4)===$event->getChunkZ()){$this->hologram->hide($event->getPlayer());}
    }
    /** @priority MONITOR */
    public function onTeleport(EntityTeleportEvent $event) : void{if(!$event->isCancelled() && $event->getEntity() instanceof Player){$this->hologram->hide($event->getEntity());}}
    public function onQuit(PlayerQuitEvent $event) : void{$this->hologram->hide($event->getPlayer(),true);unset($this->opened[$event->getPlayer()->getId()]);}
    public function shutdown() : void{$this->hologram->hide(null,true);$this->removeEntity();}
}
