<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\faction;

use DomainException;
use RyzeMCBE\HardCoreFactions\claim\ClaimGeometry;

require_once __DIR__.'/FactionPermissions.php';

/**
 * Reglas y estado de facciones independientes de RyzeMP.
 * Los UUID son la identidad persistente; los nombres son solo presentación.
 */
final class FactionState{

    /** @var array<string, array<string, mixed>> */
    private array $factions;
    /** @var array<string, array<string, string>> */
    private array $users;
    /** @var array<string, array<string, mixed>> */
    private array $invites;
    private bool $dirty = false;
    private array $systemClaims;
    private array $subclaims;
    private ?array $regionsByWorld = null;
    /** @var array<string,array<string,bool>> */
    private array $permissionDefaults = FactionPermissions::DEFAULTS;

    /**
     * @param array<string, mixed> $state
     */
    public function configure(array $settings) : void{
        $this->recoverySeconds=$settings["dtr-recovery-seconds"]; $this->deathLoss=(float)$settings["dtr-loss-on-death"];
        $this->minDtr=(float)$settings["minimum-dtr"]; $this->dtrPerMember=(float)$settings["dtr-per-member"];
        $this->maxDtr=(float)$settings["maximum-faction-dtr"]; $this->maxPlayers=$settings["maximum-faction-members"];
    }
    public function __construct(
        array $state = [],
        private int $recoverySeconds = 1800,
        private float $deathLoss = 1.0,
        private float $minDtr = -1.0,
        private float $dtrPerMember = 1.0,
        private float $maxDtr = 5.0,
        private int $maxPlayers = 8
    ){
        $this->factions = is_array($state["factions"] ?? null) ? $state["factions"] : [];
        $this->users = is_array($state["users"] ?? null) ? $state["users"] : [];
        $this->invites = is_array($state["invites"] ?? null) ? $state["invites"] : [];
        $this->systemClaims = $state["system-claims"] ?? [];
        $this->subclaims = $state["subclaims"] ?? [];
        // Nether_Spawn from earlier betas was a generic protected region.
        foreach($this->systemClaims as $id => &$region){
            if(in_array(strtolower((string) $id), ["spawn", "nether_spawn"], true) && ($region["type"] ?? null) !== "spawn"){
                $region["type"] = "spawn";
                $this->dirty = true;
            }
        }
        unset($region);
        if($recoverySeconds < 1 || $deathLoss <= 0 || $dtrPerMember <= 0 || $maxDtr <= 0 || $minDtr > 0 || $maxPlayers < 1){
            throw new DomainException("Valores DTR invalidos.");
        }
    }

    private static function id(string $name) : string{
        $value = strtolower(trim($name));
        if(preg_match('/^[a-z][a-z0-9_-]{2,15}$/D', $value) !== 1){
            throw new DomainException("Nombre de faccion invalido (3-16 letras/numeros/_/-).");
        }
        return $value;
    }

    public function observe(string $uuid, string $name) : void{
        if($uuid === "" || trim($name) === ""){
            throw new DomainException("Identidad de jugador invalida.");
        }
        $old = $this->users[$uuid] ?? null;
        if($old === null){
            $this->users[$uuid] = ["name" => $name, "faction" => ""];
            $this->dirty = true;
        }elseif(($old["name"] ?? "") !== $name){
            $this->users[$uuid]["name"] = $name;
            $this->dirty = true;
        }
    }


    /**
     * This only changes fallback rules. Per-faction overrides live within the
     * existing factions collection and survive ordinary renames/restarts.
     */
    public function configurePermissionDefaults(array $settings) : void{
        $this->permissionDefaults=FactionPermissions::defaults($settings);
    }

    public function role(string $actor) : ?string{
        $id=$this->getFactionId($actor);
        if($id===null){return null;}
        $f=$this->factions[$id];
        if($f['leader']===$actor){return 'leader';}
        return in_array($actor,$f['coLeaders']??[],true)?'captain':'guest';
    }

    /** @return array<string,bool> */
    public function rolePermissions(string $id,string $role) : array{
        if(!isset(FactionPermissions::ROLES[$role])){throw new DomainException('Rango de faccion desconocido.');}
        $f=$this->requireFaction($id);
        $defaults=$this->permissionDefaults[$role];
        if($role==='leader'){return $defaults;}
        $saved=$f['settings']['permissions'][$role]??[];
        if(!is_array($saved)){return $defaults;}
        foreach($defaults as $key=>$default){
            if(isset($saved[$key]) && is_bool($saved[$key])){$defaults[$key]=$saved[$key];}
        }
        return $defaults;
    }

    public function permitted(string $actor,string $action) : bool{
        if(!isset(FactionPermissions::ACTIONS[$action])){throw new DomainException('Permiso de faccion desconocido.');}
        $id=$this->getFactionId($actor);
        $role=$this->role($actor);
        return $id!==null && $role!==null && $this->rolePermissions($id,$role)[$action];
    }

    public function requirePermission(string $actor,string $action) : string{
        $id=$this->getFactionId($actor);
        if($id===null){throw new DomainException('sender_not_in_faction');}
        if(!$this->permitted($actor,$action)){throw new DomainException('No tienes permiso de faccion para esta accion.');}
        return $id;
    }

    public function setRankPermission(string $actor,string $role,string $action,bool $enabled) : void{
        if(!in_array($role,['guest','captain'],true) || !isset(FactionPermissions::ACTIONS[$action])){
            throw new DomainException('Rango o permiso de faccion invalido.');
        }
        $id=$this->getFactionId($actor);
        if($id===null || $this->factions[$id]['leader']!==$actor){
            throw new DomainException('Solo el Leader puede editar permisos.');
        }
        $this->factions[$id]['settings']['permissions'][$role][$action]=$enabled;
        $this->dirty=true;
    }

    /** Returns the user's *personal* choice, not the effective combat rule. */
    public function friendlyFireOptIn(string $actor) : bool{
        return $this->getFactionId($actor)!==null && ($this->users[$actor]['friendlyFire']??false)===true;
    }

    public function setFriendlyFireOptIn(string $actor,bool $enabled) : void{
        if($this->getFactionId($actor)===null){throw new DomainException('sender_not_in_faction');}
        if($enabled){$this->requirePermission($actor,'friendly-fire');}
        if(($this->users[$actor]['friendlyFire']??false)===$enabled){return;}
        $this->users[$actor]['friendlyFire']=$enabled;
        $this->dirty=true;
    }

    /** Both participants must opt in and both ranks must allow it. */
    public function canFriendlyFire(string $attacker,string $victim) : bool{
        $id=$this->getFactionId($attacker);
        return $id!==null && $attacker!==$victim && $id===$this->getFactionId($victim)
            && $this->friendlyFireOptIn($attacker) && $this->friendlyFireOptIn($victim)
            && $this->permitted($attacker,'friendly-fire') && $this->permitted($victim,'friendly-fire');
    }

    /** A rank permission cannot bypass another faction's claim or subclaims. */
    public function permittedInOwnClaim(string $actor,string $world,int $x,int $z,string $action) : bool{
        $id=$this->getFactionId($actor);
        if($id===null){return true;}
        $region=$this->regionAt($world,$x,$z);
        if(($region['type']??null)!=='faction' || ($region['id']??null)!==$id){return true;}
        return $this->permitted($actor,$action);
    }

    public function getFactionId(string $uuid) : ?string{
        $id = $this->users[$uuid]["faction"] ?? "";
        return is_string($id) && $id !== "" && isset($this->factions[$id]) ? $id : null;
    }

    public function findUuid(string $name) : ?string{
        foreach($this->users as $uuid => $record){
            if(strcasecmp((string) ($record["name"] ?? ""), $name) === 0){
                return (string) $uuid;
            }
        }
        return null;
    }

    public function getPlayerName(string $uuid) : string{
        return (string) ($this->users[$uuid]["name"] ?? $uuid);
    }

    private function requireFaction(string $id) : array{
        if(!isset($this->factions[$id])){
            throw new DomainException("La faccion no existe.");
        }
        return $this->factions[$id];
    }

    public function info(string $name, int $now) : array{
        $id = self::id($name);
        $f = $this->requireFaction($id);
        $f["id"] = $id;
        $f["dtr"] = $this->dtrAt($f, $now);
        $f["maxDtr"] = $this->maximum($f);
        $f["raidable"] = $f["dtr"] <= 0.0;
        return $f;
    }

    public function factions() : array{
        return array_keys($this->factions);
    }

    /** Stable generation for events; a new faction cannot inherit a disbanded team's score. */
    public function identity(string $id) : string{
        $this->requireFaction($id);
        if(!is_string($this->factions[$id]["identity"] ?? null)){
            $this->factions[$id]["identity"] = bin2hex(random_bytes(16)); $this->dirty = true;
        }
        return $this->factions[$id]["identity"];
    }

    private function maximum(array $f) : float{
        return min($this->maxDtr, max(1, count($f["members"] ?? [])) * $this->dtrPerMember);
    }

    public function dtrAt(array $f, int $now) : float{
        $limit = $this->maximum($f);
        $value = (float) ($f["dtr"] ?? $limit);
        $from = (int) ($f["recoveryFrom"] ?? 0);
        $to = (int) ($f["recoveryTo"] ?? 0);
        if($to > $from && $to > 0){
            if($now >= $to){
                return $limit;
            }
            if($now > $from){
                $ratio = min(1.0, ($now - $from) / ($to - $from));
                $value += ($limit - $value) * $ratio;
            }
        }
        return max($this->minDtr, min($limit, $value));
    }

    private function beginRecovery(array &$f, float $dtr, int $now, bool $forceRestart) : void{
        $end = (int) ($f["recoveryTo"] ?? 0);
        if($forceRestart || $end <= $now){
            $end = $now + $this->recoverySeconds;
        }
        $f["dtr"] = max($this->minDtr, min($this->maximum($f), $dtr));
        $f["recoveryFrom"] = $now;
        $f["recoveryTo"] = $end;
    }

    public function create(string $uuid, string $name, int $now) : string{
        if($this->getFactionId($uuid) !== null){
            throw new DomainException("Ya tienes una faccion.");
        }
        $id = self::id($name);
        if(isset($this->factions[$id]) || isset($this->systemClaims[$id])){
            throw new DomainException("Ese nombre ya esta en uso.");
        }
        if(!isset($this->users[$uuid])){
            throw new DomainException("Jugador no registrado.");
        }
        $this->factions[$id] = [
            "name" => trim($name),
            "identity" => bin2hex(random_bytes(16)),
            "leader" => $uuid,
            "coLeaders" => [],
            "members" => [$uuid],
            "dtr" => $this->dtrPerMember,
            "recoveryFrom" => 0,
            "recoveryTo" => 0,
            "balance" => 200,
            "claim" => null
        ];
        $this->users[$uuid]["faction"] = $id;
        $this->users[$uuid]["friendlyFire"] = false;
        $this->dirty = true;
        return $id;
    }

    /**
     * Rename the display name and rekey every persistent faction reference.
     * Identity, claims, balance, DTR, members and other faction data are kept.
     * @return array{oldId:string,id:string,oldName:string,name:string}
     */
    public function rename(string $actor, string $newName) : array{
        $oldId = $this->managementFaction($actor);
        $newId = self::id($newName);
        if($oldId !== $newId && (isset($this->factions[$newId]) || isset($this->systemClaims[$newId]))){
            throw new DomainException("Ese nombre ya esta en uso.");
        }
        $oldName = (string) $this->factions[$oldId]["name"];
        $name = trim($newName);
        if($oldId !== $newId){
            $rekeyed = [];
            foreach($this->factions as $id => $faction){$rekeyed[$id === $oldId ? $newId : $id] = $faction;}
            $this->factions = $rekeyed;
            foreach($this->users as &$user){
                if(($user["faction"] ?? null) === $oldId){$user["faction"] = $newId;}
            }
            unset($user);
            foreach($this->invites as &$pending){
                if(array_key_exists($oldId, $pending)){
                    $pending[$newId] = $pending[$oldId];
                    unset($pending[$oldId]);
                }
            }
            unset($pending);
            foreach($this->subclaims as &$subclaim){
                if(($subclaim["faction"] ?? null) === $oldId){$subclaim["faction"] = $newId;}
            }
            unset($subclaim);
            $this->regionsByWorld = null;
        }
        if($oldId !== $newId || $oldName !== $name){
            $this->factions[$newId]["name"] = $name;
            $this->dirty = true;
        }
        return ["oldId" => $oldId, "id" => $newId, "oldName" => $oldName, "name" => $name];
    }

    private function checkCoLeader(string $actor, string $id) : void{
        $f = $this->requireFaction($id);
        if(($f["leader"] ?? "") !== $actor && !in_array($actor, $f["coLeaders"] ?? [], true)){
            throw new DomainException("sender_not_is_leader");
        }
    }

    public function invite(string $actor, string $target, int $now) : void{
        $id = $this->getFactionId($actor);
        if($id === null){throw new DomainException("No tienes faccion.");}
        $this->requirePermission($actor,'invite');
        if($this->getFactionId($target) !== null){
            throw new DomainException("Ese jugador ya pertenece a una faccion.");
        }
        if(!isset($this->users[$target])){
            throw new DomainException("Jugador no registrado.");
        }
        $this->invites[$target][$id] = $now + 600;
        $this->dirty = true;
    }

    public function join(string $uuid, string $name, int $now) : void{
        if($this->getFactionId($uuid) !== null){
            throw new DomainException("Abandona tu faccion actual primero.");
        }
        $id = self::id($name);
        $expiry = $this->invites[$uuid][$id] ?? null;
        if(!is_int($expiry) || $expiry < $now){
            throw new DomainException("No tienes invitacion vigente.");
        }
        $f = $this->requireFaction($id);
        if(count($f["members"]) >= $this->maxPlayers){throw new DomainException("La faccion alcanzo su limite de miembros.");}
        if(!isset($this->users[$uuid])){
            throw new DomainException("Jugador no registrado.");
        }
        $current = $this->dtrAt($f, $now);
        $f["members"][] = $uuid;
        $this->beginRecovery($f, $current, $now, true);
        $this->factions[$id] = $f;
        $this->users[$uuid]["faction"] = $id;
        $this->users[$uuid]["friendlyFire"] = false;
        unset($this->invites[$uuid]);
        $this->dirty = true;
    }

    /** @return string[] */
    public function pendingInvites(string $uuid, int $now) : array{
        $result = [];
        foreach($this->invites[$uuid] ?? [] as $id => $expiry){
            if(is_int($expiry) && $expiry >= $now && isset($this->factions[$id])){
                $result[] = (string) $this->factions[$id]["name"];
            }
        }
        return $result;
    }

    public function deny(string $uuid, string $name, int $now) : void{
        $id = self::id($name);
        $expiry = $this->invites[$uuid][$id] ?? null;
        if(!is_int($expiry) || $expiry < $now){
            throw new DomainException("No tienes invitacion vigente.");
        }
        unset($this->invites[$uuid][$id]);
        if($this->invites[$uuid] === []){
            unset($this->invites[$uuid]);
        }
        $this->dirty = true;
    }

    private function removeMember(string $uuid, int $now) : void{
        $id = $this->getFactionId($uuid);
        if($id === null){throw new DomainException("Ese jugador no tiene faccion.");}
        $f = $this->factions[$id];
        if($f["leader"] === $uuid){
            throw new DomainException("El lider debe transferir el liderazgo o disolver.");
        }
        $before = $this->dtrAt($f, $now);
        $f["members"] = array_values(array_filter($f["members"], static fn(string $m) : bool => $m !== $uuid));
        $f["coLeaders"] = array_values(array_filter($f["coLeaders"], static fn(string $m) : bool => $m !== $uuid));
        $this->beginRecovery($f, min($before, $this->maximum($f)), $now, true);
        $this->factions[$id] = $f;
        $this->users[$uuid]["faction"] = "";
        $this->users[$uuid]["friendlyFire"] = false;
        $this->dirty = true;
    }

    public function leave(string $uuid, int $now) : void{
        $id = $this->getFactionId($uuid);
        if($id !== null && $this->info($id, $now)["raidable"]){throw new DomainException("faction_is_raid");}
        $this->removeMember($uuid, $now);
    }

    public function kick(string $actor, string $target, int $now) : void{
        $id = $this->getFactionId($actor);
        if($id === null || $id !== $this->getFactionId($target)){
            throw new DomainException("El jugador no pertenece a tu faccion.");
        }
        $this->requirePermission($actor,'kick');
        if($actor === $target){throw new DomainException("No puedes expulsarte a ti mismo.");}
        $this->removeMember($target, $now);
    }

    public function setCoLeader(string $actor, string $target, bool $promote) : void{
        $id = $this->getFactionId($actor);
        if($id === null || $id !== $this->getFactionId($target)){
            throw new DomainException("El jugador no pertenece a tu faccion.");
        }
        $f = $this->factions[$id];
        $this->requirePermission($actor,$promote?'promote':'demote');
        if($f['leader']===$target){throw new DomainException('No puedes modificar el rango del Leader.');}
        if($actor === $target){throw new DomainException("No puedes modificar tu propio rango.");}
        $f["coLeaders"] = array_values(array_filter($f["coLeaders"], static fn(string $m) : bool => $m !== $target));
        if($promote){$f["coLeaders"][] = $target;}
        $this->factions[$id] = $f;
        $this->dirty = true;
    }

    public function disband(string $actor, ?int $now = null) : void{
        $id = $this->getFactionId($actor);
        if($id === null){throw new DomainException("No tienes faccion.");}
        $f = $this->factions[$id];
        if($f["leader"] !== $actor){throw new DomainException("Solo el lider puede disolver.");}
        if($this->info($id, $now ?? time())["raidable"]){throw new DomainException("faction_is_raid");}
        $this->deleteFaction($id, $f);
    }

    private function deleteFaction(string $id, array $f) : void{
        foreach($f["members"] as $uuid){
            if(isset($this->users[$uuid])){$this->users[$uuid]["faction"] = "";$this->users[$uuid]["friendlyFire"] = false;}
        }
        foreach($this->invites as $uuid => $invites){
            unset($this->invites[$uuid][$id]);
            if($this->invites[$uuid] === []){
                unset($this->invites[$uuid]);
            }
        }
        unset($this->factions[$id]);
        $this->removeFactionSubclaims($id);
        $this->regionsByWorld = null;
        $this->dirty = true;
    }

    public function death(string $uuid, int $now) : ?float{
        $id = $this->getFactionId($uuid);
        if($id === null){return null;}
        $f = $this->factions[$id];
        $current = $this->dtrAt($f, $now);
        $lower = max($this->minDtr, $current - $this->deathLoss);
        // Al llegar a raidable se reinicia 30 min; si no, se mantiene el plazo activo.
        $this->beginRecovery($f, $lower, $now, $lower <= 0.0 || (int) ($f["recoveryTo"] ?? 0) <= $now);
        $this->factions[$id] = $f;
        $this->dirty = true;
        return $lower;
    }

    public function addPoints(string $uuid, int $points, bool $koth = false) : void{
        $id = $this->getFactionId($uuid);
        if($id === null){return;}
        $this->factions[$id]["points"] = (int) ($this->factions[$id]["points"] ?? 0) + $points;
        if($koth){$this->factions[$id]["kothCaptures"] = (int) ($this->factions[$id]["kothCaptures"] ?? 0) + 1;}
        $this->dirty = true;
    }

    /** @return array<string, string> Faction IDs mapped to the tracking player UUID */
    public function rallyOwners() : array{
        $owners = [];
        foreach($this->factions as $id => $faction){
            $owner = $faction["rally"]["owner"] ?? null;
            if(is_string($owner) && $owner !== ""){$owners[$id] = $owner;}
        }
        return $owners;
    }

    public function updateRally(string $actor, array $position) : void{
        $id = $this->getFactionId($actor);
        if($id === null || ($this->factions[$id]["rally"]["owner"] ?? null) !== $actor){return;}
        $current = $this->factions[$id]["rally"];
        foreach(["world", "x", "y", "z"] as $key){
            if(($current[$key] ?? null) !== $position[$key]){
                $this->factions[$id]["rally"] = $position + ["owner" => $actor];
                $this->dirty = true;
                return;
            }
        }
    }

    public function setRally(string $actor, ?array $position) : string{
        $id = $this->getFactionId($actor);
        if($id === null){throw new DomainException("sender_not_in_faction");}
        if($position === null){
            if(isset($this->factions[$id]["rally"])){
                unset($this->factions[$id]["rally"]);
                $this->dirty = true;
            }
        }else{
            $rally = $position + ["owner" => $actor];
            if(($this->factions[$id]["rally"] ?? null) !== $rally){
                $this->factions[$id]["rally"] = $rally;
                $this->dirty = true;
            }
        }
        return $id;
    }
    public function setHome(string $actor, array $position) : void{
        $id = $this->managementFaction($actor);
        $region = $this->regionAt($position["world"], (int) floor($position["x"]), (int) floor($position["z"]));
        if(($region["type"] ?? null) !== "faction" || $region["id"] !== $id){throw new DomainException("player_is_not_in_your_zone");}
        $this->factions[$id]["home"] = $position;
        $this->dirty = true;
    }

    public function setDtr(string $name, float $value) : void{
        $id = self::id($name); $f = $this->requireFaction($id);
        if(!is_finite($value) || $value < $this->minDtr || $value > $this->maximum($f)){throw new DomainException("DTR fuera del intervalo permitido.");}
        $this->factions[$id]["dtr"] = $value;
        $this->factions[$id]["recoveryFrom"] = $this->factions[$id]["recoveryTo"] = 0;
        $this->dirty = true;
    }
    public function setPoints(string $name, int $points) : void{
        $id = self::id($name); $this->requireFaction($id);
        $this->factions[$id]["points"] = $points; $this->dirty = true;
    }
    public function resetDtr(bool $fill, int $now) : void{
        foreach($this->factions as &$f){
            $f["dtr"] = $fill ? $this->maximum($f) : $this->dtrAt($f, $now);
            $f["recoveryFrom"] = $f["recoveryTo"] = 0;
        }
        unset($f); $this->dirty = true;
    }
    public function forceDisband(string $name) : void{
        $id = self::id($name); $this->deleteFaction($id, $this->requireFaction($id));
    }
    public function forceLeave(string $uuid, int $now) : void{$this->removeMember($uuid, $now);}

    /** Positive integers only: decimal/exponent/overflow inputs never reach a balance. */
    public static function amount(string $input) : int{
        if(preg_match('/^[0-9]+$/D', $input) !== 1){
            throw new DomainException("not_float_number");
        }
        $normalized = ltrim($input, "0");
        $limit = (string) PHP_INT_MAX;
        if($normalized === "" || strlen($normalized) > strlen($limit) ||
            (strlen($normalized) === strlen($limit) && strcmp($normalized, $limit) > 0)){
            throw new DomainException("Indica una cantidad entera positiva valida.");
        }
        return (int) $normalized;
    }

    private static function credit(int $balance, int $amount) : int{
        if($amount < 0 || $balance > PHP_INT_MAX - $amount){
            throw new DomainException("La cantidad supera el saldo permitido.");
        }
        return $balance + $amount;
    }

    public function balance(string $uuid) : int{
        if(!isset($this->users[$uuid])){throw new DomainException("Jugador no registrado.");}
        return (int) ($this->users[$uuid]["balance"] ?? 0);
    }

    public function adjustBalance(string $uuid, int $delta) : void{
        $balance = $this->balance($uuid);
        if($delta < 0 && $balance < -$delta){throw new DomainException("player_money_not_enough");}
        $this->users[$uuid]["balance"] = $delta >= 0 ? self::credit($balance, $delta) : $balance + $delta;
        $this->dirty = true;
    }

    public function factionBalance(string $id) : int{
        return (int) ($this->requireFaction($id)["balance"] ?? 200);
    }

    public function setFactionBalance(string $name, int $amount) : void{
        $id = self::id($name);
        $this->requireFaction($id);
        if($amount < 0){throw new DomainException("El saldo no puede ser negativo.");}
        $this->factions[$id]["balance"] = $amount;
        $this->dirty = true;
    }

    public function pay(string $actor, string $target, int $amount) : void{
        if($actor === $target){throw new DomainException("No puedes pagarte a ti mismo.");}
        $from = $this->balance($actor);
        $to = $this->balance($target);
        if($amount <= 0 || $from < $amount){throw new DomainException("player_money_not_enough");}
        $newTo = self::credit($to, $amount);
        $this->users[$actor]["balance"] = $from - $amount;
        $this->users[$target]["balance"] = $newTo;
        $this->dirty = true;
    }

    public function managementFaction(string $actor) : string{
        $id = $this->getFactionId($actor);
        if($id === null){throw new DomainException("sender_not_in_faction");}
        $this->checkCoLeader($actor, $id);
        return $id;
    }

    public function deposit(string $actor, string $input) : int{
        $id = $this->requirePermission($actor,'deposit');
        $balance = $this->balance($actor);
        $amount = $input === "all" ? $balance : self::amount($input);
        if($amount <= 0 || $balance < $amount){throw new DomainException("sender_has_not_money");}
        $bank = self::credit($this->factionBalance($id), $amount);
        $this->users[$actor]["balance"] = $balance - $amount;
        $this->factions[$id]["balance"] = $bank;
        $this->dirty = true;
        return $amount;
    }

    public function withdraw(string $actor, string $input) : int{
        $id = $this->requirePermission($actor,'withdraw');
        $bank = $this->factionBalance($id);
        $amount = $input === "all" ? $bank : self::amount($input);
        if($amount <= 0 || $bank < $amount){throw new DomainException("sender_has_not_money");}
        $balance = self::credit($this->balance($actor), $amount);
        $this->factions[$id]["balance"] = $bank - $amount;
        $this->users[$actor]["balance"] = $balance;
        $this->dirty = true;
        return $amount;
    }

    public function claimFor(string $id) : ?array{
        return $this->requireFaction($id)["claim"] ?? null;
    }

    public function requireClaimableFaction(string $actor) : string{
        $id = $this->requirePermission($actor,'claim');
        if($this->claimFor($id) !== null){throw new DomainException("faction_zone_exists");}
        return $id;
    }

    private function regions() : array{
        if($this->regionsByWorld === null){
            $this->regionsByWorld = [];
            foreach($this->factions as $id => $f){
                if(($r = $f["claim"] ?? null) !== null){
                    $this->regionsByWorld[$r["world"]][] = $r + ["id" => $id, "name" => $f["name"], "type" => "faction"];
                }
            }
            foreach($this->systemClaims as $id => $r){
                $this->regionsByWorld[$r["world"]][] = $r + ["id" => $id];
            }
        }
        return $this->regionsByWorld;
    }

    public function regionAt(string $world, int $x, int $z) : ?array{
        foreach($this->regions()[$world] ?? [] as $region){
            if(ClaimGeometry::contains($region, $world, $x, $z)){return $region;}
        }
        return null;
    }

    private function checkAvailable(array $region) : void{
        foreach($this->regions()[$region["world"]] ?? [] as $other){
            // Raidable territory remains owned; it cannot be claimed over.
            if(ClaimGeometry::overlaps($region, $other)){throw new DomainException("faction_not_claim_other_zone");}
        }
    }

    public function quoteClaim(string $actor, array $a, array $b, bool $god = false) : int{
        $this->requireClaimableFaction($actor);
        $region = ClaimGeometry::rectangle($a, $b);
        $distance = ClaimGeometry::distance($a, $b);
        if(!$god){
            foreach([$a, $b] as $p){
                if(ClaimGeometry::nearOrigin($p["x"], $p["y"], $p["z"])){throw new DomainException("faction_small_distance_of_spawn");}
            }
            if($distance > 200){throw new DomainException("faction_zone_is_big");}
            if(ClaimGeometry::overlapsWarzone($region)){throw new DomainException("faction_not_claim_other_zone");}
        }
        $this->checkAvailable($region);
        if($distance > intdiv(PHP_INT_MAX, 40)){throw new DomainException("faction_zone_is_big");}
        return $distance * 40;
    }

    public function claim(string $actor, array $a, array $b, bool $god = false) : int{
        // Revalidate membership, role, overlap and cost at acceptance, not only when selecting.
        $cost = $this->quoteClaim($actor, $a, $b, $god);
        $id = $this->requirePermission($actor,'claim');
        $balance = $this->factionBalance($id);
        if($balance < $cost){throw new DomainException("faction_not_have_money_for_claim_zone");}
        $this->factions[$id]["claim"] = ClaimGeometry::rectangle($a, $b);
        $this->factions[$id]["balance"] = $balance - $cost;
        $this->regionsByWorld = null;
        $this->dirty = true;
        return $cost;
    }

    /** Administrative zones have no faction size cap; territorial checks still apply. */
    public function validateAdministrativeSelection(array $a, array $b, bool $god) : void{
        $region = ClaimGeometry::rectangle($a, $b);
        if(!$god){
            foreach([$a, $b] as $point){
                if(ClaimGeometry::nearOrigin($point["x"], $point["y"], $point["z"])){throw new DomainException("faction_small_distance_of_spawn");}
            }
            if(ClaimGeometry::overlapsWarzone($region)){throw new DomainException("faction_not_claim_other_zone");}
        }
        $this->checkAvailable($region);
    }

    public function administrativeClaim(string $name, array $a, array $b, bool $god = false) : void{
        $id = strtolower($name);
        if(preg_match('/^[a-z][a-z0-9_-]{0,31}$/D', $id) !== 1){throw new DomainException("Nombre de zona invalido.");}
        if(isset($this->systemClaims[$id]) || isset($this->factions[$id])){throw new DomainException("faction_zone_exists");}
        $region = ClaimGeometry::rectangle($a, $b);
        $this->validateAdministrativeSelection($a, $b, $god);
        $this->systemClaims[$id] = $region + ["name" => $name,
            "type" => in_array($id, ["spawn", "nether_spawn"], true) ? "spawn" : "protection"];
        $this->regionsByWorld = null;
        $this->dirty = true;
    }

    public function unclaim(string $actor, int $now) : void{
        $id = $this->managementFaction($actor);
        if($this->info($id, $now)["raidable"]){throw new DomainException("faction_is_raid");}
        if($this->claimFor($id) === null){throw new DomainException("faction_zone_not_exists");}
        $this->factions[$id]["claim"] = null;
        unset($this->factions[$id]["home"]);
        $this->removeFactionSubclaims($id);
        $this->regionsByWorld = null;
        $this->dirty = true;
    }

    public function administrativeUnclaim(string $name) : void{
        $id = strtolower($name);
        if(isset($this->systemClaims[$id])){
            unset($this->systemClaims[$id]);
        }elseif(isset($this->factions[$id]) && $this->claimFor($id) !== null){
            $this->factions[$id]["claim"] = null;
        unset($this->factions[$id]["home"]);
            $this->removeFactionSubclaims($id);
        }else{
            throw new DomainException("faction_zone_not_exists");
        }
        $this->regionsByWorld = null;
        $this->dirty = true;
    }

    public function canBuild(?string $actor, string $world, int $x, int $y, int $z, int $now,
        string $defaultWorld, string $endWorld = "End", bool $god = false) : bool{
        if($god){return true;}
        if($world === $endWorld || ($world === $defaultWorld && ClaimGeometry::nearOrigin($x, $y, $z))){return false;}
        $region = $this->regionAt($world, $x, $z);
        if($region !== null){
            if($region["type"] !== "faction"){return false;}
            return ($actor !== null && $this->getFactionId($actor) === $region["id"]) ||
                $this->info($region["id"], $now)["raidable"];
        }
        // Keep separate wilderness spheres and protect the End world.
        return !ClaimGeometry::nearOrigin($x, $y, $z, 100);
    }

    public static function subclaimKey(string $world, int $x, int $y, int $z) : string{
        return json_encode([$world, $x, $y, $z], JSON_THROW_ON_ERROR);
    }

    public function registerSubclaim(string $actor, string $world, int $x, int $y, int $z, int $now) : array{
        $old = $this->subclaimAt($world, $x, $y, $z);
        if($old !== null && !$this->canUseSubclaim($actor, $old, $now, true)){
            throw new DomainException("Solo el propietario puede editar este cartel de subclaim.");
        }
        $id = $this->getFactionId($actor);
        $region = $this->regionAt($world, $x, $z);
        if($id === null || ($region["type"] ?? null) !== "faction" || $region["id"] !== $id || $this->info($id, $now)["raidable"]){
            throw new DomainException("El subclaim debe estar dentro del claim protegido de tu faccion.");
        }
        $record = ["world" => $world, "x" => $x, "y" => $y, "z" => $z,
            "owner" => $actor, "ownerName" => $this->getPlayerName($actor), "faction" => $id];
        $this->subclaims[self::subclaimKey($world, $x, $y, $z)] = $record;
        $this->dirty = true;
        return $record;
    }

    public function subclaimAt(string $world, int $x, int $y, int $z) : ?array{
        return $this->subclaims[self::subclaimKey($world, $x, $y, $z)] ?? null;
    }

    public function removeSubclaim(string $world, int $x, int $y, int $z) : void{
        $key = self::subclaimKey($world, $x, $y, $z);
        if(isset($this->subclaims[$key])){unset($this->subclaims[$key]); $this->dirty = true;}
    }

    private function removeFactionSubclaims(string $id) : void{
        foreach($this->subclaims as $key => $record){
            if($record["faction"] === $id){unset($this->subclaims[$key]);}
        }
    }

    public function subclaimActive(array $record, int $now) : bool{
        $id = $record["faction"];
        $region = $this->regionAt($record["world"], $record["x"], $record["z"]);
        return $this->getFactionId($record["owner"]) === $id && ($region["type"] ?? null) === "faction" &&
            $region["id"] === $id && !$this->info($id, $now)["raidable"];
    }

    /** Leaders/co-leaders may use chests; only the owner may use the sign itself. */
    public function canUseSubclaim(?string $actor, array $record, int $now, bool $sign = false) : bool{
        if(!$this->subclaimActive($record, $now) || $actor === $record["owner"]){return true;}
        if($actor === null || $sign){return false;}
        $f = $this->factions[$record["faction"]];
        return $actor === $f["leader"] || in_array($actor, $f["coLeaders"], true);
    }

    /** @return array<string, mixed> */
    public function snapshot() : array{
        return ["factions" => $this->factions, "users" => $this->users, "invites" => $this->invites,
            "system-claims" => $this->systemClaims, "subclaims" => $this->subclaims];
    }

    public function consumeDirty() : bool{
        $changed = $this->dirty;
        $this->dirty = false;
        return $changed;
    }
}

