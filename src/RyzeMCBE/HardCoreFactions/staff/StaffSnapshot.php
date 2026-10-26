<?php
declare(strict_types=1);
namespace RyzeMCBE\HardCoreFactions\staff;

use pocketmine\data\bedrock\EffectIdMap;
use pocketmine\entity\effect\EffectInstance;
use pocketmine\player\Player;
use pocketmine\player\GameMode;
use pocketmine\world\Position;
use RyzeMCBE\HardCoreFactions\item\ItemCodec;

final class StaffSnapshot{
    private static function inventories(Player $p) : array{return ['items'=>$p->getInventory(),'armor'=>$p->getArmorInventory(),'offhand'=>$p->getOffHandInventory(),'cursor'=>$p->getCursorInventory(),'craft'=>$p->getCraftingGrid()];}
    public static function capture(Player $p) : array{
        $r=[];foreach(self::inventories($p) as $key=>$inv){$r[$key]=ItemCodec::encodeAll($inv->getContents());}
        $r['effects']=[];foreach($p->getEffects()->all() as $e){$r['effects'][]=['id'=>EffectIdMap::getInstance()->toId($e->getType()),'ticks'=>$e->getDuration(),'amplifier'=>$e->getAmplifier(),'visible'=>$e->isVisible(),'ambient'=>$e->isAmbient(),'infinite'=>$e->isInfinite(),'color'=>$e->getColor()->toARGB()];}
        $l=$p->getLocation();$r['position']=['world'=>$l->getWorld()->getFolderName(),'x'=>$l->x,'y'=>$l->y,'z'=>$l->z,'yaw'=>$l->yaw,'pitch'=>$l->pitch];
        $r['health']=$p->getHealth();$r['absorption']=$p->getAbsorption();$r['mode']=$p->getGamemode()->name;$r['flight']=$p->getAllowFlight();$r['flying']=$p->isFlying();return $r;
    }
    public static function clear(Player $p) : void{foreach(self::inventories($p) as $inv){$inv->clearAll();}$p->getEffects()->clear();}
    public static function restore(Player $p,array $r) : void{
        $pos=$r['position'];$wm=$p->getServer()->getWorldManager();$wm->loadWorld($pos['world']);$world=$wm->getWorldByName($pos['world']);
        if($world===null){throw new \RuntimeException('Mundo del inventario staff no disponible: '.$pos['world']);}
        // Validate and decode the entire snapshot before changing the player.
        $items=[];foreach(self::inventories($p) as $key=>$inv){$items[$key]=ItemCodec::decodeAll($r[$key]);}
        $effects=[];foreach($r['effects'] as $e){$type=EffectIdMap::getInstance()->fromId($e['id']);if($type===null){throw new \RuntimeException('Efecto staff desconocido.');}
            $effects[]=new EffectInstance($type,$e['ticks'],$e['amplifier'],$e['visible'],$e['ambient'],\pocketmine\color\Color::fromARGB($e['color']),$e['infinite']);}
        $mode=GameMode::fromString($r['mode'])??throw new \RuntimeException('Modo staff desconocido.');
        if(!$p->teleport(new Position($pos['x'],$pos['y'],$pos['z'],$world),$pos['yaw'],$pos['pitch'])){throw new \RuntimeException('No se pudo restaurar la ubicacion staff.');}
        if($p->getGamemode()!==$mode&&!$p->setGamemode($mode)){throw new \RuntimeException('No se pudo restaurar el modo de juego.');}
        self::clear($p);foreach(self::inventories($p) as $key=>$inv){$inv->setContents($items[$key]);}
        foreach($effects as $effect){$p->getEffects()->add($effect);}$p->setHealth($r['health']);$p->setAbsorption($r['absorption']);$p->setAllowFlight($r['flight']);$p->setFlying($r['flying']);
    }
}
