<?php
declare(strict_types=1);
namespace RyzeMCBE\HardCoreFactions\crate;

use DomainException;
use InvalidArgumentException;
use pocketmine\math\Vector3;
use pocketmine\world\particle\Particle;
use pocketmine\world\particle\RedstoneParticle;
use pocketmine\world\particle\SplashParticle;
use RyzeMCBE\HardCoreFactions\npc\NpcParticleDesign;

/** Cosmetic geometry only: no entities, block changes, SQL or scheduled tasks. */
final class CrateEffectDesign{
    public const LEGACY=['RED','ENCHANT','HEART','WATER','LAVA','FLAME','PORTAL','HAPPY_VILLAGER'];
    public const EXTRA=[
        'RAINBOW_RING','RAINBOW_HELIX','DOUBLE_HELIX','TRIPLE_HELIX','VORTEX','TORNADO','REVERSE_TORNADO',
        'ORBIT','ATOM','SATURN','GALAXY','DNA','SPHERE','PULSE_SPHERE','CUBE','ROTATING_CUBE','PYRAMID','DIAMOND',
        'STAR','PENTAGRAM','HEART_SHAPE','INFINITY','BUTTERFLY','FLOWER','LOTUS','ROSE','CLOVER','WAVE_RING',
        'RIPPLE','SPIRAL','FOUNTAIN','FIREWORK','COMET','METEOR','AURORA','RAIN','SNOW','SPARKLES','MAGIC_CIRCLE',
        'PORTAL_GATE','CROWN','HALO','ANGEL_WINGS','DRAGON_WINGS','FIRE_CAGE','ENCHANT_PILLAR','WATER_WHIRLPOOL','LAVA_GEYSER'
    ];
    public const EFFECTS=['NONE',...self::LEGACY,...self::EXTRA];
    public const DEFAULTS=['enabled'=>true,'interval-ticks'=>4,'view-distance'=>48,'max-points-per-crate'=>24,'max-points-per-tick'=>384];

    public static function normalize(string $name) : string{return strtoupper(trim($name));}
    public static function selected(mixed $name) : string{
        $name=is_string($name)?self::normalize($name):'NONE';return in_array($name,self::EFFECTS,true)?$name:'NONE';
    }
    public static function prepareSettings(array $settings) : array{
        $s=[...self::DEFAULTS,...$settings];
        if(!is_bool($s['enabled'])){throw new DomainException('crates.yml: effects.enabled debe ser booleano.');}
        foreach(['interval-ticks'=>[2,1200],'view-distance'=>[8,128],'max-points-per-crate'=>[8,64],'max-points-per-tick'=>[8,8192]] as $key=>[$min,$max]){
            if(!is_int($s[$key]) || $s[$key]<$min || $s[$key]>$max){throw new DomainException('crates.yml: effects.'.$key.' debe estar entre '.$min.' y '.$max.'.');}
        }
        return $s;
    }
    private static function cycle(int $tick,int $period=160) : float{return (($tick%$period)+$period)%$period/$period;}

    /** @return non-empty-list<string> */
    public static function palette(string $name) : array{
        return match($name){
            'RED'=>['redstone'],'ENCHANT'=>['enchant'],'HEART'=>['heart'],'WATER'=>['splash'],
            'LAVA'=>['lava'],'FLAME'=>['flame'],'PORTAL'=>['portal_native'],'HAPPY_VILLAGER'=>['villager'],
            'RAINBOW_RING','RAINBOW_HELIX','AURORA','FLOWER','BUTTERFLY'=>['rainbow'],
            'DOUBLE_HELIX','FIREWORK'=>['flame','dust_blue'],'TRIPLE_HELIX'=>['dust_purple','dust_blue','dust_red'],
            'VORTEX','GALAXY','SPIRAL','PORTAL_GATE'=>['portal_native','enchant'],
            'TORNADO','METEOR'=>['smoke','flame'],'REVERSE_TORNADO'=>['water_drip','dust_blue'],
            'ORBIT','HALO','LOTUS','ANGEL_WINGS'=>['dust_blue','instant_spell'],
            'ATOM','SATURN','SPHERE','PULSE_SPHERE'=>['dust_purple','dust_blue'],
            'DNA'=>['dust_blue','dust_red'],'CUBE','ROTATING_CUBE','DIAMOND'=>['critical','dust_blue'],
            'PYRAMID','STAR','PENTAGRAM','CROWN'=>['redstone','critical'],
            'HEART_SHAPE','ROSE'=>['dust_red','heart'],'INFINITY','MAGIC_CIRCLE'=>['enchant','dust_purple'],
            'CLOVER'=>['villager'],'WAVE_RING','RIPPLE','FOUNTAIN','WATER_WHIRLPOOL'=>['splash','water_drip'],
            'COMET','FIRE_CAGE'=>['flame','critical'],'RAIN'=>['water_drip'],'SNOW'=>['snowball'],
            'SPARKLES'=>['instant_spell','critical'],'DRAGON_WINGS'=>['dust_red','portal_native'],
            'ENCHANT_PILLAR'=>['enchant','spell'],'LAVA_GEYSER'=>['lava','lava_drip'],
            default=>throw new InvalidArgumentException('Unknown crate effect: '.$name)
        };
    }
    public static function particle(string $name,int $tick) : Particle{
        return match($name){'splash'=>new SplashParticle(),'redstone'=>new RedstoneParticle(),default=>NpcParticleDesign::particle($name,$tick)};
    }
    /** A time-varying palette has only eighty cache keys, regardless of server uptime. */
    public static function particleKey(string $name,int $tick) : string{return $name==='rainbow'?$name.':'.(($tick%80+80)%80):$name;}
    private static function point(float $x,float $y,float $z) : Vector3{return new Vector3($x,$y,$z);}
    private static function ring(float $radius,float $y,float $phase,int $count=16) : array{
        $p=[];for($i=0;$i<$count;++$i){$a=$phase+$i/$count*M_PI*2;$p[]=self::point(cos($a)*$radius,$y,sin($a)*$radius);}return $p;
    }
    private static function yaw(float $x,float $y,float $z,float $phase) : Vector3{
        return self::point($x*cos($phase)-$z*sin($phase),$y,$x*sin($phase)+$z*cos($phase));
    }
    /** Offsets from the block centre at y=0. All frames contain at most 24 points. @return list<Vector3> */
    public static function points(string $name,int $tick) : array{
        if($name==='NONE'){return [];}
        $t=self::cycle($tick);$phase=$t*M_PI*2;$p=[];
        if(in_array($name,self::LEGACY,true)){
            $rotation=self::cycle($tick,320)*M_PI*2;
            for($i=0;$i<8;++$i){$a=$rotation+$i*M_PI/4;$p[]=self::point(cos($a)*.65,.25+$i*.08,sin($a)*.65);}return $p;
        }
        switch($name){
            case 'RAINBOW_RING':return self::ring(.9,.65,$phase);
            case 'RAINBOW_HELIX':case 'DOUBLE_HELIX':case 'TRIPLE_HELIX':case 'DNA':case 'ENCHANT_PILLAR':
                $arms=$name==='TRIPLE_HELIX'?3:2;$levels=$arms===3?8:10;
                for($i=0;$i<$levels;++$i){foreach(range(0,$arms-1) as $arm){$a=$phase+$i*.65+$arm/$arms*M_PI*2;$p[]=self::point(cos($a)*.65,.15+$i*.18,sin($a)*.65);}}
                if($name==='DNA'){for($i=0;$i<4;++$i){$a=$phase+$i*1.3;$p[]=self::point(cos($a)*.3,.15+$i*.36,sin($a)*.3);}}break;
            case 'VORTEX':case 'TORNADO':case 'REVERSE_TORNADO':case 'SPIRAL':case 'WATER_WHIRLPOOL':
                for($i=0;$i<20;++$i){$f=$i/19;$a=$phase*2+$f*M_PI*6;
                    $r=match($name){'TORNADO'=>.15+$f*.9,'REVERSE_TORNADO'=>1.05-$f*.9,'VORTEX'=>.15+(1-$f)*.8,default=>.15+$f*.9};
                    $y=match($name){'SPIRAL'=>.5,'WATER_WHIRLPOOL'=>.2+$f*.25,default=>.1+$f*1.9};
                    $p[]=self::point(cos($a)*$r,$y,sin($a)*$r);
                }break;
            case 'ORBIT':case 'ATOM':case 'SATURN':
                $rings=$name==='ATOM'?3:2;$count=$rings===3?8:10;
                for($r=0;$r<$rings;++$r){for($i=0;$i<$count;++$i){$a=$phase+$i/$count*M_PI*2;
                    if($name==='SATURN'){$tilt=$r===0?.15:1.1;$radius=$r===0?1.05:.55;}else{$tilt=$r/$rings*M_PI+.4;$radius=.9;}
                    $p[]=self::yaw(cos($a)*$radius,.95+sin($a)*sin($tilt)*$radius,sin($a)*cos($tilt)*$radius,$phase*.3);
                }}break;
            case 'GALAXY':
                for($i=0;$i<24;++$i){$arm=$i%3;$f=intdiv($i,3)/8;$a=$phase+$arm/3*M_PI*2+$f*4;$p[]=self::point(cos($a)*(.15+$f),.6+sin($a)*.15,sin($a)*(.15+$f));}break;
            case 'SPHERE':case 'PULSE_SPHERE':
                $radius=$name==='SPHERE'?.8:.55+.35*(1+sin($phase))/2;
                for($i=0;$i<24;++$i){$y=1-2*($i+.5)/24;$a=$i*2.399963229728653+$phase;$r=sqrt(1-$y*$y)*$radius;$p[]=self::point(cos($a)*$r,1+$y*$radius,sin($a)*$r);}break;
            case 'CUBE':case 'ROTATING_CUBE':
                $s=$name==='CUBE'?.65+.08*sin($phase):.65;
                foreach([-1,1] as $x){foreach([-1,1] as $y){foreach([-1,1] as $z){$p[]=self::yaw($x*$s,1+$y*$s,$z*$s,$name==='CUBE'?0:$phase);}}}
                for($axis=0;$axis<3;++$axis){foreach([-1,1] as $a){foreach([-1,1] as $b){$v=[$a*$s,$b*$s,$s*(2*$t-1)];if($axis===1){$v=[$v[2],$v[0],$v[1]];}elseif($axis===2){$v=[$v[1],$v[2],$v[0]];}$p[]=self::yaw($v[0],1+$v[1],$v[2],$name==='CUBE'?0:$phase);}}}break;
            case 'PYRAMID':case 'DIAMOND':
                foreach(range(0,3) as $edge){$a=$phase+$edge*M_PI/2;for($i=0;$i<3;++$i){$f=($i+self::cycle($tick,80))/3;$r=.85*(1-$f);$p[]=self::point(cos($a)*$r,.15+1.7*$f,sin($a)*$r);if($name==='DIAMOND'){$p[]=self::point(cos($a)*$r,1.85-1.7*$f,sin($a)*$r);}}}break;
            case 'STAR':case 'PENTAGRAM':
                $vertices=$name==='STAR'?10:5;$step=$name==='STAR'?1:2;
                for($i=0;$i<$vertices;++$i){$a=$phase+$i/$vertices*M_PI*2;$b=$phase+($i+$step)/$vertices*M_PI*2;
                    $r=$name==='STAR'&&$i%2===1?.4:.95;$r2=$name==='STAR'&&($i+1)%2===1?.4:.95;
                    for($j=0;$j<2;++$j){$f=($j+.4*sin($phase))/2;$p[]=self::point(cos($a)*$r*(1-$f)+cos($b)*$r2*$f,.65,sin($a)*$r*(1-$f)+sin($b)*$r2*$f);}
                }break;
            case 'HEART_SHAPE':
                for($i=0;$i<20;++$i){$a=$i/20*M_PI*2;$x=.05*16*pow(sin($a),3);$y=.9+.05*(13*cos($a)-5*cos(2*$a)-2*cos(3*$a)-cos(4*$a));$p[]=self::yaw($x,$y,0,$phase);}break;
            case 'INFINITY':
                for($i=0;$i<20;++$i){$a=$phase+$i/20*M_PI*2;$d=1+pow(sin($a),2);$p[]=self::point(cos($a)/$d,.8+.25*sin(2*$a+$phase),sin($a)*cos($a)/$d);}break;
            case 'BUTTERFLY':
                for($i=0;$i<24;++$i){$a=$i/24*M_PI*2;$r=(exp(cos($a))-2*cos(4*$a))/4;$p[]=self::point(sin($a)*$r,1+cos($a)*$r,sin($phase)*abs(sin($a))*.3);}break;
            case 'FLOWER':case 'LOTUS':case 'ROSE':case 'CLOVER':
                $petals=match($name){'FLOWER'=>5,'LOTUS'=>6,'ROSE'=>3,default=>2};
                for($i=0;$i<24;++$i){$a=$phase*.2+$i/24*M_PI*2;$r=.25+.7*abs(cos($a*$petals+$phase));$y=$name==='LOTUS'?.3+.5*abs(sin($a*$petals)):.65+.12*sin($phase+$a);$p[]=self::point(cos($a)*$r,$y,sin($a)*$r);}break;
            case 'WAVE_RING':case 'RIPPLE':
                for($i=0;$i<20;++$i){$a=$phase+$i/20*M_PI*2;$r=$name==='RIPPLE'?.2+$t: .9;$y=$name==='RIPPLE'?.2:.8+.35*sin(3*$a+$phase);$p[]=self::point(cos($a)*$r,$y,sin($a)*$r);}break;
            case 'FOUNTAIN':case 'LAVA_GEYSER':
                for($i=0;$i<24;++$i){$arm=$i%4;$f=fmod($t+intdiv($i,4)/6,1);$r=$name==='FOUNTAIN'?$f*.95:.15+$f*.35;$a=$arm/4*M_PI*2+$phase*.25;$p[]=self::point(cos($a)*$r,.15+4*$f*(1-$f)*1.8,sin($a)*$r);}break;
            case 'FIREWORK':
                for($i=0;$i<20;++$i){$y=1-2*($i+.5)/20;$a=$i*2.399963229728653;$r=sqrt(1-$y*$y)*$t;$p[]=self::point(cos($a)*$r,1+$y*$t,sin($a)*$r);}break;
            case 'COMET':case 'METEOR':
                for($i=0;$i<16;++$i){$f=$i/16;$a=$phase-$f*1.8;$r=$name==='COMET'?1:.2+$t;$y=$name==='COMET'?.9+.4*sin($a):2.2-1.9*$t+$f*.2;$p[]=self::point(cos($a)*$r*(1-.4*$f),$y,sin($a)*$r*(1-.4*$f));}break;
            case 'AURORA':
                for($i=0;$i<24;++$i){$x=(intdiv($i,3)/7-.5)*2;$p[]=self::point($x,.3+($i%3)*.55+.25*sin($phase+$x*3),sin($phase+$x*2)*.35);}break;
            case 'RAIN':case 'SNOW':case 'SPARKLES':
                for($i=0;$i<16;++$i){$a=$i*2.399963229728653;$r=.25+.65*(($i*7)%16)/16;$f=fmod($t+$i/16,1);$x=cos($a)*$r;$z=sin($a)*$r;
                    if($name==='SNOW'){$x+=.15*sin($phase+$i);$z+=.15*cos($phase+$i);}
                    $y=$name==='SPARKLES'?.2+1.6*abs(sin($phase+$i)):2*(1-$f)+.1;$p[]=self::point($x,$y,$z);
                }break;
            case 'MAGIC_CIRCLE':
                $p=self::ring(1,.15,$phase,12);for($i=0;$i<8;++$i){$a=-$phase+$i/8*M_PI*2;$p[]=self::point(cos($a)*.55,.2+sin($phase)*.08,sin($a)*.55);}break;
            case 'PORTAL_GATE':
                for($i=0;$i<20;++$i){$a=$phase+$i/20*M_PI*2;$p[]=self::yaw(cos($a)*.75,1+sin($a)*.9,0,sin($phase)*.35);}break;
            case 'CROWN':case 'HALO':
                if($name==='HALO'){return self::ring(.7,1.9+.15*sin($phase),$phase,16);}
                for($i=0;$i<20;++$i){$a=$phase+$i/20*M_PI*2;$p[]=self::point(cos($a)*.75,1.4+.4*abs(cos($a*5-$phase)),sin($a)*.75);}break;
            case 'ANGEL_WINGS':case 'DRAGON_WINGS':
                foreach([-1,1] as $side){for($i=0;$i<10;++$i){$f=$i/9;$x=$side*(.25+$f*1.05);$y=$name==='ANGEL_WINGS'?.8+sin($f*M_PI)*1.1:1.5-$f*.5+abs(sin($f*3*M_PI))*.4;$z=.2+sin($phase)*$f*.45;$p[]=self::point($x,$y,$z);}}break;
            case 'FIRE_CAGE':
                $p=self::ring(.8,1.7,$phase,8);for($i=0;$i<16;++$i){$a=intdiv($i,4)*M_PI/2;$p[]=self::point(cos($a)*.8,.15+fmod($t+($i%4)/4,1)*1.55,sin($a)*.8);}break;
            default:throw new InvalidArgumentException('Unknown crate geometry: '.$name);
        }
        return $p;
    }
    /** Even sampling preserves the whole figure when an administrator lowers the point limit. */
    public static function sample(array $points,int $limit) : array{
        if($limit<=0){return [];}if(count($points)<=$limit){return $points;}$result=[];$count=count($points);
        for($i=0;$i<$limit;++$i){$result[]=$points[intdiv($i*$count,$limit)];}return $result;
    }
}
