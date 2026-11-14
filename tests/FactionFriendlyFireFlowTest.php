<?php
declare(strict_types=1);
require_once __DIR__.'/support/FlowBootstrap.php';

use pocketmine\player\Player;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\event\entity\EntityCombustByEntityEvent;
use pocketmine\entity\projectile\Projectile;
use RyzeMCBE\HardCoreFactions\faction\FactionListener;
use RyzeMCBE\HardCoreFactions\faction\FactionManager;

function friendlyEventCheck(bool $condition,string $message):void{
    if(!$condition){throw new RuntimeException($message);}
    echo 'OK: '.$message.PHP_EOL;
}
$db=tempnam(sys_get_temp_dir(),'hcf-ff-');
$folder=sys_get_temp_dir().'/hcf-ff-'.bin2hex(random_bytes(5));mkdir($folder);
[$core,$sql,$store,$server,$world]=flowCore($db,$folder);
$a=new Player('Alice',$world);$b=new Player('Bob',$world);
$a->x=500;$a->z=500;$b->x=500;$b->z=501;
$server->players=['Alice'=>$a,'Bob'=>$b];
$factions=$core->getFactionManager();
$factions->observe($a);$factions->observe($b);
$sa=FactionManager::uuid($a);$sb=FactionManager::uuid($b);
$state=$factions->state();$state->create($sa,'Alpha',time());
$state->invite($sa,$sb,time());$state->join($sb,'Alpha',time());
$listener=new FactionListener($factions);
$combat=$core->getCombatManager();
$damage=function(object $attacker) use($a,$b,$listener,$combat):EntityDamageByEntityEvent{
    $ev=new EntityDamageByEntityEvent($attacker,$b,$attacker instanceof Projectile?
        EntityDamageEvent::CAUSE_PROJECTILE:EntityDamageEvent::CAUSE_ENTITY_ATTACK);
    $listener->onDamage($ev);
    $combat->protectDamage($ev);
    $combat->acceptedHit($ev);
    return $ev;
};
friendlyEventCheck($damage($a)->isCancelled() && $combat->tagRemaining($a)===0,
    'Fuego amigo bloqueado por defecto, sin tag de combate');
friendlyEventCheck($damage(new Projectile($a))->isCancelled(),
    'Proyectil de un compañero tambien se cancela');
$state->setFriendlyFireOptIn($sa,true);
friendlyEventCheck($damage($a)->isCancelled(),
    'Opt-in unilateral sigue sin permitir el golpe');
$state->setFriendlyFireOptIn($sb,true);
$allowedHit=$damage($a);
echo 'DEBUG FRIENDLY FIRE: cancelled='.(int)$allowedHit->isCancelled().' tagA='.$combat->tagRemaining($a).' tagB='.$combat->tagRemaining($b).' posA='.json_encode([$a->getPosition()->getFloorX(),$a->getPosition()->getFloorZ()]).' posB='.json_encode([$b->getPosition()->getFloorX(),$b->getPosition()->getFloorZ()]).PHP_EOL;
friendlyEventCheck(!$allowedHit->isCancelled() && $combat->tagRemaining($a)>0 &&
    $combat->tagRemaining($b)>0,'Combate consensuado hace dano e inicia tag a ambos');
$fire=new EntityCombustByEntityEvent(new Projectile($a),$b);
$combat->protectCombust($fire);
friendlyEventCheck(!$fire->isCancelled(),'Fuego del proyectil consensuado sigue reglas de combate');
$state->setRankPermission($sa,'guest','friendly-fire',false);
friendlyEventCheck($damage($a)->isCancelled(),'Bloqueo por rango detiene ataques directos');
$fireDenied=new EntityCombustByEntityEvent(new Projectile($a),$b);
$combat->protectCombust($fireDenied);
friendlyEventCheck($fireDenied->isCancelled(),'Bloqueo por rango tambien detiene incendio de flechas');
$state->setRankPermission($sa,'guest','friendly-fire',true);
$state->setFriendlyFireOptIn($sb,false);
friendlyEventCheck($damage(new Projectile($a))->isCancelled(),'Opt-out personal protege contra proyectiles');
$factions->flush();$sql->drain();$store->close();unlink($db);
foreach(glob($folder.'/*') as $file){unlink($file);}rmdir($folder);
echo 'FACTION_FRIENDLY_FIRE_EVENTS_OK'.PHP_EOL;
