<?php
declare(strict_types=1);

// Regression guard: HCF must not silently re-enable hopper claim/AirDrop
// protection before a vetted official VanillaMine Composer API and PHAR.
$root=dirname(__DIR__);
$core=file_get_contents($root.'/src/RyzeMCBE/HardCoreFactions/HardCoreFactions.php');
$territory=file_get_contents($root.'/src/RyzeMCBE/HardCoreFactions/claim/TerritoryListener.php');
$airdrop=file_get_contents($root.'/src/RyzeMCBE/HardCoreFactions/airdrop/AirDropManager.php');
function checkDisabled(bool $ok,string $message) : void{
    if(!$ok){throw new RuntimeException($message);}
    echo 'OK: '.$message.PHP_EOL;
}
checkDisabled(str_contains($core,'public const HOPPER_TRANSFER_PROTECTION_ENABLED = false;'),'La proteccion por tolvas se mantiene desactivada por defecto');
foreach(['TerritoryListener'=>$territory,'AirDropManager'=>$airdrop] as $name=>$source){
    checkDisabled((bool) preg_match('/\\/\\*\\*[^*]*?(?:\\*(?!\\/)[^*]*?)*@notHandler[\\s\\S]*?\\*\\/\\s*public function onHopper\\(/',$source),
        $name.' nunca registra su manejador de transferencias');
    checkDisabled(str_contains($source,'if(!HardCoreFactions::HOPPER_TRANSFER_PROTECTION_ENABLED){return;}'),
        $name.' respeta el bloqueo incluso si el evento existe');
}
checkDisabled(str_contains($core,'Las tolvas de VanillaMine siguen funcionando'),'El aviso aclara que las tolvas vanilla siguen activas');
