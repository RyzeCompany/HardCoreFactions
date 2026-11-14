<?php
declare(strict_types=1);
require_once __DIR__.'/../src/RyzeMCBE/HardCoreFactions/faction/FactionState.php';
require_once __DIR__.'/../src/RyzeMCBE/HardCoreFactions/claim/ClaimGeometry.php';

use RyzeMCBE\HardCoreFactions\faction\FactionState;
use RyzeMCBE\HardCoreFactions\faction\FactionPermissions;

function factionSettingsCheck(bool $ok,string $label):void{
    if(!$ok){throw new RuntimeException($label);}
    echo 'OK: '.$label.PHP_EOL;
}
function factionSettingsReject(callable $action,string $label):void{
    $rejected=false;
    try{$action();}catch(DomainException){$rejected=true;}
    factionSettingsCheck($rejected,$label);
}

$f=new FactionState();
foreach(['leader','captain','guest','other'] as $id){$f->observe($id,ucfirst($id));}
$f->create('leader','Legends',1000);
$f->invite('leader','captain',1000);$f->join('captain','Legends',1000);
$f->invite('leader','guest',1000);$f->join('guest','Legends',1000);
$f->setCoLeader('leader','captain',true);
factionSettingsCheck($f->role('leader')==='leader' && $f->role('captain')==='captain' &&
    $f->role('guest')==='guest' && $f->role('other')===null,
    'Los rangos internos son Leader, Captain y Guest; no existe Ally');
factionSettingsCheck($f->permitted('guest','deposit') && !$f->permitted('guest','withdraw')
    && $f->permitted('captain','withdraw') && !$f->permitted('captain','promote'),
    'La configuracion predeterminada conserva la autoridad del HCF original');
factionSettingsReject(fn()=>$f->setRankPermission('captain','guest','withdraw',true),
    'Captain no puede editar los permisos');
factionSettingsReject(fn()=>$f->setRankPermission('leader','leader','invite',false),
    'Leader no se puede quitar sus permisos');
factionSettingsReject(fn()=>$f->setRankPermission('leader','ally','withdraw',true),
    'No se puede crear el rango Ally');
$f->setRankPermission('leader','guest','withdraw',true);
factionSettingsCheck($f->permitted('guest','withdraw'),'Leader puede otorgar permiso a Guest');
$f->setRankPermission('leader','captain','kick',false);
factionSettingsReject(fn()=>$f->kick('captain','guest',1001),'Kick aplica el cambio de rango');
$f->setRankPermission('leader','captain','kick',true);
$f->setRankPermission('leader','guest','invite',true);
$f->invite('guest','other',1002);
factionSettingsCheck($f->pendingInvites('other',1002)===['Legends'],'Invite aplica los permisos de Guest');
factionSettingsReject(fn()=>$f->setCoLeader('captain','leader',false),
    'Captain no puede tocar el rango de Leader');
factionSettingsCheck(!$f->canFriendlyFire('leader','guest') && !$f->canFriendlyFire('guest','leader'),
    'Fuego amigo desactivado inicialmente incluso si el rango lo permite');
$f->setFriendlyFireOptIn('guest',true);
factionSettingsCheck(!$f->canFriendlyFire('guest','leader'),'Una sola persona activada no basta para pegar');
$f->setFriendlyFireOptIn('leader',true);
factionSettingsCheck($f->canFriendlyFire('guest','leader') && $f->canFriendlyFire('leader','guest'),
    'Ambos participantes activados permiten combate mutuo');
$f->setRankPermission('leader','guest','friendly-fire',false);
factionSettingsCheck(!$f->canFriendlyFire('guest','leader'),'Leader puede bloquear combate de Guest a nivel de rango');
$f->setFriendlyFireOptIn('guest',false);
factionSettingsReject(fn()=>$f->setFriendlyFireOptIn('guest',true),
    'Guest no puede habilitar una opcion bloqueada por rango');
$f->setRankPermission('leader','guest','friendly-fire',true);
$f->setFriendlyFireOptIn('guest',true);
$f->setRankPermission('leader','guest','block-break',false);
factionSettingsCheck($f->rolePermissions('legends','guest')['block-break']===false,
    'Permisos editados se consultan de la faccion correcta');
$f->setFactionBalance('Legends',25000);
$f->claim('leader',['world'=>'world','x'=>500,'y'=>65,'z'=>500],
    ['world'=>'world','x'=>505,'y'=>65,'z'=>505]);
factionSettingsCheck(!$f->permittedInOwnClaim('guest','world',500,502,'block-break')
    && $f->permittedInOwnClaim('captain','world',500,502,'block-break') &&
    $f->permittedInOwnClaim('guest','world',1000,1000,'block-break'),
    'Block Break se limita al claim propio sin alterar territorios externos');
$restored=new FactionState($f->snapshot());
factionSettingsCheck(!$restored->permitted('guest','block-break') &&
    $restored->friendlyFireOptIn('guest') && $restored->canFriendlyFire('leader','guest'),
    'Permisos y preferencias personales sobreviven a reinicio del estado');
$restored->rename('leader','NuevoNombre');
factionSettingsCheck(!$restored->permitted('guest','block-break') &&
    $restored->rolePermissions('nuevonombre','captain')['kick']===true,
    'Renombrar faccion conserva permisos por su identificador');
$restored->setFriendlyFireOptIn('guest',false);
factionSettingsCheck(!$restored->canFriendlyFire('leader','guest'),'Un participante desactivado detiene el fuego amigo');
$fresh=new FactionState();
$fresh->configurePermissionDefaults(['guest'=>['invite'=>true],'captain'=>['promote'=>true]]);
foreach(['boss','player'] as $id){$fresh->observe($id,$id);}
$fresh->create('boss','Fresh',1000);$fresh->invite('boss','player',1000);$fresh->join('player','Fresh',1000);
factionSettingsCheck($fresh->permitted('player','invite') &&
    $fresh->rolePermissions('fresh','captain')['promote'],
    'faction-settings.yml cambia los defaults sin migrar facciones');
echo 'FACTION_SETTINGS_STATE_OK'.PHP_EOL;
