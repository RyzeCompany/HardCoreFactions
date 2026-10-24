<?php

declare(strict_types=1);

require_once __DIR__ . '/support/FlowBootstrap.php';
require_once __DIR__ . '/support/AirDropDoubles.php';

use pocketmine\command\ConsoleCommandSender;
use pocketmine\player\Player;
use RyzeMCBE\HardCoreFactions\prefix\PrefixManager;

function moneyCheck(bool $ok, string $label) : void{if(!$ok){throw new RuntimeException($label);} echo 'OK: ' . $label . PHP_EOL;}
class MoneyConsole extends ConsoleCommandSender{
    public array $messages = [];
    public function sendMessage(string $message) : void{$this->messages[] = $message;}
}

$db = tempnam(sys_get_temp_dir(), 'hcf-money-'); $folder = sys_get_temp_dir() . '/hcf-money-' . bin2hex(random_bytes(5)); mkdir($folder);
[$core, $sql, $store, $server, $world] = flowCore($db, $folder);
$admin = new Player('Admin', $world);
$target = new class('Space Name', $world) extends Player{
    public function getCurrentWindow() : ?\pocketmine\inventory\Inventory{return null;}
};
$normal = new Player('Normal', $world);
$server->players = ['Admin' => $admin, 'Space Name' => $target, 'Normal' => $normal]; $server->ops['Admin'] = true;
foreach($server->players as $player){$core->getFactionManager()->observe($player);} $sql->drain();
$state = $core->getFactionManager()->state(); $console = new MoneyConsole($server, new stdClass());
$normal->permission = true;
$core->dispatchHcfCommand($normal, 'money', ['give', 'Space Name', '100']); $sql->drain();
moneyCheck($state->balance('space name') === 0 && str_contains(end($normal->messages), 'permissions'), 'solo OP o consola pueden dar o retirar saldo incluso con permisos generales');
$admin->messages = []; $core->dispatchHcfCommand($admin, 'money', ['give', 'Space Name', '100']);
moneyCheck($state->balance('space name') === 100 && $admin->messages === [], 'give suma al saldo personal y espera COMMIT para confirmar');
$sql->drain();
moneyCheck(str_contains(end($admin->messages), '$100') && $state->balance('admin') === 0, 'give confirmado no descuenta dinero al administrador');
$core->dispatchHcfCommand($admin, 'money', ['take', 'Space Name', '30']); $sql->drain();
moneyCheck($state->balance('space name') === 70 && str_contains(end($admin->messages), 'Retiraste'), 'take resta la cantidad indicada del mismo saldo personal');
$writes = $sql->writes;
$core->dispatchHcfCommand($admin, 'money', ['take', 'Space Name', '71']); $sql->drain();
moneyCheck($state->balance('space name') === 70 && $sql->writes === $writes, 'take sin fondos rechaza la operacion sin generar saldo negativo');
foreach(['0', '-1', '1.5', '1e3', '9223372036854775808'] as $amount){
    $core->dispatchHcfCommand($admin, 'money', ['give', 'Space Name', $amount]); $sql->drain();
    moneyCheck($state->balance('space name') === 70, 'cantidad invalida no modifica el saldo: ' . $amount);
}
$users = $state->snapshot()['users'];
$core->dispatchHcfCommand($admin, 'money', ['give', 'Unknown', '10']); $sql->drain();
moneyCheck($state->snapshot()['users'] === $users, 'jugador ausente no crea registros de economia inventados');
$target->connected = false; $core->dispatchHcfCommand($admin, 'money', ['give', 'Space Name', '10']); $target->connected = true;
moneyCheck($state->balance('space name') === 70, 'destino desconectado no recibe una modificacion');
$core->dispatchHcfCommand($console, 'money', ['give', 'Space Name', '50']); $sql->drain();
$core->dispatchHcfCommand($console, 'money', ['take', 'Space Name', '20']); $sql->drain();
moneyCheck($state->balance('space name') === 100 && str_contains(end($console->messages), 'Space Name'), 'consola usa give y take sin requerir un jugador emisor');
$target->messages = []; $core->dispatchHcfCommand($target, 'money', []);
moneyCheck(str_contains(end($target->messages), '100'), '/money sin argumentos conserva la consulta personal');

$target->permissionOverrides['hardcorefactions.prefix.use'] = true;
$prefixes = $core->getPrefixManager(); $prefixes->applyConfiguration(PrefixManager::prepare(['prefixes' => ['star' => ['text' => '[Star]', 'price' => 25]]]));
$revision = (new ReflectionProperty($prefixes, 'revision'))->getValue($prefixes);
$prefixes->buy($target, 'star', $revision);
$core->dispatchHcfCommand($console, 'money', ['give', 'Space Name', '50']); $sql->drain();
moneyCheck($state->balance('space name') === 125 && $prefixes->owns($target, 'star'), 'give concurrente con compra de prefijo conserva debito, credito y propiedad');
$row = json_decode($sql->db->querySingle("SELECT payload FROM hcf_records WHERE collection='users' AND record_id='space name'"), true, 512, JSON_THROW_ON_ERROR);
moneyCheck($row['balance'] === 125, 'saldo usado por /money y prefijos persiste en SQLite');
$state->adjustBalance('space name', PHP_INT_MAX - 125); $core->getFactionManager()->flush(); $sql->drain();
$core->dispatchHcfCommand($console, 'money', ['give', 'Space Name', '1']); $sql->drain();
moneyCheck($state->balance('space name') === PHP_INT_MAX, 'give evita overflow del saldo');
moneyCheck($sql->waitCalls === 0, 'operaciones administrativas no bloquean el worker SQL');
$server->players = []; $store->close();

$errors = [];
[$core, $sql, $store, $server] = flowCore($db, $folder, function(Throwable $e) use (&$errors) : void{$errors[] = $e;});
$server->players = ['Space Name' => $target]; $console = new MoneyConsole($server, new stdClass());
$sql->failNextWrite = true; $core->dispatchHcfCommand($console, 'money', ['take', 'Space Name', '1']); $sql->drain();
$row = json_decode($sql->db->querySingle("SELECT payload FROM hcf_records WHERE collection='users' AND record_id='space name'"), true, 512, JSON_THROW_ON_ERROR);
moneyCheck(count($errors) === 1 && !$store->isReady() && $row['balance'] === PHP_INT_MAX && $console->messages === [], 'fallo SQL revierte el cambio y no anuncia una operacion exitosa');
$server->players = []; $store->close(); unlink($db); foreach(glob($folder . '/*') as $file){unlink($file);} rmdir($folder);
