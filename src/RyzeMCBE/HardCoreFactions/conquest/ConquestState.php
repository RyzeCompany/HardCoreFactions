<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\conquest;

use DomainException;
use RuntimeException;

/** Pure event rules. Event scores are independent of faction ranking points. */
final class ConquestState{
    public const ZONES = ["red", "blue", "green", "yellow"];
    private ?array $active;

    public static function rules(array $settings) : array{
        $rules = array_replace(["capture-seconds" => 30, "points-per-capture" => 1, "points-to-win" => 250,
            "death-penalty" => 20, "winner-faction-points" => 0, "winner-crate" => "", "winner-keys" => 0], $settings);
        foreach(["capture-seconds" => [1, 86400], "points-per-capture" => [1, 1000], "points-to-win" => [1, 1000000],
            "death-penalty" => [0, 1000000], "winner-faction-points" => [0, 1000000], "winner-keys" => [0, 64]] as $key => [$min, $max]){
            if(!is_int($rules[$key]) || $rules[$key] < $min || $rules[$key] > $max){throw new RuntimeException("Conquest: valor invalido en " . $key);}
        }
        if(!is_string($rules["winner-crate"]) || strlen($rules["winner-crate"]) > 64 ||
            preg_match('/[\x00\r\n]/', $rules["winner-crate"]) === 1){throw new RuntimeException("Conquest: winner-crate invalido.");}
        $rules["winner-crate"] = trim($rules["winner-crate"]);
        if(($rules["winner-crate"] === "") !== ($rules["winner-keys"] === 0)){
            throw new RuntimeException("Conquest: configura winner-crate y winner-keys juntos.");
        }
        return $rules;
    }

    public function __construct(?array $active = null){
        $this->active = $active;
        if($active === null){return;}
        if(!is_string($active["arena"] ?? null) || $active["arena"] === "" || !is_string($active["run"] ?? null) ||
            !is_array($active["rules"] ?? null) || !is_array($active["captures"] ?? null) || !is_array($active["scores"] ?? null) || !is_array($active["prizes"] ?? [])){
            throw new RuntimeException("Evento Conquest SQL invalido.");
        }
        self::rules($active["rules"]);
        foreach($active["prizes"] ?? [] as $prize){if(!is_string($prize)){throw new RuntimeException("Premio Conquest SQL invalido.");}}
        foreach(self::ZONES as $zone){
            if(!array_key_exists($zone, $active["captures"])){throw new RuntimeException("Falta zona de Conquest en SQL.");}
            $capture = $active["captures"][$zone];
            if($capture !== null && (!is_array($capture) || !is_string($capture["player"] ?? null) ||
                !is_string($capture["team"] ?? null) || !is_string($capture["token"] ?? null) || !is_int($capture["since"] ?? null))){
                throw new RuntimeException("Captura Conquest SQL invalida.");
            }
        }
        foreach($active["scores"] as $id => $score){
            if(!is_string($id) || !is_array($score) || !is_string($score["token"] ?? null) || !is_string($score["name"] ?? null) ||
                !is_int($score["points"] ?? null) || $score["points"] < 0 || $score["points"] > $active["rules"]["points-to-win"]){
                throw new RuntimeException("Puntuacion Conquest SQL invalida.");
            }
        }
    }

    public function active() : ?array{return $this->active;}
    public function start(string $arena, array $rules, array $prizes = []) : void{
        if($this->active !== null){throw new DomainException("conquest_already_running");}
        $this->active = ["arena" => $arena, "run" => bin2hex(random_bytes(16)), "rules" => self::rules($rules),
            "captures" => array_fill_keys(self::ZONES, null), "scores" => [], "prizes" => $prizes];
    }
    public function stop() : void{$this->active = null;}
    public function resetCaptures() : void{
        if($this->active !== null){$this->active["captures"] = array_fill_keys(self::ZONES, null);}
    }
    public function release(string $uuid) : bool{
        if($this->active === null){return false;}
        $changed = false;
        foreach(self::ZONES as $zone){
            if(($this->active["captures"][$zone]["player"] ?? null) === $uuid){$this->active["captures"][$zone] = null; $changed = true;}
        }
        return $changed;
    }
    /** Carry active captures and points to the renamed faction ID. */
    public function renameTeam(string $oldId, string $newId, string $newName) : void{
        if($this->active === null){return;}
        if(array_key_exists($oldId, $this->active["scores"])){
            $score = $this->active["scores"][$oldId];
            $score["name"] = $newName;
            if($oldId !== $newId){unset($this->active["scores"][$oldId]);}
            $this->active["scores"][$newId] = $score;
        }
        foreach(self::ZONES as $zone){
            if(($this->active["captures"][$zone]["team"] ?? null) === $oldId){
                $this->active["captures"][$zone]["team"] = $newId;
            }
        }
    }

    public function remaining(string $zone, int $now) : int{
        if($this->active === null){return 0;}
        $capture = $this->active["captures"][$zone] ?? null;
        $seconds = $this->active["rules"]["capture-seconds"];
        return $capture === null ? $seconds : max(0, $seconds - max(0, $now - $capture["since"]));
    }
    public function penalize(string $team, string $token) : int{
        if($this->active === null || ($this->active["scores"][$team]["token"] ?? null) !== $token){return 0;}
        $loss = min($this->active["scores"][$team]["points"], $this->active["rules"]["death-penalty"]);
        $this->active["scores"][$team]["points"] -= $loss;
        return $loss;
    }

    /** Reconcile persistent team identities, including disband/recreate between ticks. */
    public function reconcile(array $teams) : void{
        if($this->active === null){return;}
        foreach($this->active["scores"] as $id => $score){
            if(($teams[$id]["token"] ?? null) !== $score["token"]){unset($this->active["scores"][$id]);}
        }
        foreach(self::ZONES as $zone){
            $capture = $this->active["captures"][$zone];
            if($capture !== null && ($teams[$capture["team"]]["token"] ?? null) !== $capture["token"]){$this->active["captures"][$zone] = null;}
        }
    }

    /** First eligible player keeps a zone until knocked off, just like this core's KOTH. */
    public function step(array $eligible, array $teams, int $now) : array{
        if($this->active === null){return [];}
        $this->reconcile($teams);
        $changes = []; $awards = [];
        foreach(self::ZONES as $zone){
            $players = array_filter($eligible[$zone] ?? [], static fn(string $id) : bool => isset($teams[$id]));
            $old = $this->active["captures"][$zone];
            if($old === null || ($players[$old["player"]] ?? null) !== $old["team"]){
                $uuid = array_key_first($players);
                $capture = $uuid === null ? null : ["player" => $uuid, "team" => $players[$uuid],
                    "token" => $teams[$players[$uuid]]["token"], "since" => $now];
                $this->active["captures"][$zone] = $capture;
                if($capture !== null){$changes[$zone] = $capture;}
            }
            $capture = $this->active["captures"][$zone];
            if($capture === null){continue;}
            $team = $capture["team"];
            $this->active["scores"][$team] ??= ["token" => $teams[$team]["token"], "name" => $teams[$team]["name"], "points" => 0];
            if($this->remaining($zone, $now) > 0){continue;}
            // One observed interval per step; a delayed tick never grants offline/catch-up points.
            $this->active["scores"][$team]["points"] = min($this->active["rules"]["points-to-win"],
                $this->active["scores"][$team]["points"] + $this->active["rules"]["points-per-capture"]);
            $this->active["captures"][$zone]["since"] = $now;
            $awards[$zone] = $team;
            if($this->active["scores"][$team]["points"] >= $this->active["rules"]["points-to-win"]){
                $result = $this->active + ["winner" => $team, "finished" => $now];
                $this->active = null;
                return ["winner" => $result];
            }
        }
        return ["changes" => $changes, "awards" => $awards];
    }
}
