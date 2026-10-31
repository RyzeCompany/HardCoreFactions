<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\presentation;

final class ScoreRows{
    /** Ordered sections keep event/class blocks coherent within Bedrock's row budget. */
    public static function sections(array $sections, array $rules, int $budget) : array{
        usort($sections, static fn(array $a,array $b):int=>($rules[$a['id']]['priority']??60)<=>($rules[$b['id']]['priority']??60));
        $nonEmpty=static fn(array $lines):array=>array_values(array_filter($lines,static fn(string $line):bool=>trim(preg_replace('/[&§][0-9a-v]/iu','',$line))!==''));
        $result=[];
        foreach($sections as $section){
            $rule=$rules[$section['id']]??['enabled'=>true,'max-lines'=>15];
            if(!$rule['enabled']){continue;}$available=min($budget-count($result),$rule['max-lines']);if($available<=0){break;}
            $full=$nonEmpty($section['lines']);
            if(count($full)<=$available || $available>=($section['minimum']??1)){$selected=array_slice($full,0,$available);}
            else{$compact=$nonEmpty($section['compact']??[]);$selected=count($compact)<=$available?$compact:[];}
            array_push($result,...$selected);
        }
        return $result;
    }
    /** Only recolor label/brand accents; values keep territory, DTR and zone colors. */
    public static function accent(string $text,string $color) : string{
        if($color==='default'){return $text;}$end=strpos($text,':');$bracket=strpos($text,'[');
        if($end===false || ($bracket!==false && $bracket<$end)){$end=$bracket===false?strlen($text):$bracket;}
        return preg_replace('/[&§][56deg]/iu','§'.$color,substr($text,0,$end)).substr($text,$end);
    }
    public static function styled(string $line,string $color,string $accent,string $prefix) : string{
        $accent=$color==='default'?$accent:'§'.$color;
        $body=ltrim(preg_replace('/^(?:(?:[&§][0-9a-v])|\s)*[|│]\s*/iu','',$line));
        if(trim(preg_replace('/[&§][0-9a-v]/iu','',$body))===''){return '';}
        return str_replace('&','§',self::accent(str_replace('{accent}',$accent,$prefix.$body),mb_substr($accent,1)));
    }
    /** Sidebar clocks match Java: MM:SS or H:MM:SS, including durations over a day. */
    public static function timer(int|float $seconds) : string{
        $seconds=(int)ceil(max(0,$seconds));
        return $seconds>=3600?sprintf('%d:%02d:%02d',intdiv($seconds,3600),intdiv($seconds%3600,60),$seconds%60):sprintf('%02d:%02d',intdiv($seconds,60),$seconds%60);
    }
    /** Hide an empty sidebar. Reserve room for its header and footer. */
    public static function layout(array $content, array $header = [], array $footer = []) : array{
        if($content === []){return [];}
        $framing = min(14, count($header) + count($footer));
        $content = array_slice($content, 0, 15 - $framing);
        return array_slice(array_merge($header, $content, $footer), 0, 15);
    }
    public static function time(int $seconds, bool $full = false) : string{
        $seconds = max(0, $seconds);
        if($seconds < 60){return sprintf("%02ds", $seconds);}
        if(!$full && $seconds < 3600){return sprintf("%02d:%02d", intdiv($seconds, 60), $seconds % 60);}
        return ($seconds >= 86400 ? intdiv($seconds, 86400) . "d " : "") .
            sprintf("%02d:%02d:%02d", intdiv($seconds % 86400, 3600), intdiv($seconds % 3600, 60), $seconds % 60);
    }
}
