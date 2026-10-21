<?php
declare(strict_types=1);
namespace RyzeMCBE\HardCoreFactions\npc;

use pocketmine\math\Vector3;
use DomainException;
use pocketmine\color\Color;
use pocketmine\item\ItemBlock;
use pocketmine\item\StringToItemParser;
use pocketmine\world\particle\AngryVillagerParticle;
use pocketmine\world\particle\BlockBreakParticle;
use pocketmine\world\particle\CriticalParticle;
use pocketmine\world\particle\DustParticle;
use pocketmine\world\particle\EnchantParticle;
use pocketmine\world\particle\EnchantmentTableParticle;
use pocketmine\world\particle\EndermanTeleportParticle;
use pocketmine\world\particle\EntityFlameParticle;
use pocketmine\world\particle\FlameParticle;
use pocketmine\world\particle\HappyVillagerParticle;
use pocketmine\world\particle\HeartParticle;
use pocketmine\world\particle\InkParticle;
use pocketmine\world\particle\InstantEnchantParticle;
use pocketmine\world\particle\ItemBreakParticle;
use pocketmine\world\particle\LavaDripParticle;
use pocketmine\world\particle\LavaParticle;
use pocketmine\world\particle\Particle;
use pocketmine\world\particle\PortalParticle;
use pocketmine\world\particle\RedstoneParticle;
use pocketmine\world\particle\SmokeParticle;
use pocketmine\world\particle\SnowballPoofParticle;
use pocketmine\world\particle\SporeParticle;
use pocketmine\world\particle\WaterDripParticle;

final class NpcParticleDesign{
    private const COLORS = ['dust' => [170, 0, 255], 'spell' => [85, 170, 255], 'instant_spell' => [255, 85, 170]];
    private const PRESETS = ['dust_purple' => [170, 0, 255], 'dust_blue' => [0, 85, 255], 'dust_red' => [255, 0, 0]];
    private function __construct(){}

    /** Normalize plain configuration before reload changes any live service. */
    public static function prepareSettings(array $settings) : array{
        $colors = $settings['colors'] ?? [];
        if(!is_array($colors)){throw new DomainException('special-items.yml: npc.effects.particle.colors debe ser un mapa RGB.');}
        foreach(self::COLORS as $name => $default){
            $rgb = $colors[$name] ?? $default;
            if(!is_array($rgb) || !array_is_list($rgb) || count($rgb) !== 3 ||
                count(array_filter($rgb, static fn($v) : bool => is_int($v) && $v >= 0 && $v <= 255)) !== 3){
                throw new DomainException('special-items.yml: npc.effects.particle.colors.'.$name.' requiere tres enteros entre 0 y 255.');
            }
            $settings['colors'][$name] = $rgb;
        }
        foreach(['block-break' => 'gold_block', 'item-break' => 'diamond'] as $key => $default){
            $name = $settings[$key] ?? $default;
            if(!is_string($name) || trim($name) === ''){throw new DomainException('special-items.yml: npc.effects.particle.'.$key.' requiere un material.');}
            $item = StringToItemParser::getInstance()->parse($name);
            if($item === null || $item->isNull() || ($key === 'block-break' && !$item instanceof ItemBlock)){
                throw new DomainException('special-items.yml: npc.effects.particle.'.$key.' tiene un material invalido: '.$name);
            }
            $settings[$key] = $name;
        }
        return $settings;
    }

    private static function color(array $rgb) : Color{
        return Color::fromARGB((255 << 24) | ($rgb[0] << 16) | ($rgb[1] << 8) | $rgb[2]);
    }

    /** One cycle every four seconds; phase depends on server tick, not viewers. */
    private static function rainbow(int $tick) : Color{
        $hue = (($tick % 80) + 80) % 80 / 80 * 6;
        $sector = (int) floor($hue); $rise = (int) round(($hue - $sector) * 255); $fall = 255 - $rise;
        return self::color(match($sector){
            0 => [255, $rise, 0], 1 => [$fall, 255, 0], 2 => [0, 255, $rise],
            3 => [0, $fall, 255], 4 => [$rise, 0, 255], default => [255, 0, $fall]
        });
    }

    public static function particle(string $name, int $tick = 0, array $settings = []) : Particle{
        return match($name){
            'flame' => new FlameParticle(), 'heart' => new HeartParticle(),
            'portal' => new EndermanTeleportParticle(), 'enchant' => new EnchantmentTableParticle(),
            'critical' => new CriticalParticle(), 'villager' => new HappyVillagerParticle(),
            'smoke' => new SmokeParticle(), 'redstone' => new RedstoneParticle(),
            'dust' => new DustParticle(self::color($settings['colors']['dust'] ?? self::COLORS['dust'])),
            'dust_purple', 'dust_blue', 'dust_red' => new DustParticle(self::color(self::PRESETS[$name])),
            'rainbow' => new DustParticle(self::rainbow($tick)),
            'spell' => new EnchantParticle(self::color($settings['colors']['spell'] ?? self::COLORS['spell'])),
            'instant_spell' => new InstantEnchantParticle(self::color($settings['colors']['instant_spell'] ?? self::COLORS['instant_spell'])),
            'snowball' => new SnowballPoofParticle(), 'water_drip' => new WaterDripParticle(),
            'lava_drip' => new LavaDripParticle(), 'lava' => new LavaParticle(),
            'angry_villager' => new AngryVillagerParticle(), 'spore' => new SporeParticle(),
            'ink' => new InkParticle(), 'entity_flame' => new EntityFlameParticle(),
            'block_break' => new BlockBreakParticle(StringToItemParser::getInstance()->parse($settings['block-break'] ?? 'gold_block')->getBlock()),
            'item_break' => new ItemBreakParticle(StringToItemParser::getInstance()->parse($settings['item-break'] ?? 'diamond')),
            'portal_native' => new PortalParticle(),
            default => throw new \InvalidArgumentException('Unknown NPC particle design: '.$name)
        };
    }

    /** Offsets relative to the NPC's feet. Phase is independent of packet frequency. @return list<Vector3> */
    public static function points(string $name, int $tick) : array{
        $phase = deg2rad(($tick % 40) * 9);
        $points = [];
        switch($name){
            case 'smoke': case 'entity_flame': case 'dust':
            case 'dust_purple': case 'dust_blue': case 'dust_red': case 'rainbow':
            case 'flame':
                for($i=0; $i<3; ++$i){
                    $angle=$phase+$i*1.1;
                    foreach([0.0, M_PI] as $offset){$points[]=new Vector3(cos($angle+$offset)*0.55, 0.25+$i*0.65, sin($angle+$offset)*0.55);}
                }
                break;
            case 'heart':
                for($i=0; $i<5; ++$i){$angle=$phase+$i/5*M_PI*2;$points[]=new Vector3(cos($angle)*0.55, 2.05+sin($angle*2)*0.08, sin($angle)*0.55);}
                break;
            case 'portal': case 'portal_native': case 'ink':
                for($i=0; $i<8; ++$i){$angle=$phase+$i/8*M_PI*2;$points[]=new Vector3(cos($angle)*0.7, 1.0+sin($angle*2)*0.65, sin($angle)*0.7);}
                break;
            case 'enchant': case 'spell': case 'instant_spell': case 'spore':
                for($i=0; $i<6; ++$i){$angle=$phase+$i*0.9;$points[]=new Vector3(cos($angle)*0.5, 0.15+fmod(($tick % 190)/10+$i*0.32, 1.9), sin($angle)*0.5);}
                break;
            case 'critical': case 'redstone': case 'snowball': case 'lava':
                for($i=0; $i<4; ++$i){
                    $angle=$phase+$i/4*M_PI*2;
                    $points[]=new Vector3(cos($angle)*0.65, 1.0, sin($angle)*0.65);
                    $points[]=new Vector3(cos($angle)*0.65, 1.0+sin($angle)*0.85, 0.0);
                }
                break;
            case 'villager': case 'angry_villager': case 'water_drip': case 'lava_drip':
                for($i=0; $i<6; ++$i){$angle=$phase+$i/6*M_PI*2;$points[]=new Vector3(cos($angle)*0.6, 2.05, sin($angle)*0.6);}
                break;
            case 'block_break': case 'item_break':
                for($i=0; $i<4; ++$i){$angle=$phase+$i/4*M_PI*2;$points[]=new Vector3(cos($angle)*0.55, 0.4+$i*0.3, sin($angle)*0.55);}
                break;
            default: throw new \InvalidArgumentException('Unknown NPC particle design: '.$name);
        }
        return $points;
    }

    /** Native World::addParticle applies RyzeMP's per-session protocol and chunk filters. */
    public static function render(NpcEntity $npc, string $name, int $tick, array $viewers, ?Particle $particle = null) : void{
        if($viewers === []){return;}
        $particle ??= self::particle($name, $tick);$at=$npc->getPosition();$world=$npc->getWorld();
        foreach(self::points($name,$tick) as $offset){$world->addParticle($at->add($offset->x,$offset->y,$offset->z),$particle,$viewers);}
    }
}
