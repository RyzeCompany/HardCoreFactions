<?php
declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\player;

use DomainException;
use pocketmine\event\Listener;
use pocketmine\event\player\PlayerJoinEvent;
use pocketmine\event\player\PlayerQuitEvent;
use pocketmine\item\Item;
use pocketmine\player\Player;
use pocketmine\utils\Config;
use RyzeMCBE\HardCoreFactions\catalogue\DefaultCatalogue;
use RyzeMCBE\HardCoreFactions\faction\FactionManager;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;
use RyzeMCBE\HardCoreFactions\kit\KitManager;
use RyzeMCBE\HardCoreFactions\storage\StateStore;

/** One-time playtime rewards, persisted in HCF's existing SQLite events collection. */
final class PrizesManager implements Listener{
    private array $records;
    private array $rewards;
    private array $sessionStart = [];
    private int $lastSave;

    public function __construct(private HardCoreFactions $core,private StateStore $storage){
        $core->saveResource('prizes.yml');
        $this->rewards = (new Config($core->getDataFolder().'prizes.yml',Config::YAML))->get('rewards',[]);
        if(!is_array($this->rewards) || $this->rewards===[]){throw new DomainException('prizes.yml: faltan recompensas.');}
        $slots=[];
        foreach($this->rewards as $id=>$reward){
            if(!is_string($id) || !preg_match('/^[a-z0-9_-]{1,40}$/',$id) || !is_array($reward)
                || !is_int($reward['slot']??null) || $reward['slot']<0 || $reward['slot']>=54
                || in_array($reward['slot'],[13,40,49],true) || isset($slots[$reward['slot']])
                || !is_int($reward['time-seconds']??null) || $reward['time-seconds']<1
                || !is_int($reward['amount']??null) || $reward['amount']<1 || $reward['amount']>2304
                || !is_string($reward['crate']??null) || !is_string($reward['name']??null)){
                throw new DomainException('prizes.yml: recompensa invalida: '.$id);
            }
            $slots[$reward['slot']]=true;
        }
        $this->records=$storage->collection('prizes-playtime');
        if(!is_array($this->records)){throw new DomainException('Estado prizes SQL invalido.');}
        $this->lastSave=time();
    }

    private function persist() : void{
        $this->storage->replace('prizes-playtime',$this->records);
    }
    private function start(Player $player) : void{
        $uuid=FactionManager::uuid($player);
        $this->sessionStart[$uuid]??=time();
    }
    /** Starts sessions for players already online when asynchronous SQLite initialization ends. */
    public function startOnline() : void{
        foreach($this->core->getServer()->getOnlinePlayers() as $p){
            if($p->isConnected()){$this->start($p);}
        }
    }
    public function onJoin(PlayerJoinEvent $event) : void{
        if($this->core->isReady()){$this->start($event->getPlayer());}
    }
    public function onQuit(PlayerQuitEvent $event) : void{
        if(!$this->storage->isReady()){return;}
        $uuid=FactionManager::uuid($event->getPlayer());
        $this->accrue($uuid);
        unset($this->sessionStart[$uuid]);
        $this->storage->flush();
    }
    private function accrue(string $uuid) : void{
        if(!isset($this->sessionStart[$uuid])){return;}
        $now=time();$elapsed=max(0,$now-$this->sessionStart[$uuid]);
        $this->sessionStart[$uuid]=$now;
        if($elapsed===0){return;}
        $record=$this->records[$uuid]??['seconds'=>0,'claimed'=>[]];
        $record['seconds']=(int)($record['seconds']??0)+$elapsed;
        $this->records[$uuid]=$record;
        $this->persist();
    }
    public function seconds(Player $p) : int{
        $uuid=FactionManager::uuid($p);
        return max(0,(int)($this->records[$uuid]['seconds']??0)+max(0,time()-($this->sessionStart[$uuid]??time())));
    }
    public function tick() : void{
        if(time()-$this->lastSave>=60){
            $this->lastSave=time();
            foreach(array_keys($this->sessionStart) as $uuid){$this->accrue($uuid);}
            $this->storage->flush();
        }
        // Pending playtime rewards are restored when the player has inventory space.
        foreach($this->core->getServer()->getOnlinePlayers() as $player){
            if(!$player->isConnected() || !$player->isAlive() || $this->core->isStaff($player)
                || $this->core->getLoggerManager()->isPending($player)
                || $this->core->getDeliveryManager()->pending($player)){continue;}
            $uuid=FactionManager::uuid($player);
            foreach(array_keys($this->records[$uuid]['pending']??[]) as $id){
                if(!isset($this->rewards[$id])){continue;}
                $this->claim($player,$id);
                break; // Only one inventory transition per player at a time.
            }
        }
    }
    public function shutdown() : void{
        if(!$this->storage->isReady()){return;}
        foreach(array_keys($this->sessionStart) as $uuid){$this->accrue($uuid);}
        $this->sessionStart=[];
        $this->storage->flush();
    }

    private static function icon(string $material,string $name,array $lore=[]) : Item{
        try{$item=DefaultCatalogue::material($material);}
        catch(\Throwable){$item=DefaultCatalogue::material('paper');}
        $item->setCustomName('§r'.$name);
        $item->setLore(array_map(static fn(string $line):string=>'§r'.$line,$lore));
        return $item;
    }
    private static function duration(int $seconds) : string{
        if($seconds<=0){return '0m';}
        $hours=intdiv($seconds,3600);$minutes=intdiv($seconds%3600,60);
        return ($hours>0?$hours.'h ':'').$minutes.'m';
    }
    private function state(Player $p,string $id,array $reward) : string{
        $uuid=FactionManager::uuid($p);
        if(!empty($this->records[$uuid]['claimed'][$id])){
            return $this->core->getDeliveryManager()->pending($p)?'pending':'claimed';
        }
        if(!empty($this->records[$uuid]['pending'][$id])){return 'pending';}
        return $this->seconds($p)>=$reward['time-seconds']?'available':'locked';
    }
    public function open(Player $p) : void{
        if(!$this->core->isReady() || !$p->isAlive() || !$p->isConnected()
            || $this->core->isStaff($p) || $this->core->getLoggerManager()->isPending($p)){
            $p->sendMessage('§cNo puedes abrir prizes durante una recuperacion o en staff mode.');return;
        }
        $this->start($p);
        $items=[];
        $items[4]=self::icon('nether_star','§l§5LEGENDS §8| §fPRIZES',['§7Premios por tiempo conectado.','§7Cada recompensa se reclama una sola vez.']);
        $items[13]=self::icon('clock','§bTu tiempo conectado',['§7Tiempo total: §f'.self::duration($this->seconds($p))]);
        $names=['locked'=>'§cBloqueado','available'=>'§aDisponible','pending'=>'§eEntrega pendiente','claimed'=>'§6Reclamado'];
        foreach($this->rewards as $id=>$reward){
            $state=$this->state($p,$id,$reward);
            $remaining=max(0,$reward['time-seconds']-$this->seconds($p));
            $material=match($state){'locked'=>'gray_dye','available'=>'lime_dye','pending'=>'yellow_dye',default=>'orange_dye'};
            $action=match($state){'locked'=>'§7Sigue jugando para desbloquear.','available'=>'§ePulsa para reclamar.','pending'=>'§7Se entregara cuando se complete el proceso.',default=>'§7Ya recibiste este premio.'};
            $items[$reward['slot']]=self::icon($material,'§d'.$reward['amount'].' keys '.$reward['name'],
                ['§7Estado: '.$names[$state],'§7Tiempo requerido: §f'.self::duration($reward['time-seconds']),
                    '§7Tiempo restante: §f'.self::duration($remaining),'',$action]);
        }
        $items[49]=self::icon('barrier','§cCerrar');
        $this->core->getMenuManager()->catalogue($p,'§l§5LEGENDS §8| §fPRIZES',$items,
            function(Player $viewer,int $slot):void{
                foreach($this->rewards as $id=>$reward){
                    if($reward['slot']!==$slot){continue;}
                    $this->claim($viewer,$id);
                    $this->open($viewer);
                    break;
                }
            },scope:'prizes');
    }
    private function claim(Player $p,string $id) : void{
        if(!$this->core->isReady() || !$p->isAlive() || !$p->isConnected()
            || $this->core->isStaff($p) || $this->core->getLoggerManager()->isPending($p)
            || $this->core->getDeliveryManager()->pending($p)){return;}
        $reward=$this->rewards[$id]??null;
        if($reward===null){return;}
        $this->start($p);
        $uuid=FactionManager::uuid($p);
        if(!empty($this->records[$uuid]['claimed'][$id])){$p->sendMessage('§eYa reclamaste este premio.');return;}
        if($this->seconds($p)<$reward['time-seconds']){$p->sendMessage('§cTodavia no tienes el tiempo necesario.');return;}
        if(!$this->core->getCrateManager()->exists($reward['crate'])){$p->sendMessage('§cLa crate de este premio no existe.');return;}
        $items=[];
        for($left=$reward['amount'];$left>0;$left-=64){
            $items[]=$this->core->getCrateManager()->key($reward['crate'],min(64,$left),'Prizes');
        }
        if(!KitManager::fits($p,$items,[])){
            if(empty($this->records[$uuid]['pending'][$id])){
                $this->accrue($uuid);
                $record=$this->records[$uuid]??['seconds'=>0,'claimed'=>[]];
                $record['pending'][$id]=true;
                $this->records[$uuid]=$record;
                $this->persist();
                $this->storage->flush();
                $p->sendMessage('§ePremio reservado. Se entregara cuando tengas espacio en el inventario.');
            }
            return;
        }
        // Confirm both the claimed ID and its delivery in the same SQLite revision.
        $this->accrue($uuid);
        $record=$this->records[$uuid]??['seconds'=>0,'claimed'=>[]];
        unset($record['pending'][$id]);
        $record['claimed'][$id]=true;
        $this->records[$uuid]=$record;
        $this->persist();
        $this->core->getDeliveryManager()->queue($uuid,$items,
            messages:['§aRecibiste '.$reward['amount'].' keys '.$reward['name'].' por tu tiempo conectado.'],
            action:['type'=>'prize','id'=>$id]);
    }
}
