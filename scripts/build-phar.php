<?php

declare(strict_types=1);

/**
 * Empaquetador PHAR de HardCoreFactions. Estructura validada con el
 * PharPluginLoader de RyzeMP: plugin.yml en raiz y clases en src/.
 */
$root = dirname(__DIR__);
$out = $root . "/build/HardCoreFactions.phar";
$dependency = $root . "/.build-deps/libasynql";
if(!is_file($dependency . "/libasynql/src/poggit/libasynql/libasynql.php")){
    throw new RuntimeException("Falta libasynql. Consulta README.md para preparar la dependencia fijada.");
}
$invmenu = $root . "/.build-deps/invmenu";
$commando = $root . "/.build-deps/commando";
if(!is_file($invmenu . "/src/muqsit/invmenu/InvMenu.php")){
    throw new RuntimeException("Falta InvMenu fijado. Prepara .build-deps/invmenu.");
}

if(!is_file($commando . "/src/CortexPE/Commando/BaseCommand.php")){
    throw new RuntimeException("Falta Commando. Prepara .build-deps/commando.");
}
require_once $root . "/vendor/autoload.php";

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
// Shade only PHP name tokens. Keep upstream's original class-name string in
// detectPackaged(), so libasynql recognizes the packaged production variant.
$prefix = "RyzeMCBE\\HardCoreFactions\\libs\\libasynql";
$source = $dependency . "/libasynql/src/poggit/libasynql";
$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS));
foreach($iterator as $file){
    if(!$file->isFile() || $file->getExtension() !== "php"){
        continue;
    }
    $code = "";
    foreach(token_get_all(file_get_contents($file->getPathname())) as $token){
        if(is_array($token)){
            $text = $token[1];
            if(in_array($token[0], [T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], true)){
                $text = str_replace("poggit\\libasynql", $prefix, $text);
            }
            $code .= $text;
        }else{
            $code .= $token;
        }
    }
    $relative = str_replace("\\", "/", substr($file->getPathname(), strlen($source) + 1));
    $phar->addFromString("src/RyzeMCBE/HardCoreFactions/libs/libasynql/" . $relative, $code);
}
$phar->addFile($dependency . "/LICENSE", "licenses/libasynql-LICENSE");
$phar->addFromString("licenses/libasynql-NOTICE", "libasynql 4.2.3, Copyright 2018 SOFe, Apache-2.0.\n" .
    "Source: https://github.com/poggit/libasynql\nRevision: 0cb1cb8451513d9fd2e903f7652083fe7b7d6717\n" .
    "PHP namespaces relocated to RyzeMCBE\\HardCoreFactions\\libs\\libasynql during packaging.\n");
$source = $invmenu . "/src/muqsit/invmenu";
$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS));
foreach($iterator as $file){
    if(!$file->isFile() || $file->getExtension() !== "php"){continue;}
    $relative = str_replace("\\", "/", substr($file->getPathname(), strlen($source) + 1));
    $raw = file_get_contents($file->getPathname());
    $code = "";
    foreach(token_get_all($raw) as $token){
        $code .= is_array($token) ? (in_array($token[0], [T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], true) ?
            str_replace("muqsit\\invmenu", "RyzeMCBE\\HardCoreFactions\\libs\\invmenu", $token[1]) : $token[1]) : $token;
    }
    $phar->addFromString("src/RyzeMCBE/HardCoreFactions/libs/invmenu/" . $relative, $code);
}
$phar->addFile($invmenu . "/LICENSE", "licenses/InvMenu-LICENSE");
$phar->addFromString("licenses/InvMenu-NOTICE", "InvMenu unreleased legacy-GUI test commit, Muqsit and RyzeCompany, GPL-3.0-only.\n" .
    "Source: https://github.com/RyzeCompany/InvMenu\nRevision: 9df85f4043c5249199fad3de08a5295150d21886\n" .
    "Pinned checkout, namespaces relocated to RyzeMCBE\\HardCoreFactions\\libs\\invmenu during packaging.\n");

// Shade CortexPE/Commando for the RyzeMP beta.6 ParameterizedCommand adapter.
$source = $commando . "/src/CortexPE/Commando";
$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS));
foreach($iterator as $file){
    if(!$file->isFile() || $file->getExtension() !== "php"){continue;}
    $relative = str_replace("\\", "/", substr($file->getPathname(), strlen($source) + 1));
    $code = "";
    foreach(token_get_all(file_get_contents($file->getPathname())) as $token){
        $code .= is_array($token) ? (in_array($token[0], [T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], true) ?
            str_replace("CortexPE\\Commando", "RyzeMCBE\\HardCoreFactions\\libs\\commando", $token[1]) : $token[1]) : $token;
    }
    $phar->addFromString("src/RyzeMCBE/HardCoreFactions/libs/commando/" . $relative, $code);
}
$phar->addFile($commando . "/LICENSE", "licenses/Commando-LICENSE");
$phar->addFromString("licenses/Commando-NOTICE", "CortexPE/Commando (LGPL-3.0-only)\n" .
    "Source: https://github.com/CortexPE/Commando\nRevision: fc4e9e5199267118eff59763807682e69bcab812\n" .
    "Namespaces relocated to RyzeMCBE\\HardCoreFactions\\libs\\commando during packaging.\n");
$phar->stopBuffering();

$check = new Phar($out);
if(!isset($check["plugin.yml"]) || !isset($check["src/RyzeMCBE/HardCoreFactions/HardCoreFactions.php"]) ||
    !isset($check["src/RyzeMCBE/HardCoreFactions/libs/libasynql/libasynql.php"]) ||
    !isset($check["src/RyzeMCBE/HardCoreFactions/libs/invmenu/InvMenu.php"]) ||
    !isset($check["src/RyzeMCBE/HardCoreFactions/libs/commando/BaseCommand.php"]) ||
    isset($check["src/RyzeMCBE/HardCoreFactions/libs/simplepackethandler/SimplePacketHandler.php"]) ||
    !isset($check["resources/sql/sqlite.sql"]) ||
    isset($check["src/RyzeMCBE/HardCoreFactions/command/CrateProbeCommando.php"]) ||
    isset($check["src/RyzeMCBE/HardCoreFactions/command/CrateProbeNative.php"]) ||
    isset($check["src/RyzeMCBE/HardCoreFactions/command/EnumLabCommand.php"])){
    throw new RuntimeException("Estructura PHAR invalida");
}
echo "PHAR creado: " . $out . PHP_EOL;

