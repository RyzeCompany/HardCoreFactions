<?php
declare(strict_types=1);
namespace RyzeMCBE\HardCoreFactions\staff;

use pocketmine\command\CommandSender;
use pocketmine\player\Player;
use pocketmine\player\GameMode;
use pocketmine\item\VanillaItems;
use pocketmine\utils\Config;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;
use RyzeMCBE\HardCoreFactions\faction\FactionManager;
use RyzeMCBE\HardCoreFactions\player\HcfPlayer;
use RyzeMCBE\HardCoreFactions\storage\StateStore;

/** Durable snapshot + native receipt. Restoring replaces slots, never adds items. */
final class StaffManager{
    private array $records;
    private array $busy=[],$build=[],$vanished=[],$frozen=[],$chat=[];
    private array $settings;
    public function __construct(private HardCoreFactions $core,private StateStore $store){
        $this->records=$store->collection('staff-sessions');
        foreach($this->records as $r){if(!is_string($r['token']??null)||!is_array($r['snapshot']??null)){throw new \RuntimeException('Sesion staff invalida.');}}
        $core->saveResource('staff.yml');$this->settings=(new Config($core->getDataFolder().'staff.yml',Config::YAML))->getAll();
        foreach(['auto-staff-on-join','vanish-on-enable'] as $key){if(isset($this->settings[$key])&&!is_bool($this->settings[$key])){throw new \RuntimeException('staff.yml: '.$key.' debe ser booleano.');}}
    }
    public function applyConfiguration(array $settings) : void{$this->settings=$settings;}
    private function id(Player $p) : string{return FactionManager::uuid($p);}
    public function active(Player $p) : bool{return isset($this->records[$this->id($p)]);}
    public function pending(Player $p) : bool{return isset($this->busy[$this->id($p)]);}
    public function frozen(Player $p) : bool{return isset($this->frozen[$this->id($p)]);}
    public function canBuild(Player $p) : bool{return $this->active($p)&&!$this->pending($p)&&($this->build[$this->id($p)]??false)&&$p->hasPermission('hardcorefactions.staff.build');}
    public function vanished(Player $p) : bool{return isset($this->vanished[$this->id($p)]);}
    private function stage() : void{$this->store->replace('staff-sessions',$this->records);}
    public function join(Player $p) : void{
        foreach($this->core->getServer()->getOnlinePlayers() as $other){if($this->vanished($other)&&!$p->hasPermission('hardcorefactions.staff.see')){$p->hidePlayer($other);}}
        if(!$p instanceof HcfPlayer){return;}
        if($this->active($p)){$this->leave($p,auto:true);return;}
        $receipt=$p->staffReceipt();
        if($receipt!==null){
            $this->busy[$this->id($p)]=$receipt['token'];
            if(($receipt['phase']??'')!=='restored'){ $p->kick('§cFalta la copia de recuperacion staff. Contacta con administracion.');return;}
            // A previous connection may have staged deletion without COMMIT yet.
            // Keep the restored receipt until that revision is durable.
            $this->store->afterCommit(fn()=>$this->finishRestore($p,$receipt['token'],true));return;
        }
        if(($this->settings['auto-staff-on-join']??false)&&$p->hasPermission('hardcorefactions.staff')){$this->enter($p);}
    }
    public function enter(Player $p) : void{
        if(!$p instanceof HcfPlayer || $this->active($p) || $this->pending($p) || $this->core->getDeliveryManager()->pending($p)||$this->core->getLoggerManager()->isPending($p)){return;}
        if($this->core->getCombatManager()->tagRemaining($p)>0){$p->sendMessage('§cEspera a que termine el CombatTag.');return;}
        // Cursor/crafting are not persisted by RyzeMP character saves. Do not
        // capture them while closing a full window could spill items to the world.
        if($p->getCurrentWindow()!==null){$p->sendMessage('§cCierra el inventario antes de activar staff mode.');return;}
        foreach([$p->getCursorInventory(),$p->getCraftingGrid()] as $inventory){
            foreach($inventory->getContents() as $item){if(!$item->isNull()){$p->sendMessage('§cVacia el cursor y el crafting antes de activar staff mode.');return;}}
        }
        $this->core->getMenuManager()->closeFor($p);$this->core->getClassManager()->clear($p,true);
        $id=$this->id($p);$token=bin2hex(random_bytes(16));
        $this->records[$id]=['token'=>$token,'snapshot'=>StaffSnapshot::capture($p)];$this->busy[$id]=$token;$this->stage();
        $this->store->afterCommit(function() use($p,$id,$token):void{
            if(!$this->core->isReady()||!$p->isConnected()||($this->records[$id]['token']??null)!==$token){return;}
            try{
                StaffSnapshot::clear($p);
                if($p->getGamemode()!==GameMode::CREATIVE&&!$p->setGamemode(GameMode::CREATIVE)){throw new \RuntimeException('Cambio a modo staff cancelado.');}
                $p->setAllowFlight(true);
                $tools=[0=>['COMPASS','random','§eTeleport aleatorio'],1=>['BOOK','inspect','§eInspeccionar jugador'],2=>['PACKED_ICE','freeze','§bFreeze'],8=>['CLOCK','vanish','§eVanish']];
                foreach($tools as $slot=>[$factory,$action,$label]){
                    $item=$factory==='PACKED_ICE'?\pocketmine\block\VanillaBlocks::PACKED_ICE()->asItem():VanillaItems::$factory();
                    $item->setCustomName($label);$item->getNamedTag()->setString('HCF_Staff',$action);$p->getInventory()->setItem($slot,$item);
                }
                $p->setStaffReceipt(['token'=>$token,'phase'=>'active']);$p->saveConfirmed();unset($this->busy[$id]);
                if($this->settings['vanish-on-enable']??true){$this->vanish($p,true);}$p->sendMessage('§aStaff mode activado.');
            }catch(\Throwable $e){$this->store->fail($e);}
        });
    }
    public function leave(Player $p,bool $immediate=false,bool $auto=false) : void{
        if(!$p instanceof HcfPlayer||!$this->active($p)){return;}
        $id=$this->id($p);$record=$this->records[$id];$this->busy[$id]=$record['token'];
        $restore=function() use($p,$id,$record,$auto):void{
            if(!$p->isConnected()||($this->records[$id]['token']??null)!==$record['token']){return;}
            try{
                $this->core->getMenuManager()->closeFor($p);
                $receipt=$p->staffReceipt();
                if($receipt!==['token'=>$record['token'],'phase'=>'restored']){
                    StaffSnapshot::restore($p,$record['snapshot']);$p->setStaffReceipt(['token'=>$record['token'],'phase'=>'restored']);$p->saveConfirmed();
                }
                unset($this->records[$id],$this->build[$id]);$this->stage();
                $this->store->afterCommit(fn()=>$this->finishRestore($p,$record['token'],$auto));
            }catch(\Throwable $e){$this->store->fail($e);}
        };
        if($immediate){$restore();}else{$this->store->afterCommit($restore);}
    }
    /** Called only after the SQL deletion is committed, including fast reconnects. */
    private function finishRestore(HcfPlayer $p,string $token,bool $auto) : void{
        if(!$p->isConnected()||$p->staffReceipt()!==['token'=>$token,'phase'=>'restored']){return;}
        $p->setStaffReceipt(null);
        try{$p->saveConfirmed();}catch(\Throwable $e){$this->store->fail($e);return;}
        $this->vanish($p,false);$p->sendMessage('§aTu estado anterior ha sido restaurado.');
        $id=$this->id($p);if(($this->busy[$id]??null)===$token){unset($this->busy[$id]);}
        if($auto&&$this->core->isReady()&&($this->settings['auto-staff-on-join']??false)&&$p->hasPermission('hardcorefactions.staff')){$this->enter($p);}
    }
    public function vanish(Player $p,bool $enabled) : void{
        $id=$this->id($p);if($enabled){$this->vanished[$id]=true;}else{unset($this->vanished[$id]);}
        foreach($this->core->getServer()->getOnlinePlayers() as $viewer){
            if($enabled&&!$viewer->hasPermission('hardcorefactions.staff.see')){$viewer->hidePlayer($p);}else{$viewer->showPlayer($p);}
        }
        $p->sendMessage($enabled?'§aVanish activado.':'§eVanish desactivado.');
    }
    public function freeze(Player $staff,Player $target) : void{
        if(!$staff->hasPermission('hardcorefactions.staff.freeze')||$staff===$target||$target->hasPermission('hardcorefactions.staff.freeze.bypass')){$staff->sendMessage('§cNo puedes congelar a ese jugador.');return;}
        $id=$this->id($target);$enabled=!isset($this->frozen[$id]);
        if($enabled){$this->frozen[$id]=$staff->getName();}else{unset($this->frozen[$id]);}
        $target->sendMessage($enabled?'§cHas sido congelado por el staff.':'§aYa puedes moverte.');$staff->sendMessage(($enabled?'§cFreeze: ':'§aUnfreeze: ').$target->getName());
    }
    private function broadcast(Player $p,string $message) : void{
        foreach($this->core->getServer()->getOnlinePlayers() as $viewer){if($viewer->hasPermission('hardcorefactions.staff.chat')){$viewer->sendMessage('§8[§bStaff§8] §f'.$p->getName().'§7: §f'.$message);}}
    }
    public function chat(Player $p,string $message) : bool{
        if(!isset($this->chat[$this->id($p)])){return false;}
        if(!$p->hasPermission('hardcorefactions.staff.chat')){unset($this->chat[$this->id($p)]);return false;}
        $this->broadcast($p,$message);return true;
    }
    public function execute(CommandSender $p,string $name,array $args) : bool{
        if(!$p instanceof Player){$p->sendMessage('§cEste comando requiere un jugador.');return true;}
        $permission=match($name){'staffbuild'=>'hardcorefactions.staff.build','freeze'=>'hardcorefactions.staff.freeze','sc'=>'hardcorefactions.staff.chat',default=>'hardcorefactions.staff'};
        if(!$p->hasPermission($permission)){$p->sendMessage('§cNo tienes permisos.');return true;}
        if($name==='sc'){
            if($args!==[]){$this->broadcast($p,implode(' ',$args));}else{$id=$this->id($p);if(isset($this->chat[$id])){unset($this->chat[$id]);}else{$this->chat[$id]=true;}$p->sendMessage(isset($this->chat[$id])?'§aStaff chat activado.':'§eStaff chat desactivado.');}return true;
        }
        if($name==='freeze'){$target=$this->core->getServer()->getPlayerExact(implode(' ',$args));if($target===null){$p->sendMessage('§cUso: /freeze <jugador conectado>');}else{$this->freeze($p,$target);}return true;}
        if($args!==[]){$p->sendMessage('§cUso: /'.$name);return true;}
        if($this->pending($p)){return true;}
        if($name==='staffbuild'){if(!$this->active($p)){$p->sendMessage('§cActiva /staff primero.');return true;}$id=$this->id($p);$this->build[$id]=!($this->build[$id]??false);$p->sendMessage($this->build[$id]?'§aStaff build activado.':'§eStaff build desactivado.');}
        elseif($this->active($p)){$this->leave($p);}else{$this->enter($p);}return true;
    }
    public function tool(Player $p,string $action,?Player $target=null) : void{
        if(!$this->active($p)||$this->pending($p)||!$p->hasPermission('hardcorefactions.staff')){return;}
        if($action==='vanish'){$this->vanish($p,!$this->vanished($p));}
        elseif($action==='random'){
            $players=array_values(array_filter($this->core->getServer()->getOnlinePlayers(),fn(Player $t):bool=>$t!==$p&&$t->isAlive()&&!$this->active($t)));
            if($players===[]){$p->sendMessage('§eNo hay jugadores disponibles.');return;}$p->teleport($players[random_int(0,count($players)-1)]->getLocation());
        }elseif($target!==null&&$action==='freeze'){$this->freeze($p,$target);}
        elseif($target!==null&&$action==='inspect'){
            $items=$target->getInventory()->getContents();foreach($target->getArmorInventory()->getContents() as $slot=>$item){$items[36+$slot]=$item;}
            $stats=$this->core->getStatsManager()->data($this->id($target));$effects=[];foreach($target->getEffects()->all() as $effect){$effects[]=$this->core->getServer()->getLanguage()->translate($effect->getType()->getName()).' '.$effect->getEffectLevel().' ('.$effect->getDuration().' ticks)';}
            $items[44]=VanillaItems::PAPER()->setCustomName('§eEstado de '.$target->getName())->setLore(['§fVida: '.$target->getHealth(),'§fKills: '.$stats['kills'].' / Muertes: '.$stats['deaths'],'§fDiamantes: '.($stats['diamonds']??0),...$effects]);
            $items[49]=VanillaItems::PAPER()->setCustomName('§cCerrar');$this->core->getMenuManager()->catalogue($p,'Inspeccion: '.$target->getName(),$items);
        }
    }
    public function quit(Player $p) : void{
        $id=$this->id($p);if($this->frozen($p)){foreach($this->core->getServer()->getOnlinePlayers() as $viewer){if($viewer->hasPermission('hardcorefactions.staff.freeze')){$viewer->sendMessage('§c'.$p->getName().' se desconecto estando congelado.');}}}
        unset($this->busy[$id],$this->build[$id],$this->vanished[$id],$this->frozen[$id],$this->chat[$id]);
    }
    public function tick() : void{foreach($this->core->getServer()->getOnlinePlayers() as $p){if($this->active($p)&&!$this->pending($p)&&!$p->hasPermission('hardcorefactions.staff')){$this->leave($p);}}}
    public function shutdown() : void{foreach($this->core->getServer()->getOnlinePlayers() as $p){if($this->active($p)){$this->leave($p,true);}}}
}
