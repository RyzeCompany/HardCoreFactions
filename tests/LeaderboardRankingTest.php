<?php
declare(strict_types=1);
require_once __DIR__.'/../src/RyzeMCBE/HardCoreFactions/leaderboard/LeaderboardRanking.php';
use RyzeMCBE\HardCoreFactions\leaderboard\LeaderboardRanking as Ranking;
function rankingCheck(bool $ok, string $label) : void{if(!$ok){throw new RuntimeException($label);} echo 'OK: '.$label.PHP_EOL;}
$stats = ['alpha'=>['kills'=>5,'deaths'=>2], 'beta'=>['kills'=>26,'deaths'=>10], 'zero'=>['kills'=>20,'deaths'=>0], 'large'=>['kills'=>10000,'deaths'=>1]];
$users = ['alpha'=>['name'=>'Alpha','balance'=>5000], 'beta'=>['name'=>'Beta','balance'=>50000], 'zero'=>['name'=>'Zero','balance'=>0], 'large'=>['name'=>'Large','balance'=>150000]];
$factions = ['team'=>['name'=>'Team','leader'=>'alpha','points'=>20,'balance'=>9999999], 'other'=>['name'=>'Other','leader'=>'beta','points'=>30,'balance'=>0]];
$r = Ranking::build($stats,$users,$factions);
rankingCheck(array_column($r['kdr'],'id')===['large','beta','alpha','zero'], 'KDR ordena por proporcion real, conserva decimales y mantiene cero muertes en cero');
rankingCheck(Ranking::format('kdr',10000.0)==='10,000.00' && Ranking::format('kdr',2.5)==='2.50', 'miles y decimales se formatean solo para mostrar, sin conversiones de texto a float');
rankingCheck(Ranking::format('balance',PHP_INT_MAX)==='$9,223,372,036,854,775,807', 'saldos de 64 bits se muestran sin perdida de precision');
rankingCheck(array_column($r['balance'],'id')===['large','beta','alpha','zero'] && Ranking::format('balance',150000)==='$150,000', 'balance usa saldo personal y no el banco de faccion');
rankingCheck($r['ftop'][0]['id']==='other' && $r['ftop'][0]['skinUuid']==='beta', 'facciones se ordenan por puntos y representan la skin de su lider');
for($i=0;$i<30;++$i){$users['p'.$i]=['name'=>'P'.$i,'balance'=>$i];$stats['p'.$i]=['kills'=>$i,'deaths'=>1];}
$r=Ranking::build($stats,$users,$factions);
rankingCheck(count($r['kills'])===10 && count($r['kdr'])===10 && count($r['balance'])===10, 'cada lista individual queda limitada a diez registros');
$users=['z'=>['name'=>'Zed','balance'=>1], 'a'=>['name'=>'Alpha','balance'=>1]];
rankingCheck(array_column(Ranking::build([],$users,[])['balance'],'id')===['a','z'], 'empates de saldo conservan un orden estable por nombre');
rankingCheck(Ranking::build([],[],[])===array_fill_keys(Ranking::TYPES,[]), 'clasificaciones vacias no producen ganadores ficticios');
