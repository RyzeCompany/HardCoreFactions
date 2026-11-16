<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\storage;

use Closure;
use RuntimeException;
use Throwable;

/**
 * Cached entities backed by SQLite. Each entity has its own keyed SQL row.
 * A single in-flight transaction plus a pending state prevents old writes
 * from replacing newer ones. Acknowledgement advances only after COMMIT.
 */
final class StateStore{
    private const COLLECTIONS = ["factions", "users", "invites", "ranks", "profiles", "name-index", "system-claims", "subclaims", "combat", "loggers",
        "deliveries", "prizes-playtime", "kits", "kit-cooldowns", "kit-claim-times", "kit-categories", "kit-menus", "catalogue-state", "partner-packages", "crates", "reclaims", "reclaim-cooldowns", "koths", "conquests", "events", "stats", "holograms", "shops", "airdrop-loot", "airdrops", "top-npcs", "top-skins", "preferences", "staff-sessions", "shop-catalogue", "enchant-shop-npc", "prefixes", "prefix-npc"];
    private array $data = [];
    private array $committed = [];
    private array $dirtyCollections = [];
    private bool $ready = false;
    private bool $writing = false;
    private bool $failed = false;
    private bool $closing = false;
    private bool $closed = false;
    private Closure $onError;
    private int $revision = 0;
    private int $committedRevision = 0;
    private array $commitCallbacks = [];

    public function __construct(private SqlExecutor $sql, callable $onError){
        $this->onError = Closure::fromCallable($onError);
    }

    public function open(callable $onReady) : void{
        $error = $this->fail(...);
        $this->sql->generic("hcf.init", function() use ($onReady, $error) : void{
            $this->sql->select("hcf.version", function(array $rows) use ($onReady, $error) : void{
                if(count($rows) !== 1 || (int) $rows[0]["schema_version"] !== 1){
                    $this->fail(new RuntimeException("Version de base de datos incompatible."));
                    return;
                }
                $this->sql->select("hcf.load", function(array $rows) use ($onReady) : void{
                    try{
                        $loaded = [];
                        foreach($rows as $row){
                            $scope = (string) $row["collection"];
                            self::checkCollection($scope);
                            $record = json_decode(
                                (string) $row["payload"], true, 512, JSON_THROW_ON_ERROR);
                            if((string) $row["record_id"] === "" ||
                                ($scope === "name-index" ? !is_string($record) : !is_array($record))){
                                throw new RuntimeException("Registro SQL invalido en " . $scope);
                            }
                            $loaded[$scope][(string) $row["record_id"]] = $record;
                        }
                        $this->data = $this->committed = $loaded;
                        $this->ready = true;
                    }catch(Throwable $e){
                        $this->fail($e);
                        return;
                    }
                    if(!$this->closing){
                        $onReady();
                    }
                }, $error);
            }, $error);
        }, $error);
    }

    public function isReady() : bool{
        return $this->ready && !$this->failed && !$this->closed;
    }

    private static function checkCollection(string $scope) : void{
        if(!in_array($scope, self::COLLECTIONS, true)){
            throw new RuntimeException("Coleccion desconocida: " . $scope);
        }
    }

    public function collection(string $scope) : array{
        self::checkCollection($scope);
        if(!$this->isReady()){
            throw new RuntimeException("La base de datos no esta disponible.");
        }
        return $this->data[$scope] ?? [];
    }

    public function replace(string $scope, array $records) : void{
        $this->collection($scope);
        if(($this->data[$scope] ?? []) === $records){return;}
        $this->data[$scope] = $records;
        $this->dirtyCollections[$scope] = true;
        ++$this->revision;
    }

    /** Set enqueue=false when the caller must finish staging a larger transaction. */
    public function afterCommit(callable $callback, bool $enqueue = true) : void{
        if(!$this->isReady()){throw new RuntimeException("La base de datos no esta disponible.");}
        if($this->committedRevision >= $this->revision){
            try{$callback();}catch(Throwable $e){$this->fail($e);}
            return;
        }
        $this->commitCallbacks[] = [$this->revision, Closure::fromCallable($callback)];
        if($enqueue){$this->flush();}
    }

    /** Enqueue changed rows only; never wait for disk during gameplay. */
    public function flush() : void{
        if(!$this->isReady() || $this->writing){
            return;
        }
        $target = $this->data;
        $targetRevision = $this->revision;
        $dirty = $this->dirtyCollections;
        $this->dirtyCollections = [];
        $queries = ["BEGIN IMMEDIATE;"];
        $parameters = [[]];
        try{
            foreach(array_keys($dirty) as $scope){
                $before = $this->committed[$scope] ?? [];
                $after = $target[$scope] ?? [];
                foreach($after as $id => $record){
                    if(array_key_exists($id, $before) && $before[$id] === $record){
                        continue;
                    }
                    $queries[] = "INSERT INTO hcf_records (collection, record_id, payload) VALUES (:scope, :id, :payload) " .
                        "ON CONFLICT(collection, record_id) DO UPDATE SET payload = excluded.payload;";
                    $parameters[] = [":scope" => $scope, ":id" => (string) $id,
                        ":payload" => json_encode($record, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION)];
                }
                foreach($before as $id => $_){
                    if(!array_key_exists($id, $after)){
                        $queries[] = "DELETE FROM hcf_records WHERE collection = :scope AND record_id = :id;";
                        $parameters[] = [":scope" => $scope, ":id" => (string) $id];
                    }
                }
            }
        }catch(Throwable $e){
            $this->fail($e);
            return;
        }
        if(count($queries) === 1){
            $this->committedRevision = $targetRevision;
            $this->runCommittedCallbacks();
            return;
        }
        $queries[] = "COMMIT;";
        $parameters[] = [];
        $this->writing = true;
        $this->sql->batch($queries, $parameters, function() use ($target, $targetRevision) : void{
            $this->committed = $target;
            $this->committedRevision = $targetRevision;
            $this->writing = false;
            $this->runCommittedCallbacks();
            $this->flush(); // Changes made while this transaction was in flight.
        }, function(Throwable $e) : void{
            // libasynql stops at the failed statement; explicitly roll back
            // before any future work or shutdown can close this connection.
            $this->failed = true;
            $this->commitCallbacks = [];
            $this->sql->generic("hcf.rollback", function() use ($e) : void{
                $this->writing = false;
                ($this->onError)($e);
            }, function(Throwable $rollbackError) use ($e) : void{
                $this->writing = false;
                ($this->onError)(new RuntimeException($e->getMessage() . "; rollback: " . $rollbackError->getMessage(), 0, $e));
            });
        });
    }

    /** Preserve protection and pending records when SQL or native character persistence fails. */
    public function fail(Throwable $e) : void{
        $this->failed = true;
        $this->commitCallbacks = [];
        ($this->onError)($e);
    }

    private function runCommittedCallbacks() : void{
        $pending = []; $ready = [];
        foreach($this->commitCallbacks as [$revision, $callback]){
            if($revision <= $this->committedRevision){$ready[] = $callback;}else{$pending[] = [$revision, $callback];}
        }
        $this->commitCallbacks = $pending;
        foreach($ready as $callback){
            if(!$this->isReady()){break;}
            try{$callback();}catch(Throwable $e){$this->fail($e); break;}
        }
    }

    /** Drain pending changes and callbacks before stopping the dedicated worker. */
    public function close() : void{
        if($this->closed){
            return;
        }
        $this->closing = true;
        $this->flush();
        try{
            $this->sql->waitAll();
        }finally{
            $this->closed = true;
            $this->sql->close();
        }
    }
}
