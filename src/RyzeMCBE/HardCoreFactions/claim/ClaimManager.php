<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\claim;

use DomainException;
use pocketmine\item\Item;
use pocketmine\item\VanillaItems;
use pocketmine\math\Vector3;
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
    private array $maps = [];
    private ClientMarkers $markers;

    public function applyConfiguration(array $settings) : void{$this->endWorld=$settings["end-world"]; $this->spreadWater=$settings["spread-water"];}
    public function __construct(private FactionManager $factions, private Server $server,
        private Messages $messages, private string $endWorld = "End", private bool $spreadWater = true){$this->markers = new ClientMarkers();}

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

    /** Live selection and map references must survive the name change. */
    public function renameFaction(string $oldId, string $newId) : void{
        if($oldId === $newId){return;}
        foreach($this->sessions as &$session){
            if(($session["faction"] ?? null) === $oldId){$session["faction"] = $newId;}
        }
        unset($session);
        foreach($this->maps as &$map){
            if(($map["faction"] ?? null) === $oldId){$map["faction"] = $newId;}
        }
        unset($map);
    }

    public function active(Player $player) : bool{
        return isset($this->sessions[FactionManager::uuid($player)]);
    }

    public function start(Player $player, bool $administrative = false, string $purpose = "claim") : void{
        if($this->active($player)){throw new DomainException("sender_is_alredy_claiming");}
        $event = in_array($purpose, ["koth", "conquest"], true);
        if($event && (!$administrative || !$this->server->isOp($player->getName()))){throw new DomainException("You have not permissions to use this command");}
        if($administrative && !$event && !$player->hasPermission("faction.command.use")){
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
            "purpose" => $purpose, "faction" => $faction, "world" => $player->getWorld(), "points" => []];
        $player->sendMessage($this->messages->get("faction_claim_zone_help"));
    }

    private function validateSession(Player $player) : array{
        $session = $this->sessions[FactionManager::uuid($player)] ?? null;
        if($session === null){throw new DomainException("Primero inicia la seleccion de un claim.");}
        if($session["world"] !== $player->getWorld()){
            $this->clear($player);
            throw new DomainException("La seleccion debe permanecer en el mismo mundo.");
        }
        if(in_array($session["purpose"] ?? "claim", ["koth", "conquest"], true)){
            if(!$this->server->isOp($player->getName())){throw new DomainException("You have not permissions to use this command");}
        }elseif($session["administrative"]){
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
        if(!in_array($session["purpose"] ?? "claim", ["koth", "conquest"], true) && !$this->isGod($player) && ClaimGeometry::nearOrigin($point["x"], $point["y"], $point["z"])){throw new DomainException("faction_small_distance_of_spawn");}
        if($corner === 1 && isset($session["points"][1])){return;}
        if($corner === 2 && !isset($session["points"][1])){return;}
        $id = FactionManager::uuid($player);
        $this->restoreMarkers($player);
        $this->sessions[$id]["points"][$corner] = $point;
        $player->sendMessage($this->messages->get($corner === 1 ? "faction_location_zone_first" : "faction_location_zone_second",
            ["positionX" => $point["x"], "positionZ" => $point["z"]]));
        if($corner === 2){
            $points = $this->sessions[$id]["points"];
            if(($session["purpose"] ?? "claim") === "koth"){
                $player->sendMessage("§e/koth create <nombre>");
            }elseif(($session["purpose"] ?? "claim") === "conquest"){
                $player->sendMessage($this->messages->get("conquest_confirm_selection"));
            }elseif($session["administrative"]){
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
        if(($session["purpose"] ?? "claim") === "koth"){throw new DomainException("Confirma con /koth create <nombre>.");}
        if(($session["purpose"] ?? "claim") === "conquest"){throw new DomainException("conquest_confirm_selection");}
        if(!$session["administrative"]){throw new DomainException("Usa /opclaim para seleccionar una zona administrativa.");}
        $this->requirePoints($session);
        $this->factions->state()->administrativeClaim($name, $session["points"][1], $session["points"][2], $this->isGod($player));
        $this->factions->flush();
        $this->finishSelection($player);
        $player->sendMessage($this->messages->get("faction_zone_accept"));
    }

    private function requirePoints(array $session) : void{
        if(!isset($session["points"][1], $session["points"][2])){throw new DomainException("faction_zone_not_select_position");}
    }

    public function finishKoth(Player $player) : array{
        return $this->finishEventSelection($player, "koth");
    }

    public function eventPoints(Player $player, string $purpose) : array{
        $session = $this->validateSession($player);
        if(!in_array($purpose, ["koth", "conquest"], true) || ($session["purpose"] ?? "claim") !== $purpose){
            throw new DomainException($purpose === "conquest" ? "conquest_wrong_selection" : "Primero usa /koth create para seleccionar.");
        }
        $this->requirePoints($session);
        return $session["points"];
    }

    public function finishEventSelection(Player $player, string $purpose) : array{
        $points = $this->eventPoints($player, $purpose);
        $this->finishSelection($player);
        return $points;
    }

    public function chat(Player $player, string $text) : bool{
        if(!$this->active($player) || !in_array($text, ["accept", "cancel"], true)){return false;}
        try{
            if($text === "cancel"){
                $this->finishSelection($player);
                $player->sendMessage($this->messages->get("faction_zone_cancel"));
            }else{
                $session = $this->validateSession($player);
                $this->requirePoints($session);
                if(($session["purpose"] ?? "claim") === "koth"){throw new DomainException("Confirma con /koth create <nombre>.");}
                if(($session["purpose"] ?? "claim") === "conquest"){throw new DomainException("conquest_confirm_selection");}
                if($session["administrative"]){throw new DomainException("Confirma con /opclaim <nombre>.");}
                $this->factions->state()->claim(FactionManager::uuid($player), $session["points"][1], $session["points"][2], $this->isGod($player));
                $this->factions->flush();
                $this->finishSelection($player);
                $player->sendMessage($this->messages->get("faction_zone_accept"));
            }
        }catch(DomainException $e){$player->sendMessage($this->messages->get($e->getMessage()));}
        return true;
    }

    private function showMarkers(Player $player) : void{
        $session = $this->sessions[FactionManager::uuid($player)];
        $positions = [];
        foreach($session["points"] as $point){
            for($y = $point["y"] + 1; $y < min($point["y"] + 21, $session["world"]->getMaxY()); ++$y){
                $positions[] = new Vector3($point["x"], $y, $point["z"]);
            }
        }
        $this->markers->set($player, "selection", $session["world"], $positions);
    }

    private function restoreMarkers(Player $player) : void{
        $this->markers->hide($player, "selection");
    }

    public function toggleMap(Player $player) : void{
        $uuid = FactionManager::uuid($player);
        if(isset($this->maps[$uuid])){
            $this->hideMap($player);
            $player->sendMessage($this->messages->get("sender_hide_zone"));
            return;
        }
        $id = $this->factions->state()->getFactionId($uuid);
        if($id === null){throw new DomainException("sender_not_in_faction");}
        $claim = $this->factions->state()->claimFor($id);
        if($claim === null){throw new DomainException("faction_zone_not_exists");}
        $world = $player->getWorld();
        if($claim["world"] !== $world->getFolderName()){throw new DomainException("Debes estar en el mundo del claim para visualizarlo.");}
        $points = array_map(static fn(array $p) : Vector3 => new Vector3(...$p),
            MapGeometry::pillars($claim, $player->getPosition()->getFloorY(), $world->getMinY(), $world->getMaxY()));
        $this->maps[$uuid] = ["faction" => $id, "claim" => $claim];
        $this->markers->set($player, "map", $world, $points);
        $player->sendMessage($this->messages->get("sender_see_zone"));
    }

    private function hideMap(Player $player) : void{
        unset($this->maps[FactionManager::uuid($player)]);
        $this->markers->hide($player, "map");
    }

    public function reconcileMap(Player $player) : void{
        $uuid = FactionManager::uuid($player);
        $map = $this->maps[$uuid] ?? null;
        if($map === null){return;}
        $id = $this->factions->state()->getFactionId($uuid);
        if($id !== $map["faction"] || $this->factions->state()->claimFor($id) !== $map["claim"] ||
            $player->getWorld()->getFolderName() !== $map["claim"]["world"]){$this->hideMap($player);}
    }

    public function reconcileMaps() : void{
        foreach($this->server->getOnlinePlayers() as $player){$this->reconcileMap($player);}
    }

    public function markers() : ClientMarkers{return $this->markers;}
    public function resendMarkers(Player $player, int $chunkX, int $chunkZ) : void{
        $this->reconcileMap($player);
        $this->markers->resendChunk($player, $chunkX, $chunkZ);
    }

    private function removeTools(Player $player) : void{
        foreach($player->getInventory()->getContents() as $slot => $item){
            if(self::isTool($item)){$player->getInventory()->setItem($slot, VanillaItems::AIR());}
        }
        if(self::isTool($player->getCursorInventory()->getItem(0))){$player->getCursorInventory()->setItem(0, VanillaItems::AIR());}
        if(self::isTool($player->getOffHandInventory()->getItem(0))){$player->getOffHandInventory()->setItem(0, VanillaItems::AIR());}
    }

    private function finishSelection(Player $player) : void{
        $this->markers->hide($player, "selection");
        unset($this->sessions[FactionManager::uuid($player)]);
        $this->removeTools($player);
    }

    public function clear(Player $player, bool $logout = false) : void{
        $id = FactionManager::uuid($player);
        $this->finishSelection($player);
        $this->hideMap($player);
        if($logout){unset($this->god[$id], $this->lastDenial[$id]);}
    }

    private ?\Closure $staffBuilder=null;
    public function setStaffBuilder(\Closure $builder) : void{$this->staffBuilder=$builder;}
    public function canBuild(?Player $player, Position $p) : bool{
        if($player!==null&&$this->staffBuilder!==null&&($this->staffBuilder)($player)){return true;}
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

    /** Display territory uses the same claim precedence and warzone as protection. */
    public function territoryAt(Position $p) : array{
        $world = $p->getWorld()->getFolderName();
        $region = $this->factions->state()->regionAt($world, $p->getFloorX(), $p->getFloorZ());
        if($region !== null){return ["world" => $world, "id" => $region["id"], "name" => $region["name"], "type" => $region["type"]];}
        $warzone = ClaimGeometry::nearOrigin($p->getFloorX(), $p->getFloorY(), $p->getFloorZ(), 100);
        return ["world" => $world, "id" => $warzone ? "@warzone" : "@wilderness", "name" => $warzone ? "Warzone" : "Wilderness", "type" => $warzone ? "warzone" : "wilderness"];
    }

    public function allowsSpread(Position $p) : bool{
        $r = $this->factions->state()->regionAt($p->getWorld()->getFolderName(), $p->getFloorX(), $p->getFloorZ());
        return $this->spreadWater && ($r === null || $r["type"] === "faction");
    }
}
