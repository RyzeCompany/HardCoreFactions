<?php

declare(strict_types=1);

require_once __DIR__ . "/support/FlowBootstrap.php";
require_once __DIR__ . "/support/EventDoubles.php";
use pocketmine\item\Item;
use RyzeMCBE\HardCoreFactions\conquest\ConquestState;
use RyzeMCBE\HardCoreFactions\item\ItemCodec;
use RyzeMCBE\HardCoreFactions\player\HcfPlayer;

function cqFailure(bool $ok, string $label) : void{if(!$ok){throw new RuntimeException($label);} echo "OK: " . $label . PHP_EOL;}
$db=tempnam(sys_get_temp_dir(),"hcf-conquest-fail-");$folder=sys_get_temp_dir()."/hcf-conquest-fail-".bin2hex(random_bytes(5));mkdir($folder);$active=null;
file_put_contents($folder."/conquest.yml",yaml_emit(["capture-seconds"=>60,"points-to-win"=>1,"winner-faction-points"=>7,"winner-crate"=>"Conquest","winner-keys"=>2]));
[$core,$sql,$store,$server,$world]=flowCore($db,$folder,static function(Throwable $e) use(&$active) : void{(new ReflectionMethod($active,"storageError"))->invoke($active,$e);});$active=$core;
$a=new HcfPlayer("Alice",$world);$a->permission=true;$server->players=["Alice"=>$a];$server->ops=["Alice"=>true];
$core->getFactionManager()->observe($a);$core->getCombatManager()->connect($a);$factions=$core->getFactionManager()->state();$factions->create("alice","Alpha",time());
$manager=$core->getConquestManager();$zones=[];
foreach(ConquestState::ZONES as $i=>$zone){$x=500+20*$i;$zones[$zone]=["world"=>"world","x1"=>$x,"x2"=>$x+4,"y1"=>64,"y2"=>64,"z1"=>500,"z2"=>504];}
(new ReflectionProperty($manager,"arenas"))->setValue($manager,["arena"=>["name"=>"Arena","world"=>"world","zones"=>$zones]]);
$crates=$core->getCrateManager();(new ReflectionProperty($crates,"crates"))->setValue($crates,["conquest"=>["name"=>"Conquest","key"=>ItemCodec::encode(new Item("key")),"keyFormat"=>"Conquest Key"]]);
$manager->execute($a,["start","Arena"]);$manager->tick();$sql->drain();
$state=(new ReflectionProperty($manager,"state"))->getValue($manager);$record=$state->active();$record["captures"]["red"]["since"]=time()-$record["rules"]["capture-seconds"]-1;(new ReflectionProperty($state,"active"))->setValue($state,$record);
$before=count($server->broadcasts);$sql->failNextWrite=true;$manager->tick();$sql->drain();
cqFailure(!$core->isReady()&&!$store->isReady(),"fallo SQL durante victoria mantiene el nucleo en estado protegido");
cqFailure(count($server->broadcasts)===$before&&$a->getInventory()->getContents()===[],"COMMIT fallido no anuncia victoria ni entrega llaves");
$stored=json_decode($sql->db->querySingle("SELECT payload FROM hcf_records WHERE collection='factions' AND record_id='alpha'"),true);
cqFailure(($stored["points"]??0)===0&&$sql->db->querySingle("SELECT COUNT(*) FROM hcf_records WHERE collection='deliveries'")===0,
    "rollback no deja premio de ranking ni outbox parcial");
cqFailure($sql->db->querySingle("SELECT COUNT(*) FROM hcf_records WHERE collection='events' AND record_id='conquest'")===1,
    "rollback conserva evento anterior en disco para recuperarlo tras reparar");
$core->getDeliveryManager()->tick();cqFailure($a->getInventory()->getContents()===[]&&$sql->waitCalls===0,"un tick tardio no aplica premios de una revision fallida ni espera SQL");
$server->players=[];$store->close();unlink($db);foreach(glob($folder."/*") as $file){unlink($file);}rmdir($folder);
