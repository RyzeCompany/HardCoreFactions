<?php

declare(strict_types=1);

require_once __DIR__ . "/support/TerritoryDoubles.php";
require_once __DIR__ . "/support/CombatDoubles.php";
require_once __DIR__ . "/support/PresentationDoubles.php";
spl_autoload_register(static function(string $class) : void{
    $path = __DIR__ . "/../src/" . str_replace("\\", "/", $class) . ".php";
    if(is_file($path)){require_once $path;}
});
use pocketmine\player\Player;
use pocketmine\world\World;
use pocketmine\network\mcpe\protocol\SetScorePacket;
use pocketmine\network\mcpe\protocol\RemoveObjectivePacket;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;
use RyzeMCBE\HardCoreFactions\presentation\PresentationManager;
use RyzeMCBE\HardCoreFactions\presentation\ScoreRows;
use RyzeMCBE\HardCoreFactions\presentation\HcfChatFormatter;
function checkPresentation(bool $ok, string $label) : void{
    if(!$ok){throw new RuntimeException($label);} echo "OK: " . $label . PHP_EOL;
}
checkPresentation(ScoreRows::layout([], ["header"], ["footer"]) === [], "sidebar vacia permanece oculta");
foreach([[-1,false,"00s"],[59,false,"59s"],[60,false,"01:00"],[3599,false,"59:59"],[3600,false,"01:00:00"],
    [60,true,"00:01:00"],[86399,true,"23:59:59"],[86400,true,"1d 00:00:00"],[172861,false,"2d 00:01:01"],[31536000,true,"365d 00:00:00"]] as [$seconds,$full,$expected]){
    checkPresentation(ScoreRows::time($seconds,$full)===$expected,"duracion ".$seconds." segundos: ".$expected);
}
$rows = ScoreRows::layout(array_map(strval(...), range(1, 25)), ["header"], ["blank", "site", "footer"]);
checkPresentation(count($rows) === 15 && $rows[1] === "1" && $rows[11] === "11" && $rows[14] === "footer",
    "prioriza contadores y limita a quince filas preservando marco");
$formatter = new HcfChatFormatter("§a[Alpha] §c[Admin] Alice: {{msg}}");
checkPresentation($formatter->format("Alice", "100% {playerName} {{msg}}") === "§a[Alpha] §c[Admin] Alice: 100% {playerName} {{msg}}",
    "mensaje se inserta literalmente sin reinterpretar porcentajes ni tokens del usuario");
$folder = sys_get_temp_dir() . "/hcf-present-" . bin2hex(random_bytes(5)); mkdir($folder);
$core = new HardCoreFactions($folder); $presentation = new PresentationManager($core);
$player = new Player("Alice", new World("world")); $network = $player->getNetworkSession();
$update = new ReflectionMethod($presentation, "update");
$update->invoke($presentation, $player, "HCF", ["one", "", ""]);
checkPresentation(count($network->sent) === 2 && count($network->sent[1]->entries) === 3, "primera sidebar abre un objetivo y publica sus filas");
checkPresentation($network->sent[1]->entries[1]->customName !== $network->sent[1]->entries[2]->customName,
    "filas en blanco tienen identidad visual unica sin mezclarse");
$before = count($network->sent); $update->invoke($presentation, $player, "HCF", ["one", "", ""]);
checkPresentation(count($network->sent) === $before, "sin cambios no recrea el objetivo ni envia paquetes redundantes");
$update->invoke($presentation, $player, "HCF", ["two", "", ""]);
checkPresentation(count($network->sent) === $before + 2 && $network->sent[$before] instanceof SetScorePacket &&
    $network->sent[$before]->type === SetScorePacket::TYPE_REMOVE && count($network->sent[$before]->entries) === 1,
    "cambio de texto retira solo la fila antigua antes de actualizarla");
$update->invoke($presentation, $player, "HCF", []);
checkPresentation(end($network->sent) instanceof RemoveObjectivePacket, "al desaparecer los contadores retira la sidebar");
unlink($folder . "/presentation.yml"); rmdir($folder);
echo "Presentacion verificada con dobles de paquetes." . PHP_EOL;
