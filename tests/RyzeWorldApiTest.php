<?php

declare(strict_types=1);

$fixture = json_decode(file_get_contents(__DIR__ . "/fixtures/pocketmine-world-api.json"), true, 512, JSON_THROW_ON_ERROR);
$namespaces = ["BlockTypeIds" => "pocketmine\\block\\", "ItemTypeIds" => "pocketmine\\item\\", "VanillaBlocks" => "pocketmine\\block\\"];
$checked = 0;
foreach($namespaces as $name => $namespace){
    $contract = $fixture[$name];
    $native = __DIR__ . "/../.build-deps/pocketmine/" . $contract["path"];
    if(!is_file($native)){continue;} // CI uses the snapshot of the private fork.
    $source = file_get_contents($native);
    if(sha1("blob " . strlen($source) . "\0" . $source) !== $contract["blob_sha"]){throw new RuntimeException("Fuente distinta a PocketMine RyzeMCBE fijado: " . $name);}
    require_once $native;
    $reflection = new ReflectionClass($namespace . $name);
    if(isset($contract["constants"])){
        if($reflection->getConstants() !== $contract["constants"]){throw new RuntimeException("Constantes nativas distintas: " . $name);}
    }else{
        $methods = [];
        foreach($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method){
            if($method->isStatic() && preg_match('/^[A-Z][A-Z0-9_]*$/', $method->getName())){$methods[] = $method->getName();}
        }
        sort($methods);
        if($methods !== $contract["methods"]){throw new RuntimeException("Factories de bloques distintas.");}
    }
    ++$checked;
}
if(isset($fixture["BlockTypeIds"]["constants"]["END_PORTAL"])){
    throw new RuntimeException("El portal nativo de PocketMine RyzeMCBE tiene ID dinamico, no END_PORTAL constante.");
}
$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__ . "/../src", FilesystemIterator::SKIP_DOTS));
foreach($files as $file){
    if($file->getExtension() !== "php"){continue;}
    $source = file_get_contents($file->getPathname());
    foreach($namespaces as $name => $_){
        preg_match_all('/\b' . $name . '::([A-Z][A-Z0-9_]*)\b/', $source, $matches);
        foreach($matches[1] as $member){
            $contract = $fixture[$name];
            if(isset($contract["constants"]) ? !isset($contract["constants"][$member]) : !in_array($member, $contract["methods"], true)){
                throw new RuntimeException("Referencia ausente de PocketMine RyzeMCBE: " . $name . "::" . $member . " en " . $file->getPathname());
            }
        }
    }
}
echo "OK: todas las constantes de bloques/items y factories de bloques usadas por el nucleo existen en PocketMine RyzeMCBE." . PHP_EOL;
echo "Registros contrastados localmente con fuente nativa por SHA de blob y reflexion: " . $checked . "." . PHP_EOL;
