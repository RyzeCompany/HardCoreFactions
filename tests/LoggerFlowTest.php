<?php

declare(strict_types=1);

require_once __DIR__ . "/support/FlowBootstrap.php";
use pocketmine\item\Item;
use RyzeMCBE\HardCoreFactions\combat\LoggerState;
use RyzeMCBE\HardCoreFactions\player\HcfPlayer;
function loggerFlowCheck(bool $ok,string $label) : void{if(!$ok){throw new RuntimeException($label);}echo "OK: ".$label.PHP_EOL;}
$db=tempnam(sys_get_temp_dir(),"hcf-logger-");$folder=sys_get_temp_dir()."/hcf-logger-".bin2hex(random_bytes(5));mkdir($folder);
[$core,$sql,$store,$server,$world]=flowCore($db,$folder);$p=new HcfPlayer("Alice",$world);$core->getFactionManager()->observe($p);$sql->drain();
$state=new LoggerState();$r=$state->create("alice","Alice",["world"=>"world","x"=>500,"y"=>64,"z"=>500],[],microtime(true));$state->die("alice",$r["token"],microtime(true));
$store->replace("loggers",$state->snapshot());$store->flush();$sql->drain();$logger=$core->getLoggerManager();(new ReflectionProperty($logger,"state"))->setValue($logger,$state);
$p->getInventory()->setItem(0,new Item("diamond"));$p->getArmorInventory()->setItem(0,new Item("golden_helmet"));$p->getCursorInventory()->setItem(0,new Item("emerald"));$p->getOffHandInventory()->setItem(0,new Item("shield"));
loggerFlowCheck($logger->login($p),"reconexion autentica reconoce muerte persistida del logger");
loggerFlowCheck($p->getInventory()->contents===[] && $p->getArmorInventory()->contents===[] && $p->getCursorInventory()->contents===[] && $p->getOffHandInventory()->contents===[] && $p->xp===0,"muerte vacia inventario, armadura, cursor, offhand y experiencia antes de jugar");
loggerFlowCheck($p->loggerDeathReceipt()===$r["token"] && $p->saves===1 && $p->x===0 && $core->getCombatManager()->pvpRemaining($p)===3600,"recibo nativo acompaña limpieza, respawn y PvP Timer");
loggerFlowCheck($logger->isPending($p),"jugador espera confirmacion SQL sin bloquear el hilo");
$sql->drain();loggerFlowCheck(!$logger->isPending($p) && $store->collection("loggers")["alice"]["status"]==="resolved","confirmacion SQL libera la sesion y conserva tombstone de muerte");
$p->getInventory()->setItem(0,new Item("fresh-gear"));$p->getArmorInventory()->setItem(0,new Item("fresh-armor"));
loggerFlowCheck($logger->login($p) && $p->getInventory()->getItem(0)->kind==="fresh-gear" && $p->getArmorInventory()->getItem(0)->kind==="fresh-armor","otra conexion con el mismo recibo conserva equipo nuevo y no repite la muerte");
// SQL still says resolved, but the native provider did not retain the death receipt.
$stale=new HcfPlayer("Alice",$world);$stale->getInventory()->setItem(0,new Item("old-gear"));$logger->login($stale);$sql->drain();
loggerFlowCheck($stale->getInventory()->contents===[] && $stale->loggerDeathReceipt()===$r["token"],"SQL resuelto sin recibo nativo vuelve a limpiar el personaje antiguo");
$surviving=new LoggerState();$alive=$surviving->create("alice","Alice",["world"=>"world","x"=>500,"y"=>64,"z"=>500],[],microtime(true));(new ReflectionProperty($logger,"state"))->setValue($logger,$surviving);
$p->health=7;$p->getInventory()->setItem(0,new Item("survived-gear"));$logger->login($p);$sql->drain();
loggerFlowCheck($p->health===7.0 && $p->getInventory()->getItem(0)->kind==="survived-gear" && $surviving->get("alice")===null,"logger superviviente se retira sin curar ni reemplazar inventario");
$store->close();unlink($db);foreach(glob($folder."/*") as $f){unlink($f);}rmdir($folder);
echo "Reconexion de logger verificada con SQLite y recibos NBT reales.".PHP_EOL;
