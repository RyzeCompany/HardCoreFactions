<?php

declare(strict_types=1);

// Exercise the packaged code and upstream SQL parser, not a second SQL schema.
spl_autoload_register(static function(string $class) : void{
    $path = "phar://" . __DIR__ . "/../build/HardCoreFactions.phar/src/" . str_replace("\\", "/", $class) . ".php";
    if(file_exists($path)){
        require_once $path;
    }
});

use RyzeMCBE\HardCoreFactions\faction\FactionState;
use RyzeMCBE\HardCoreFactions\combat\CombatState;
use RyzeMCBE\HardCoreFactions\libs\libasynql\generic\GenericStatementFileParser;
use RyzeMCBE\HardCoreFactions\libs\libasynql\libasynql;
use RyzeMCBE\HardCoreFactions\storage\SqlExecutor;
use RyzeMCBE\HardCoreFactions\storage\StateStore;

function check(bool $ok, string $label) : void{
    if(!$ok){throw new RuntimeException($label);}
    echo "OK: " . $label . PHP_EOL;
}

require_once __DIR__ . "/support/DeferredSql.php";

libasynql::detectPackaged();
check(libasynql::isPackaged(), "libasynql incluido y aislado en el PHAR, sin DEVirion");
$file = tempnam(sys_get_temp_dir(), "hcf-sql-");
$sql = new DeferredSql($file);
$errors = [];
$store = new StateStore($sql, static function(Throwable $e) use (&$errors) : void{$errors[] = $e;});
$activated = false;
$store->open(static function() use (&$activated) : void{$activated = true;});
check(!$store->isReady() && !$activated, "no se activa antes de cargar SQL");
try{
    $store->replace("profiles", []);
    throw new LogicException("Se permitio escribir sin cargar");
}catch(RuntimeException){check(true, "escrituras bloqueadas durante carga");}
$sql->drain();
check($store->isReady() && $activated && $errors === [], "inicializacion asincrona con esquema real");

$factions = new FactionState();
$factions->observe("alice", "Alice");
$factions->observe("bob", "Bob");
$factions->create("alice", "TestClan", 1000);
$factions->setFactionBalance("TestClan", 2000);
$factions->claim("alice", ["world" => "world", "x" => 500, "y" => 64, "z" => 500],
    ["world" => "world", "x" => 510, "y" => 64, "z" => 510]);
$factions->registerSubclaim("alice", "world", 505, 64, 506, 1000);
$factions->administrativeClaim("Spawn", ["world" => "world", "x" => -20, "y" => 64, "z" => -20],
    ["world" => "world", "x" => 20, "y" => 64, "z" => 20], true);
$factions->invite("alice", "bob", 1000);
foreach($factions->snapshot() as $scope => $records){$store->replace($scope, $records);}
$store->replace("ranks", ["default" => ["permissions" => ["test.denied" => false]]]);
$store->replace("profiles", ["name:bob" => ["rank" => "default", "permissions" => ["test.allowed" => true]]]);
$combat = new CombatState();
$combat->connect("alice", true, 1000, false);
$combat->connect("bob", false, 1000, false);
$combat->connect("carol", true, 1000, false);
$combat->location("alice", 1060, true);
$store->replace("combat", $combat->snapshot());
$store->flush();
check($sql->writes === 1 && count($sql->queue) === 1, "una transaccion en vuelo para datos relacionados");
$callbacks = [];
$store->afterCommit(static function() use (&$callbacks) : void{$callbacks[] = "first";});
check($callbacks === [], "acciones de mundo esperan al COMMIT de su revision");
// Newer data arrives before the first commit callback.
$factions->join("bob", "TestClan", 1001);
$factions->setCoLeader("alice", "bob", true);
$factions->death("bob", 1100);
$factions->death("alice", 1100);
foreach($factions->snapshot() as $scope => $records){$store->replace($scope, $records);}
$store->replace("profiles", ["uuid:bob" => ["rank" => "default", "permissions" => ["test.allowed" => false]]]);
$store->replace("name-index", ["bob" => "uuid:bob"]);
$combat->enablePvp("alice", 1061);
$combat->tag("alice", "bob", 1061);
$combat->disconnect("alice", 1062);
$combat->respawn("bob", 1062, true);
$combat->disconnect("carol", 1073);
$store->replace("combat", $combat->snapshot());
$store->afterCommit(static function() use (&$callbacks) : void{$callbacks[] = "latest";});
$store->flush();
check($sql->writes === 1, "cambios posteriores esperan sin pisar la transaccion activa");
$sql->drainOne();
check($callbacks === ["first"], "primer COMMIT no confirma cambios nuevos aun pendientes");
$sql->drain();
check($callbacks === ["first", "latest"], "cada accion se confirma exactamente tras su propia revision");
check($sql->writes === 2 && $sql->waitCalls === 0, "se guardan cambios pendientes sin waitAll durante juego");
$store->flush();
check($sql->writes === 2, "sin reescribir filas cuando no hay cambios");
$store->close();
check($sql->closed && $sql->waitCalls === 1, "cola drenada antes de cerrar");

$sql = new DeferredSql($file);
$store = new StateStore($sql, static function(Throwable $e) use (&$errors) : void{$errors[] = $e;});
$store->open(static function() : void{});
$sql->drain();
$restored = new FactionState(["factions" => $store->collection("factions"),
    "users" => $store->collection("users"), "invites" => $store->collection("invites"),
    "system-claims" => $store->collection("system-claims"), "subclaims" => $store->collection("subclaims")]);
check($restored->subclaimAt("world", 505, 64, 506)["owner"] === "alice" &&
    $restored->subclaimAt("world", 505, 65, 506) === null, "subclaim conserva propietario UUID y coordenadas tras reiniciar SQLite");
check($restored->claimFor("testclan")["x2"] === 510 && $restored->factionBalance("testclan") === 1440 &&
    $restored->regionAt("world", 0, 0)["type"] === "spawn", "claims, cobro y zonas administrativas sobreviven reinicio SQL");
$info = $restored->info("TestClan", 1100);
check($info["leader"] === "alice" && $info["coLeaders"] === ["bob"], "lider y co-lider sobreviven reinicio");
check($info["raidable"] && $info["recoveryTo"] === 2900, "DTR y recuperacion conservan valores tras reinicio");
check($store->collection("invites") === [] && $store->collection("name-index")["bob"] === "uuid:bob",
    "borrados y enlace de identidad persisten");
check($store->collection("profiles")["uuid:bob"]["permissions"]["test.allowed"] === false,
    "permisos negativos conservan el tipo booleano");
$combatRestored = new CombatState($store->collection("combat"));
$combatRestored->connect("alice", false, 1070, false);
$combatRestored->connect("bob", false, 1070, true);
check($combatRestored->pvpRemaining("alice", 1070) === 0 && $combatRestored->tagRemaining("alice", 1070) === 16,
    "SQLite conserva pvp enable y tag vigente tras reiniciar sin esperar durante juego");
check($combatRestored->pvpRemaining("bob", 2000) === 3600 && $combatRestored->tagRemaining("bob", 2000) === 0,
    "SQLite conserva timer de respawn pausado y muerte limpia tag");
check($combatRestored->pvpRemaining("carol", 5000) === 3527,
    "SQLite conserva segundos ya consumidos sin descontar tiempo desconectado");

// A failed multi-row save must leave all earlier committed rows intact.
$before = $sql->db->querySingle("SELECT payload FROM hcf_records WHERE collection='factions'", false);
$store->replace("factions", ["testclan" => ["name" => "ShouldRollback"]]);
$store->replace("users", ["alice" => ["name" => "Changed"]]);
$store->replace("combat", ["alice" => ["pvpRemaining" => 999, "tagUntil" => 0]]);
$sql->failNextWrite = true;
$failureCallback = false;
$store->afterCommit(static function() use (&$failureCallback) : void{$failureCallback = true;});
$store->flush();
$sql->drainOne(); // BEGIN + faction row, then fail.
check(!$store->isReady() && count($sql->queue) === 1, "error SQL bloquea nuevas escrituras y encola rollback");
$sql->drain();
check(!$failureCallback, "fallo SQL nunca libera acciones de mundo dependientes de esa escritura");
check(count($errors) === 1 && $sql->db->querySingle(
    "SELECT payload FROM hcf_records WHERE collection='factions'", false) === $before,
    "rollback revierte actualizaciones parciales y reporta el error");
check(json_decode($sql->db->querySingle("SELECT payload FROM hcf_records WHERE collection='combat' AND record_id='alice'"), true)["pvpRemaining"] === 0,
    "fallo de transaccion no restaura proteccion desactivada ni pierde estado de combate confirmado");
$store->close();

// Changes queued by a commit callback during shutdown must also drain.
$sql = new DeferredSql($file);
$store = new StateStore($sql, static function(Throwable $e) : void{throw $e;});
$store->open(static function() : void{});
$sql->drain();
$store->replace("profiles", ["uuid:bob" => ["rank" => "vip"]]);
$store->flush();
$store->replace("profiles", ["uuid:bob" => ["rank" => "final"]]);
$cleanup = new FactionState(["factions" => $store->collection("factions"), "users" => $store->collection("users"),
    "invites" => $store->collection("invites"), "system-claims" => $store->collection("system-claims"), "subclaims" => $store->collection("subclaims")]);
$cleanup->administrativeUnclaim("TestClan");
foreach($cleanup->snapshot() as $scope => $records){$store->replace($scope, $records);}
$store->flush();
$store->close();
$verify = new SQLite3($file);
check((int) $verify->querySingle("SELECT COUNT(*) FROM hcf_records WHERE collection='subclaims'") === 0,
    "quitar claim borra tambien sus subclaims pendientes antes de cerrar SQL");
check(json_decode($verify->querySingle("SELECT payload FROM hcf_records WHERE collection='profiles'"), true)["rank"] === "final",
    "apagado guarda tambien los cambios mas recientes en espera");
$verify->exec("UPDATE hcf_records SET payload='invalid JSON' WHERE collection='profiles'");
$verify->close();
$sql = new DeferredSql($file);
$invalid = new StateStore($sql, static function(Throwable $e) use (&$errors) : void{$errors[] = $e;});
$activated = false;
$invalid->open(static function() use (&$activated) : void{$activated = true;});
$sql->drain();
check(!$invalid->isReady() && !$activated && count($errors) === 2, "datos corruptos no se sustituyen por estado vacio");
$invalid->close();

// Deferred callbacks must not split another manager's transaction. New writes
// and deletions arriving in flight must still survive dirty-collection tracking.
$sql = new DeferredSql(":memory:");
$deferred = new StateStore($sql, static function(Throwable $e) : void{throw $e;});
$deferred->open(static function() : void{}); $sql->drain(); $notifications = [];
$deferred->replace("profiles", ["alice" => ["rank" => "one"], "bob" => ["rank" => "one"]]);
$deferred->afterCommit(static function() use (&$notifications) : void{$notifications[] = "first";}, enqueue: false);
check($sql->writes === 0 && $notifications === [], "callback aplazado no inicia una transaccion parcial");
$deferred->replace("stats", ["alice" => ["deaths" => 1]]); $deferred->flush();
$deferred->replace("profiles", ["alice" => ["rank" => "two"]]);
$deferred->replace("stats", ["alice" => ["deaths" => 2]]);
$deferred->replace("stats", ["alice" => ["deaths" => 1]]);
$deferred->afterCommit(static function() use (&$notifications) : void{$notifications[] = "second";}, enqueue: false);
$sql->drainOne();
check($notifications === ["first"] && $sql->writes === 2, "COMMIT anterior no libera callbacks de cambios posteriores");
$sql->drain();
check($notifications === ["first", "second"] &&
    json_decode($sql->db->querySingle("SELECT payload FROM hcf_records WHERE collection='profiles' AND record_id='alice'"), true)["rank"] === "two" &&
    $sql->db->querySingle("SELECT COUNT(*) FROM hcf_records WHERE collection='profiles' AND record_id='bob'") === 0 &&
    json_decode($sql->db->querySingle("SELECT payload FROM hcf_records WHERE collection='stats' AND record_id='alice'"), true)["deaths"] === 1,
    "colecciones modificadas conservan actualizaciones, borrados y cambios revertidos durante el guardado");
$deferred->replace("profiles", ["alice" => ["rank" => "temporary"]]);
$deferred->replace("profiles", ["alice" => ["rank" => "two"]]);
$deferred->afterCommit(static function() use (&$notifications) : void{$notifications[] = "reverted";});
check($sql->writes === 2 && end($notifications) === "reverted", "revertir al estado confirmado libera callback sin reescribir SQL");
for($i = 0; $i < 50; ++$i){$deferred->flush();}
check($sql->writes === 2 && $sql->waitCalls === 0, "guardados sin cambios no crean trabajo SQL ni bloquean el hilo");
$deferred->close();

// Shutdown during load must not register managers or seed fresh defaults.
$sql = new DeferredSql(":memory:");
$early = new StateStore($sql, static function(Throwable $e) : void{throw $e;});
$activated = false;
$early->open(static function() use (&$activated) : void{$activated = true;});
$early->close();
check(!$activated && $sql->closed && $sql->writes === 0, "apagado durante carga no activa gestores ni escribe defaults");
unlink($file);
echo "Persistencia SQL y PHAR verificados." . PHP_EOL;
