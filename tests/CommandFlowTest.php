<?php
declare(strict_types=1);

/** Portable command grammar guard; real packet and Commando validation belongs to NativeRyzeMPCommandFlowTest. */
require_once __DIR__.'/support/FlowBootstrap.php';
require_once __DIR__.'/../src/RyzeMCBE/HardCoreFactions/command/CommandCatalog.php';
use RyzeMCBE\HardCoreFactions\command\CommandCatalog;
function commandCheck(bool $pass,string $label):void{
    if(!$pass){throw new RuntimeException($label);}
    echo 'OK: '.$label.PHP_EOL;
}
$manifest=yaml_parse_file(__DIR__.'/../plugin.yml')['commands'];
$definitions=CommandCatalog::definitions();
commandCheck(count($manifest)===64 && count($definitions)===64,'64 comandos declarados y definidos');
commandCheck(array_diff(array_keys($manifest),array_keys($definitions))===[] &&
    array_diff(array_keys($definitions),array_keys($manifest))===[],'catalogo y manifiesto coinciden');
foreach($definitions as $name=>$definition){
    commandCheck(isset($definition['subs'],$definition['args']),'estructura de /'.$name);
    foreach($definition['subs'] as $action=>$sub){
        if(!isset($sub['args'],$sub['aliases'])){throw new RuntimeException('Subcomando sin esquema: /'.$name.' '.$action);}
        $variants=$sub['variants']??[$sub['args']];
        foreach($variants as $parameters){
            foreach($parameters as $argument){
                if(!isset($argument['name'],$argument['type'],$argument['optional'])){
                    throw new RuntimeException('Argumento incompleto: /'.$name.' '.$action);
                }
            }
        }
    }
}
foreach(['f','crate','kit','shop','sell','settings','abilities','koth','conquest'] as $name){
    commandCheck(isset($definitions[$name]),'comando /'.$name.' preservado');
}
echo 'HCF_COMMAND_CATALOGUE_OK'.PHP_EOL;
