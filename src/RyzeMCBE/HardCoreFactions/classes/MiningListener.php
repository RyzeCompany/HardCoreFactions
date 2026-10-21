<?php
declare(strict_types=1);
namespace RyzeMCBE\HardCoreFactions\classes;
use pocketmine\block\DiamondOre;
use pocketmine\event\Listener;
use pocketmine\event\block\BlockBreakEvent;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;
use RyzeMCBE\HardCoreFactions\faction\FactionManager;

final class MiningListener implements Listener{
    public function __construct(private HardCoreFactions $core){}
    /** @priority MONITOR */
    public function onBreak(BlockBreakEvent $e) : void{
        $p=$e->getPlayer();
        if(!$this->core->isReady() || $e->isCancelled() || !$e->getBlock() instanceof DiamondOre || $p->isCreative() || $this->core->isStaff($p)){return;}
        $count=$this->core->getStatsManager()->recordDiamond(FactionManager::uuid($p));
        $this->core->getClassManager()->refreshMiner($p);
        if(isset($this->core->getClassManager()->miningSteps()[$count])){$p->sendMessage('§aProgresion de mineria: §f'.$count.' §adiamantes.');}
        foreach($this->core->getServer()->getOnlinePlayers() as $viewer){if($this->core->preference($viewer,'diamonds')){
            $viewer->sendMessage('§b'.$p->getName().' §7ha minado un mineral de diamante. §8(Total: '.$count.')');
        }}
    }
}
