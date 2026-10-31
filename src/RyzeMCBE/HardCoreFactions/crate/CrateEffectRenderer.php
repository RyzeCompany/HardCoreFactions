<?php
declare(strict_types=1);
namespace RyzeMCBE\HardCoreFactions\crate;

use pocketmine\math\Vector3;
use pocketmine\player\Player;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;

/** One shared, bounded animation loop; skips hidden/unloaded crates before building a frame. */
final class CrateEffectRenderer{
    private array $settings=CrateEffectDesign::DEFAULTS;
    private array $particles=[];
    private int $nextTick=0;
    private int $cursor=0;
    private bool $stopped=false;

    public function __construct(private HardCoreFactions $core){}
    public function configure(mixed $settings) : void{
        if(!is_array($settings)){throw new \DomainException('crates.yml: effects debe ser un mapa.');}
        $settings=CrateEffectDesign::prepareSettings($settings);
        $this->settings=$settings;$this->nextTick=0;$this->particles=[];
    }
    public function tick(array $crates) : void{
        if($this->stopped || !$this->core->isReady() || !$this->settings['enabled']){return;}
        $server=$this->core->getServer();$now=$server->getTick();
        if($now<$this->nextTick){return;}$this->nextTick=$now+$this->settings['interval-ticks'];
        $players=$server->getOnlinePlayers();if($players===[] || $crates===[]){return;}
        $ids=array_keys($crates);$count=count($ids);$start=$this->cursor%$count;$remaining=$this->settings['max-points-per-tick'];
        for($step=0;$step<$count && $remaining>0;++$step){
            $index=($start+$step)%$count;$r=$crates[$ids[$index]];$at=$r['position']??null;
            $effect=CrateEffectDesign::selected($r['effect']??'NONE');if($at===null || $effect==='NONE'){continue;}
            $world=$server->getWorldManager()->getWorldByName($at['world']);
            if($world===null || !$world->isLoaded() || !$world->isChunkLoaded($at['x']>>4,$at['z']>>4)){continue;}
            $origin=new Vector3($at['x']+.5,$at['y'],$at['z']+.5);$distance=$this->settings['view-distance']**2;
            $viewers=array_values(array_filter($players,static fn(Player $p):bool=>$p->isConnected() && $p->getWorld()===$world &&
                $p->hasReceivedChunk($at['x']>>4,$at['z']>>4) && $p->getPosition()->distanceSquared($origin)<=$distance));
            if($viewers===[]){continue;}
            $points=CrateEffectDesign::sample(CrateEffectDesign::points($effect,$now),min($this->settings['max-points-per-crate'],$remaining));
            $palette=CrateEffectDesign::palette($effect);$colors=count($palette);
            foreach($points as $i=>$point){
                $name=$palette[$i%$colors];$colorTick=$now+$i*3;$key=CrateEffectDesign::particleKey($name,$colorTick);
                $particle=$this->particles[$key]??=CrateEffectDesign::particle($name,$colorTick);
                $world->addParticle($origin->add($point->x,$point->y,$point->z),$particle,$viewers);
            }
            $remaining-=count($points);$this->cursor=($index+1)%$count;
        }
    }
    public function shutdown() : void{$this->stopped=true;$this->particles=[];}
}
