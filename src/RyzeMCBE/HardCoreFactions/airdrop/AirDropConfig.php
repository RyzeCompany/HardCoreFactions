<?php
declare(strict_types=1);
namespace RyzeMCBE\HardCoreFactions\airdrop;
final class AirDropConfig{
    public static function validate(array $settings) : array{
        foreach(['clearance-blocks'=>[1,256],'fall-height'=>[1,128],'deploy-delay-ticks'=>[1,1200],
            'fall-ticks'=>[1,1200],'hologram-duration-ticks'=>[1,72000]] as $key=>[$min,$max]){
            if(!is_int($settings[$key]??null) || $settings[$key]<$min || $settings[$key]>$max){throw new \RuntimeException('airdrops.yml: '.$key.' invalido.');}
        }
        if($settings['clearance-blocks']<$settings['fall-height']+1){throw new \RuntimeException('airdrops.yml: clearance-blocks debe cubrir la caida.');}
        $distance=$settings['minimum-spawn-distance']??null;
        if(!is_int($distance)&&!is_float($distance) || !is_finite((float)$distance) || $distance<0 || $distance>100000){throw new \RuntimeException('airdrops.yml: minimum-spawn-distance invalido.');}
        foreach(['item-name','loot-title','deploying-text','deployed-text'] as $key){if(!is_string($settings[$key]??null)){throw new \RuntimeException('airdrops.yml: '.$key.' debe ser texto.');}}
        if(!is_array($settings['item-lore']??null) || !array_is_list($settings['item-lore']) || count(array_filter($settings['item-lore'],'is_string'))!==count($settings['item-lore'])){throw new \RuntimeException('airdrops.yml: item-lore debe ser lista de textos.');}
        $loot=$settings['initial-loot']??[];
        if(!is_array($loot) || !array_is_list($loot) || count($loot)>54){throw new \RuntimeException('airdrops.yml: initial-loot debe ser lista de hasta 54 entradas.');}
        foreach($loot as $entry){
            if(!is_array($entry) || !is_string($entry['item']??null) || !preg_match('/^minecraft:[a-z0-9_]+$/D',$entry['item']) ||
                !is_int($entry['amount']??null) || $entry['amount']<1 || $entry['amount']>64 ||
                !is_int($entry['chance']??null) || $entry['chance']<0 || $entry['chance']>100){
                throw new \RuntimeException('airdrops.yml: entrada inicial invalida.');
            }
        }
        return $settings;
    }
}
