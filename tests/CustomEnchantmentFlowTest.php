<?php

declare(strict_types=1);

require_once __DIR__ . "/support/FlowBootstrap.php";
require_once __DIR__ . "/support/ClassDoubles.php";
require_once __DIR__ . "/support/EnchantmentDoubles.php";

use pocketmine\data\bedrock\EnchantmentIdMap;
use pocketmine\entity\effect\EffectInstance;
use pocketmine\entity\effect\VanillaEffects;
use pocketmine\event\block\BlockBreakEvent;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\event\entity\EntityDamageByChildEntityEvent;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\event\entity\EntityTeleportEvent;
use pocketmine\event\player\PlayerDeathEvent;
use pocketmine\event\player\PlayerItemConsumeEvent;
use pocketmine\event\player\PlayerMoveEvent;
use pocketmine\event\player\PlayerQuitEvent;
use pocketmine\item\Armor;
use pocketmine\item\Item;
use pocketmine\item\Pickaxe;
use pocketmine\item\Sword;
use pocketmine\item\VanillaItems;
use pocketmine\item\enchantment\EnchantmentInstance;
use pocketmine\item\enchantment\StringToEnchantmentParser;
use pocketmine\world\Position;
use RyzeMCBE\HardCoreFactions\item\ArmorEnchantment;
use RyzeMCBE\HardCoreFactions\item\CustomEnchantment;

$checks=0;
function enchantCheck(bool $ok, string $label) : void{global $checks;if(!$ok){throw new RuntimeException($label);}++$checks;echo "OK: $label\n";}
function enchanted(Item $item, string ...$keys) : Item{
    foreach($keys as $key){$type=StringToEnchantmentParser::getInstance()->parse($key);$item->addEnchantment(new EnchantmentInstance($type,$type->getMaxLevel()));}
    return $item;
}
function drainEnchantTasks(object $core) : void{
    $scheduler=$core->getScheduler();$tasks=$scheduler->tasks;$scheduler->tasks=[];
    foreach($tasks as $task){($task->closure)();}
}

ArmorEnchantment::register();CustomEnchantment::register();CustomEnchantment::register();
$keys=["glowing","implants","gappler","nutrition","water_breathing","smelting_touch","recover","rage","gears"];
foreach($keys as $i=>$key){enchantCheck(EnchantmentIdMap::getInstance()->fromId(10006+$i)===StringToEnchantmentParser::getInstance()->parse($key),"ID estable y parser nativo para $key");}
enchantCheck(EnchantmentIdMap::getInstance()->fromId(10001)===StringToEnchantmentParser::getInstance()->parse("speed"),"se conservan IDs y nombres de los cinco enchants anteriores");
enchantCheck(CustomEnchantment::level(enchanted(new Armor(),"glowing"),"glowing")===1 && CustomEnchantment::level(enchanted(new Sword("diamond_sword"),"glowing"),"glowing")===0,"Glowing requiere casco real incluso con NBT aplicado a espada");
enchantCheck(CustomEnchantment::level(enchanted(new Armor("diamond_chestplate",1),"implants"),"implants")===0,"los enchants de casco no funcionan en otra pieza de armadura");
enchantCheck(CustomEnchantment::level(enchanted(new Pickaxe("diamond_pickaxe"),"smelting_touch"),"smelting_touch")===1 && CustomEnchantment::level(enchanted(new Sword("diamond_sword"),"smelting_touch"),"smelting_touch")===0,"Smelting Touch requiere pico");
enchantCheck(CustomEnchantment::level(enchanted(new Sword("diamond_sword"),"rage","gears"),"gears")===3 && StringToEnchantmentParser::getInstance()->parse("rage")->getMaxLevel()===2,"niveles maximos II y III de Rage y Gears");

$db=tempnam(sys_get_temp_dir(),"hcf-enchants-");$folder=sys_get_temp_dir()."/hcf-enchants-".bin2hex(random_bytes(5));mkdir($folder);
[$core,$sql,$store,,$world]=flowCore($db,$folder);
$server=new EnchantmentTestServer($world);$core->setTestServer($server);
$a=new EnchantmentTestPlayer("Alice",$world);$b=new EnchantmentTestPlayer("Bob",$world);$server->players=["Alice"=>$a,"Bob"=>$b];
foreach($server->players as $player){$core->getFactionManager()->observe($player);$core->getCombatManager()->connect($player);}$sql->drain();
$manager=$core->getCustomEnchantmentManager();$classes=$core->getClassManager();$game=$core->getGameplayManager();
$a->getArmorInventory()->setHelmet(enchanted(new Armor(),"glowing","water_breathing"));$classes->tick();
enchantCheck($a->getEffects()->get(VanillaEffects::NIGHT_VISION())?->getAmplifier()===0 && $a->getEffects()->get(VanillaEffects::WATER_BREATHING())?->getAmplifier()===0,"casco equipado activa vision nocturna I y respiracion acuatica I");
$a->getArmorInventory()->setHelmet(VanillaItems::AIR());$classes->tick();
enchantCheck($a->getEffects()->get(VanillaEffects::NIGHT_VISION())===null && $a->getEffects()->get(VanillaEffects::WATER_BREATHING())===null,"quitar casco retira sus efectos");
foreach(['speed'=>2,'jump_boost'=>2,'fire_resistance'=>1,'invisibility'=>1,'night_vision'=>1] as $key=>$maximum){
    $type=StringToEnchantmentParser::getInstance()->parse($key);
    enchantCheck($type->getMaxLevel()===$maximum,'maximo acordado para '.$key);
    for($level=1;$level<=$maximum;++$level){
        $armor=new Armor();$armor->addEnchantment(new EnchantmentInstance($type,$level));$a->getArmorInventory()->setHelmet($armor);$classes->tick();
        $method=strtoupper($key);$effect=VanillaEffects::$method();
        enchantCheck($a->getEffects()->get($effect)?->getAmplifier()===$level-1,$key.' aplica su potencia real en nivel '.$level);
        $a->getArmorInventory()->setHelmet(VanillaItems::AIR());$classes->tick();
    }
}
$potion=new EffectInstance(VanillaEffects::NIGHT_VISION(),40,0);$a->getEffects()->add($potion);$a->getArmorInventory()->setHelmet(enchanted(new Armor(),"glowing"));$classes->tick();
$a->getArmorInventory()->setHelmet(VanillaItems::AIR());$classes->tick();
enchantCheck($a->getEffects()->get(VanillaEffects::NIGHT_VISION())?->getDuration()<=40 && $a->getEffects()->get(VanillaEffects::NIGHT_VISION())!==null,"quitar Glowing restaura pocion previa sin borrarla");
$a->getEffects()->remove(VanillaEffects::NIGHT_VISION());
$settings=new ReflectionProperty($manager,"settings");$configuration=$settings->getValue($manager);$configuration["nutrition"]["chance-percent"]=100;$configuration["implants"]["interval-seconds"]=2;$settings->setValue($manager,$configuration);
$a->getArmorInventory()->setHelmet(enchanted(new Armor(),"implants"));
$move=fn()=>new PlayerMoveEvent($a,$a->getPosition(),new Position(501,64,500,$world));
$manager->onMove($move());$manager->tick();$server->tick+=20;$manager->onMove($move());$manager->tick();
enchantCheck($a->food===11.0,"Implants alimenta lentamente mientras camina segun configuracion");
$server->tick+=40;$manager->tick();enchantCheck($a->food===11.0,"estar inmovil no alimenta con Implants");
$cancelled=$move();$manager->onMove($cancelled);$cancelled->cancel();$server->tick+=20;$manager->tick();
enchantCheck($a->food===11.0,"movimiento cancelado despues de MONITOR no da comida");
$a->flying=true;$manager->onMove($move());$manager->tick();$a->flying=false;$a->onGround=false;$manager->onMove($move());$manager->tick();$a->onGround=true;
enchantCheck($a->food===11.0,"volar y desplazarse en el aire no cuentan como caminar");
$a->getArmorInventory()->setHelmet(enchanted(new Armor(),"nutrition"));
$hit=new EntityDamageByEntityEvent($a,$b);$manager->onHit($hit);drainEnchantTasks($core);
enchantCheck($a->food===12.0,"Nutrition alimenta por impacto cuerpo a cuerpo valido");
$hit=new EntityDamageByEntityEvent($a,$b);$manager->onHit($hit);$hit->cancel();drainEnchantTasks($core);
enchantCheck($a->food===12.0,"cancelacion posterior no permite alimentacion Nutrition");
$hit=new EntityDamageByEntityEvent($a,$b);$hit->setBaseDamage(0);$manager->onHit($hit);
$arrow=new EntityDamageByChildEntityEvent($a,$b,EntityDamageEvent::CAUSE_PROJECTILE);$manager->onHit($arrow);drainEnchantTasks($core);
enchantCheck($a->food===12.0,"daño cero y proyectiles no activan Nutrition");
$a->food=19.5;$manager->onHit(new EntityDamageByEntityEvent($a,$b));drainEnchantTasks($core);enchantCheck($a->food===20.0,"comida se limita al maximo nativo sin añadir saturacion");
$a->food=10;$configuration["nutrition"]["chance-percent"]=0;$settings->setValue($manager,$configuration);$manager->onHit(new EntityDamageByEntityEvent($a,$b));drainEnchantTasks($core);
enchantCheck($a->food===10.0,"Nutrition respeta probabilidad cero");
$a->getArmorInventory()->setHelmet(enchanted(new Armor(),"gappler"));$game->onEaten(new PlayerItemConsumeEvent($a,VanillaItems::GOLDEN_APPLE()));
enchantCheck($game->cooldown($a,"Apple")===20,"Gappler reduce manzana dorada normal a veinte segundos");
$game->onEaten(new PlayerItemConsumeEvent($a,VanillaItems::ENCHANTED_GOLDEN_APPLE()));enchantCheck($game->cooldown($a,"Gapple")===3600,"Gappler conserva el cooldown independiente de manzana encantada");
$eat=new PlayerItemConsumeEvent($a,VanillaItems::GOLDEN_APPLE());$eat->cancel();$game->setCooldown($a,"Apple",0);$game->onEaten($eat);
enchantCheck($game->cooldown($a,"Apple")===0,"consumo cancelado no inicia Gappler");

$a->getInventory()->setItemInHand(enchanted(new Sword("diamond_sword"),"recover","rage","gears"));
$hit=new EntityDamageByEntityEvent($a,$b);$manager->captureWeapon($hit);$manager->onHit($hit);$a->getInventory()->setItemInHand(VanillaItems::AIR());$b->lastDamage=$hit;$b->alive=false;
$core->getCombatManager()->death($b); // Real death listeners may already have granted the victim's PvP Timer.
$death=new PlayerDeathEvent($b);$manager->onDeath($death);
enchantCheck($a->getEffects()->get(VanillaEffects::STRENGTH())?->getAmplifier()===1 && $a->getEffects()->get(VanillaEffects::STRENGTH())?->getDuration()===200,"Rage concede fuerza II por diez segundos usando arma del golpe mortal");
enchantCheck($a->getEffects()->get(VanillaEffects::SPEED())?->getAmplifier()===2 && $a->getEffects()->get(VanillaEffects::SPEED())?->getDuration()===600,"Gears concede velocidad III por treinta segundos");
enchantCheck($a->getEffects()->get(VanillaEffects::REGENERATION())?->getAmplifier()===1 && $a->getEffects()->get(VanillaEffects::ABSORPTION())?->getDuration()===2400,"Recover aplica regeneracion y absorcion configuradas");
$strong=new EffectInstance(VanillaEffects::STRENGTH(),1200,3);$a->getEffects()->add($strong);$manager->onDeath($death);
enchantCheck($a->getEffects()->get(VanillaEffects::STRENGTH())===$strong,"repetir mismo evento de muerte no vuelve a procesar la recompensa");
$a->getEffects()->remove(VanillaEffects::STRENGTH());$a->getEffects()->remove(VanillaEffects::SPEED());
foreach(['rage'=>['STRENGTH',2,200],'gears'=>['SPEED',3,600]] as $key=>[$effectName,$maximum,$ticks]){
    for($level=1;$level<=$maximum;++$level){
        $b->alive=true;$core->getCombatManager()->execute($b,['enable']);
        $weapon=new Sword('diamond_sword');$weapon->addEnchantment(new EnchantmentInstance(StringToEnchantmentParser::getInstance()->parse($key),$level));
        $a->getInventory()->setItemInHand($weapon);$a->getEffects()->remove(VanillaEffects::$effectName());
        $hit=new EntityDamageByEntityEvent($a,$b);$manager->captureWeapon($hit);$manager->onHit($hit);$b->lastDamage=$hit;$manager->onDeath(new PlayerDeathEvent($b));
        $effect=$a->getEffects()->get(VanillaEffects::$effectName());
        enchantCheck($effect?->getAmplifier()===$level-1&&$effect?->getDuration()===$ticks,$key.' mejora potencia por nivel '.$level.' y conserva duracion');
        $a->getEffects()->remove(VanillaEffects::$effectName());
    }
}
$b->alive=true;$core->getCombatManager()->execute($b,["enable"]);$a->getInventory()->setItemInHand(enchanted(new Sword("diamond_sword"),"rage"));
$blocked=new EntityDamageByEntityEvent($a,$b);$manager->captureWeapon($blocked);$manager->onHit($blocked);$blocked->cancel();$b->lastDamage=$blocked;$manager->onDeath(new PlayerDeathEvent($b));
enchantCheck($a->getEffects()->get(VanillaEffects::STRENGTH())===null,"golpe mortal cancelado no concede bonus");
$b->lastDamage=new EntityDamageEvent($b,EntityDamageEvent::CAUSE_FALL);$manager->onDeath(new PlayerDeathEvent($b));
enchantCheck($a->getEffects()->get(VanillaEffects::STRENGTH())===null,"muerte ambiental no concede bonus por tener una espada");
$arrow=new EntityDamageByChildEntityEvent($a,$b,EntityDamageEvent::CAUSE_PROJECTILE);$manager->captureWeapon($arrow);$manager->onHit($arrow);$b->lastDamage=$arrow;$manager->onDeath(new PlayerDeathEvent($b));
enchantCheck($a->getEffects()->get(VanillaEffects::STRENGTH())===null,"flecha no activa encantamientos de la espada en mano");
$core->getFactionManager()->state()->create("alice","Alpha",time());$core->getFactionManager()->state()->invite("alice","bob",time());$core->getFactionManager()->state()->join("bob","Alpha",time());
$friendly=new EntityDamageByEntityEvent($a,$b);$manager->captureWeapon($friendly);$manager->onHit($friendly);$b->lastDamage=$friendly;$manager->onDeath(new PlayerDeathEvent($b));
enchantCheck($a->getEffects()->get(VanillaEffects::STRENGTH())===null,"aliados no conceden bonus de muerte");

$pick=enchanted(new Pickaxe("diamond_pickaxe"),"smelting_touch");
$ore=new class{public function getTypeId() : int{return \pocketmine\block\BlockTypeIds::DEEPSLATE_IRON_ORE;}};
$break=new BlockBreakEvent($a,$ore,$pick,false,[VanillaItems::RAW_IRON()->setCount(4),new Item("diamond"),new Item("raw_beef")],3);$manager->onBreak($break);
enchantCheck(array_map(fn(Item $i)=>[$i->kind,$i->getCount()],$break->getDrops())===[["iron_ingot",4],["diamond",1],["raw_beef",1]] && $break->getXpDropAmount()===3,"Smelting Touch conserva cantidades de Fortune, drops extra y XP al cocinar mineral");
$break=new BlockBreakEvent($a,$ore,$pick,false,[new Item("iron_ore")]);$manager->onBreak($break);enchantCheck($break->getDrops()[0]->kind==="iron_ingot","mineral obtenido con Silk Touch tambien se cocina por receta nativa");
$debris=new class{public function getTypeId() : int{return \pocketmine\block\BlockTypeIds::ANCIENT_DEBRIS;}};
$break=new BlockBreakEvent($a,$debris,$pick,false,[new Item("ancient_debris")]);$manager->onBreak($break);enchantCheck($break->getDrops()[0]->kind==="netherite_scrap","Smelting Touch tambien usa receta nativa de escombros ancestrales");
$stone=new class{public function getTypeId() : int{return -1;}};
$break=new BlockBreakEvent($a,$stone,$pick,false,[new Item("raw_iron")]);$manager->onBreak($break);enchantCheck($break->getDrops()[0]->kind==="raw_iron","un bloque no mineral mantiene todos sus drops");
$break=new BlockBreakEvent($a,$ore,$pick,false,[new Item("raw_iron")]);$break->cancel();$manager->onBreak($break);enchantCheck($break->getDrops()[0]->kind==="raw_iron","bloque protegido/cancelado no modifica drops");
$break=new BlockBreakEvent($a,$ore,new Pickaxe("diamond_pickaxe"),false,[new Item("raw_iron")]);$manager->onBreak($break);enchantCheck($break->getDrops()[0]->kind==="raw_iron","pico sin Smelting Touch mantiene drops nativos");
$a->spectator=true;$a->getArmorInventory()->setHelmet(enchanted(new Armor(),"glowing"));enchantCheck(!$manager->hasHelmet($a,"glowing"),"espectador no activa enchants");$a->spectator=false;
$pending=new ReflectionProperty($core->getLoggerManager(),"pending");$pending->setValue($core->getLoggerManager(),["alice"=>true]);enchantCheck(!$manager->hasHelmet($a,"glowing"),"estado HCF pendiente bloquea efectos");$pending->setValue($core->getLoggerManager(),[]);
$manager->onTeleport(new EntityTeleportEvent($a,$a->getPosition(),new Position(600,64,500,$world)));$manager->onQuit(new PlayerQuitEvent($a));$manager->shutdown();
enchantCheck((new ReflectionProperty($manager,"lastMove"))->getValue($manager)===[],"teleport, desconexion y apagado limpian seguimiento de movimiento");
$core->getFactionManager()->flush();$sql->drain();$server->players=[];$store->close();unlink($db);foreach(glob($folder."/*") as $file){unlink($file);}rmdir($folder);
echo "$checks comprobaciones de enchants con SQLite real y API/efectos simulados.\n";
