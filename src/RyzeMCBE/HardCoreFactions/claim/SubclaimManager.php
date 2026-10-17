<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\claim;

use DomainException;
use pocketmine\block\BaseSign;
use pocketmine\block\FloorSign;
use pocketmine\block\WallSign;
use pocketmine\block\WallHangingSign;
use pocketmine\block\tile\Chest;
use pocketmine\block\tile\Sign;
use pocketmine\math\Facing;
use pocketmine\player\Player;
use pocketmine\world\Position;
use RyzeMCBE\HardCoreFactions\faction\FactionManager;
use RyzeMCBE\HardCoreFactions\faction\FactionState;

/** Sign ownership is SQL-backed; only matching live signs can impose a lock. */
final class SubclaimManager{
    public const HEADER = "§c[Subclaim]";

    public function __construct(private FactionManager $factions){}

    public function assertCreation(Player $player, Position $p) : void{
        $state = $this->factions->state();
        $id = $state->getFactionId(FactionManager::uuid($player));
        $region = $state->regionAt($p->getWorld()->getFolderName(), $p->getFloorX(), $p->getFloorZ());
        if($id === null || ($region["type"] ?? null) !== "faction" || $region["id"] !== $id || $state->info($id, time())["raidable"]){
            throw new DomainException("El subclaim debe estar dentro del claim protegido de tu faccion.");
        }
        foreach([[0, -1], [0, 1], [-1, 0], [1, 0]] as [$dx, $dz]){
            $chest = new Position($p->getFloorX() + $dx, $p->getFloorY(), $p->getFloorZ() + $dz, $p->getWorld());
            foreach($this->chestLocks($chest) as $lock){
                if($state->subclaimActive($lock, time()) && $lock["owner"] !== FactionManager::uuid($player)){
                    throw new DomainException("Ese cofre ya tiene un subclaim de otro propietario.");
                }
            }
        }
    }

    public function register(Player $player, Position $p) : void{
        if($this->record($p) === null){
            // Ignore stale SQL for a sign which no longer matches the world.
            $this->factions->state()->removeSubclaim($p->getWorld()->getFolderName(), $p->getFloorX(), $p->getFloorY(), $p->getFloorZ());
        }
        $this->factions->state()->registerSubclaim(FactionManager::uuid($player), $p->getWorld()->getFolderName(),
            $p->getFloorX(), $p->getFloorY(), $p->getFloorZ(), time());
        $this->factions->flush();
    }

    private function record(Position $p) : ?array{
        $world = $p->getWorld();
        if(!$world->isChunkLoaded($p->getFloorX() >> 4, $p->getFloorZ() >> 4)){return null;}
        $record = $this->factions->state()->subclaimAt($world->getFolderName(), $p->getFloorX(), $p->getFloorY(), $p->getFloorZ());
        if($record === null){return null;}
        $tile = $world->getTile($p);
        if(!$tile instanceof Sign || $tile->getText()->getLine(0) !== self::HEADER || $tile->getText()->getLine(1) !== $record["ownerName"]){return null;}
        return $record;
    }

    public function canEditSign(?Player $player, Position $p) : bool{
        $record = $this->record($p);
        return $record === null || $this->factions->state()->canUseSubclaim(
            $player === null ? null : FactionManager::uuid($player), $record, time(), true);
    }

    public function canAccess(?Player $player, Position $p) : bool{
        $tile = $p->getWorld()->getTile($p);
        if($tile instanceof Sign){return $this->canEditSign($player, $p);}
        $actor = $player === null ? null : FactionManager::uuid($player);
        foreach($this->chestLocks($p) as $record){
            if(!$this->factions->state()->canUseSubclaim($actor, $record, time())){return false;}
        }
        return true;
    }

    private function chestLocks(Position $p) : array{
        $tile = $p->getWorld()->getTile($p);
        if(!$tile instanceof Chest){return [];}
        $chests = [$tile];
        if(($pair = $tile->getPair()) !== null){$chests[] = $pair;}
        $locks = [];
        foreach($chests as $chest){
            $pos = $chest->getPosition();
            foreach([[0, -1], [0, 1], [-1, 0], [1, 0]] as [$dx, $dz]){
                $sign = new Position($pos->getFloorX() + $dx, $pos->getFloorY(), $pos->getFloorZ() + $dz, $pos->getWorld());
                $record = $this->record($sign);
                if($record !== null){$locks[FactionState::subclaimKey($record["world"], $record["x"], $record["y"], $record["z"])] = $record;}
            }
        }
        return array_values($locks);
    }

    /** Find signs which would fall when this support is removed. */
    private function supportedSigns(Position $p) : array{
        $world = $p->getWorld();
        $result = [];
        foreach([[0, -1, 0], [0, 1, 0], [-1, 0, 0], [1, 0, 0], [0, 0, -1], [0, 0, 1]] as [$dx, $dy, $dz]){
            $x = $p->getFloorX() + $dx; $y = $p->getFloorY() + $dy; $z = $p->getFloorZ() + $dz;
            if(!$world->isInWorld($x, $y, $z) || !$world->isChunkLoaded($x >> 4, $z >> 4)){continue;}
            $block = $world->getBlockAt($x, $y, $z);
            if(!$block instanceof BaseSign){continue;}
            $face = match(true){
                $block instanceof FloorSign => Facing::DOWN,
                $block instanceof WallSign => Facing::opposite($block->getFacing()),
                $block instanceof WallHangingSign => Facing::rotateY($block->getFacing(), clockwise: true),
                default => Facing::UP
            };
            $support = $block->getSide($face)->getPosition();
            if($support->getFloorX() === $p->getFloorX() && $support->getFloorY() === $p->getFloorY() && $support->getFloorZ() === $p->getFloorZ()){
                $result[] = $block->getPosition();
            }
        }
        return $result;
    }

    public function canModify(?Player $player, Position $p) : bool{
        if(!$this->canAccess($player, $p)){return false;}
        // Vital permits a leader/co-leader to break the chest, even if a sign is attached to it.
        if($p->getWorld()->getTile($p) instanceof Chest){return true;}
        foreach($this->supportedSigns($p) as $sign){
            if(!$this->canEditSign($player, $sign)){return false;}
        }
        return true;
    }

    public function removeAt(Position $p) : void{
        $this->factions->state()->removeSubclaim($p->getWorld()->getFolderName(), $p->getFloorX(), $p->getFloorY(), $p->getFloorZ());
        $this->factions->flush();
    }

    public function broken(Position $p) : void{
        foreach($this->supportedSigns($p) as $sign){$this->removeAt($sign);}
        $this->removeAt($p);
    }
}
