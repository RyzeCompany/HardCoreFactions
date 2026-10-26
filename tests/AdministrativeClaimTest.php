<?php

declare(strict_types=1);

require_once __DIR__ . "/support/TerritoryDoubles.php";
spl_autoload_register(static function(string $class) : void{
    $file = __DIR__ . "/../src/" . str_replace("\\", "/", $class) . ".php";
    if(is_file($file)){require_once $file;}
});

use pocketmine\item\VanillaItems;
use pocketmine\player\Player;
use pocketmine\plugin\PluginBase;
use pocketmine\Server;
use pocketmine\world\Position;
use pocketmine\world\World;
use RyzeMCBE\HardCoreFactions\claim\ClaimManager;
use RyzeMCBE\HardCoreFactions\claim\TerritoryCommandHandler;
use RyzeMCBE\HardCoreFactions\faction\FactionCommandHandler;
use RyzeMCBE\HardCoreFactions\faction\FactionManager;
use RyzeMCBE\HardCoreFactions\Messages;
use RyzeMCBE\HardCoreFactions\storage\SqlExecutor;
use RyzeMCBE\HardCoreFactions\storage\StateStore;

function confirm(bool $ok, string $label) : void{
    if(!$ok){throw new RuntimeException($label);}
    echo "OK: " . $label . PHP_EOL;
}

$sql = new class implements SqlExecutor{
    public function generic(string $name, callable $success, callable $error) : void{$success();}
    public function select(string $name, callable $success, callable $error) : void{$success($name === "hcf.version" ? [["schema_version" => 1]] : []);}
    public function batch(array $queries, array $parameters, callable $success, callable $error) : void{$success();}
    public function waitAll() : void{}
    public function close() : void{}
};
$store = new StateStore($sql, static function(Throwable $e) : void{throw $e;});
$store->open(static function() : void{});
$folder = sys_get_temp_dir() . "/hcf-admin-" . bin2hex(random_bytes(6));
mkdir($folder);
$plugin = new PluginBase($folder);
$manager = new FactionManager($plugin, $store);
$messages = new Messages($plugin);
$world = new World("world");
$server = new Server($world);
$claims = new ClaimManager($manager, $server, $messages);
$commands = new TerritoryCommandHandler($manager, $claims, $server, $messages, $store);
$factions = new FactionCommandHandler($manager, $server, $claims, $messages);
$admin = new Player("Admin", $world);
$server->players["Admin"] = $admin;
$server->ops["Admin"] = true;
$manager->observe($admin);

$commands->execute($admin, "opclaim", []);
confirm(!$claims->active($admin), "sin permiso administrativo no entrega herramienta");
$admin->permission = true;
$factions->execute($admin, ["opclaim"]);
confirm(!$claims->active($admin), "opclaim no esta registrado bajo /f");
$ordinaryHoe = VanillaItems::DIAMOND_HOE();
$admin->getInventory()->setItem(0, $ordinaryHoe);
$commands->execute($admin, "opclaim", []);
confirm($claims->active($admin) && $manager->state()->getFactionId("admin") === null,
    "/opclaim inicia sin faccion y entrega herramienta");
$commands->execute($admin, "opclaim", ["Spawn"]);
confirm($claims->active($admin) && $manager->state()->regionAt("world", 0, 0) === null,
    "no confirmar sin esquinas");
$commands->execute($admin, "god", []);
$claims->select($admin, new Position(-20, 64, -20, $world), 1);
$commands->execute($admin, "opclaim", ["Spawn"]);
confirm($claims->active($admin) && $manager->state()->regionAt("world", 0, 0) === null,
    "no confirmar con solo una esquina");
$claims->select($admin, new Position(20, 64, 20, $world), 2);
confirm($claims->chat($admin, "accept") && $manager->state()->regionAt("world", 0, 0) === null,
    "accept administrativo no llama a una faccion inexistente");
$commands->execute($admin, "opclaim", ["Spawn"]);
confirm(!$claims->active($admin) && $manager->state()->regionAt("world", 0, 0)["type"] === "spawn",
    "/opclaim Spawn confirma zona segura sin banco");
confirm($manager->state()->balance("admin") === 0 && $manager->state()->factions() === [],
    "crear zona no cobra ni crea faccion artificial");
confirm(!ClaimManager::isTool($admin->getInventory()->getItem(1)) && $admin->getInventory()->getItem(0) == $ordinaryHoe,
    "retira solo herramienta marcada y conserva azada normal");
confirm(count($world->restored) >= 40, "limpia marcadores mediante restauracion de bloques reales");

$commands->execute($admin, "opclaim", []);
$claims->select($admin, new Position(600, 64, 500, $world), 1);
$claims->select($admin, new Position(1000, 64, 505, $world), 2);
$admin->permission = false;
$commands->execute($admin, "opclaim", ["SouthRoad"]);
confirm($manager->state()->regionAt("world", 700, 502) === null, "permiso se comprueba otra vez al confirmar");
$claims->chat($admin, "cancel");
confirm(!$claims->active($admin), "cancel limpia seleccion aunque se haya perdido el permiso");
$admin->permission = true;
$commands->execute($admin, "opclaim", []);
$claims->select($admin, new Position(600, 64, 500, $world), 1);
$claims->select($admin, new Position(1000, 64, 505, $world), 2);
$commands->execute($admin, "opclaim", ["SouthRoad"]);
confirm($manager->state()->regionAt("world", 700, 502)["type"] === "protection",
    "/opclaim con otro nombre crea proteccion sin convertirla en Spawn");

$commands->execute($admin, "god", []);
confirm(!$claims->isGod($admin), "regresion de KOTH grande se ejecuta sin god");
$commands->execute($admin, "opclaim", []);
$claims->select($admin, new Position(575, 90, 425, $world), 1);
$claims->select($admin, new Position(425, 90, 575, $world), 2);
confirm(end($admin->messages) === "§e/opclaim <nombre>",
    "segunda esquina del KOTH grande llega a confirmacion sin error de tamano");
$commands->execute($admin, "opclaim", ["Fungus"]);
confirm(!$claims->active($admin) && $manager->state()->regionAt("world", 500, 500)["name"] === "Fungus",
    "/opclaim Fungus guarda la seleccion grande de la captura sin god");
confirm(!$claims->canBuild($admin, new Position(500, 90, 500, $world)) &&
    $manager->state()->balance("admin") === 0 && $manager->state()->factions() === [],
    "KOTH grande queda protegido sin cobro ni faccion artificial");

$commands->execute($admin, "opclaim", []);
$admin->world = new World("Nether");
$commands->execute($admin, "opclaim", ["Other"]);
confirm(!$claims->active($admin), "cambio de mundo invalida la seleccion");
$admin->world = $world;
$admin->getInventory()->full = true;
$commands->execute($admin, "opclaim", []);
confirm(!$claims->active($admin), "inventario lleno no inicia una sesion sin herramienta");
$admin->getInventory()->full = false;
unset($server->ops["Admin"]);
confirm(!$claims->isGod($admin), "perder OP elimina el bypass de god");
$manifest = yaml_parse_file(__DIR__ . "/../plugin.yml");
confirm(isset($manifest["commands"]["opclaim"]) && $manifest["commands"]["opclaim"]["permission"] === "faction.command.use",
    "manifiesto registra /opclaim independiente con permiso administrativo");
$store->close();
foreach(glob($folder . "/*") as $file){unlink($file);}
rmdir($folder);
echo "Flujo administrativo verificado con dobles de prueba." . PHP_EOL;
