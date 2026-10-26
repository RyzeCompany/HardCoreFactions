<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\storage;

/** Async operations; callbacks are delivered on the server thread. */
interface SqlExecutor{
    public function generic(string $name, callable $success, callable $error) : void;
    public function select(string $name, callable $success, callable $error) : void;
    public function batch(array $queries, array $parameters, callable $success, callable $error) : void;
    /** Only used during shutdown. */
    public function waitAll() : void;
    public function close() : void;
}
