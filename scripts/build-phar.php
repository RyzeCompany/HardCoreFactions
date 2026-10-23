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
if(!is_file($invmenu . "/src/muqsit/invmenu/InvMenu.php")){
    throw new RuntimeException("Falta InvMenu 4.7.4. Prepara la revision fijada en CI.");
}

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
$phar->addFromString("licenses/InvMenu-NOTICE", "InvMenu 4.7.4, Muqsit, GPL-3.0.\n" .
    "Source: https://github.com/Muqsit/InvMenu\nRevision: 1035fd9eca0b1ebdd38fc166deb7955406d299e5\n" .
    "Namespaces relocated to RyzeMCBE\\HardCoreFactions\\libs\\invmenu; original PocketMine block API retained.\n");

// Pin and shade the real virions so HCF does not depend on server-provided Commando.
$namespaces = [
    'CortexPE\\Commando' => 'RyzeMCBE\\HardCoreFactions\\libs\\commando',
    'muqsit\\simplepackethandler' => 'RyzeMCBE\\HardCoreFactions\\libs\\simplepackethandler'
];
foreach([
    ['commando', 'CortexPE/Commando', 'CortexPE\\Commando', '62db2be0ef4b5d509ee2832de876fdb4da401b6e', 'https://github.com/CortexPE/Commando', 'Commando 3.3.0, LGPL-3.0-only'],
    ['simplepackethandler', 'muqsit/simplepackethandler', 'muqsit\\simplepackethandler', '4e7b399c61f2def3c088ecde96e15d1f9858914f', 'https://github.com/Muqsit/SimplePacketHandler', 'SimplePacketHandler 0.1.6, GPL-3.0']
] as [$folder, $path, $namespace, $revision, $url, $license]){
    $dependency = $root . '/.build-deps/' . $folder;
    $source = $dependency . '/src/' . $path;
    if(!is_dir($source)){throw new RuntimeException('Falta el virion fijado: ' . $folder);}
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS)) as $file){
        if(!$file->isFile() || $file->getExtension() !== 'php'){continue;}
        $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($source) + 1));
        $raw = file_get_contents($file->getPathname());
        if($folder === 'commando' && $relative === 'BaseCommand.php'){
            // Upstream inverts the non-empty permission-message condition. Keep HCF's denial text.
            $raw = str_replace('elseif(empty($msg))', 'elseif(!empty($msg))', $raw, $count);
            if($count !== 1){throw new RuntimeException('Commando: permission-message adapter no longer matches');}
        }
        if($folder === 'commando' && $relative === 'PacketHooker.php'){
            // Retain correlated NPC variants and visible aliases, using HCF's own schema.
            $needle = 'private static function generateOverloads(CommandSender $cs, BaseCommand $command): array {';
            $raw = str_replace($needle, $needle . "\n\t\tif(\$command instanceof \\RyzeMCBE\\HardCoreFactions\\command\\HcfCommand){return \$command->getNetworkOverloads(\$cs);}", $raw, $count);
            if($count !== 1){throw new RuntimeException('Commando: metadata adapter no longer matches');}
        }
        $code = '';
        foreach(token_get_all($raw) as $token){
            $code .= is_array($token) ? (in_array($token[0], [T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], true) ?
                str_replace(array_keys($namespaces), array_values($namespaces), $token[1]) : $token[1]) : $token;
        }
        $phar->addFromString('src/' . str_replace('\\', '/', $namespaces[$namespace]) . '/' . $relative, $code);
    }
    $phar->addFile($dependency . '/LICENSE', 'licenses/' . $folder . '-LICENSE');
    $phar->addFromString('licenses/' . $folder . '-NOTICE', $license . "\nSource: " . $url . "\nRevision: " . $revision .
        "\nPHP namespaces relocated during packaging." . ($folder === 'commando' ?
        "\nHCF adapters: non-empty permission messages; metadata delegated to HcfCommand for existing aliases and NPC variants." : '') . "\n");
}

$phar->stopBuffering();

$check = new Phar($out);
if(!isset($check["plugin.yml"]) || !isset($check["src/RyzeMCBE/HardCoreFactions/HardCoreFactions.php"]) ||
    !isset($check["src/RyzeMCBE/HardCoreFactions/libs/libasynql/libasynql.php"]) ||
    !isset($check["src/RyzeMCBE/HardCoreFactions/libs/invmenu/InvMenu.php"]) ||
    !isset($check["src/RyzeMCBE/HardCoreFactions/libs/commando/PacketHooker.php"]) ||
    !isset($check["src/RyzeMCBE/HardCoreFactions/libs/simplepackethandler/SimplePacketHandler.php"]) ||
    !isset($check["resources/sql/sqlite.sql"])){
    throw new RuntimeException("Estructura PHAR invalida");
}
echo "PHAR creado: " . $out . PHP_EOL;

