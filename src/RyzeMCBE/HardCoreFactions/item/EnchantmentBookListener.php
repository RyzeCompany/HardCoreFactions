<?php
declare(strict_types=1);
namespace RyzeMCBE\HardCoreFactions\item;

use DomainException;
use pocketmine\event\Listener;
use pocketmine\event\inventory\InventoryTransactionEvent;
use pocketmine\scheduler\ClosureTask;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;
use RyzeMCBE\HardCoreFactions\player\HcfPlayer;
use RyzeMCBE\HardCoreFactions\storage\StateStore;

final class EnchantmentBookListener implements Listener{
    public function __construct(private HardCoreFactions $core, private StateStore $store){}

    /** @priority HIGHEST */
    public function onTransaction(InventoryTransactionEvent $event) : void{
        if($event->isCancelled()){return;}
        $tx = $event->getTransaction(); $p = $tx->getSource();
        if(!$p instanceof HcfPlayer || !$this->core->isReady() || !$p->isConnected() || !$p->isAlive() ||
            $p->isSpectator() || $this->core->isStaff($p) || $this->core->staffPending($p) ||
            $this->core->getLoggerManager()->isPending($p) || $this->core->getDeliveryManager()->pending($p)){return;}
        try{$plan = EnchantmentBookTransaction::plan($tx->getActions(), $p->getInventory(), $p->getCursorInventory());}
        catch(DomainException $e){
            $event->cancel(); $p->sendMessage($this->core->getMessages()->get($e->getMessage())); return;
        }
        if($plan === null){return;}
        $event->cancel();
        try{
            foreach($plan as [$inventory, $slot, $item]){$inventory->setItem($slot, $item);}
            $p->saveConfirmed();
            // Send after RyzeMP has rejected the original predicted swap, so its
            // error response cannot restore the client's old cursor contents.
            $this->core->getScheduler()->scheduleTask(new ClosureTask(static function() use ($p) : void{
                if($p->isConnected()){$p->getNetworkSession()->getInvManager()?->syncAll();}
            }));
            $p->sendMessage($this->core->getMessages()->get('ce_book_success'));
        }catch(\Throwable $e){$this->store->fail($e);}
    }
}
