<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\claim;

use DomainException;
use pocketmine\block\VanillaBlocks;
use pocketmine\item\Item;
use pocketmine\item\VanillaItems;
use pocketmine\math\Vector3;
use pocketmine\network\mcpe\protocol\types\BlockPosition;
use pocketmine\network\mcpe\protocol\UpdateBlockPacket;
use pocketmine\player\Player;
use pocketmine\Server;
use pocketmine\world\Position;
use RyzeMCBE\HardCoreFactions\faction\FactionManager;
use RyzeMCBE\HardCoreFactions\Messages;

/** Selection sessions and client-only markers. Persistent rules live in FactionState. */
final class ClaimManager{
    private const TOOL_TAG = "hcf.claim_tool";
    private array $sessions = [];
    private array $god = [];
    private array $lastDenial = [];

    public function __construct(private FactionManager $factions, private Server $server,
        private Messages $messages, private string $endWorld = "End", private bool $spreadWater = true){}

    public function isGod(Player $player) : bool{
        return $this->server->isOp($player->getName()) && isset($this->god[FactionManager::uuid($player)]);
    }

    public function toggleGod(Player $player) : void{
        if(!$this->server->isOp($player->getName())){throw new DomainException("You have not permissions to use this command");}
        $id = FactionManager::uuid($player);
        if(isset($this->god[$id])){
            unset($this->god[$id]);
            $player->sendMessage("§cYou just desactivated god mode!");
        }else{
            $this->god[$id] = true;
            $player->sendMessage("§aYou just activated god mode!");
        }
    }

    public static function isTool(Item $item) : bool{
        return $item->getNamedTag()->getByte(self::TOOL_TAG, 0) === 1;
    }

    public function active(Player $player) : bool{
        return isset($this->sessions[FactionManager::uuid($player)]);
    }

    public function start(Player $player, bool $administrative = false) : void{
        if($this->active($player)){throw new DomainException("sender_is_alredy_claiming");}
        if($administrative && !$player->hasPermission("faction.command.use")){
            throw new DomainException("You have not permissions to use this command");
        }
        $faction = $administrative ? null : $this->factions->state()->requireClaimableFaction(FactionManager::uuid($player));
        $this->removeTools($player);
        $tool = VanillaItems::DIAMOND_HOE()->setCustomName("§5Claim Tool")
            ->setLore(["§7Touch First Position, Touch Second Position!"]);
        $tool->setNamedTag($tool->getNamedTag()->setByte(self::TOOL_TAG, 1));
        if(!$player->getInventory()->canAddItem($tool)){throw new DomainException("Necesitas un espacio libre en el inventario.");}
        $player->getInventory()->addItem($tool);
        $this->sessions[FactionManager::uuid($player)] = ["administrative" => $administrative,
            "faction" => $faction, "world" => $player->getWorld(), "points" => [], "markers" => []];
        $player->sendMessage($this->messages->get("faction_claim_zone_help"));
    }

    private function validateSession(Player $player) : array{
        $session = $this->sessions[FactionManager::uuid($player)] ?? null;
        if($session === null){throw new DomainException("Primero inicia la seleccion de un claim.");}
        if($session["world"] !== $player->getWorld()){
            $this->clear($player);
            throw new DomainException("La seleccion debe permanecer en el mismo mundo.");
        }
        if($session["administrative"]){
            if(!$player->hasPermission("faction.command.use")){throw new DomainException("You have not permissions to use this command");}
        }elseif($session["faction"] !== $this->factions->state()->requireClaimableFaction(FactionManager::uuid($player))){
            throw new DomainException("La faccion de la seleccion ha cambiado.");
        }
        return $session;
    }

    public function select(Player $player, Position $position, int $corner) : void{
        $session = $this->validateSession($player);
        if($position->getWorld() !== $session["world"]){throw new DomainException("La seleccion debe permanecer en el mismo mundo.");}
        $point = ["world" => $position->getWorld()->getFolderName(), "x" => $position->getFloorX(),
            "y" => $position->getFloorY(), "z" => $position->getFloorZ()];
        if(!$this->isGod($player) && ClaimGeometry::nearOrigin($point["x"], $point["y"], $point["z"])){throw new DomainException("faction_small_distance_of_spawn");}
        if($corner === 1 && isset($session["points"][1])){return;}
        if($corner === 2 && !isset($session["points"][1])){return;}
        $id = FactionManager::uuid($player);
        $this->restoreMarkers($player);
        $this->sessions[$id]["points"][$corner] = $point;
        $player->sendMessage($this->messages->get($corner === 1 ? "faction_location_zone_first" : "faction_location_zone_second",
            ["positionX" => $point["x"], "positionZ" => $point["z"]]));
        if($corner === 2){
            $points = $this->sessions[$id]["points"];
            if($session["administrative"]){
                try{$this->factions->state()->validateAdministrativeSelection($points[1], $points[2], $this->isGod($player));}
                catch(DomainException $e){$this->sessions[$id]["points"] = []; throw $e;}
                $player->sendMessage("§e/opclaim <nombre>");
            }else{
                try{
                    $cost = $this->factions->state()->quoteClaim($id, $points[1], $points[2], $this->isGod($player));
                }catch(DomainException $e){
                    $this->sessions[$id]["points"] = [];
                    throw $e;
                }
                $player->sendMessage($this->messages->get("faction_zone_cost", ["claimCost" => $cost]));
            }
        }
        $this->showMarkers($player);
    }

    public function confirmAdministrative(Player $player, string $name) : void{
        $session = $this->validateSession($player);
        if(!$session["administrative"]){throw new DomainException("Usa /opclaim para seleccionar una zona administrativa.");}
        $this->requirePoints($session);
        $this->factions->state()->administrativeClaim($name, $session["points"][1], $session["points"][2], $this->isGod($player));
        $this->factions->flush();
        $this->clear($player);
        $player->sendMessage($this->messages->get("faction_zone_accept"));
    }

    private function requirePoints(array $session) : void{
        if(!isset($session["points"][1], $session["points"][2])){throw new DomainException("faction_zone_not_select_position");}
    }

    public function chat(Player $player, string $text) : bool{
        if(!$this->active($player) || !in_array($text, ["accept", "cancel"], true)){return false;}
        try{
            if($text === "cancel"){
                $this->clear($player);
                $player->sendMessage($this->messages->get("faction_zone_cancel"));
            }else{
                $session = $this->validateSession($player);
                $this->requirePoints($session);
                if($session["administrative"]){throw new DomainException("Confirma con /opclaim <nombre>.");}
                $this->factions->state()->claim(FactionManager::uuid($player), $session["points"][1], $session["points"][2], $this->isGod($player));
                $this->factions->flush();
                $this->clear($player);
                $player->sendMessage($this->messages->get("faction_zone_accept"));
            }
        }catch(DomainException $e){$player->sendMessage($this->messages->get($e->getMessage()));}
        return true;
    }

    private function showMarkers(Player $player) : void{
        $id = FactionManager::uuid($player);
        $session = $this->sessions[$id];
        $network = $player->getNetworkSession();
        $networkId = $network->getTypeConverter()->getBlockTranslator()->internalIdToNetworkId(VanillaBlocks::GLASS()->getStateId());
        $markers = [];
        foreach($session["points"] as $p){
            for($y = $p["y"] + 1; $y <= min($p["y"] + 20, $session["world"]->getMaxY() - 1); ++$y){
                $position = new Vector3($p["x"], $y, $p["z"]);
                $markers[] = $position;
                $network->sendDataPacket(UpdateBlockPacket::create(BlockPosition::fromVector3($position), $networkId,
                    UpdateBlockPacket::FLAG_NETWORK, UpdateBlockPacket::DATA_LAYER_NORMAL));
            }
        }
        $this->sessions[$id]["markers"] = $markers;
    }

    private function restoreMarkers(Player $player) : void{
        $id = FactionManager::uuid($player);
        $session = $this->sessions[$id] ?? null;
        if($session !== null && $player->isConnected() && $session["world"] === $player->getWorld()){
            $network = $player->getNetworkSession();
            foreach($session["world"]->createBlockUpdatePackets($network->getTypeConverter(), $session["markers"]) as $packet){
                $network->sendDataPacket($packet);
            }
        }
        if($session !== null){$this->sessions[$id]["markers"] = [];}
    }

    private function removeTools(Player $player) : void{
        foreach($player->getInventory()->getContents() as $slot => $item){
            if(self::isTool($item)){$player->getInventory()->setItem($slot, VanillaItems::AIR());}
        }
        if(self::isTool($player->getCursorInventory()->getItem(0))){$player->getCursorInventory()->setItem(0, VanillaItems::AIR());}
        if(self::isTool($player->getOffHandInventory()->getItem(0))){$player->getOffHandInventory()->setItem(0, VanillaItems::AIR());}
    }

    public function clear(Player $player, bool $logout = false) : void{
        $id = FactionManager::uuid($player);
        $this->restoreMarkers($player);
        unset($this->sessions[$id]);
        $this->removeTools($player);
        if($logout){unset($this->god[$id], $this->lastDenial[$id]);}
    }

    public function canBuild(?Player $player, Position $p) : bool{
        return $this->factions->state()->canBuild($player === null ? null : FactionManager::uuid($player),
            $p->getWorld()->getFolderName(), $p->getFloorX(), $p->getFloorY(), $p->getFloorZ(), time(),
            $this->server->getWorldManager()->getDefaultWorld()?->getFolderName() ?? "", $this->endWorld,
            $player !== null && $this->isGod($player));
    }

    public function deny(Player $player, Position $p) : void{
        $id = FactionManager::uuid($player);
        if(microtime(true) - ($this->lastDenial[$id] ?? 0) < 3){return;}
        $this->lastDenial[$id] = microtime(true);
        $region = $this->factions->state()->regionAt($p->getWorld()->getFolderName(), $p->getFloorX(), $p->getFloorZ());
        $player->sendMessage($this->messages->get("faction_cannot_interact", ["claimName" => $region["name"] ?? "Warzone"]));
    }

    public function isSpawn(Position $p) : bool{
        return ($this->factions->state()->regionAt($p->getWorld()->getFolderName(), $p->getFloorX(), $p->getFloorZ())["type"] ?? null) === "spawn";
    }

    public function allowsSpread(Position $p) : bool{
        $r = $this->factions->state()->regionAt($p->getWorld()->getFolderName(), $p->getFloorX(), $p->getFloorZ());
        return $this->spreadWater && ($r === null || $r["type"] === "faction");
    }
}
