<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\presentation;

final class ScoreRows{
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
