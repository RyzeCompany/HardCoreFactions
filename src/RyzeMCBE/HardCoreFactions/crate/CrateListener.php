<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\crate;

use pocketmine\event\Listener;
use pocketmine\event\block\BlockBreakEvent;
use pocketmine\event\player\PlayerInteractEvent;
use pocketmine\event\player\PlayerPostChunkSendEvent;
use pocketmine\event\player\PlayerQuitEvent;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;

final class CrateListener implements Listener{
    public function __construct(private HardCoreFactions $core){}
    /** @priority LOW */
    public function onInteract(PlayerInteractEvent $event) : void{
        if(!$this->core->isReady()){return;}
        if(\RyzeMCBE\HardCoreFactions\claim\ClaimManager::isTool($event->getItem())){return;}
        if($this->core->getCrateManager()->interact($event->getPlayer(), $event->getBlock()->getPosition(), $event->getItem(),
            $event->getAction() === PlayerInteractEvent::RIGHT_CLICK_BLOCK)){$event->cancel();}
    }
    /** @priority LOW
     * @handleCancelled
     */
    public function onBreak(BlockBreakEvent $event) : void{
        if(\RyzeMCBE\HardCoreFactions\claim\ClaimManager::isTool($event->getItem())){return;}
        if($this->core->isReady() && $this->core->getCrateManager()->breakBlock($event->getPlayer(), $event->getBlock()->getPosition())){$event->cancel();}
    }
    public function onChunk(PlayerPostChunkSendEvent $event) : void{
        if($this->core->isReady()){$this->core->getCrateManager()->chunk($event->getPlayer(), $event->getChunkX(), $event->getChunkZ());}
    }
    public function onQuit(PlayerQuitEvent $event) : void{if($this->core->isReady()){$this->core->getCrateManager()->quit($event->getPlayer());}}
}
