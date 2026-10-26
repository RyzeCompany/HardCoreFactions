<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\storage;

use pocketmine\plugin\PluginBase;
use RyzeMCBE\HardCoreFactions\libs\libasynql\DataConnector;
use RyzeMCBE\HardCoreFactions\libs\libasynql\libasynql;
use RyzeMCBE\HardCoreFactions\libs\libasynql\SqlThread;

final class LibasynqlExecutor implements SqlExecutor{
    private DataConnector $connector;

    public function __construct(PluginBase $plugin){
        $folder = $plugin->getDataFolder() . "db";
        if(!is_dir($folder) && !mkdir($folder, 0755, true) && !is_dir($folder)){
            throw new \RuntimeException("No se pudo crear db/");
        }
        // A single dedicated worker preserves query and transaction order.
        $this->connector = libasynql::create($plugin, [
            "type" => "sqlite", "sqlite" => ["file" => "db/hcf.sqlite"], "worker-limit" => 1
        ], ["sqlite" => "sql/sqlite.sql"], false);
    }

    public function generic(string $name, callable $success, callable $error) : void{
        $this->connector->executeGeneric($name, [], $success, $error);
    }

    public function select(string $name, callable $success, callable $error) : void{
        $this->connector->executeSelect($name, [], $success, $error);
    }

    public function batch(array $queries, array $parameters, callable $success, callable $error) : void{
        $this->connector->executeImplRaw($queries, $parameters,
            array_fill(0, count($queries), SqlThread::MODE_GENERIC), $success, $error);
    }

    public function waitAll() : void{
        $this->connector->waitAll();
    }

    public function close() : void{
        $this->connector->close();
    }
}
