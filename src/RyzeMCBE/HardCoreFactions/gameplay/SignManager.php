<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\gameplay;

use pocketmine\block\BaseSign;
use pocketmine\block\utils\SignText;
use pocketmine\event\Listener;
use pocketmine\event\block\SignChangeEvent;
use pocketmine\event\player\PlayerInteractEvent;
use pocketmine\utils\TextFormat;
use pocketmine\world\Position;
use RyzeMCBE\HardCoreFactions\faction\FactionState;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;
use RyzeMCBE\HardCoreFactions\storage\StateStore;

final class SignManager implements Listener{
    public function __construct(private HardCoreFactions $core, private StateStore $storage){}
    private static function key(Position $p) : string{return FactionState::subclaimKey($p->getWorld()->getFolderName(), $p->getFloorX(), $p->getFloorY(), $p->getFloorZ());}
    public function isShop(Position $p) : bool{return false;}
    /** @priority HIGHEST */
    public function onSign(SignChangeEvent $event) : void{
        if(!$this->core->isReady()){return;}
        if(!$event->isFrontFace()){return;}
        $text = $event->getNewText(); $lines = $text->getLines(); $type = strtolower(TextFormat::clean($lines[0]));
        $p = $event->getPlayer(); $position = $event->getSign()->getPosition();
        if(!$this->core->getClaimManager()->canBuild($p, $position)){return;}
        if($type === "[elevator]" && in_array(strtolower($lines[1]), ["up", "down"], true)){
            $lines[0] = "§c[Elevator]"; $lines[1] = strtolower($lines[1]);
            $event->setNewText(new SignText($lines, $text->getBaseColor(), $text->isGlowing()));
        }
    }
    /** @priority HIGHEST */
    public function onInteract(PlayerInteractEvent $event) : void{
        if(!$this->core->isReady() || $event->getAction() !== PlayerInteractEvent::RIGHT_CLICK_BLOCK || !$event->getBlock() instanceof BaseSign){return;}
        $player = $event->getPlayer(); $p = $event->getBlock()->getPosition();
        if($this->core->getDeliveryManager()->pending($player) || $this->core->getLoggerManager()->isPending($player)){return;}
        $lines = $event->getBlock()->getText()->getLines();
        if(($lines[0] ?? "") !== "§c[Elevator]" || !in_array($lines[1] ?? "", ["up", "down"], true)){return;}
        $event->cancel(); $world = $p->getWorld(); $step = $lines[1] === "up" ? 1 : -1;
        for($y = $p->getFloorY() + $step; $y > $world->getMinY() && $y < $world->getMaxY() - 1; $y += $step){
            if($world->getBlockAt($p->getFloorX(), $y, $p->getFloorZ())->getTypeId()===\pocketmine\block\VanillaBlocks::AIR()->getTypeId() && $world->getBlockAt($p->getFloorX(), $y + 1, $p->getFloorZ())->getTypeId()===\pocketmine\block\VanillaBlocks::AIR()->getTypeId()){
                $player->teleport(new Position($p->x + 0.5, $y, $p->z + 0.5, $world)); return;
            }
        }
        $player->sendMessage("§cNo hay espacio libre en esa direccion.");
    }
}
