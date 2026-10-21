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

/** Independent client-only layers, restored from current world blocks. */
final class ClientMarkers{
    private array $layers = [];

    public function set(Player $player, string $layer, World $world, array $positions, ?int $state = null) : void{
        $old=$this->layers[FactionManager::uuid($player)][$layer]??null;
        if($old!==null&&$old['world']===$world&&($old['state']??null)===$state&&$old['positions']==$positions){return;}
        $this->hide($player, $layer);
        $this->layers[FactionManager::uuid($player)][$layer] = ["world" => $world, "positions" => $positions, "state"=>$state];
        $this->send($player, $world, $positions, $state);
    }

    private function send(Player $player, World $world, array $positions, ?int $state = null) : void{
        if(!$player->isConnected() || $player->getWorld() !== $world){return;}
        $session = $player->getNetworkSession();
        $id = $session->getTypeConverter()->getBlockTranslator()->internalIdToNetworkId($state ?? VanillaBlocks::GLASS()->getStateId());
        foreach($positions as $p){
            if($world->isChunkLoaded($p->getFloorX() >> 4, $p->getFloorZ() >> 4)){
                $session->sendDataPacket(UpdateBlockPacket::create(BlockPosition::fromVector3($p), $id,
                    UpdateBlockPacket::FLAG_NETWORK, UpdateBlockPacket::DATA_LAYER_NORMAL));
            }
        }
    }

    public function hide(Player $player, string $layer) : void{
        $id = FactionManager::uuid($player);
        $old = $this->layers[$id][$layer] ?? null;
        unset($this->layers[$id][$layer]);
        if(($this->layers[$id] ?? []) === []){unset($this->layers[$id]);}
        if($old === null || !$player->isConnected() || $old["world"] !== $player->getWorld()){return;}
        $world = $old["world"];
        $positions = array_values(array_filter($old["positions"], static fn(Vector3 $p) : bool =>
            $world->isChunkLoaded($p->getFloorX() >> 4, $p->getFloorZ() >> 4)));
        $session = $player->getNetworkSession();
        foreach($world->createBlockUpdatePackets($session->getTypeConverter(), $positions) as $packet){$session->sendDataPacket($packet);}
        foreach($this->layers[$id] ?? [] as $remaining){$this->send($player, $remaining["world"], $remaining["positions"], $remaining["state"]??null);}
    }

    public function clear(Player $player) : void{
        foreach(array_keys($this->layers[FactionManager::uuid($player)] ?? []) as $layer){$this->hide($player, $layer);}
    }

    public function resendChunk(Player $player, int $chunkX, int $chunkZ) : void{
        foreach($this->layers[FactionManager::uuid($player)] ?? [] as $layer){
            $positions = array_values(array_filter($layer["positions"], static fn(Vector3 $p) : bool =>
                ($p->getFloorX() >> 4) === $chunkX && ($p->getFloorZ() >> 4) === $chunkZ));
            $this->send($player, $layer["world"], $positions, $layer["state"]??null);
        }
    }
}
