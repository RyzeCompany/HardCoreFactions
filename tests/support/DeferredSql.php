<?php

declare(strict_types=1);

use RyzeMCBE\HardCoreFactions\storage\SqlExecutor;
use RyzeMCBE\HardCoreFactions\libs\libasynql\generic\GenericStatementFileParser;

/**
 * Deferred SQLite driver for deterministic tests without a running server.
 * Real libasynql threads and RyzeMP integration still require server testing.
 */
final class DeferredSql implements SqlExecutor{
    public SQLite3 $db;
    public array $queue = [];
    public int $waitCalls = 0;
    public int $writes = 0;
    public bool $closed = false;
    public bool $failNextWrite = false;
    private array $statements = [];

    public function __construct(string $file){
        $this->db = new SQLite3($file);
        $this->db->enableExceptions(true);
        $parser = new GenericStatementFileParser("sqlite.sql", fopen(__DIR__ . "/../../resources/sql/sqlite.sql", "rb"));
        $parser->parse();
        foreach($parser->getResults() as $stmt){
            $this->statements[$stmt->getName()] = $stmt;
        }
    }

    private function named(string $name, bool $select, callable $success, callable $error) : void{
        $queries = $this->statements[$name]->format([], null, $parameters);
        $this->queue[] = [function() use ($queries, $parameters, $select) : array{
            $rows = [];
            foreach($queries as $i => $query){
                $result = $this->execute($query, $parameters[$i]);
                if($select){
                    while(($row = $result->fetchArray(SQLITE3_ASSOC)) !== false){$rows[] = $row;}
                }
                $result->finalize();
            }
            return $rows;
        }, $success, $error, $select];
    }

    public function generic(string $name, callable $success, callable $error) : void{
        $this->named($name, false, $success, $error);
    }

    public function select(string $name, callable $success, callable $error) : void{
        $this->named($name, true, $success, $error);
    }

    private function execute(string $query, array $parameters) : SQLite3Result{
        $stmt = $this->db->prepare($query);
        foreach($parameters as $key => $value){$stmt->bindValue($key, $value);}
        return $stmt->execute();
    }

    public function batch(array $queries, array $parameters, callable $success, callable $error) : void{
        ++$this->writes;
        $this->queue[] = [function() use ($queries, $parameters) : array{
            foreach($queries as $i => $query){
                if($this->failNextWrite && $i === 2){
                    $this->failNextWrite = false;
                    throw new RuntimeException("Injected write failure after a partial update");
                }
                $this->execute($query, $parameters[$i])->finalize();
            }
            return [];
        }, $success, $error, false];
    }

    public function drainOne() : void{
        [$run, $success, $error, $select] = array_shift($this->queue);
        try{$rows = $run();}catch(Throwable $e){$error($e); return;}
        $select ? $success($rows) : $success();
    }

    public function drain() : void{
        $limit = 100;
        while($this->queue !== []){
            if(--$limit <= 0){throw new RuntimeException("Queue did not settle");}
            $this->drainOne();
        }
    }

    public function waitAll() : void{
        ++$this->waitCalls;
        $this->drain();
    }

    public function close() : void{
        $this->closed = true;
        $this->db->close();
    }
}
