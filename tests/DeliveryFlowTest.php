<?php

declare(strict_types=1);

require_once __DIR__ . "/support/FlowBootstrap.php";
use pocketmine\item\Item;
use pocketmine\Server;
use pocketmine\world\World;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;
use RyzeMCBE\HardCoreFactions\Messages;
use RyzeMCBE\HardCoreFactions\player\HcfPlayer;
use RyzeMCBE\HardCoreFactions\storage\StateStore;
function deliveryCheck(bool $ok,string $label) : void{if(!$ok){throw new RuntimeException($label);}echo "OK: ".$label.PHP_EOL;}

$db=tempnam(sys_get_temp_dir(),"hcf-delivery-");$folder=sys_get_temp_dir()."/hcf-delivery-".bin2hex(random_bytes(5));mkdir($folder);
[$core,$sql,$store,$server,$world]=flowCore($db,$folder);
$p=new HcfPlayer("Alice",$world); $server->players=["Alice"=>$p]; $core->getFactionManager()->observe($p);$sql->drain();
$key=(new Item("key"))->setCount(2);$key->getNamedTag()->setString("HCF_Crate","starter");$p->getInventory()->setItem(0,$key);
$prize=new Item("diamond");$id=$core->getDeliveryManager()->queue("alice",[$prize],[],"starter",messages:["confirmed reward"]);
deliveryCheck(count($p->getInventory()->contents)===1 && $p->getInventory()->getItem(0)->count===2,"SQL debe confirmar antes de consumir la llave o dar premios");
$sql->drainOne();
deliveryCheck($p->getInventory()->getItem(0)->count===1 && $p->getInventory()->contains($prize) && $p->saves===1,"una llave entrega premio y guarda recibo con inventario nativo");
$native=clone $p->saveNBT();
deliveryCheck($p->deliveryReceipt($id)!==null && $store->collection("deliveries")[$id]["status"]==="applied","entrega queda reconocida antes de confirmar el siguiente paso SQL");
deliveryCheck($p->messages===[],"premio pendiente de confirmacion no anuncia exito anticipado");
// Crash after native save, before SQL acknowledgement. The first driver is discarded.
$sql->db->close();
[$core2,$sql2,$store2,$server2,$world2]=flowCore($db,$folder);
$p2=new HcfPlayer("Alice",$world2);(new ReflectionMethod($p2,"initEntity"))->invoke($p2,$native);$server2->players=["Alice"=>$p2];
$core2->getDeliveryManager()->tick();$sql2->drain();
deliveryCheck($p2->getInventory()->getItem(0)->count===1 && count($p2->getInventory()->contents)===2 && $p2->saves===0,"reconexion entre guardado nativo y SQL no vuelve a gastar llave ni duplica premio");
deliveryCheck($store2->collection("deliveries")===[] && !$core2->getDeliveryManager()->pending($p2),"confirmaciones terminan y liberan al jugador sin espera bloqueante");
deliveryCheck($p2->messages===["confirmed reward"],"reconexion recupera aviso persistido una vez tras confirmar la entrega");
$core2->getDeliveryManager()->tick();$sql2->drain();deliveryCheck($p2->messages===["confirmed reward"],"repetir tick no duplica el aviso de premio");
$sale=(new Item("gold"))->setCount(3);$p2->getInventory()->setItem(4,$sale);
$core2->getDeliveryManager()->queue("alice",[],[],null,[$sale],90);
deliveryCheck($core2->getFactionManager()->state()->balance("alice")===0,"venta no acredita saldo antes del debito nativo");
$sql2->drain();
deliveryCheck(!$p2->getInventory()->contains($sale) && $core2->getFactionManager()->state()->balance("alice")===90,"venta debita objetos y acredita una sola vez en la transicion confirmada");
$core2->getDeliveryManager()->tick();$sql2->drain();
deliveryCheck($core2->getFactionManager()->state()->balance("alice")===90,"repetir ciclo de entrega no acredita dos veces la venta");
$core2->getDeliveryManager()->queue("alice",[],[],null,[$sale],90);$sql2->drain();
deliveryCheck($core2->getFactionManager()->state()->balance("alice")===90,"venta sin objetos se cancela sin regalar saldo");
$p2->getInventory()->full=true;$core2->getDeliveryManager()->queue("alice",[new Item("emerald")]);$sql2->drain();
deliveryCheck(count($world2->drops)===1 && $world2->drops[0]->kind==="emerald","inventario lleno libera exactamente el overflow de la entrega");
$core2->getDeliveryManager()->tick();$sql2->drain();deliveryCheck(count($world2->drops)===1,"overflow confirmado no se vuelve a tirar al siguiente ciclo");
$store2->close();unlink($db);foreach(glob($folder."/*") as $f){unlink($f);}rmdir($folder);
echo "Entregas verificadas con SQLite y NBT reales, inventarios y servidor simulados.".PHP_EOL;
