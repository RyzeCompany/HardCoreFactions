<?php
declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\item;

use DomainException;
use pocketmine\command\CommandSender;
use pocketmine\event\Listener;
use pocketmine\event\player\PlayerInteractEvent;
use pocketmine\event\player\PlayerItemUseEvent;
use pocketmine\event\player\PlayerQuitEvent;
use pocketmine\item\Item;
use pocketmine\player\Player;
use pocketmine\utils\Config;
use RyzeMCBE\HardCoreFactions\catalogue\DefaultCatalogue;
use RyzeMCBE\HardCoreFactions\faction\FactionManager;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;

/** Money pouches use the existing native inventory receipt + economy outbox. */
final class PouchManager implements Listener{
    private const TAG = 'HCF_PouchTier';
    private array $tiers;
    private array $recent = [];

    public function __construct(private HardCoreFactions $core){
        $core->saveResource('pouches.yml');
        $config = (new Config($core->getDataFolder().'pouches.yml',Config::YAML))->getAll();
        $this->tiers = $config['tiers'] ?? [];
        if(!is_array($this->tiers) || array_keys($this->tiers) !== ['I','II','III','IV','V']){
            throw new DomainException('pouches.yml: se requieren los niveles I..V.');
        }
        foreach($this->tiers as $tier => $range){
            if(!is_array($range) || !is_int($range['min'] ?? null) || !is_int($range['max'] ?? null)
                || $range['min'] <= 0 || $range['max'] < $range['min'] || $range['max'] > 1000000000){
                throw new DomainException('pouches.yml: intervalo invalido en '.$tier);
            }
        }
    }

    public function item(string $tier,int $count=1) : Item{
        $tier = strtoupper($tier);
        $range = $this->tiers[$tier] ?? throw new DomainException('Nivel pouch desconocido.');
        $item = DefaultCatalogue::material('ender_chest')->setCount($count);
        $item->setCustomName('§r§l§aPouch §r§7Tier '.$tier);
        $item->setLore(['§r§7Recompensa de dinero de Legends', '§r§7Intervalo: §a$'.number_format($range['min']).' §7- §a$'.number_format($range['max']),
            '','§r§eClic derecho para reclamar.','§r§7store.legendsmc.site']);
        $item->getNamedTag()->setString(self::TAG,$tier);
        $item->getNamedTag()->setInt('HCF_PouchMin',$range['min']);
        $item->getNamedTag()->setInt('HCF_PouchMax',$range['max']);
        return $item;
    }

    public function execute(CommandSender $sender,array $args) : bool{
        try{
            if(!$sender->hasPermission('hardcorefactions.pouch.admin')){
                throw new DomainException('No tienes permiso para entregar pouches.');
            }
            if(count($args)!==4 || strtolower($args[0])!=='give'){
                throw new DomainException('Uso: /pouch give <jugador> <I|II|III|IV|V> <cantidad>');
            }
            $target = $this->core->getServer()->getPlayerExact($args[1]);
            if(!$target instanceof Player || !$target->isConnected()){
                throw new DomainException('El jugador debe estar conectado.');
            }
            $tier = strtoupper($args[2]);
            if(!isset($this->tiers[$tier])){throw new DomainException('Nivel pouch desconocido.');}
            if(!ctype_digit($args[3]) || strlen($args[3])>4 || ($count=(int)$args[3])<1 || $count>2304){
                throw new DomainException('Cantidad de pouches: 1..2304.');
            }
            $items = [];
            for($remaining=$count;$remaining>0;$remaining-=64){
                $items[] = $this->item($tier,min(64,$remaining));
            }
            $this->core->getDeliveryManager()->queue(FactionManager::uuid($target),$items,
                messages:['§aRecibiste '.$count.' pouch(es) Tier '.$tier.'.']);
            $sender->sendMessage('§aEntrega de pouches puesta en cola.');
        }catch(DomainException $e){$sender->sendMessage('§c'.$e->getMessage());}
        return true;
    }

    private function redeem(Player $player,Item $item) : bool{
        $tier = $item->getNamedTag()->getString(self::TAG,'');
        if($tier==='' ){return false;}
        $min=$item->getNamedTag()->getInt('HCF_PouchMin',0);
        $max=$item->getNamedTag()->getInt('HCF_PouchMax',0);
        if(!isset($this->tiers[$tier]) || $min<=0 || $max<$min || $max>1000000000){
            $player->sendMessage('§cEste pouch no tiene datos válidos.');return true;
        }
        if(!$this->core->isReady() || !$player->isConnected() || !$player->isAlive()
            || $this->core->isStaff($player) || $this->core->getLoggerManager()->isPending($player)
            || $this->core->getDeliveryManager()->pending($player)){return true;}
        $uuid = FactionManager::uuid($player);
        $now = microtime(true);
        if($now-($this->recent[$uuid]??0)<0.35){return true;}
        $this->recent[$uuid]=$now;
        $amount = random_int($min,$max);
        try{$balance=$this->core->getFactionManager()->state()->balance($uuid);}
        catch(DomainException){$player->sendMessage('§cTu saldo no esta disponible.');return true;}
        if($balance>PHP_INT_MAX-$amount){
            $player->sendMessage('§cTu saldo no puede recibir este pouch.');return true;
        }
        // Debit is persisted in the RyzeMP-native receipt before the balance is credited.
        $this->core->getDeliveryManager()->queue($uuid,[],debitItems:[(clone $item)->setCount(1)],
            credit:$amount,messages:['§aReclamaste $'.number_format($amount).' de tu Pouch Tier '.$tier.'.']);
        return true;
    }

    /** @priority LOW */
    public function onUse(PlayerItemUseEvent $event) : void{
        if(!$event->isCancelled() && $this->redeem($event->getPlayer(),$event->getItem())){$event->cancel();}
    }
    /** @priority LOW */
    public function onInteract(PlayerInteractEvent $event) : void{
        if(!$event->isCancelled() && $event->getAction()===PlayerInteractEvent::RIGHT_CLICK_BLOCK
            && $this->redeem($event->getPlayer(),$event->getItem())){$event->cancel();}
    }
    public function onQuit(PlayerQuitEvent $event) : void{
        unset($this->recent[FactionManager::uuid($event->getPlayer())]);
    }
}
