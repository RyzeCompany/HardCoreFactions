<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\presentation;

final class ScoreRows{
    /** Vital hides an empty sidebar. Reserve room for its header and footer. */
    public static function layout(array $content, array $header = [], array $footer = []) : array{
        if($content === []){return [];}
        $framing = min(14, count($header) + count($footer));
        $content = array_slice($content, 0, 15 - $framing);
        return array_slice(array_merge($header, $content, $footer), 0, 15);
    }
    public static function time(int $seconds, bool $full = false) : string{
        $seconds = max(0, $seconds);
        if($full){return $seconds < 60 ? sprintf("%02ds", $seconds) : gmdate("H:i:s", $seconds);}
        return $seconds < 60 ? sprintf("%02ds", $seconds) : gmdate("i:s", $seconds);
    }
}
