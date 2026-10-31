<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\claim;

use pocketmine\block\VanillaBlocks;
use pocketmine\math\Vector3;
use pocketmine\network\mcpe\protocol\types\BlockPosition;
use pocketmine\network\mcpe\protocol\UpdateBlockPacket;
use pocketmine\player\Player;
use pocketmine\world\World;
use RyzeMCBE\HardCoreFactions\faction\FactionManager;

/** Independent client-only layers. Reconcile only changed coordinates. */
final class ClientMarkers{
    private array $layers = [];

    private static function indexed(array $positions) : array{
        $result=[];
        foreach($positions as $p){$result[$p->getFloorX().':'.$p->getFloorY().':'.$p->getFloorZ()]=$p;}
        return $result;
    }

    public function set(Player $player,string $layer,World $world,array $positions,?int $state=null) : void{
        $id=FactionManager::uuid($player);$old=$this->layers[$id][$layer]??null;
        if($old!==null&&$old['world']!==$world){$this->hide($player,$layer);$old=null;}
        $before=self::indexed($old['positions']??[]);$after=self::indexed($positions);
        $removed=array_diff_key($before,$after);$added=array_diff_key($after,$before);
        $changed=($old!==null&&($old['state']??null)!==$state)?$before+$after:$removed+$added;
        $this->layers[$id][$layer]=['world'=>$world,'positions'=>array_values($after),'state'=>$state];
        if($changed===[]){return;}
        $this->restore($player,$world,array_values($removed));
        $this->repaint($player,$world,$changed);
    }

    private function send(Player $player,World $world,array $positions,?int $state=null) : void{
        if($positions===[]||!$player->isConnected()||$player->getWorld()!==$world){return;}
        $session=$player->getNetworkSession();
        $id=$session->getTypeConverter()->getBlockTranslator()->internalIdToNetworkId($state??VanillaBlocks::GLASS()->getStateId());
        foreach($positions as $p){
            if($world->isChunkLoaded($p->getFloorX()>>4,$p->getFloorZ()>>4)){
                $session->sendDataPacket(UpdateBlockPacket::create(BlockPosition::fromVector3($p),$id,UpdateBlockPacket::FLAG_NETWORK,UpdateBlockPacket::DATA_LAYER_NORMAL));
            }
        }
    }

    private function restore(Player $player,World $world,array $positions) : void{
        if(!$player->isConnected()||$player->getWorld()!==$world){return;}
        $positions=array_values(array_filter($positions,static fn(Vector3 $p):bool=>$world->isChunkLoaded($p->getFloorX()>>4,$p->getFloorZ()>>4)));
        if($positions===[]){return;}
        $session=$player->getNetworkSession();
        foreach($world->createBlockUpdatePackets($session->getTypeConverter(), $positions) as $packet){$session->sendDataPacket($packet);}
    }

    /** Paint barriers last so toggling the map cannot erase their warning colour. */
    private function ordered(Player $player) : array{
        $layers=$this->layers[FactionManager::uuid($player)]??[];
        uksort($layers,static fn(string $a,string $b):int=>(str_starts_with($a,'barrier:')<=>str_starts_with($b,'barrier:'))?:strcmp($a,$b));
        return $layers;
    }

    private function repaint(Player $player,World $world,array $changed) : void{
        foreach($this->ordered($player) as $layer){
            if($layer['world']!==$world){continue;}
            $positions=array_values(array_intersect_key(self::indexed($layer['positions']),$changed));
            $this->send($player,$world,$positions,$layer['state']??null);
        }
    }

    public function hide(Player $player,string $layer) : void{
        $id=FactionManager::uuid($player);$old=$this->layers[$id][$layer]??null;
        unset($this->layers[$id][$layer]);
        if(($this->layers[$id]??[])===[]){unset($this->layers[$id]);}
        if($old===null){return;}
        $this->restore($player,$old['world'],$old['positions']);
        $this->repaint($player,$old['world'],self::indexed($old['positions']));
    }

    public function clear(Player $player) : void{
        foreach(array_keys($this->layers[FactionManager::uuid($player)]??[]) as $layer){$this->hide($player,$layer);}
    }

    public function resendChunk(Player $player,int $chunkX,int $chunkZ) : void{
        foreach($this->ordered($player) as $layer){
            $positions=array_values(array_filter($layer['positions'],static fn(Vector3 $p):bool=>($p->getFloorX()>>4)===$chunkX&&($p->getFloorZ()>>4)===$chunkZ));
            $this->send($player,$layer['world'],$positions,$layer['state']??null);
        }
    }
}
