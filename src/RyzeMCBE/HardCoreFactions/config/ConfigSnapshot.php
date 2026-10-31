<?php
declare(strict_types=1);
namespace RyzeMCBE\HardCoreFactions\config;

use RuntimeException;
use pocketmine\entity\effect\VanillaEffects;
use pocketmine\item\StringToItemParser;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;

/** Read and validate all YAML before touching any running manager. */
final class ConfigSnapshot{
    public const FILES=['hcf.yml','messages.yml','classes.yml','special-items.yml','presentation.yml','gameplay.yml','crates.yml','enchants.yml','conquest.yml','ranks.yml','airdrops.yml','staff.yml','prefixes.yml'];
    public static function load(HardCoreFactions $core) : array{
        $all=[];$raw=[];
        foreach(self::FILES as $file){
            $path=$core->getDataFolder().$file;
            set_error_handler(static function(int $severity,string $message) use($file) : never{throw new RuntimeException($file.': '.$message);});
            try{$data=yaml_parse_file($path);}finally{restore_error_handler();}
            if(!is_array($data)){throw new RuntimeException($file.': se esperaba un mapa YAML.');}
            $r=$core->getResource($file);try{$defaults=yaml_parse(stream_get_contents($r));}finally{fclose($r);}
            self::types($data,$defaults,$file);$raw[$file]=$data;$all[$file]=self::merge($defaults,$data);
        }
        // Special items and ranks have authoritative keys: do not recreate removed records.
        $all['special-items.yml']['items']=$raw['special-items.yml']['items'] ?? [];
        $all['classes.yml']['classes']=$raw['classes.yml']['classes'] ?? [];
        $all['ranks.yml']=$raw['ranks.yml'];
        $all['prefixes.yml']['prefixes']=$raw['prefixes.yml']['prefixes'] ?? [];
        $h=$all['hcf.yml'];new \RyzeMCBE\HardCoreFactions\faction\FactionState([], (int)$h['dtr-recovery-seconds'],(float)$h['dtr-loss-on-death'],(float)$h['minimum-dtr'],(float)$h['dtr-per-member'],(float)$h['maximum-faction-dtr'],(int)$h['maximum-faction-members']);
        foreach(['pvp-timer-seconds','combat-tag-seconds','logout-seconds'] as $key){if($h[$key]<1){throw new RuntimeException('hcf.yml: '.$key.' debe ser positivo.');}}
        foreach($all['messages.yml'] as $key=>$value){if(!is_string($value)){throw new RuntimeException('messages.yml: '.$key.' debe ser texto.');}}
        foreach($all['special-items.yml']['items'] as $id=>$item){
            if(!is_string($id) || !is_array($item) || !is_string($item['item'] ?? null) || !is_string($item['name'] ?? null) || !is_int($item['uses'] ?? null) || $item['uses']<0 || !is_int($item['cooldown'] ?? null) || $item['cooldown']<0){throw new RuntimeException('special-items.yml: items.'.$id.' invalido.');}
            $parsed=StringToItemParser::getInstance()->parse($item['item']);if($parsed===null || $parsed->isNull()){throw new RuntimeException('special-items.yml: items.'.$id.'.item invalido.');}
        }
        foreach($all['classes.yml']['classes'] as $id=>$definition){
            $effects=array_keys($definition['passive'] ?? []);
            foreach(array_merge(array_values($definition['abilities'] ?? []),array_values($definition['held'] ?? [])) as $ability){$effects[]=$ability['effect'] ?? '';}
            foreach($definition['progression']??[] as $step){foreach(array_keys($step) as $effect){$effects[]=$effect;}}
            foreach($effects as $effect){$method=strtoupper($effect);try{VanillaEffects::$method();}catch(\Throwable){throw new RuntimeException('classes.yml: efecto invalido en '.$id.': '.$effect);}}
        }
        $p=$all['presentation.yml'];
        $all['presentation.yml']['scoreboard']=\RyzeMCBE\HardCoreFactions\presentation\ScoreboardConfig::prepare($p['scoreboard'],$p['scoreboard']);
        if($p['welcome-hologram-line-spacing']<=0 || $p['welcome-hologram-line-spacing']>5){throw new RuntimeException('presentation.yml: welcome-hologram-line-spacing invalido.');}
        foreach(['base-lines','header','footer','factionFocus'] as $key){foreach($p['scoreboard'][$key] ?? [] as $line){if(!is_string($line)){throw new RuntimeException('presentation.yml: scoreboard.'.$key.' debe contener textos.');}}}
        if($all['crates.yml']['rewards-per-key']<1 || $all['crates.yml']['rewards-per-key']>27){throw new RuntimeException('crates.yml: rewards-per-key fuera de 1..27.');}
        $all['crates.yml']['effects']=\RyzeMCBE\HardCoreFactions\crate\CrateEffectDesign::prepareSettings($all['crates.yml']['effects']??[]);
        \RyzeMCBE\HardCoreFactions\item\EnchantmentShopManager::prepare($all['enchants.yml']);
        return $all;
    }
    private static function types(array $data,array $defaults,string $path) : void{
        // Catalogue-specific validators accept nullable prices and dynamic keys.
        if(in_array($path, ['enchants.yml.shop.prices', 'prefixes.yml.prefixes'], true)){return;}
        foreach($data as $key=>$value){
            if(!array_key_exists($key,$defaults)){continue;}$default=$defaults[$key];$at=$path.'.'.$key;
            $valid=is_array($default)?is_array($value):(is_int($default)?is_int($value):(is_float($default)?(is_int($value)||is_float($value)):gettype($default)===gettype($value)));
            if(!$valid){throw new RuntimeException($at.': tipo invalido.');}
            if(is_numeric($value) && !is_string($value) && (!is_finite((float)$value) || ($value<0 && $key!=='minimum-dtr'))){throw new RuntimeException($at.': valor invalido.');}
            if(is_array($value)){
                if($default!==[] && array_is_list($default) && !array_is_list($value)){throw new RuntimeException($at.': se esperaba una lista.');}
                if(array_is_list($default) && isset($default[0])){foreach($value as $i=>$line){if(gettype($line)!==gettype($default[0])){throw new RuntimeException($at.'.'.$i.': tipo invalido.');}}}
                else{self::types($value,$default,$at);}
            }
        }
    }
    private static function merge(array $defaults,array $data) : array{
        foreach($data as $key=>$value){$defaults[$key]=is_array($value) && isset($defaults[$key]) && is_array($defaults[$key]) && !array_is_list($value) ? self::merge($defaults[$key],$value):$value;}return $defaults;
    }
}
