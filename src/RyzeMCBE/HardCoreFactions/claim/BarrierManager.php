<?php
declare(strict_types=1);
namespace RyzeMCBE\HardCoreFactions\claim;
use pocketmine\event\Listener;
use pocketmine\event\player\PlayerQuitEvent;
use pocketmine\event\entity\EntityTeleportEvent;
use pocketmine\player\Player;
use pocketmine\world\Position;
use pocketmine\block\VanillaBlocks;
use pocketmine\block\utils\DyeColor;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;

/** Only paints air on the client. Authoritative entry rules remain unchanged. */
final class BarrierManager implements Listener{
    public function __construct(private HardCoreFactions $core){}
    private function refresh(Player $p) : void{
        $markers=$this->core->getClaimManager()->markers();$from=$p->getPosition();$world=$p->getWorld();$groups=['combat'=>[],'pvp'=>[],'border'=>[]];
        if(!$this->core->isStaff($p)&&($this->core->getCombatManager()->tagRemaining($p)>0||$this->core->getCombatManager()->pvpRemaining($p)>0||$this->core->getWorldRules()->nearBorder($from,3))){
            for($x=$from->getFloorX()-3;$x<=$from->getFloorX()+3;++$x){for($z=$from->getFloorZ()-3;$z<=$from->getFloorZ()+3;++$z){
                $to=new Position($x,$from->y,$z,$world);
                $kind=!$this->core->getWorldRules()->inside($to)?'border':match($this->core->getCombatManager()->entryRestriction($p,$from,$to)){'player_is_in_combatTag'=>'combat','player_not_enter_zone_with_invincibility'=>'pvp',default=>null};
                if($kind===null){continue;}
                // Render just the boundary facing accessible cells, not a solid cube.
                $edge=false;foreach([[1,0],[-1,0],[0,1],[0,-1]] as [$dx,$dz]){
                    $near=new Position($x+$dx,$from->y,$z+$dz,$world);
                    if($this->core->getWorldRules()->inside($near)&&$this->core->getCombatManager()->entryRestriction($p,$from,$near)===null){$edge=true;break;}
                }
                if(!$edge){continue;}
                for($y=max($world->getMinY(),$from->getFloorY()-1);$y<=min($world->getMaxY()-1,$from->getFloorY()+3);++$y){
                    if($world->isChunkLoaded($x>>4,$z>>4)&&$world->getBlockAt($x,$y,$z)->getTypeId()===VanillaBlocks::AIR()->getTypeId()){$groups[$kind][]=new Position($x,$y,$z,$world);}
                }
            }}
        }
        foreach(['combat'=>'RED','pvp'=>'YELLOW','border'=>'BLUE'] as $kind=>$name){
            if($groups[$kind]===[]){$markers->hide($p,'barrier:'.$kind);continue;}
            $color=DyeColor::$name();
            $markers->set($p,'barrier:'.$kind,$world,$groups[$kind],VanillaBlocks::STAINED_GLASS()->setColor($color)->getStateId());
        }
    }
    public function tick() : void{
        if(!$this->core->isReady()){return;}
        foreach($this->core->getServer()->getOnlinePlayers() as $p){if($p->isConnected()&&$this->core->getLoggerManager()->hasJoined($p)){$this->refresh($p);}}
    }
    /** @priority MONITOR */
    public function onTeleport(EntityTeleportEvent $e) : void{
        if(!$e->isCancelled()&&$e->getEntity() instanceof Player){$this->clear($e->getEntity());}
    }
    private function clear(Player $p) : void{foreach(['combat','pvp','border'] as $kind){$this->core->getClaimManager()->markers()->hide($p,'barrier:'.$kind);}}
    public function onQuit(PlayerQuitEvent $e) : void{$this->clear($e->getPlayer());}
    public function shutdown() : void{foreach($this->core->getServer()->getOnlinePlayers() as $p){$this->clear($p);}}
}
