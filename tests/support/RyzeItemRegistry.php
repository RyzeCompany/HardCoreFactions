<?php

declare(strict_types=1);

/** Factory names extracted from the actual RyzeMP generated registry. */
final class RyzeItemRegistry{
    public static function has(string $method) : bool{
        static $methods = null;
        if($methods === null){
            $fixture = json_decode(file_get_contents(__DIR__ . "/../fixtures/pocketmine-item-registry.json"), true, 512, JSON_THROW_ON_ERROR);
            if(count($fixture["methods"]) < 100){throw new RuntimeException("Registro de objetos RyzeMP invalido.");}
            $methods = array_fill_keys($fixture["methods"], true);
        }
        return isset($methods[$method]);
    }
}
