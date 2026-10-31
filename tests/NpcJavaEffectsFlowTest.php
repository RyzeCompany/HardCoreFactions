<?php
declare(strict_types=1);
require __DIR__.'/support/FlowBootstrap.php';require __DIR__.'/support/HologramDoubles.php';require __DIR__.'/support/AbilityNpcDoubles.php';require __DIR__.'/support/LeaderboardDoubles.php';
use RyzeMCBE\HardCoreFactions\npc\NpcEffectRegistry as Effects;
use RyzeMCBE\HardCoreFactions\npc\NpcParticleDesign as Design;

function npcJavaCheck(bool $ok,string $label):void{if(!$ok){throw new RuntimeException($label);}echo 'OK: '.$label.PHP_EOL;}
$reference=json_decode(file_get_contents(__DIR__.'/fixtures/hcf-java-effects.json'),true,512,JSON_THROW_ON_ERROR);
$db=tempnam(sys_get_temp_dir(),'hcf-npc-java-');$folder=sys_get_temp_dir().'/hcf-npc-java-'.bin2hex(random_bytes(5));mkdir($folder);
[$core,$sql,$store,$server]=flowCore($db,$folder);$world=new HologramWorld('world');(new ReflectionProperty($server,'world'))->setValue($server,$world);
$admin=new NpcTestPlayer('Admin',$world);$admin->permission=true;$server->players=['Admin'=>$admin];$server->ops=['Admin'=>true];
$routes=[
    'abilities:npc'=>fn(array $args)=>$core->getAbilityManager()->execute($admin,['npc',...$args]),
    'tops:kills'=>fn(array $args)=>$core->getLeaderboardManager()->execute($admin,'tops',$args[0]==='list'?$args:[$args[0],'kills',...array_slice($args,1)]),
    'prefixes:shop'=>fn(array $args)=>$core->getPrefixManager()->execute($admin,['npc',...$args]),
    'enchants:shop'=>fn(array $args)=>$core->getEnchantmentShopManager()->execute($admin,['npc',...$args])
];
$api=$core->getNpcService();
foreach($routes as $id=>$route){$route(['spawn']);$sql->drain();npcJavaCheck($api->get($id)!==null,$id.' utiliza el servicio comun de NPC');}
foreach($routes as $id=>$route){
    foreach(array_slice($reference['npc_particles'],1) as $name){
        $route(['setparticle',strtoupper($name)]);$sql->drain();$world->effects=[];$server->tick+=4;$api->tickEffects();
        npcJavaCheck(count($world->effects)===count(Design::points($name,$server->tick)),$id.' reproduce la particula Java '.$name.' con su geometria completa');
    }
    $route(['setparticle','none']);$sql->drain();
    foreach(['excitedly_dancing','salsa_dancing','doing_aerobics'] as $name){
        $npc=$api->get($id);$before=count($npc->emotes);$route(['setemote',strtoupper($name)]);
        npcJavaCheck(count($npc->emotes)===$before,$id.' espera confirmacion SQL para '.$name);$sql->drain();$server->tick+=160;$api->tickEffects();
        npcJavaCheck(end($npc->emotes)['id']===$reference['npc_emotes'][$name],$id.' reproduce el UUID Java de '.$name);
    }
    $admin->messages=[];$route(['list','particles']);$listed=implode('\n',$admin->messages);npcJavaCheck(count(array_filter($reference['npc_particles'],static fn($n)=>str_contains($listed,$n)))===27,$id.' lista todas las particulas y NONE');
    $route(['setemote','none']);$sql->drain();
}
$routes['prefixes:shop'](['setparticle','rainbow']);$routes['enchants:shop'](['setparticle','dust_red']);$sql->drain();
$server->players=[];$store->close();
[$core,$sql,$store,$server]=flowCore($db,$folder);$world=new HologramWorld('world');(new ReflectionProperty($server,'world'))->setValue($server,$world);$admin=new NpcTestPlayer('Admin',$world);$server->players=['Admin'=>$admin];
$core->getPrefixManager()->tick();$core->getEnchantmentShopManager()->tick();$world->effects=[];$core->getNpcService()->tickEffects();
npcJavaCheck($store->collection('prefix-npc')['npc']['particle']==='rainbow' && $store->collection('enchant-shop-npc')['npc']['particle']==='dust_red' && count($world->effects)===12,'prefijos y CE shop restauran particulas independientes tras reiniciar SQLite');
$core->getPrefixManager()->shutdown();$core->getEnchantmentShopManager()->shutdown();$core->getAbilityManager()->shutdown();$core->getLeaderboardManager()->shutdown();$core->getNpcService()->shutdown();
$server->players=[];$sql->drain();$store->close();unlink($db);foreach(glob($folder.'/*') as $f){unlink($f);}rmdir($folder);
