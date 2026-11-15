<?php
declare(strict_types=1);
$root=dirname(__DIR__);
$core=file_get_contents($root.'/src/RyzeMCBE/HardCoreFactions/HardCoreFactions.php');
$territory=file_get_contents($root.'/src/RyzeMCBE/HardCoreFactions/claim/TerritoryListener.php');
$airdrop=file_get_contents($root.'/src/RyzeMCBE/HardCoreFactions/airdrop/AirDropManager.php');
foreach(['TerritoryListener'=>$territory,'AirDropManager'=>$airdrop] as $name=>$source){
    if(!str_contains($source,'public function onHopper(HopperTransferItemEvent $event)') ||
        preg_match('/@notHandler[\s\S]*?public function onHopper/',$source)){
        throw new RuntimeException('Proteccion RyzeMP sin registrar en '.$name);
    }
    echo 'OK: listener de tolvas activo '.$name.PHP_EOL;
}
if(str_contains($core,'HOPPER_TRANSFER_PROTECTION_ENABLED = false') ||
    !str_contains($core,'HopperTransferItemEvent::class')){
    throw new RuntimeException('RyzeMP debe exigir evento de tolvas al iniciar');
}
echo 'OK: HCF exige proteccion de tolvas disponible'.PHP_EOL;
