<?php
declare(strict_types=1);
namespace RyzeMCBE\HardCoreFactions\presentation;

use RuntimeException;

/** Upgrade only shipped defaults; custom server presentation remains authoritative. */
final class ScoreboardConfig{
    private const LEGACY = array (
  'title' => '&l&6HCF&r &7[8-Man]',
  'Claim' => '&eClaim&r&7: {claim}',
  'Rally' => '&eRally&7: &f{world} {x}, {y}, {z}',
  'base-lines' =>
  array (
  ),
  'header' =>
  array (
    0 => '&7&7 ',
  ),
  'footer' =>
  array (
    0 => '&7&o ',
    1 => '&7 greekmc.net',
    2 => '&7 ',
  ),
  'CombatTag' => '&c&lCombatTag&r&7: &c{time} ',
  'EnderPearl' => '&e&lEnderPearl&r&7: &c{time} ',
  'Apple' => '&6&lApple&r&7: &c{time}',
  'Gapple' => '&6&lGapple&r&7: &c{time}',
  'SpecialItem' => '&6&lSpecialItem&r&7: &c{time}',
  'AntiTrapperTarget' => '&c&lAntiTrapper&r&7: &c{time}',
  'StormBreaker' => '&6&lStormBreaker&r&7: &c{time}',
  'NinjaShear' => '&6&lNinjaShear&r&7: &c{time}',
  'PotionCounter' => '&6&lPotionCounter&r&7: &c{time}',
  'EggPort' => '&6&lEggPort&r&7: &c{time}',
  'Logout' => '&9&lLogout&r&7: &c{time} ',
  'Home' => '&b&lHome&r&7: &c{time} ',
  'Stuck' => '&4&lStuck&r&7: &c{time} ',
  'SOTW' => '&a&lSOTW ends in&r&7: &c{time} ',
  'EOTW' => '&e&lEOTW ends in&r&7: &c{time} ',
  'KeyAll' => '&c&lKeyAll&r&7: &c{time} ',
  'KOTH' => '&l&9{kothName}&r&7: &c{time} ',
  'Conquest' => '&6&lConquest&r &7[{target} pts]',
  'ConquestOwn' => '&eTu faccion&7: &f{points}',
  'ConquestLeader' => '&6{faction}&7: &f{points}',
  'ConquestZone' => '{zone}&7: &f{faction} &7[{time}]',
  'Invincibility' => '&a&lPvP Timer&r&7: &c{time} ',
  'BardEnergy' => '&b&lBardEnergy&r&7: &c{bardEnergy}.0',
  'ArcherEnergy' => '&d&lArcherEnergy&r&7: &c{archerEnergy}.0',
  'RogueDelay' => '&d&lRogueSword&r&7: &c{time}',
  'MageEnergy' => '&9&lMageEnergy&r&7: &c{mageEnergy}.0',
  'factionFocus' =>
  array (
    0 => '&l&6Faction&r&f: &f{factionName} ',
    1 => '&l&6Home&r&f: &f{factionHome} ',
    2 => '&l&6DTR&r&f: &f{factionDTR} ',
    3 => '&l&6Online&r&f: &f{onlinePlayers} ',
  ),
);

    public static function prepare(array $data,array $defaults,bool $upgrade=false) : array{
        if($upgrade && !isset($data['design-version'])){
            foreach(self::LEGACY as $key=>$old){if(!array_key_exists($key,$data) || $data[$key]===$old){$data[$key]=$defaults[$key];}}
        }
        $merge=static function(array $base,array $values) use(&$merge):array{
            foreach($values as $key=>$value){$base[$key]=is_array($value) && !array_is_list($value) && isset($base[$key]) && is_array($base[$key])?$merge($base[$key],$value):$value;}
            return $base;
        };
        $data=$merge($defaults,$data);
        if(!is_int($data['update-period']) || $data['update-period']<1){throw new RuntimeException('presentation.yml: scoreboard.update-period debe ser positivo.');}
        if(!is_string($data['accent']) || preg_match('/^[&§][0-9a-v]$/iu',$data['accent'])!==1){throw new RuntimeException('presentation.yml: scoreboard.accent invalido.');}
        foreach($data as $key=>$value){
            if(is_string($value) && strpbrk($value,"\r\n")!==false){throw new RuntimeException('presentation.yml: scoreboard.'.$key.' debe ocupar una sola linea.');}
        }
        foreach(['header','footer','base-lines','factionFocus'] as $key){
            if(!is_array($data[$key]) || !array_is_list($data[$key])){throw new RuntimeException('presentation.yml: scoreboard.'.$key.' debe ser una lista.');}
            foreach($data[$key] as $line){if(!is_string($line) || strpbrk($line,"\r\n")!==false){throw new RuntimeException('presentation.yml: scoreboard.'.$key.' contiene una linea invalida.');}}
        }
        if(count($data['header'])+count($data['footer'])>14){throw new RuntimeException('presentation.yml: scoreboard necesita al menos una fila de contenido.');}
        if(!is_array($data['sections'])){throw new RuntimeException('presentation.yml: scoreboard.sections invalido.');}
        foreach($data['sections'] as $id=>$rule){
            if(!is_string($id) || !is_array($rule) || !is_bool($rule['enabled']??null) || !is_int($rule['priority']??null) ||
                !is_int($rule['max-lines']??null) || $rule['max-lines']<1 || $rule['max-lines']>15){throw new RuntimeException('presentation.yml: scoreboard.sections.'.$id.' invalido (max-lines: 1..15).');}
        }
        foreach($defaults as $key=>$value){if(is_string($value) && !is_string($data[$key])){throw new RuntimeException('presentation.yml: scoreboard.'.$key.' debe ser texto.');}}
        return $data;
    }
}
