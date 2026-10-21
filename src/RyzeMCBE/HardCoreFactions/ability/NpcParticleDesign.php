<?php
declare(strict_types=1);
namespace RyzeMCBE\HardCoreFactions\ability;

use pocketmine\math\Vector3;
use pocketmine\world\particle\CriticalParticle;
use pocketmine\world\particle\EnchantmentTableParticle;
use pocketmine\world\particle\EndermanTeleportParticle;
use pocketmine\world\particle\FlameParticle;
use pocketmine\world\particle\HappyVillagerParticle;
use pocketmine\world\particle\HeartParticle;
use pocketmine\world\particle\Particle;

final class NpcParticleDesign{
    private function __construct(){}

    public static function particle(string $name) : Particle{
        return match($name){
            'flame' => new FlameParticle(), 'heart' => new HeartParticle(),
            'portal' => new EndermanTeleportParticle(), 'enchant' => new EnchantmentTableParticle(),
            'critical' => new CriticalParticle(), 'villager' => new HappyVillagerParticle(),
            default => throw new \InvalidArgumentException('Unknown NPC particle design: '.$name)
        };
    }

    /** Offsets relative to the NPC's feet. Phase is independent of packet frequency. @return list<Vector3> */
    public static function points(string $name, int $tick) : array{
        $phase = deg2rad(($tick % 40) * 9);
        $points = [];
        switch($name){
            case 'flame':
                for($i=0; $i<3; ++$i){
                    $angle=$phase+$i*1.1;
                    foreach([0.0, M_PI] as $offset){$points[]=new Vector3(cos($angle+$offset)*0.55, 0.25+$i*0.65, sin($angle+$offset)*0.55);}
                }
                break;
            case 'heart':
                for($i=0; $i<5; ++$i){$angle=$phase+$i/5*M_PI*2;$points[]=new Vector3(cos($angle)*0.55, 2.05+sin($angle*2)*0.08, sin($angle)*0.55);}
                break;
            case 'portal':
                for($i=0; $i<8; ++$i){$angle=$phase+$i/8*M_PI*2;$points[]=new Vector3(cos($angle)*0.7, 1.0+sin($angle*2)*0.65, sin($angle)*0.7);}
                break;
            case 'enchant':
                for($i=0; $i<6; ++$i){$angle=$phase+$i*0.9;$points[]=new Vector3(cos($angle)*0.5, 0.15+fmod(($tick % 190)/10+$i*0.32, 1.9), sin($angle)*0.5);}
                break;
            case 'critical':
                for($i=0; $i<4; ++$i){
                    $angle=$phase+$i/4*M_PI*2;
                    $points[]=new Vector3(cos($angle)*0.65, 1.0, sin($angle)*0.65);
                    $points[]=new Vector3(cos($angle)*0.65, 1.0+sin($angle)*0.85, 0.0);
                }
                break;
            case 'villager':
                for($i=0; $i<6; ++$i){$angle=$phase+$i/6*M_PI*2;$points[]=new Vector3(cos($angle)*0.6, 2.05, sin($angle)*0.6);}
                break;
            default: throw new \InvalidArgumentException('Unknown NPC particle design: '.$name);
        }
        return $points;
    }

    /** Native World::addParticle applies RyzeMP's per-session protocol and chunk filters. */
    public static function render(AbilityNpc $npc, string $name, int $tick, array $viewers) : void{
        if($viewers === []){return;}
        $particle=self::particle($name);$at=$npc->getPosition();$world=$npc->getWorld();
        foreach(self::points($name,$tick) as $offset){$world->addParticle($at->add($offset->x,$offset->y,$offset->z),$particle,$viewers);}
    }
}
