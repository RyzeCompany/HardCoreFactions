<?php
declare(strict_types=1);
require __DIR__.'/../src/RyzeMCBE/HardCoreFactions/crate/WeightedRewards.php';
use RyzeMCBE\HardCoreFactions\crate\WeightedRewards;
function weightCheck(bool $ok,string $label):void{if(!$ok){throw new RuntimeException($label);}echo 'OK: '.$label.PHP_EOL;}
$entries=[['id'=>'a','weight'=>25],['id'=>'b','weight'=>75],['id'=>'zero','weight'=>0],['id'=>'decor','type'=>'DECORATION','weight'=>100]];
foreach([[0.0,'a'],[0.2499,'a'],[0.25,'b'],[0.9999,'b']] as [$random,$expected]){weightCheck(WeightedRewards::select($entries,1,static fn():float=>$random)[0]['id']===$expected,'limite ponderado '.$random.' selecciona '.$expected);}
$selected=WeightedRewards::select($entries,2,static fn():float=>0.99);weightCheck(array_column($selected,'id')===['b','a'],'seleccion sin reemplazo excluye decoracion y peso cero');
try{WeightedRewards::select($entries,3);throw new RuntimeException('accepted invalid pool');}catch(DomainException){weightCheck(true,'faltan premios distintos: rechaza antes de gastar llave');}
foreach([NAN,INF,-1,101,'invalid'] as $bad){try{WeightedRewards::weight($bad);throw new RuntimeException('accepted invalid weight');}catch(DomainException){weightCheck(true,'rechaza peso no finito o fuera de rango');}}
