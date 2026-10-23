<?php

declare(strict_types=1);

require_once __DIR__ . "/support/RyzeItemRegistry.php";
$fixture = json_decode(file_get_contents(__DIR__ . "/fixtures/pocketmine-item-registry.json"), true, 512, JSON_THROW_ON_ERROR);
$native = __DIR__ . "/../.build-deps/pocketmine/generated/item/VanillaItems.php";
if(is_file($native)){
    if(sha1("blob " . filesize($native) . "\0" . file_get_contents($native)) !== $fixture["blob_sha"]){throw new RuntimeException("La fuente nativa no coincide con la instantanea fijada.");}
    // Reflect the real generated class without initializing game registries.
    require_once $native;
    $methods = [];
    foreach((new ReflectionClass(\pocketmine\item\VanillaItems::class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method){
        if($method->isStatic() && preg_match('/^[A-Z][A-Z0-9_]*$/', $method->getName())){$methods[] = $method->getName();}
    }
    sort($methods);
    if($methods !== $fixture["methods"]){throw new RuntimeException("La instantanea difiere del registro nativo.");}
    echo "Fuente nativa y sus metodos contrastados por SHA de blob y reflexion." . PHP_EOL;
}
foreach(["LEATHER_HELMET", "LEATHER_CHESTPLATE", "LEATHER_LEGGINGS", "HCF_NONEXISTENT_ITEM"] as $invalid){
    if(RyzeItemRegistry::has($invalid)){
        throw new RuntimeException("La regresion debe rechazar " . $invalid);
    }
}
$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__ . "/../src", FilesystemIterator::SKIP_DOTS));
foreach($files as $file){
    if($file->getExtension() !== "php"){continue;}
    preg_match_all('/VanillaItems::([A-Z][A-Z0-9_]*)\(/', file_get_contents($file->getPathname()), $calls);
    foreach($calls[1] as $name){
        if(!RyzeItemRegistry::has($name)){
            throw new RuntimeException("Factory no nativa: " . $name . " en " . $file->getPathname());
        }
    }
}
echo "OK: instantanea de " . count($fixture["methods"]) . " factories de PocketMine RyzeMCBE; llamadas estaticas y nombres de cuero inexistentes verificados." . PHP_EOL;
echo "La activacion y ClassFlowTest verifican tambien la resolucion dinamica de classes.yml con dobles restringidos por este registro." . PHP_EOL;
