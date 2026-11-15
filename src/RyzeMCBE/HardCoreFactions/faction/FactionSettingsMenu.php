<?php
declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\faction;

use DomainException;
use pocketmine\item\Item;
use pocketmine\player\Player;
use RyzeMCBE\HardCoreFactions\catalogue\DefaultCatalogue;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;

/**
 * Three screens on the existing dynamic InvMenu window. All writes are
 * re-authorized on click, not merely when the GUI was opened.
 */
final class FactionSettingsMenu{
    private const SCOPE='faction-settings';

    public function __construct(private HardCoreFactions $core){}

    private static function icon(string $material,string $name,array $lore=[]) : Item{
        try{$item=DefaultCatalogue::material($material);}
        catch(\Throwable){$item=DefaultCatalogue::material('paper');}
        $item->setCustomName('§r'.$name);
        $item->setLore(array_map(static fn(string $line):string=>'§r'.$line,$lore));
        return $item;
    }

    private function faction(Player $player) : ?string{
        if(!$this->core->isReady() || !$player->isConnected() || !$player->isAlive()){return null;}
        return $this->core->getFactionManager()->state()->getFactionId(FactionManager::uuid($player));
    }

    public function open(Player $player,string $screen='main',?string $selectedRole=null) : void{
        $id=$this->faction($player);
        if($id===null){
            $player->sendMessage('§cDebes pertenecer a una faccion para usar /f settings.');
            return;
        }
        $state=$this->core->getFactionManager()->state();
        $viewerRole=$state->role(FactionManager::uuid($player));
        $canEdit=$viewerRole==='leader';
        $items=[];
        $title='§l§5LEGENDS §8| §fFACTION SETTINGS';
        $items[4]=self::icon('nether_star','§l§5Ajustes de faccion',[
            '§7Faccion: §f'.$state->info($id,time())['name'],
            '§7Tu rango: §f'.FactionPermissions::ROLES[$viewerRole]
        ]);
        $items[49]=self::icon('barrier','§cCerrar');
        if($screen==='main'){
            $items[20]=self::icon('book','§dPermisos de faccion',[
                '§7Consulta los permisos de Guest, Captain y Leader.',
                $canEdit?'§aPuedes cambiar los permisos.':'§7Solo Leader puede modificar.'
            ]);
            $uuid=FactionManager::uuid($player);
            $allowed=$state->permitted($uuid,'friendly-fire');
            $enabled=$state->friendlyFireOptIn($uuid);
            $items[24]=self::icon($enabled?'lime_dye':'gray_dye','§fMi fuego amigo: '.($enabled?'§aACTIVADO':'§cDESACTIVADO'),[
                $allowed?'§7Pulsa para activar o desactivar.':'§cTu rango no puede activar fuego amigo.',
                '§7Ambos jugadores deben aceptarlo.',
                '§7Respeta PvP Timer y protecciones de spawn.'
            ]);
        }elseif($screen==='roles'){
            $items[4]=self::icon('book','§l§5Permisos por rango',['§7Selecciona el rango que quieres consultar.']);
            foreach([20=>'leader',22=>'captain',24=>'guest'] as $slot=>$role){
                $name=FactionPermissions::ROLES[$role];
                $items[$slot]=self::icon(match($role){
                    'leader'=>'diamond_helmet','captain'=>'golden_helmet',default=>'iron_helmet'
                },'§f'.$name,[
                    $role==='leader'?'§7Control total (no editable).':'§7Permisos configurables por Leader.',
                    '§ePulsa para consultar.'
                ]);
            }
            $items[45]=self::icon('arrow','§eVolver');
        }elseif($screen==='role' && isset(FactionPermissions::ROLES[$selectedRole])){
            $role=$selectedRole;
            $title='§l§5LEGENDS §8| §f'.strtoupper($role);
            $items[4]=self::icon('book','§l§5Rango: '.FactionPermissions::ROLES[$role],[
                $role==='leader'?'§7Permisos de propietario (bloqueados).':
                    ($canEdit?'§aPulsa para alternar un permiso.':'§7Solo Leader puede editar.'),
            ]);
            $permissions=$state->rolePermissions($id,$role);
            $slots=[10,11,12,13,14,15,16,19,20,21,22,23,24];
            foreach(array_keys(FactionPermissions::ACTIONS) as $i=>$key){
                [$label,$material]=FactionPermissions::ACTIONS[$key];
                $allowed=$permissions[$key];
                $items[$slots[$i]]=self::icon($material,
                    '§f'.$label.' §8| '.($allowed?'§aALLOW':'§cDENY'),[
                        $role==='leader'?'§7El Leader tiene acceso total.':
                        ($canEdit?'§ePulsa para '.($allowed?'denegar':'permitir').'.':'§7Solo consulta.'),
                        $key==='friendly-fire'?'§7Cada jugador debe activarlo por separado.':''
                    ]);
            }
            $items[45]=self::icon('arrow','§eVolver a los rangos');
        }else{
            $this->open($player,'main');
            return;
        }
        $this->core->getMenuManager()->catalogue($player,$title,$items,
            function(Player $viewer,int $slot) use($screen,$selectedRole,$id):void{
                $currentId=$this->faction($viewer);
                if($currentId===null || $currentId!==$id){return;}
                $manager=$this->core->getFactionManager();
                $state=$manager->state();
                $uuid=FactionManager::uuid($viewer);
                if($screen==='main'){
                    if($slot===20){$this->open($viewer,'roles');return;}
                    if($slot!==24){return;}
                    $next=!$state->friendlyFireOptIn($uuid);
                    if($this->core->getCombatManager()->tagRemaining($viewer)>0){
                        $viewer->sendMessage('§cNo puedes cambiar fuego amigo durante el combate.');
                        return;
                    }
                    try{$state->setFriendlyFireOptIn($uuid,$next);}
                    catch(DomainException $error){$viewer->sendMessage('§c'.$error->getMessage());return;}
                    $manager->flush();
                    $this->open($viewer,'main');return;
                }
                if($slot===45){$this->open($viewer,$screen==='role'?'roles':'main');return;}
                if($screen==='roles'){
                    $role=[20=>'leader',22=>'captain',24=>'guest'][$slot]??null;
                    if($role!==null){$this->open($viewer,'role',$role);}
                    return;
                }
                if($screen==='role' && $selectedRole!==null &&
                    $selectedRole!=='leader' && $state->role($uuid)==='leader'){
                    $slots=[10,11,12,13,14,15,16,19,20,21,22,23,24];
                    $i=array_search($slot,$slots,true);
                    if($i===false){return;}
                    $key=array_keys(FactionPermissions::ACTIONS)[$i];
                    try{
                        $permissions=$state->rolePermissions($id,$selectedRole);
                        $state->setRankPermission($uuid,$selectedRole,$key,!$permissions[$key]);
                        $manager->flush();
                        $this->open($viewer,'role',$selectedRole);
                    }catch(DomainException $error){$viewer->sendMessage('§c'.$error->getMessage());}
                }
            },scope:self::SCOPE);
    }
}
