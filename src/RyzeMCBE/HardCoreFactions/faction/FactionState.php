<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\faction;

use DomainException;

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

    /**
     * @param array<string, mixed> $state
     */
    public function __construct(
        array $state = [],
        private int $recoverySeconds = 1800,
        private float $deathLoss = 1.0,
        private float $minDtr = -1.0,
        private float $dtrPerMember = 1.0,
        private float $maxDtr = 5.0
    ){
        $this->factions = is_array($state["factions"] ?? null) ? $state["factions"] : [];
        $this->users = is_array($state["users"] ?? null) ? $state["users"] : [];
        $this->invites = is_array($state["invites"] ?? null) ? $state["invites"] : [];
        if($recoverySeconds < 1 || $deathLoss <= 0 || $dtrPerMember <= 0 || $maxDtr <= 0 || $minDtr > 0){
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
        if(isset($this->factions[$id])){
            throw new DomainException("Ese nombre ya esta en uso.");
        }
        if(!isset($this->users[$uuid])){
            throw new DomainException("Jugador no registrado.");
        }
        $this->factions[$id] = [
            "name" => trim($name),
            "leader" => $uuid,
            "coLeaders" => [],
            "members" => [$uuid],
            "dtr" => $this->dtrPerMember,
            "recoveryFrom" => 0,
            "recoveryTo" => 0
        ];
        $this->users[$uuid]["faction"] = $id;
        $this->dirty = true;
        return $id;
    }

    private function checkCoLeader(string $actor, string $id) : void{
        $f = $this->requireFaction($id);
        if(($f["leader"] ?? "") !== $actor && !in_array($actor, $f["coLeaders"] ?? [], true)){
            throw new DomainException("Necesitas ser lider u co-lider.");
        }
    }

    public function invite(string $actor, string $target, int $now) : void{
        $id = $this->getFactionId($actor);
        if($id === null){throw new DomainException("No tienes faccion.");}
        $this->checkCoLeader($actor, $id);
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
        if(!isset($this->users[$uuid])){
            throw new DomainException("Jugador no registrado.");
        }
        $current = $this->dtrAt($f, $now);
        $f["members"][] = $uuid;
        $this->beginRecovery($f, $current, $now, true);
        $this->factions[$id] = $f;
        $this->users[$uuid]["faction"] = $id;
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
        $this->dirty = true;
    }

    public function leave(string $uuid, int $now) : void{
        $this->removeMember($uuid, $now);
    }

    public function kick(string $actor, string $target, int $now) : void{
        $id = $this->getFactionId($actor);
        if($id === null || $id !== $this->getFactionId($target)){
            throw new DomainException("El jugador no pertenece a tu faccion.");
        }
        $this->checkCoLeader($actor, $id);
        if($actor === $target){throw new DomainException("No puedes expulsarte a ti mismo.");}
        $this->removeMember($target, $now);
    }

    public function setCoLeader(string $actor, string $target, bool $promote) : void{
        $id = $this->getFactionId($actor);
        if($id === null || $id !== $this->getFactionId($target)){
            throw new DomainException("El jugador no pertenece a tu faccion.");
        }
        $f = $this->factions[$id];
        if($f["leader"] !== $actor){throw new DomainException("Solo el lider puede cambiar co-lideres.");}
        if($actor === $target){throw new DomainException("El lider ya tiene control completo.");}
        $f["coLeaders"] = array_values(array_filter($f["coLeaders"], static fn(string $m) : bool => $m !== $target));
        if($promote){$f["coLeaders"][] = $target;}
        $this->factions[$id] = $f;
        $this->dirty = true;
    }

    public function disband(string $actor) : void{
        $id = $this->getFactionId($actor);
        if($id === null){throw new DomainException("No tienes faccion.");}
        $f = $this->factions[$id];
        if($f["leader"] !== $actor){throw new DomainException("Solo el lider puede disolver.");}
        foreach($f["members"] as $uuid){
            if(isset($this->users[$uuid])){$this->users[$uuid]["faction"] = "";}
        }
        foreach($this->invites as $uuid => $invites){
            unset($this->invites[$uuid][$id]);
            if($this->invites[$uuid] === []){
                unset($this->invites[$uuid]);
            }
        }
        unset($this->factions[$id]);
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

    /** @return array<string, mixed> */
    public function snapshot() : array{
        return ["factions" => $this->factions, "users" => $this->users, "invites" => $this->invites];
    }

    public function consumeDirty() : bool{
        $changed = $this->dirty;
        $this->dirty = false;
        return $changed;
    }
}

