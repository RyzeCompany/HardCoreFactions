<?php

declare(strict_types=1);

$nativeRoot=getenv("POCKETMINE_API_ROOT") ?: __DIR__."/../vendor/ryzemcbe/ryzemp";
if(!is_file($nativeRoot."/src/command/Command.php")){
    echo "SKIP: set POCKETMINE_API_ROOT to the Composer-installed RyzeMP API.\n";exit(0);
}
require_once __DIR__."/support/FlowBootstrap.php";
require_once __DIR__."/support/ClassDoubles.php";
require_once __DIR__."/support/AirDropDoubles.php";
// Load the native interface before defining the test command map.
require_once $nativeRoot."/src/command/CommandMap.php";
require_once __DIR__."/support/NativeCommandDoubles.php";
spl_autoload_register(static function(string $class) use($nativeRoot) : void{
    foreach(["pocketmine\\command\\" => "/src/command/", "CortexPE\\Commando\\" => "/lib/commando/src/CortexPE/Commando/"] as $prefix => $path){
        if(str_starts_with($class, $prefix)){
            $file = $nativeRoot . $path . str_replace("\\", "/", substr($class, strlen($prefix))) . ".php";
            if(is_file($file)){require_once $file;}
            return;
        }
    }
},true,true);

use pocketmine\player\Player;
use RyzeMCBE\HardCoreFactions\command\CommandCatalog;
use RyzeMCBE\HardCoreFactions\command\CommandRegistry;
use RyzeMCBE\HardCoreFactions\command\HcfArgument;
use RyzeMCBE\HardCoreFactions\command\HcfCommand;
function commandCheck(bool $ok,string $label) : void{if(!$ok){throw new RuntimeException($label);}echo "OK: ".$label.PHP_EOL;}
$db=tempnam(sys_get_temp_dir(),"hcf-commands-");$folder=sys_get_temp_dir()."/hcf-commands-".bin2hex(random_bytes(5));mkdir($folder);
[$core,$sql,$store,$server,$world]=flowCore($db,$folder);$a=new Player("Alice",$world);$b=new Player("Bob",$world);$server->players=["Alice"=>$a,"Bob"=>$b];$server->ops=["Alice"=>true];$a->permission=$b->permission=true;$b->permissionOverrides["faction.command.use"]=false;
foreach($server->players as $p){$core->getFactionManager()->observe($p);$core->getCombatManager()->connect($p);}$sql->drain();
$foreignPlugin=new \pocketmine\plugin\PluginBase($folder);
$makeRoute=static fn($owner,string $name)=>new class($owner,$name) extends \CortexPE\Commando\BaseCommand{
    protected function prepare() : void{$this->setPermission("hardcorefactions.faction.use");}
    public function onRun(\pocketmine\command\CommandSender $sender,string $aliasUsed,array $args) : void{}
};
$foreign=$makeRoute($foreignPlugin,"foreign");$obsolete=$makeRoute($core,"obsolete");$server->getCommandMap()->register("foreignplugin",$foreign);$server->getCommandMap()->register("hardcorefactions",$obsolete);
// Diagnostic commands are available in the experimental build without a
// marker, but are not registered before CommandRegistry starts.
commandCheck($server->getCommandMap()->getCommand('crateprobe')===null &&
    $server->getCommandMap()->getCommand('crateprobenative')===null,
    'diagnostic commands are absent before registry initialization');
$registry=new CommandRegistry($core);(new ReflectionProperty($core,"commandRegistry"))->setValue($core,$registry);$map=$server->getCommandMap();
commandCheck(realpath((new ReflectionClass(\CortexPE\Commando\BaseCommand::class))->getFileName()) === realpath($nativeRoot . "/lib/commando/src/CortexPE/Commando/BaseCommand.php"), "el parser real procede de RyzeMP instalado con Composer");
$nativeOverloads = \pocketmine\command\CommandMetadata::forProtocol($map->getCommand('abilities'), $a, 2225);
commandCheck(count($nativeOverloads) === count($map->getCommand('abilities')->getNetworkOverloads($a)), "la API nativa conserva las variantes del catalogo HCF");
$commandoProbe=$map->getCommand('crateprobe');
$nativeProbe=$map->getCommand('crateprobenative');
commandCheck($commandoProbe instanceof \RyzeMCBE\HardCoreFactions\command\CrateProbeCommando &&
    $nativeProbe instanceof \RyzeMCBE\HardCoreFactions\command\CrateProbeNative &&
    $commandoProbe->getSubCommands()===[],
    'diagnostic B registers standalone Commando and direct native commands without subcommands');
foreach([2193, 2225] as $protocol){
    foreach(['crateprobe'=>$commandoProbe,'crateprobenative'=>$nativeProbe] as $label=>$probe){
        $overloads=\pocketmine\command\CommandMetadata::forProtocol($probe,$a,$protocol);
        $parameters=$overloads[0]->getParameters()??[];
        commandCheck(count($overloads)===1 && count($parameters)===2 &&
            $parameters[0]->paramName==='namecrate' && $parameters[0]->enum?->getValues()===['King','Zeus'] &&
            $parameters[1]->paramName==='effect' && $parameters[1]->enum?->getValues()===['NONE','HEART'] &&
            !$parameters[0]->isOptional && !$parameters[1]->isOptional,
            'diagnostic B '.$label.' announces exact enums for protocol '.$protocol);
        commandCheck(\pocketmine\command\CommandMetadata::forProtocol($probe,$b,$protocol)===[],
            'diagnostic B '.$label.' is hidden for non-operator');
    }
}
$a->messages=[];
$map->dispatch($a,'crateprobe King HEART');
$map->dispatch($a,'crateprobenative Zeus NONE');
commandCheck(str_contains(implode('\n',$a->messages),'CrateProbe Commando OK: King HEART') &&
    str_contains(implode('\n',$a->messages),'CrateProbe Native OK: Zeus NONE'),
    'diagnostic B exercises both independent parsers without changing crate data');
$currentType = $map->getCommand('sc')->getNetworkOverloads($a)[0]->getParameters()[0]->paramType;
$legacyType = \pocketmine\command\CommandMetadata::forProtocol($map->getCommand('sc'), $a, 649)[0]->getParameters()[0]->paramType;
commandCheck($legacyType === 58 && $currentType === 70 && $map->getCommand('sc')->getNetworkOverloads($a)[0]->getParameters()[0]->paramType === 70, "RyzeMP adapta tipos por protocolo sin mutar la definicion HCF");

commandCheck($map->getCommand("foreign")===$foreign && $map->getCommand("obsolete")===null,"registro reemplaza solo rutas del propio nucleo y conserva otros plugins");
$b->messages=[];$map->dispatch($b,'leaderboard balance');
commandCheck(str_contains(implode('\n',$b->messages),'Balance'),'leaderboard balance funciona por la ruta publica nativa');
$b->messages=[];$map->dispatch($b,'leaderboard kd');
commandCheck(str_contains(implode('\n',$b->messages),'KDR'),'kd conserva el alias de categoria en el parser nativo');
$b->messages=[];$map->dispatch($b,'top spawn balance');$sql->drain();
commandCheck($store->collection('top-npcs')===[]&&str_contains(implode('\n',$b->messages),'permissions'),'alias top conserva la restriccion OP al ejecutar');
$topOverloads=$map->getCommand('tops')->getNetworkOverloads($a);$spawnTypes=[];
foreach($topOverloads as $overload){$parameters=$overload->getParameters();if((($parameters[0]??null)?->enum?->getValues()??[])===['spawn']){$spawnTypes=$parameters[1]->enum->getValues();}}
commandCheck($spawnTypes===['kills','kdr','ftop','balance'],'tops spawn autocompleta exactamente las cuatro categorias acordadas');
$effectOptions=[];
foreach($topOverloads as $overload){$p=$overload->getParameters();$action=($p[0]??null)?->enum?->getValues()??[];if(count($action)===1&&in_array($action[0],['setemote','setparticle','list'],true)){$effectOptions[$action[0]]=$p;}}
commandCheck(($effectOptions['setemote'][1]->enum?->getValues()??[])===['kills','kdr','ftop','balance']&&in_array('wave',$effectOptions['setemote'][2]->enum?->getValues()??[],true),'tops setemote sugiere categoria y catalogo comun de emotes');
commandCheck(in_array('heart',$effectOptions['setparticle'][2]->enum?->getValues()??[],true)&&!in_array('wave',$effectOptions['setparticle'][2]->enum?->getValues()??[],true),'tops setparticle utiliza solo el catalogo de particulas');
commandCheck(($effectOptions['setparticle'][2]->enum?->getValues()??[])===\RyzeMCBE\HardCoreFactions\npc\NpcEffectRegistry::particles()&&count($effectOptions['setparticle'][2]->enum->getValues())===27,'tops autocompleta los 26 efectos nuevos y anteriores junto con none');
commandCheck(($effectOptions['list'][1]->enum?->getValues()??[])===['emotes','particles'],'tops list autocompleta ambas categorias de efectos');
$a->messages=[];$map->dispatch($a,'tops list emotes');
commandCheck(str_contains(implode('\n',$a->messages),'wave')&&!str_contains(implode('\n',$a->messages),'flame'),'ruta nativa de tops list conserva filtro de categoria');
$a->messages=[];$map->dispatch($a,'tops setemote kills wave');
commandCheck(str_contains(implode('\n',$a->messages),'No existe')&&$store->collection('top-npcs')===[],'ruta nativa selecciona top por tipo sin crear uno ausente');
$b->messages=[];$map->dispatch($b,'tops setparticle balance heart');
commandCheck($store->collection('top-npcs')===[]&&str_contains(implode('\n',$b->messages),'permissions'),'edicion de efectos mantiene restriccion OP en parser nativo');
$definitions=CommandCatalog::definitions();$manifest=yaml_parse_file(__DIR__."/../plugin.yml")["commands"];
$beforeMoney = $core->getFactionManager()->state()->balance('bob');
$a->permissionOverrides['hardcorefactions.economy.use'] = false;
$map->dispatch($a, 'money give Bob 100'); $sql->drain();
commandCheck($core->getFactionManager()->state()->balance('bob') === $beforeMoney + 100, 'OP usa money give por Commando aunque el permiso general sea falso');
$map->dispatch($a, 'money take Bob 25'); $sql->drain();
commandCheck($core->getFactionManager()->state()->balance('bob') === $beforeMoney + 75, 'money take conserva accion y cantidad en subcomando real');
$b->messages = []; $map->dispatch($b, 'money give Bob 999'); $sql->drain();
commandCheck($core->getFactionManager()->state()->balance('bob') === $beforeMoney + 75 && str_contains(implode('\n', $b->messages), 'permissions'), 'jugador sin OP no puede modificar dinero aunque tenga permisos generales');
$map->dispatch($a, 'money give Bob 1.5'); $sql->drain();
commandCheck($core->getFactionManager()->state()->balance('bob') === $beforeMoney + 75, 'Commando rechaza cantidades decimales antes de ejecutar money give');
$console = new \pocketmine\command\ConsoleCommandSender($server, new stdClass());
$map->dispatch($console, 'money give Bob 10'); $map->dispatch($console, 'money take Bob 5'); $sql->drain();
commandCheck($core->getFactionManager()->state()->balance('bob') === $beforeMoney + 80, 'consola ejecuta ambos subcomandos money mediante Commando');
commandCheck(count($map->getCommand('money')->getNetworkOverloads($b)) === 1 && count($map->getCommand('money')->getNetworkOverloads($a)) === 3, 'autocompletado de give y take solo aparece para administracion');
unset($a->permissionOverrides['hardcorefactions.economy.use']);
$b->permissionOverrides['hardcorefactions.prefix.npc.admin'] = false;
$a->permissionOverrides['hardcorefactions.prefix.use'] = false;
$a->messages = []; $map->dispatch($a, 'prefix npc list emotes');
commandCheck(str_contains(implode('\n', $a->messages), 'wave') && !str_contains(implode('\n', $a->messages), 'flame'), 'prefix npc usa subcomando Commando real y conserva categoria');
commandCheck($map->getCommand('prefix')->testPermissionSilent($a), 'OP conserva acceso a /prefix con permiso general explicitamente denegado');
unset($a->permissionOverrides['hardcorefactions.prefix.use']);
$a->messages = []; $map->dispatch($a, 'prefix npc setparticle heart');
commandCheck(str_contains(implode('\n', $a->messages), '/prefix npc spawn'), 'parser de prefix npc conserva accion y valor originales');
$b->messages = []; $map->dispatch($b, 'prefix npc spawn');
commandCheck($store->collection('prefix-npc') === [] && str_contains(implode('\n', $b->messages), 'permissions'), 'Commando bloquea administracion de NPC de prefijos sin permiso');
$prefixOptions = [];
foreach($map->getCommand('prefix')->getNetworkOverloads($a) as $overload){
    $p = $overload->getParameters();
    if((($p[0] ?? null)?->enum?->getValues() ?? []) === ['npc']){
        $actions = ($p[1] ?? null)?->enum?->getValues() ?? [];
        if(count($actions) === 1){$prefixOptions[$actions[0]] = $p;}
    }
}
commandCheck(($prefixOptions['setemote'][2]->enum?->getValues() ?? []) === \RyzeMCBE\HardCoreFactions\npc\NpcEffectRegistry::emotes() &&
    ($prefixOptions['setparticle'][2]->enum?->getValues() ?? []) === \RyzeMCBE\HardCoreFactions\npc\NpcEffectRegistry::particles(), 'prefix npc autocompleta el catalogo compartido segun la accion');
commandCheck(count($map->getCommand('prefix')->getNetworkOverloads($b)) === 1, 'jugador conserva /prefix publico y no ve variantes administrativas');
commandCheck(array_diff(array_keys($manifest),array_keys($definitions))===[] && count($manifest)===62,"los 62 comandos principales tienen esquema y registro nativo");
foreach($manifest as $name=>$metadata){commandCheck($map->getCommand($name) instanceof HcfCommand,"registro estructurado de /".$name);foreach($metadata["aliases"]??[] as $alias){commandCheck($map->getCommand($alias)===$map->getCommand($name),"alias /".$alias." conserva su comando");}}
$map->dispatch($a,"fac create Alpha");$sql->drain();commandCheck($core->getFactionManager()->state()->getFactionId("alice")==="alpha","alias de faccion ejecuta create con el manejador real");
$map->dispatch($a,"f invite Bob");$map->dispatch($b,"f join Alpha");$sql->drain();commandCheck($core->getFactionManager()->state()->getFactionId("bob")==="alpha","invite y alias join conservan las reglas de faccion");
$map->dispatch($a,"f promote Bob");$sql->drain();commandCheck(in_array("bob",$core->getFactionManager()->state()->info("alpha",time())["coLeaders"],true),"promote conserva el rol Co-Leader");
$map->dispatch($a,"f setbalance Alpha 1000");$sql->drain();$map->dispatch($b,"f setbalance Alpha 9000");commandCheck($core->getFactionManager()->state()->factionBalance("alpha")===1000,"permiso administrativo se comprueba al ejecutar subcomandos");
$map->dispatch($a,"f setbalance Alpha nope");$map->dispatch($a,"f setpoints Alpha 99999999999999999999999");commandCheck($core->getFactionManager()->state()->factionBalance("alpha")===1000,"argumentos invalidos y overflow no alcanzan operaciones administrativas");
$before=$core->getFactionManager()->state()->balance("bob");$core->getFactionManager()->state()->adjustBalance("alice",100);$map->dispatch($a,"pay Bob 25");$sql->drain();commandCheck($core->getFactionManager()->state()->balance("bob")===$before+25,"pay conserva debito y credito por SQLite");
$spaced=new Player("Space Name",$world);$server->players["Space Name"]=$spaced;$core->getFactionManager()->observe($spaced);$map->dispatch($a,'pay "Space Name" 10');$sql->drain();
commandCheck($core->getFactionManager()->state()->balance("space name")===10 && $map->getCommand("pay")->getRawArguments()===["Space Name","10"],"nombres entre comillas conservan tokens originales y reciben el pago");
$map->dispatch($a, 'money give "Space Name" 20'); $map->dispatch($a, 'money take "Space Name" 5'); $sql->drain();
commandCheck($core->getFactionManager()->state()->balance('space name') === 25, 'money give y take conservan nombres con espacios entre comillas');
$moneyParameters = $map->getCommand('money')->getNetworkOverloads($a)[0]->getParameters();
commandCheck(in_array('Space Name', $moneyParameters[1]->enum?->getValues() ?? [], true), 'money sugiere jugadores conectados para su destino');
$map->dispatch($b,"god");commandCheck(!$core->getClaimManager()->isGod($b),"restriccion OP se conserva aunque el jugador tenga el permiso");
$pendingProperty=new ReflectionProperty($core->getLoggerManager(),"pending");$oldPending=$pendingProperty->getValue($core->getLoggerManager());$pendingProperty->setValue($core->getLoggerManager(),["alice"=>true]);$map->dispatch($a,"f info");
commandCheck(str_contains(end($a->messages),"confirmando"),"ruta nativa respeta confirmaciones pendientes de HCF");$pendingProperty->setValue($core->getLoggerManager(),$oldPending);
$map->dispatch($a,"f info");commandCheck(str_contains(end($a->messages),"Alpha"),"info sin argumento conserva la consulta a la propia faccion");
$root=$map->getCommand("f");$metadata=$root->getNetworkOverloads($b);$visible=[];foreach($metadata as $overload){$first=$overload->getParameters()[0]??null;if($first?->enum!==null){array_push($visible,...$first->enum->getValues());}}
commandCheck(in_array("who",$visible,true)&&!in_array("setbalance",$visible,true),"autocompletado conserva aliases y oculta subcomandos sin permiso");
$map->dispatch($a,"crate place Missing");commandCheck(str_contains(strtolower(end($a->messages)),"missing"),"crate place mantiene su validacion de existencia");
$registry->tick();$syncs=$a->getNetworkSession()->commandSyncs;$registry->tick();commandCheck($a->getNetworkSession()->commandSyncs===$syncs,"listas sin cambios no reenvian comandos cada segundo");
$core->getFactionManager()->state()->observe("carol","Carol");$registry->tick();commandCheck($a->getNetworkSession()->commandSyncs===$syncs+1 && in_array("Carol",$registry->suggestions("player",$a),true),"un nombre nuevo actualiza sugerencias sin consulta SQL bloqueante");
$state=$core->getFactionManager()->state();$state->create("carol","Beta",time());$registry->tick();commandCheck(in_array("Beta",$registry->suggestions("faction",$a),true),"facciones creadas actualizan sugerencias dinamicas");
$map->dispatch($a,"conquest create Arena");$sql->drain();$registry->tick();
commandCheck(in_array("Arena",$registry->suggestions("conquest",$a),true),"Conquest creado por la ruta nativa actualiza autocompletado de arenas");
$map->dispatch($b,"conquest delete Arena");commandCheck(in_array("Arena",$registry->suggestions("conquest",$a),true),"administracion nativa de Conquest rechaza jugadores sin OP");
$map->dispatch($b,"conquest status");commandCheck(str_contains(end($b->messages),"No hay un Conquest"),"consulta de Conquest es publica por su ruta nativa");
$visible=[];foreach($map->getCommand("conquest")->getNetworkOverloads($b) as $overload){$first=$overload->getParameters()[0]??null;if($first?->enum!==null){array_push($visible,...$first->enum->getValues());}}
commandCheck(in_array("status",$visible,true)&&!in_array("start",$visible,true)&&!in_array("setzone",$visible,true),"metadatos Conquest ocultan acciones administrativas a jugadores");
$map->dispatch($a,"sotw on 1m");commandCheck($core->getGameplayManager()->sotw(),"duracion validada llega al evento SOTW");$map->dispatch($a,"sotw off");
$map->dispatch($a,"f chat faction");commandCheck($core->getFactionManager()->isFactionChat($a),"enum de canal conserva el cambio a chat de faccion");
$map->dispatch($a,"f chat invalid");commandCheck($core->getFactionManager()->isFactionChat($a),"canal invalido no cambia el chat");
$map->dispatch($a,"setrank Bob vip");commandCheck($core->getRankManager()->getRank("Bob")==="vip","comando de rango llega al manejador real");
// New routes exercise the real RyzeMP parser, permission filtering and raw argument dispatch.
commandCheck($map->getCommand("items")===null && !isset($definitions["items"]),"items queda retirado de rutas y metadatos");
$abilityTarget=new \RyzeMCBE\HardCoreFactions\player\HcfPlayer("Ability Target",$world);$server->players["Ability Target"]=$abilityTarget;$core->getFactionManager()->observe($abilityTarget);$sql->drain();
$map->dispatch($a,'abilities give stormbreaker "Ability Target" 3');$sql->drain();$gift=$abilityTarget->getInventory()->getContents();
commandCheck(count($gift)===1 && array_values($gift)[0]->getCount()===3,"abilities give procesa nombre entre comillas y cantidad por API nativa");
$map->dispatch($a,'abilities giveall "Ability Target" 2');$sql->drain();$gift=$abilityTarget->getInventory()->getContents();
commandCheck(count($gift)===37,"abilities giveall acepta count en el parser nativo");
$map->dispatch($a,'airdrop give "Ability Target" 65');$sql->drain();$tokens=array_filter($abilityTarget->getInventory()->getContents(),static fn($i)=>\RyzeMCBE\HardCoreFactions\airdrop\AirDropManager::isToken($i));
commandCheck(count($tokens)===2&&array_sum(array_map(static fn($i)=>$i->getCount(),$tokens))===65,'alias AirDrop nativo procesa nombre entre comillas y entrega pilas validas');
$a->getInventory()->setItemInHand(new \pocketmine\item\Item('diamond'));
$map->dispatch($a,'airdrops item chance 100');$map->dispatch($a,'airdrops item command say native command');
$configured=$a->getInventory()->getItemInHand();
commandCheck($configured->getNamedTag()->getInt(\RyzeMCBE\HardCoreFactions\airdrop\AirDropLoot::CHANCE)===100&&\RyzeMCBE\HardCoreFactions\airdrop\AirDropLoot::commands($configured)===['say native command'],'parser AirDrop conserva chance y texto completo de comando');
$b->permissionOverrides['airdrops.command']=false;$map->dispatch($b,'airdrops item chance 100');
commandCheck($b->getInventory()->getItemInHand()->isNull(),'ruta AirDrop niega administracion sin permiso');
$b->permissionOverrides["hardcorefactions.abilities.admin"]=false;$visible=[];
foreach($map->getCommand("abilities")->getNetworkOverloads($b) as $overload){$first=$overload->getParameters()[0]??null;if($first?->enum!==null){array_push($visible,...$first->enum->getValues());}}
commandCheck(!in_array("giveall",$visible,true) && !in_array("npc",$visible,true),"catalogo publico oculta administracion en metadatos de jugador");
commandCheck(in_array("stormbreaker",$registry->suggestions("ability",$a),true) && in_array("all",$registry->suggestions("online_all",$a),true),"autocompletado nativo incluye abilities, jugadores y all");
$map->dispatch($a,"abilities npc teleport");commandCheck(str_contains(end($a->messages),"No existe"),"npc teleport se reconoce como accion de subcomando nativo");
$a->messages=[];$map->dispatch($a,"abilities npc list emotes");
commandCheck(str_contains(implode('\n',$a->messages),'wave')&&str_contains(implode('\n',$a->messages),'hooray')&&!str_contains(implode('\n',$a->messages),'villager'),"list emotes pasa por el parser nativo y funciona sin NPC");
$a->messages=[];$map->dispatch($a,"abilities npc list particles");
commandCheck(str_contains(implode('\n',$a->messages),'villager')&&!str_contains(implode('\n',$a->messages),'wave'),"list particles separa su categoria por la ruta nativa");
$map->dispatch($a,"abilities npc setemote wave");commandCheck(str_contains(end($a->messages),'No existe'),"setemote acepta su valor por el parser y valida existencia del NPC");
$map->dispatch($a,"abilities npc setparticle flame");commandCheck(str_contains(end($a->messages),'No existe'),"setparticle acepta su valor por el parser nativo");
$a->messages=[];$map->dispatch($a,"abilities npc setparticle");commandCheck(str_contains(implode('\n',$a->messages),'flame'),"setter sin valor conserva listado de ayuda en el parser nativo");
$branches=[];
foreach($map->getCommand('abilities')->getNetworkOverloads($a) as $overload){
    $params=$overload->getParameters();
    if((($params[0] ?? null)?->enum?->getValues()??[])!==['npc']){continue;}
    $branches[$params[1]->enum->getValues()[0]]=$params;
}
commandCheck(count($branches)===4&&count($branches['spawn'])===2,"metadatos nativos separan acciones de ubicacion y acciones con valor");
commandCheck(in_array('wave',$branches['setemote'][2]->enum->getValues(),true)&&!in_array('flame',$branches['setemote'][2]->enum->getValues(),true)&&$branches['setemote'][2]->isOptional,"setemote sugiere solamente emotes y permite consultar sin valor");
commandCheck(in_array('flame',$branches['setparticle'][2]->enum->getValues(),true)&&!in_array('wave',$branches['setparticle'][2]->enum->getValues(),true)&&$branches['list'][2]->enum->getValues()===['emotes','particles'],"setparticle y list tienen sugerencias propias en Bedrock");
commandCheck($branches['setparticle'][2]->enum->getValues()===\RyzeMCBE\HardCoreFactions\npc\NpcEffectRegistry::particles(),'abilities y tops comparten las 27 sugerencias de particulas, incluido none');
$b->messages=[];$map->dispatch($b,"abilities npc list");commandCheck(!str_contains(implode('\n',$b->messages),'wave'),"ruta nativa bloquea list a jugadores sin permiso administrativo");
$map->dispatch($a,"hcf reload");$sql->drain();commandCheck(str_contains(end($a->messages),"13 archivos"),"hcf reload se ejecuta por subcomando nativo");
$map=$server->getCommandMap();$registry=(new ReflectionProperty($core,"commandRegistry"))->getValue($core);
// Grammar coverage for every subcommand: valid representative tokens parse without executing gameplay.
$sample=static fn(array $arg) : string=>match($arg["type"]){"enum"=>$arg["values"][0],"duration"=>"1m","integer","amount","amount_all","balance","key_amount","key_value"=>"1","number"=>"1.5","player"=>"Bob","faction","faction_player"=>"Alpha","key_target"=>"Silver",default=>"Sample"};
foreach($definitions as $name=>$definition){$command=$map->getCommand($name);$args=array_map($sample,$definition["args"]);commandCheck($command->parseArguments($args,$a)["errors"]===[],"gramatica principal /".$name);foreach($definition["subs"] as $sub=>$data){$args=array_map($sample,$data["args"]);commandCheck($command->getSubCommands()[$sub]->parseArguments($args,$a)["errors"]===[],"gramatica /".$name." ".$sub);}}
$sql->drain();(new ReflectionProperty($core,"ready"))->setValue($core,false);$map->dispatch($a,"f create Blocked");commandCheck(str_contains(end($a->messages),"disponibles"),"comandos nativos mantienen el bloqueo de datos no disponibles");(new ReflectionProperty($core,"ready"))->setValue($core,true);
$core->enabled=false;
$beforeDisabled=$core->getFactionManager()->state()->balance("bob");$map->dispatch($a,"money give Bob 10");
commandCheck($map->getCommand("money")->getNetworkOverloads($a)===[] && $core->getFactionManager()->state()->balance("bob")===$beforeDisabled,"un plugin deshabilitado no anuncia ni ejecuta comandos");
$core->enabled=true;
$map->dispatch($a,'kitadmin category create general General');
$map->dispatch($a,'kitadmin create native general 7200 none');$sql->drain();
commandCheck($core->getKitManager()->find('native')['category']==='general' && $core->getKitManager()->find('native')['cooldown']===7200,'kitadmin create usa categoria, cooldown y permiso a traves del parser nativo');
$map->dispatch($a,'kitadmin setdisplay native none');$map->dispatch($a,'kitadmin setcooldown native 3600');$sql->drain();
commandCheck($core->getKitManager()->find('native')['format']==='none' && $core->getKitManager()->find('native')['cooldown']===3600,'setdisplay conserva texto literal y setcooldown actualiza el kit');
$map->dispatch($b,'kitadmin disable native');
commandCheck($core->getKitManager()->find('native')['enabled']===true,'las nuevas rutas administrativas revalidan OP en RyzeMP');
$crates=$core->getCrateManager();
$record=['name'=>'Test','format'=>'Test','color'=>'&6','menu'=>'CHEST','rewards'=>1,'effect'=>'NONE','hologram'=>[],'entries'=>[],'position'=>null,'version'=>'initial'];
(new ReflectionProperty($crates,'crates'))->setValue($crates,['test'=>$record,'other'=>[...$record,'name'=>'Other']]);
$map->dispatch($a,'crate edit effect Test NONE');$sql->drain();

// Bedrock's command UI must not be offered a competing empty /crate overload:
// advertise just the 16 correlated subcommand routes, preserving their arguments.
// A bare /crate remains valid in the server-side dispatcher.
$crateCommand=$map->getCommand('crate');
$crateOverloads=$crateCommand->getNetworkOverloads($a);
$advertised=[];
$empty=0;
foreach($crateOverloads as $overload){
    $params=$overload->getParameters();
    if($params===[]){++$empty;continue;}
    foreach(($params[0]->enum?->getValues()??[]) as $label){$advertised[$label]=true;}
}
$expectedActions=array_keys($definitions['crate']['subs']);
sort($expectedActions);
$shownActions=array_keys($advertised);sort($shownActions);
commandCheck($empty===0 && count($crateOverloads)===16 && $expectedActions===$shownActions,
    'Bedrock /crate anuncia exactamente los 16 overloads y los subcomandos reales, sin una ruta vacia que tome prioridad');
$actualNames=$registry->suggestions('crate',$a);
$cratePlaceParameters=null;
foreach($crateOverloads as $overload){
    $params=$overload->getParameters();
    if(($params[0]->enum?->getValues()??[])===['place']){$cratePlaceParameters=$params;break;}
}
commandCheck($cratePlaceParameters!==null &&
    ($cratePlaceParameters[1]->enum??null) instanceof \pocketmine\network\mcpe\protocol\types\command\CommandHardEnum &&
    !($cratePlaceParameters[1]->enum instanceof \pocketmine\network\mcpe\protocol\types\command\CommandSoftEnum) &&
    $cratePlaceParameters[1]->enum->getValues()===$actualNames,
    'Bedrock /crate place anuncia nombres reales de crates con enum fuerte, no el placeholder default');
// Opt-in experiment A: temporarily advertise ONLY edit effect without touching
// Commando parsing, the real commands, or any other Bedrock overloads.
$diagnosticMarker=$core->getDataFolder().'crate-autocomplete-single-effect.flag';
if(file_put_contents($diagnosticMarker, "experimental A/B mode\n")===false){throw new RuntimeException('Cannot create crate diagnostic marker');}
try{
    $singleEditOverloads=$crateCommand->getNetworkOverloads($a);
    $experimentalEdit=[];
    foreach($singleEditOverloads as $overload){
        $params=$overload->getParameters();
        if(($params[0]->enum?->getValues()??[])===['edit']){$experimentalEdit[]=$params;}
    }
    commandCheck(count($singleEditOverloads)===13 && count($experimentalEdit)===1 &&
        ($experimentalEdit[0][1]->enum?->getValues()??[])===['effect'] &&
        ($experimentalEdit[0][2]->enum?->getValues()??[])===$actualNames &&
        ($experimentalEdit[0][3]->enum?->getValues()??[])===\RyzeMCBE\HardCoreFactions\crate\CrateEffectDesign::EFFECTS,
        'experimento A aisla un solo overload edit effect manteniendo crates y efectos reales');
    $map->dispatch($a,'crate edit effect Test HEART');$sql->drain();
    commandCheck($crates->definitions()['test']['effect']==='HEART',
        'experimento A no modifica el parser ni la ejecucion de crate edit');
}finally{
    unlink($diagnosticMarker);
}
commandCheck(count($crateCommand->getNetworkOverloads($a))===16,
    'al quitar el marcador el autocomplete de crate recupera sus 16 overloads');
$map->dispatch($a,'crate'); //No arguments must still execute via the native dispatcher.

$editOptions=[];$removeParameters=[];
foreach($map->getCommand('crate')->getNetworkOverloads($a) as $overload){
    $p=$overload->getParameters();$action=($p[0]??null)?->enum?->getValues()??[];
    if($action===['edit']){
        commandCheck(($p[1]->enum??null)!==null && !$p[1]->enum instanceof \pocketmine\network\mcpe\protocol\types\command\CommandSoftEnum,'edit anuncia una opcion fija antes del nombre de crate');
        foreach($p[1]->enum->getValues() as $field){$editOptions[$field]=$p;}
    }elseif($action===['remove']){$removeParameters=$p;}
}
$fields=array_keys($editOptions);sort($fields);
commandCheck($fields===['content','effect','hologram','keyitem','rewards'],'edit sugiere solo sus cinco opciones, sin mezclar nombres de crates ni rutas antiguas');
foreach($editOptions as $field=>$p){commandCheck(in_array('Test',$p[2]->enum?->getValues()??[],true)&&!$p[2]->isOptional,'edit '.$field.' exige y autocompleta el nombre en la siguiente posicion');}
commandCheck(count($removeParameters)===2 && $removeParameters[1]->paramName==='namecrate' && !$removeParameters[1]->isOptional && in_array('Test',$removeParameters[1]->enum?->getValues()??[],true),'remove anuncia namecrate obligatorio con las crates existentes');
commandCheck(($editOptions['effect'][3]->enum?->getValues()??[])===\RyzeMCBE\HardCoreFactions\crate\CrateEffectDesign::EFFECTS && count($editOptions['effect'][3]->enum->getValues())===57,'edit effect autocompleta todos los 56 efectos y NONE');
commandCheck($editOptions['effect'][2]->enum instanceof \pocketmine\network\mcpe\protocol\types\command\CommandHardEnum && $removeParameters[1]->enum instanceof \pocketmine\network\mcpe\protocol\types\command\CommandHardEnum,'edit y remove anuncian nombre de crate como enum fuerte para permitir sugerir los argumentos posteriores en Bedrock');
commandCheck(in_array('excitedly_dancing',$effectOptions['setemote'][2]->enum?->getValues()??[],true) && in_array('salsa_dancing',$effectOptions['setemote'][2]->enum?->getValues()??[],true) && in_array('doing_aerobics',$effectOptions['setemote'][2]->enum?->getValues()??[],true),'NPC autocompleta los tres bailes importados de Java');
$map->dispatch($a,'crate edit rewards Test 2');$map->dispatch($a,'crate edit hologram Test &6Primera linea{n}&eSegunda');$map->dispatch($a,'crate edit effect Test HEART');$sql->drain();
commandCheck($crates->definitions()['test']['rewards']===2 && $crates->definitions()['test']['hologram']===['&6Primera linea','&eSegunda'] && $crates->definitions()['test']['effect']==='HEART','las opciones edit conservan crate, tipo y texto completo por el parser real');
$beforeEdit=$crates->definitions();$a->messages=[];
foreach(['crate edit','crate edit content','crate edit rewards Test','crate edit unknown Test','crate edit effect Test invalid'] as $line){$map->dispatch($a,$line);}
commandCheck($crates->definitions()===$beforeEdit && !str_contains(implode('\n',$a->messages),'does not exist! '),'edit incompleto o invalido se rechaza sin modificar datos ni buscar una crate vacia');
$map->dispatch($a,'crate edit Test format &bFormato anterior');$sql->drain();
commandCheck($crates->definitions()['test']['format']==='&bFormato anterior','la sintaxis antigua de edicion sigue ejecutandose sin mezclarse con el autocompletado');
$commandPlayers=$server->players;$server->players=[]; // Hologram visibility has its own packet-level flow.
$position=new \pocketmine\world\Position(8,64,8,$world);$elsewhere=new \pocketmine\world\Position(9,64,9,$world);
$map->dispatch($a,'crate place Test');$crates->breakBlock($a,$position);$sql->drain();
$placed=$crates->definitions();$map->dispatch($a,'crate remove');$crates->breakBlock($a,$position);
commandCheck($crates->definitions()===$placed && $crates->at($position)==='test','remove sin nombre no arma una retirada por toque');
$map->dispatch($a,'crate remove Missing');$map->dispatch($b,'crate remove Test');
commandCheck($crates->at($position)==='test','remove conserva validacion de existencia y restriccion OP');
$map->dispatch($console,'crates remove Test');
commandCheck($crates->at($position)===null && $crates->exists('test') && $crates->definitions()['test']['format']==='&bFormato anterior','consola y alias retiran inmediatamente por nombre conservando la definicion');
$removed=$crates->definitions();$map->dispatch($a,'crate remove Test');$crates->breakBlock($a,$elsewhere);
commandCheck($crates->definitions()===$removed && $crates->at($elsewhere)===null,'retirar una crate sin colocar no modifica datos ni deja acciones por toque');
$map->dispatch($a,'crate place Test');$crates->breakBlock($a,$elsewhere);$sql->drain();
commandCheck($crates->at($elsewhere)==='test','la crate retirada por nombre se puede recolocar una sola vez');
$server->players=$commandPlayers;
$registry->shutdown();
commandCheck($map->getCommand('crateprobe')===null && $map->getCommand('crateprobenative')===null,
    'diagnostic B removes both probes on registry shutdown');
$registryReloaded=new CommandRegistry($core);
commandCheck($map->getCommand('crateprobe') instanceof \RyzeMCBE\HardCoreFactions\command\CrateProbeCommando &&
    $map->getCommand('crateprobenative') instanceof \RyzeMCBE\HardCoreFactions\command\CrateProbeNative &&
    $map->getCommand('crate') instanceof HcfCommand,
    'diagnostic B registers both OP-only probes after a restart without any marker');
$registryReloaded->shutdown();
commandCheck($map->getCommand('crateprobe')===null && $map->getCommand('crateprobenative')===null,
    'reloaded diagnostics are unregistered on shutdown');
commandCheck($map->getCommand("f")===null&&$map->getCommand("ec")===null&&$map->getCommand("foreign")===$foreign,"shutdown retira comandos y aliases de la API nativa");
commandCheck($sql->waitCalls===0,"registro, sugerencias y comandos no esperan SQL");
$server->players=[];$sql->drain();$store->close();unlink($db);foreach(glob($folder."/*") as $f){unlink($f);}rmdir($folder);
echo "Comandos HCF verificados con la API de comandos de RyzeMP instalada con Composer y SQLite real; servidor/protocolo simulados.".PHP_EOL;

