<?php

declare(strict_types=1);

require_once __DIR__ . "/support/FlowBootstrap.php";

use RyzeMCBE\HardCoreFactions\conquest\ConquestState;
use RyzeMCBE\HardCoreFactions\player\HcfPlayer;

function announcementCheck(bool $ok, string $label) : void{
    if(!$ok){throw new RuntimeException($label);} echo "OK: " . $label . PHP_EOL;
}
function announcementScenario(callable $test) : void{
    $db = tempnam(sys_get_temp_dir(), "hcf-cq-announcement-");
    $folder = sys_get_temp_dir() . "/hcf-cq-announcement-" . bin2hex(random_bytes(5)); mkdir($folder);
    file_put_contents($folder . "/conquest.yml", yaml_emit(["capture-seconds" => 60, "points-to-win" => 250, "winner-keys" => 0]));
    $errors = [];
    [$core, $sql, $store, $server, $world] = flowCore($db, $folder, static function(Throwable $error) use (&$errors) : void{$errors[] = $error;});
    $a = new HcfPlayer("Alice", $world); $a->permission = true;
    $server->players = ["Alice" => $a]; $server->ops = ["Alice" => true];
    $core->getFactionManager()->observe($a); $core->getCombatManager()->connect($a);
    $core->getFactionManager()->state()->create("alice", "Alpha", time());
    $zones = [];
    foreach(ConquestState::ZONES as $i => $zone){$x = 500 + $i * 20;
        $zones[$zone] = ["world" => "world", "x1" => $x, "x2" => $x + 4, "y1" => 64, "y2" => 64, "z1" => 500, "z2" => 504];
    }
    $manager = $core->getConquestManager();
    (new ReflectionProperty($manager, "arenas"))->setValue($manager, ["arena" => ["name" => "Arena", "world" => "world", "zones" => $zones]]);
    $manager->execute($a, ["start", "Arena"]); $sql->drain();
    try{$test($core, $sql, $store, $server, $manager, $a, $errors);}
    finally{$server->players = []; $sql->drain(); $store->close(); unlink($db);
        foreach(glob($folder . "/*") as $file){unlink($file);} rmdir($folder);
    }
}
announcementScenario(static function($core, $sql, $store, $server, $manager, $a) : void{
    $before = count($server->broadcasts); $manager->tick();
    announcementCheck(count($server->broadcasts) === $before, "captura pendiente no se anuncia antes del COMMIT");
    $sql->drain();
    announcementCheck(count($server->broadcasts) === $before + 1, "captura confirmada se anuncia una sola vez");
    $manager->tick(); $sql->drain();
    announcementCheck(count($server->broadcasts) === $before + 1, "mantener la misma captura no duplica el anuncio");
    $state = (new ReflectionProperty($manager, "state"))->getValue($manager); $record = $state->active();
    $record["scores"]["alpha"]["points"] = 30; (new ReflectionProperty($state, "active"))->setValue($state, $record);
    $manager->tick(); $sql->drain();
    $before = count($server->broadcasts); $writes = $sql->writes;
    $core->getStatsManager()->recordDeath("alice", null, enqueue: false, logger: true);
    announcementCheck($sql->writes === $writes && $sql->queue === [], "anuncio de muerte respeta la transaccion aplazada del Combat Logger");
    announcementCheck(count($server->broadcasts) === $before, "perdida de puntos pendiente no se anuncia");
    $store->flush(); $sql->drain();
    $events = json_decode($sql->db->querySingle("SELECT payload FROM hcf_records WHERE collection='events' AND record_id='conquest'"), true);
    $stats = json_decode($sql->db->querySingle("SELECT payload FROM hcf_records WHERE collection='stats' AND record_id='alice'"), true);
    announcementCheck(count($server->broadcasts) === $before + 1 && $events["scores"]["alpha"]["points"] === 10 && $stats["deaths"] === 1 && $sql->writes === $writes + 1,
        "muerte y penalizacion comparten COMMIT y solo entonces anuncian el resultado");
    announcementCheck($sql->waitCalls === 0, "anuncios de Conquest no esperan SQL en el hilo de juego");
});
announcementScenario(static function($core, $sql, $store, $server, $manager, $a) : void{
    $before = count($server->broadcasts); $sql->failNextWrite = true; $manager->tick(); $sql->drain();
    announcementCheck(!$store->isReady() && count($server->broadcasts) === $before, "rollback de captura no publica un resultado perdido");
});
announcementScenario(static function($core, $sql, $store, $server, $manager, $a) : void{
    $manager->tick(); $sql->drain();
    $state = (new ReflectionProperty($manager, "state"))->getValue($manager); $record = $state->active();
    $record["scores"]["alpha"]["points"] = 30; (new ReflectionProperty($state, "active"))->setValue($state, $record);
    $manager->tick(); $sql->drain();
    $before = count($server->broadcasts); $sql->failNextWrite = true;
    $core->getStatsManager()->recordDeath("alice", null); $sql->drain();
    $events = json_decode($sql->db->querySingle("SELECT payload FROM hcf_records WHERE collection='events' AND record_id='conquest'"), true);
    announcementCheck(!$store->isReady() && count($server->broadcasts) === $before && $events["scores"]["alpha"]["points"] === 30,
        "rollback de muerte conserva puntos anteriores y descarta su anuncio");
});
