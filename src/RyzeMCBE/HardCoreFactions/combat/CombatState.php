<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\combat;

use InvalidArgumentException;
use RuntimeException;

/** Online-only PvP time; combat deadlines keep running while disconnected. */
final class CombatState{
    private array $sessions = [];
    private bool $dirty = false;

    public function configure(int $pvpSeconds,int $tagSeconds) : void{$this->pvpSeconds=$pvpSeconds; $this->tagSeconds=$tagSeconds;}
    public function __construct(private array $records = [], private int $pvpSeconds = 3600, private int $tagSeconds = 25){
        if($pvpSeconds < 1 || $tagSeconds < 1){throw new InvalidArgumentException("Duraciones de combate invalidas.");}
        foreach($records as $record){
            if(!is_array($record) || !is_int($record["pvpRemaining"] ?? null) || $record["pvpRemaining"] < 0 ||
                !is_int($record["tagUntil"] ?? null) || $record["tagUntil"] < 0){
                throw new RuntimeException("Registro de combate SQL invalido.");
            }
        }
    }

    public function connect(string $uuid, bool $firstJoin, int $now, bool $safe) : void{
        if(!isset($this->records[$uuid])){
            $this->records[$uuid] = ["pvpRemaining" => $firstJoin ? $this->pvpSeconds : 0, "tagUntil" => 0];
            $this->dirty = true;
        }
        if(isset($this->sessions[$uuid])){
            $this->advance($uuid, $now);
            $now = max($now, $this->sessions[$uuid]["at"]);
        }
        $this->sessions[$uuid] = ["at" => $now, "safe" => $safe];
        $this->expireTag($uuid, $now);
    }

    private function expireTag(string $uuid, int $now) : void{
        if(($this->records[$uuid]["tagUntil"] ?? 0) > 0 && $this->records[$uuid]["tagUntil"] <= $now){
            $this->records[$uuid]["tagUntil"] = 0;
            $this->dirty = true;
        }
    }

    private function advance(string $uuid, int $now) : void{
        if(isset($this->sessions[$uuid])){
            $session = &$this->sessions[$uuid];
            $elapsed = max(0, $now - $session["at"]);
            $session["at"] = max($session["at"], $now);
            if(!$session["safe"] && $elapsed > 0 && $this->records[$uuid]["pvpRemaining"] > 0){
                $this->records[$uuid]["pvpRemaining"] = max(0, $this->records[$uuid]["pvpRemaining"] - $elapsed);
                $this->dirty = true;
            }
        }
        $this->expireTag($uuid, $now);
    }

    /** Charge elapsed time in the previous zone, then switch its pause state. */
    public function location(string $uuid, int $now, bool $safe) : void{
        $this->advance($uuid, $now);
        if(isset($this->sessions[$uuid])){$this->sessions[$uuid]["safe"] = $safe;}
    }

    public function disconnect(string $uuid, int $now) : void{
        $this->advance($uuid, $now);
        unset($this->sessions[$uuid]);
    }

    public function pvpRemaining(string $uuid, int $now) : int{
        $this->advance($uuid, $now);
        return $this->records[$uuid]["pvpRemaining"] ?? 0;
    }

    public function tagRemaining(string $uuid, int $now) : int{
        return max(0, ($this->records[$uuid]["tagUntil"] ?? 0) - $now);
    }

    public function enablePvp(string $uuid, int $now) : bool{
        if($this->pvpRemaining($uuid, $now) === 0){return false;}
        $this->records[$uuid]["pvpRemaining"] = 0;
        $this->dirty = true;
        return true;
    }

    /** Caller validates the accepted PvP event; refresh BOTH sides every time. */
    public function tag(string $a, string $b, int $now) : void{
        if($a === $b || !isset($this->records[$a], $this->records[$b]) ||
            $this->pvpRemaining($a, $now) > 0 || $this->pvpRemaining($b, $now) > 0){return;}
        $deadline = $now > PHP_INT_MAX - $this->tagSeconds ? PHP_INT_MAX : $now + $this->tagSeconds;
        foreach([$a, $b] as $uuid){$this->records[$uuid]["tagUntil"] = $deadline;}
        $this->dirty = true;
    }

    public function death(string $uuid) : void{
        $this->records[$uuid] = ["pvpRemaining" => 0, "tagUntil" => 0];
        $this->dirty = true;
    }

    public function respawn(string $uuid, int $now, bool $safe) : void{
        $this->records[$uuid] = ["pvpRemaining" => $this->pvpSeconds, "tagUntil" => 0];
        $this->sessions[$uuid] = ["at" => $now, "safe" => $safe];
        $this->dirty = true;
    }

    public function snapshot() : array{return $this->records;}
    public function consumeDirty() : bool{$dirty = $this->dirty; $this->dirty = false; return $dirty;}
}
