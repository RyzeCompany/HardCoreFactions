<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\claim;

use DomainException;
use pocketmine\block\utils\SignText;
use pocketmine\event\Listener;
use pocketmine\event\block\SignChangeEvent;
use pocketmine\event\block\BlockBreakEvent;
use pocketmine\event\block\BlockPlaceEvent;
use pocketmine\utils\TextFormat;
use pocketmine\world\Position;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;

final class SubclaimListener implements Listener{
    public function __construct(private HardCoreFactions $core){}

    /** @priority HIGHEST */
    public function onSignChange(SignChangeEvent $event) : void{
        if(!$this->core->isReady()){$event->cancel(); return;}
        $p = $event->getSign()->getPosition();
        $player = $event->getPlayer();
        $subclaims = $this->core->getSubclaimManager();
        if(!$this->core->getClaimManager()->canBuild($player, $p) || !$subclaims->canEditSign($player, $p)){
            $event->cancel(); $this->core->getClaimManager()->deny($player, $p); return;
        }
        $text = $event->getNewText();
        if(strtolower(TextFormat::clean($text->getLine(0))) !== "[subclaim]"){return;}
        if(!$event->isFrontFace()){$event->cancel(); return;}
        try{$subclaims->assertCreation($player, $p);}
        catch(DomainException $e){$event->cancel(); $player->sendMessage($this->core->getMessages()->get($e->getMessage())); return;}
        $lines = $text->getLines();
        $lines[0] = SubclaimManager::HEADER;
        $lines[1] = $player->getName();
        $event->setNewText(new SignText($lines, $text->getBaseColor(), $text->isGlowing()));
    }

    /** @priority MONITOR */
    public function onSignAccepted(SignChangeEvent $event) : void{
        if($event->isCancelled() || !$this->core->isReady() || !$event->isFrontFace()){return;}
        $text = $event->getNewText();
        $p = $event->getSign()->getPosition();
        if($text->getLine(0) === SubclaimManager::HEADER && $text->getLine(1) === $event->getPlayer()->getName()){
            try{$this->core->getSubclaimManager()->register($event->getPlayer(), $p);}
            catch(DomainException $e){$event->getPlayer()->sendMessage($this->core->getMessages()->get($e->getMessage()));}
        }else{
            $this->core->getSubclaimManager()->removeAt($p);
        }
    }

    /** @priority MONITOR */
    public function onBroken(BlockBreakEvent $event) : void{
        if($event->isCancelled() || !$this->core->isReady()){return;}
        foreach($event->getBlock()->getAffectedBlocks() as $block){$this->core->getSubclaimManager()->broken($block->getPosition());}
    }

    /** @priority MONITOR */
    public function onPlaced(BlockPlaceEvent $event) : void{
        if($event->isCancelled() || !$this->core->isReady()){return;}
        $world = $event->getBlockAgainst()->getPosition()->getWorld();
        foreach($event->getTransaction()->getBlocks() as [$x, $y, $z, $block]){
            $this->core->getSubclaimManager()->removeAt(new Position($x, $y, $z, $world));
        }
    }
}
