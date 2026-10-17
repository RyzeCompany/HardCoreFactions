<?php

declare(strict_types=1);

/**
 * Empaquetador PHAR de HardCoreFactions. Estructura validada con el
 * PharPluginLoader de RyzeMP: plugin.yml en raiz y clases en src/.
 */
$root = dirname(__DIR__);
$out = $root . "/build/HardCoreFactions.phar";

if(!is_dir(dirname($out)) && !mkdir(dirname($out), 0775, true) && !is_dir(dirname($out))){
    throw new RuntimeException("No se pudo crear el directorio de salida");
}
if(file_exists($out) && !unlink($out)){
    throw new RuntimeException("No se pudo reemplazar el PHAR anterior");
}
if((bool) ini_get("phar.readonly")){
    throw new RuntimeException("Ejecuta PHP con -dphar.readonly=0");
}

$phar = new Phar($out);
$phar->startBuffering();
$phar->setStub("<?php __HALT_COMPILER();");
$phar->addFile($root . "/plugin.yml", "plugin.yml");

foreach(["src", "resources"] as $dir){
    $source = $root . "/" . $dir;
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS)
    );
    foreach($iterator as $file){
        if(!$file->isFile()){
            continue;
        }
        $relative = str_replace("\\", "/", substr($file->getPathname(), strlen($root) + 1));
        if($dir === "src" && pathinfo($relative, PATHINFO_EXTENSION) !== "php"){
            continue;
        }
        $phar->addFile($file->getPathname(), $relative);
    }
}
$phar->stopBuffering();

$check = new Phar($out);
if(!isset($check["plugin.yml"]) || !isset($check["src/RyzeMCBE/HardCoreFactions/HardCoreFactions.php"])){
    throw new RuntimeException("Estructura PHAR invalida");
}
echo "PHAR creado: " . $out . PHP_EOL;
