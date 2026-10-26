<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\combat;

use RuntimeException;

final class LoggerState{
    public function __construct(private array $records = []){
        foreach($records as $record){
            if(!is_array($record) || !in_array($record["status"] ?? null, ["alive", "dead", "resolved"], true) ||
                !is_string($record["token"] ?? null) || !is_array($record["position"] ?? null) ||
                !is_array($record["drops"] ?? null) || !is_numeric($record["health"] ?? null) ||
                !is_numeric($record["expires"] ?? null)){
                throw new RuntimeException("Registro de Combat Logger SQL invalido.");
            }
        }
    }

    public function get(string $uuid) : ?array{return $this->records[$uuid] ?? null;}
    public function snapshot() : array{return $this->records;}

    public function create(string $uuid, string $name, array $position, array $drops, float $now) : array{
        if(($this->records[$uuid]["status"] ?? null) === "dead"){throw new RuntimeException("Muerte de logger pendiente.");}
        return $this->records[$uuid] = ["name" => $name, "token" => bin2hex(random_bytes(16)), "status" => "alive",
            "position" => $position, "drops" => $drops, "health" => 60.0, "expires" => $now + 27.5];
    }

    public function active(string $uuid, string $token, float $now) : bool{
        $r = $this->records[$uuid] ?? null;
        return $r !== null && $r["token"] === $token && $r["status"] === "alive" && $r["expires"] > $now;
    }

    public function checkpoint(string $uuid, string $token, array $position, float $health) : void{
        $r = $this->records[$uuid] ?? null;
        if($r === null || $r["token"] !== $token || $r["status"] !== "alive"){return;}
        $this->records[$uuid]["position"] = $position;
        $this->records[$uuid]["health"] = max(0.0, min(60.0, $health));
    }

    /** A repeated death callback or an old entity cannot charge DTR twice. */
    public function die(string $uuid, string $token, float $now) : ?array{
        if(!$this->active($uuid, $token, $now)){return null;}
        $this->records[$uuid]["status"] = "dead";
        $this->records[$uuid]["health"] = 0.0;
        return $this->records[$uuid];
    }

    public function retire(string $uuid, string $token) : void{
        if(($this->records[$uuid]["token"] ?? null) !== $token || $this->records[$uuid]["status"] !== "alive"){return;}
        unset($this->records[$uuid]);
    }

    public function resolveDeath(string $uuid, string $token) : void{
        if(($this->records[$uuid]["token"] ?? null) === $token && $this->records[$uuid]["status"] === "dead"){
            $this->records[$uuid]["status"] = "resolved";
            $this->records[$uuid]["drops"] = [];
        }
    }
}
