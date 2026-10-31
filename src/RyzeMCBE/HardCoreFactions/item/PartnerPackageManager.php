<?php
declare(strict_types=1);
namespace RyzeMCBE\HardCoreFactions\item;

use DomainException;
use pocketmine\command\CommandSender;
use pocketmine\event\Listener;
use pocketmine\event\player\PlayerItemUseEvent;
use pocketmine\event\player\PlayerInteractEvent;
use pocketmine\event\player\PlayerQuitEvent;
use pocketmine\item\Item;
use pocketmine\player\Player;
use RyzeMCBE\HardCoreFactions\catalogue\DefaultCatalogue;
use RyzeMCBE\HardCoreFactions\crate\WeightedRewards;
use RyzeMCBE\HardCoreFactions\faction\FactionManager;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;
use RyzeMCBE\HardCoreFactions\storage\StateStore;

final class PartnerPackageManager implements Listener{
    private array $records;
    private array $recent=[];
    private int $version=0;
    public function __construct(private HardCoreFactions $core,private StateStore $storage){$this->records=$storage->collection('partner-packages');}
    public function item(int $amount=1) : Item{
        $item=DefaultCatalogue::material('ender_chest')->setCount($amount)->setCustomName('§r§l§dPartner Package');$item->setLore(['§r§7Contiene §f3 §7recompensas aleatorias.','§r§eHaz clic derecho para abrirlo.']);$item->getNamedTag()->setInt('HCF_PartnerPackage',1);return $item;
    }
    public function installDefaults() : void{
        $markers=$this->storage->collection('catalogue-state');if(isset($markers['packages'])){return;}
        // The source has an editable, initially empty pool. Seed the imported abilities
        // so default Zeus/Infernal packages can be used on a fresh installation.
        if(!isset($this->records['rewards'])){$entries=[];foreach($this->core->getRewardAbilityManager()->names() as $id){$entries[]=['item'=>ItemCodec::encode($this->core->getRewardAbilityManager()->create($id)),'weight'=>100.0,'type'=>'ITEM','commands'=>[]];}$this->records['rewards']=['entries'=>$entries];}
        $markers['packages']=['version'=>1];$this->storage->replace('catalogue-state',$markers);$this->save();
    }
    public function entries() : array{return $this->records['rewards']['entries']??[];}
    private function save() : void{++$this->version;$this->storage->replace('partner-packages',$this->records);$this->storage->flush();}
    private function open(Player $p,Item $item) : bool{
        if($item->getNamedTag()->getInt('HCF_PartnerPackage',0)!==1){return false;}
        if(!$this->core->isReady() || !$p->isAlive() || $this->core->getDeliveryManager()->pending($p) || $this->core->getLoggerManager()->isPending($p)){return true;}
        $uuid=FactionManager::uuid($p);$now=microtime(true);if($now-($this->recent[$uuid]??0)<.35){return true;}$this->recent[$uuid]=$now;
        try{$selected=WeightedRewards::select($this->entries(),3);}catch(DomainException $e){$p->sendMessage('§c'.$e->getMessage());return true;}
        $items=array_map(static fn(array $r):Item=>WeightedRewards::clean(ItemCodec::decode($r['item'])),$selected);$debit=(clone $item)->setCount(1);
        $this->core->getDeliveryManager()->queue($uuid,$items,debitItems:[$debit],messages:['§aAbriste un Partner Package y recibiste 3 premios.'],action:['type'=>'package']);return true;
    }
    /** @priority LOW */
    public function onUse(PlayerItemUseEvent $e) : void{if($this->open($e->getPlayer(),$e->getItem())){$e->cancel();}}
    /** @priority LOW */
    public function onInteract(PlayerInteractEvent $e) : void{if($e->getAction()===PlayerInteractEvent::RIGHT_CLICK_BLOCK && $this->open($e->getPlayer(),$e->getItem())){$e->cancel();}}
    public function onQuit(PlayerQuitEvent $e) : void{unset($this->recent[FactionManager::uuid($e->getPlayer())]);}
    private function admin(CommandSender $p) : bool{return $p instanceof Player?$this->core->getServer()->isOp($p->getName()):$p->hasPermission('hardcorefactions.crate.admin');}
    public function execute(CommandSender $s,array $args) : bool{
        try{
            if(!$this->admin($s)){throw new DomainException('No tienes permiso.');}$sub=strtolower($args[0]??'');
            if($sub==='give' || $sub==='giveall'){
                $count=$args[$sub==='give'?2:1]??'1';if(!ctype_digit($count) || strlen($count)>3 || (int)$count<1 || (int)$count>256){throw new DomainException('Cantidad: 1..256.');}
                $players=$sub==='giveall'?$this->core->getServer()->getOnlinePlayers():[$this->core->getServer()->getPlayerExact($args[1]??'')];
                foreach($players as $p){if(!$p instanceof Player){throw new DomainException('Jugador no conectado.');}$items=[];for($left=(int)$count;$left>0;$left-=64){$items[]=$this->item(min(64,$left));}$this->core->getDeliveryManager()->queue(FactionManager::uuid($p),$items);}return true;
            }
            if(!$s instanceof Player){throw new DomainException('Este comando requiere un jugador.');}
            if($sub==='probability'){$item=$s->getInventory()->getItemInHand();if($item->isNull()){throw new DomainException('Sostén un premio en la mano.');}$weight=WeightedRewards::weight($args[1]??'');$identity=ItemCodec::encode(WeightedRewards::clean(clone $item));
                foreach($this->records['rewards']['entries'] as &$r){if($r['item']===$identity){$r['weight']=$weight;}}unset($r);$item->getNamedTag()->setDouble('HCF_RewardWeight',$weight);$s->getInventory()->setItemInHand($item);$this->save();return true;}
            $items=[];foreach($this->entries() as $slot=>$r){$items[$slot]=$sub==='edit'?WeightedRewards::toItem($r):ItemCodec::decode($r['item']);}
            if($sub==='edit'){
                $version=$this->version;$this->core->getMenuManager()->editInventory($s,'§8Partner Package - Editor',$items,$this->admin(...),function(Player $p,array $items) use($version):void{
                    try{if($version!==$this->version){throw new DomainException('El catalogo cambio; abre el editor otra vez.');}$entries=[];$seen=[];foreach($items as $item){if($item->isNull()){continue;}$entry=WeightedRewards::fromItem($item);if($entry['type']!=='ITEM'){throw new DomainException('Los packages solo aceptan premios de objetos.');}if(isset($seen[$entry['item']])){continue;}$seen[$entry['item']]=true;$entries[]=$entry;}$this->records['rewards']=['entries'=>$entries];$this->save();$p->sendMessage('§aPremios de Partner Package guardados.');}catch(DomainException $e){$p->sendMessage('§c'.$e->getMessage());}});
            }elseif($sub==='' || $sub==='preview'){$this->core->getMenuManager()->catalogue($s,'§dPartner Package - Premios',$items,exitSlot:null);}
            else{throw new DomainException('/pp give <jugador> [cantidad], giveall [cantidad], edit, preview, probability <peso>');}
        }catch(DomainException $e){$s->sendMessage('§c'.$e->getMessage());}return true;
    }
}
