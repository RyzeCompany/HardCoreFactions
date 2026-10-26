<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\koth;

use DomainException;

final class KothState{
    public function __construct(private ?array $active = null){
        if($active !== null && (!is_string($active["arena"] ?? null) || ($active["duration"] ?? 0) < 1)){
            throw new \RuntimeException("Evento KOTH SQL invalido.");
        }
    }
    public function active() : ?array{return $this->active;}
    public function start(string $arena, int $duration) : void{
        if($this->active !== null){throw new DomainException("koth_alredy_enable");}
        if($duration < 1){throw new DomainException("Duracion de KOTH invalida.");}
        $this->active = ["arena" => $arena, "duration" => $duration, "capturer" => null, "since" => 0];
    }
    public function stop() : void{$this->active = null;}
    public function resetCapture() : void{if($this->active !== null){$this->active["capturer"] = null; $this->active["since"] = 0;}}
    public function remaining(int $now) : int{
        if($this->active === null){return 0;}
        return $this->active["capturer"] === null ? $this->active["duration"] :
            max(0, $this->active["duration"] - max(0, $now - $this->active["since"]));
    }
    /** First eligible player holds the hill; opponents do not pause their timer. */
    public function step(array $eligible, int $now) : array{
        if($this->active === null){return [];}
        $old = $this->active["capturer"];
        if($old === null || !in_array($old, $eligible, true)){
            $this->active["capturer"] = $eligible[0] ?? null;
            $this->active["since"] = $this->active["capturer"] === null ? 0 : $now;
        }
        if($this->active["capturer"] !== null && $this->remaining($now) === 0){
            $winner = $this->active["capturer"]; $this->active = null; return ["winner" => $winner];
        }
        return $old !== $this->active["capturer"] && $this->active["capturer"] !== null ? ["capturer" => $this->active["capturer"]] : [];
    }
}
