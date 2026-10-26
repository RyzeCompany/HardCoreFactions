<?php

declare(strict_types=1);

require_once __DIR__ . "/support/TerritoryDoubles.php";
require_once __DIR__ . "/support/CombatDoubles.php";
spl_autoload_register(static function(string $class) : void{
    $path = __DIR__ . "/../src/" . str_replace("\\", "/", $class) . ".php";
    if(is_file($path)){require_once $path;}
});
use pocketmine\Server;
use pocketmine\world\World;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;
use RyzeMCBE\HardCoreFactions\Messages;
use RyzeMCBE\HardCoreFactions\storage\StateStore;
use RyzeMCBE\HardCoreFactions\storage\SqlExecutor;
function checkActivation(bool $ok, string $label) : void{
    if(!$ok){throw new RuntimeException($label);} echo "OK: " . $label . PHP_EOL;
}
$sql = new class implements SqlExecutor{
    public bool $closed = false; public int $waits = 0;
    public function generic(string $name, callable $ok, callable $error) : void{$ok();}
    public function select(string $name, callable $ok, callable $error) : void{$ok($name === "hcf.version" ? [["schema_version" => 1]] : []);}
    public function batch(array $queries, array $parameters, callable $ok, callable $error) : void{$ok();}
    public function waitAll() : void{++$this->waits;}
    public function close() : void{$this->closed = true;}
};
$storage = new StateStore($sql, static function(Throwable $e) : void{throw $e;}); $storage->open(static function() : void{});
$folder = sys_get_temp_dir() . "/hcf-activate-" . bin2hex(random_bytes(5)); mkdir($folder);
$core = new HardCoreFactions($folder); $server = new Server(new World("world")); $core->setTestServer($server);
(new ReflectionProperty($core, "storage"))->setValue($core, $storage);
(new ReflectionProperty($core, "messages"))->setValue($core, new Messages($core));
(new ReflectionMethod($core, "activate"))->invoke($core);
checkActivation($core->isReady(), "todos los gestores se construyen con configuracion nueva despues de cargar SQL");
checkActivation($core->getLoggerManager() instanceof \RyzeMCBE\HardCoreFactions\combat\LoggerManager &&
    $core->getClassManager() instanceof \RyzeMCBE\HardCoreFactions\classes\ClassManager &&
    $core->getCrateManager() instanceof \RyzeMCBE\HardCoreFactions\crate\CrateManager &&
    $core->getKothManager() instanceof \RyzeMCBE\HardCoreFactions\koth\KothManager, "logger, clases, crates y KOTH quedan integrados en el mismo nucleo");
foreach($core->getScheduler()->tasks as $task){($task->closure)();}
checkActivation($sql->waits === 0, "primer ciclo de gestores no bloquea esperando SQL");
(new ReflectionMethod($core, "onDisable"))->invoke($core);
checkActivation(!$core->isReady() && $sql->closed && $sql->waits === 1, "apagado limpia gestores y drena SQL una sola vez");
foreach(glob($folder . "/*") as $path){unlink($path);} rmdir($folder);
echo "Activacion integrada verificada con dobles; no representa un arranque real de RyzeMP." . PHP_EOL;
