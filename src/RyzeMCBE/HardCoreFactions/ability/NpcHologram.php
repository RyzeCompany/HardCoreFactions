<?php
declare(strict_types=1);
namespace RyzeMCBE\HardCoreFactions\ability;

use pocketmine\player\Player;
use pocketmine\world\Position;
use pocketmine\world\particle\FloatingTextParticle;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;

/** Same particle/session lifecycle as /holo and crates; the anchor is the live NPC. */
final class NpcHologram{
    private array $views = [];
    public function __construct(private HardCoreFactions $core){}
    public function hide(?Player $only = null, bool $forget = false) : void{
        foreach($this->views as $id => &$view){
            $p = $view['player']; if($only !== null && $p !== $only){continue;}
            if($view['visible'] && $p->isConnected()){
                foreach($view['particles'] as $line => $particle){
                    $particle->setInvisible(true);
                    foreach($particle->encode($view['positions'][$line]) as $packet){$p->getNetworkSession()->sendDataPacket($packet);}
                }
            }
            $view['visible'] = false;
            if($forget){unset($this->views[$id]);}
        }unset($view);
    }
    public function sync(?AbilityNpc $npc, array $settings) : void{
        if($npc === null || $npc->isClosed()){$this->hide(); return;}
        $position = $npc->getPosition(); $world = $position->getWorld(); $viewers = $npc->getViewers();
        foreach($this->core->getServer()->getOnlinePlayers() as $p){
            // Entity::getViewers() in RyzeMP is keyed by player object identity.
            $id = spl_object_id($p);
            $can = $p->isConnected() && $p->getWorld() === $world && isset($viewers[$id]) && $p->hasReceivedChunk($position->getFloorX() >> 4, $position->getFloorZ() >> 4);
            if(!$can){$this->hide($p); continue;}
            $this->views[$id] ??= ['player'=>$p,'visible'=>false,'particles'=>[],'positions'=>[],'text'=>[]];
            $view = &$this->views[$id]; $lines = $settings['lines'];
            foreach($lines as $line => $template){
                $text = str_replace('&','§',$template); if($text === ''){continue;}
                $at = new Position($position->x,$position->y+$settings['height']+(count($lines)-1-$line)*$settings['line-spacing'],$position->z,$world);
                $old = $view['positions'][$line] ?? null;
                if($view['visible'] && ($view['text'][$line] ?? null) === $text && $old !== null && $old->getWorld() === $world && $old->x === $at->x && $old->y === $at->y && $old->z === $at->z){continue;}
                $particle = $view['particles'][$line] ??= new FloatingTextParticle($text);
                $particle->setText($text); $particle->setInvisible(false); $world->addParticle($at,$particle,[$p]);
                $view['positions'][$line] = $at; $view['text'][$line] = $text;
            }
            $view['visible'] = true; unset($view);
        }
        foreach($this->views as $id => $view){if(!$view['player']->isConnected()){$this->hide($view['player'],true);}}
    }
}
