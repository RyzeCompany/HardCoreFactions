<?php
declare(strict_types=1);
namespace RyzeMCBE\HardCoreFactions\kit;

use DomainException;
use pocketmine\command\CommandSender;
use pocketmine\player\Player;
use RyzeMCBE\HardCoreFactions\catalogue\DefaultCatalogue;
use RyzeMCBE\HardCoreFactions\faction\FactionManager;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;
use RyzeMCBE\HardCoreFactions\item\ItemCodec;
use RyzeMCBE\HardCoreFactions\storage\StateStore;

final class KitManager{
    private array $kits;
    private array $cooldowns;
    private array $claimedAt;
    private array $categories;
    private array $menus;
    private int $revision=0;
    public function __construct(private HardCoreFactions $core,private StateStore $storage){
        $this->kits=$storage->collection('kits');$this->cooldowns=$storage->collection('kit-cooldowns');
        $this->categories=$storage->collection('kit-categories');$this->menus=$storage->collection('kit-menus');
        $this->claimedAt=$storage->collection('kit-claim-times');
        foreach($this->kits as $id=>&$kit){$kit+=['category'=>'general','cooldown'=>14400,'description'=>'','slot'=>-1,'order'=>0,'enabled'=>true,'icon'=>''];}unset($kit);
        if($this->kits!==[] && !isset($this->categories['general'])){$this->categories['general']=self::categoryRecord('general','&6General');}
    }
    public static function categoryRecord(string $id,string $name) : array{return ['name'=>$id,'format'=>$name,'description'=>'','permission'=>'','icon'=>'','slot'=>-1,'order'=>0,'enabled'=>true];}
    public function installDefaults(DefaultCatalogue $catalogue) : void{
        $markers=$this->storage->collection('catalogue-state');if(isset($markers['kits'])){return;}
        foreach($catalogue->data['categories'] as $id=>$r){if(isset($this->categories[$id])){continue;}$r['icon']=ItemCodec::encode($catalogue->item($r['icon']));$this->categories[$id]=$r;}
        foreach($catalogue->data['kits'] as $id=>$r){if(isset($this->kits[$id])){continue;}$r['items']=$catalogue->encode($r['items']);$r['armor']=$catalogue->encode($r['armor']);$r['icon']=ItemCodec::encode($catalogue->item($r['icon']));$this->kits[$id]=$r;}
        foreach($catalogue->data['menus']??[] as $id=>$menu){$this->menus[$id]??=$menu;}
        $markers['kits']=['version'=>1];$this->storage->replace('catalogue-state',$markers);$this->save();
    }
    public function kits() : array{return self::sorted($this->kits);}
    public function categories() : array{return self::sorted($this->categories);}
    public function find(string $id) : ?array{return $this->kits[strtolower($id)]??null;}
    public function category(string $id) : ?array{return $this->categories[strtolower($id)]??null;}
    public function revision() : int{return $this->revision;}
    public static function sorted(array $records) : array{uasort($records,static fn(array $a,array $b):int=>[($a['slot']??-1)<0?999:$a['slot'],$a['order']??0,$a['name']]<=>[($b['slot']??-1)<0?999:$b['slot'],$b['order']??0,$b['name']]);return $records;}
    public function inCategory(string $id) : array{return array_filter($this->kits(),static fn(array $r):bool=>$r['category']===$id);}
    public static function effectiveCooldown(int $configured,bool $sotw) : int{return $sotw?3600:$configured;}
    public function remaining(Player $p,string $id) : int{
        $uuid=FactionManager::uuid($p);
        if(isset($this->claimedAt[$uuid][$id]) && isset($this->kits[$id])){
            return max(0,(int)$this->claimedAt[$uuid][$id]+self::effectiveCooldown((int)$this->kits[$id]['cooldown'],$this->core->getGameplayManager()->sotw())-time());
        }
        // Previous beta entries carry an expiry only. Preserve their original deadline.
        return max(0,(int)($this->cooldowns[$uuid][$id]??0)-time());
    }
    public static function permitted(Player $p,string $permission) : bool{return $permission==='' || strtolower($permission)==='none' || $p->hasPermission($permission);}
    public function menu(string $id) : array{return $this->menus[$id]??['title'=>$id==='categories'?'&6&lKITS':'&8Kits: '.($this->categories[$id]['format']??$id),'rows'=>6];}
    public function putMenu(string $id,array $r) : void{
        if(!in_array($r['rows'],[3,6],true) || trim($r['title'])==='' || mb_strlen($r['title'])>64){throw new DomainException('Menu: titulo de 1..64 caracteres y 3 o 6 filas.');}
        $records=$id==='categories'?$this->categories:$this->inCategory($id);
        if(count($records)>$r['rows']*9 || max([-1,...array_column($records,'slot')])>=$r['rows']*9){throw new DomainException('El nuevo tamaño no contiene todos los iconos.');}
        $this->menus[$id]=$r;$this->save();
    }
    public static function id(string $value) : string{$value=strtolower(trim($value));if(!preg_match('/^[a-z0-9_-]{2,24}$/',$value)){throw new DomainException('La clave debe contener 2..24 letras, numeros, guiones o _.');}return $value;}
    public function put(string $id,array $r) : void{
        self::id($id);if(!isset($this->categories[$r['category']])){throw new DomainException('La categoria no existe.');}
        $this->validateRecord($r);if(!is_int($r['cooldown']) || $r['cooldown']<0 || $r['cooldown']>31536000){throw new DomainException('Cooldown invalido (0..31536000 segundos).');}
        $this->kits[$id]=$r;$this->save();
    }
    public function putCategory(string $id,array $r) : void{self::id($id);$this->validateRecord($r);$this->categories[$id]=$r;$this->save();}
    private function validateRecord(array $r) : void{
        if(trim($r['format'])==='' || mb_strlen($r['format'])>48 || mb_strlen($r['description'])>512 || !is_string($r['permission']) || !is_bool($r['enabled']) || !is_int($r['slot']) || $r['slot']< -1 || $r['slot']>53){throw new DomainException('Datos del kit o categoria invalidos.');}
    }
    public function delete(string $id,bool $category=false) : void{
        if($category){if($this->inCategory($id)!==[]){throw new DomainException('La categoria todavia contiene kits.');}unset($this->categories[$id],$this->menus[$id]);}
        else{unset($this->kits[$id]);foreach($this->cooldowns as &$records){unset($records[$id]);}unset($records);foreach($this->claimedAt as &$records){unset($records[$id]);}unset($records);}$this->save();
    }
    public function reset(?string $owner,?string $kit) : void{
        foreach($this->cooldowns as $uuid=>&$records){if($owner!==null && $owner!==$uuid){continue;}if($kit===null){$records=[];}else{unset($records[$kit]);}}unset($records);
        foreach($this->claimedAt as $uuid=>&$records){if($owner!==null && $owner!==$uuid){continue;}if($kit===null){$records=[];}else{unset($records[$kit]);}}unset($records);$this->save();
    }
    public function layout(?string $category,array $slots,int $revision) : void{
        if($revision!==$this->revision){throw new DomainException('El catalogo cambio. Abre el editor de nuevo.');}
        $expected=$category===null?$this->categories:$this->inCategory($category);$keys=array_keys($expected);$found=array_keys($slots);sort($keys);sort($found);
        if($keys!==$found || count(array_unique($slots))!==count($slots)){throw new DomainException('Cada icono debe aparecer exactamente una vez.');}
        $size=$this->menu($category??'categories')['rows']*9;$order=0;asort($slots);
        foreach($slots as $id=>$slot){if(!is_int($slot) || $slot<0 || $slot>=$size){throw new DomainException('Slot fuera del menu.');}}
        foreach($slots as $id=>$slot){if($category===null){$this->categories[$id]['slot']=$slot;$this->categories[$id]['order']=$order++;}else{$this->kits[$id]['slot']=$slot;$this->kits[$id]['order']=$order++;}}$this->save();
    }
    private function save() : void{
        ++$this->revision;$this->storage->replace('kits',$this->kits);$this->storage->replace('kit-categories',$this->categories);$this->storage->replace('kit-menus',$this->menus);$this->storage->replace('kit-cooldowns',$this->cooldowns);$this->storage->replace('kit-claim-times',$this->claimedAt);$this->storage->flush();
    }
    public static function fits(Player $p,array $items,array $armor) : bool{
        $required=count($items);foreach($armor as $slot=>$item){if(!$p->getArmorInventory()->getItem($slot)->isNull()){++$required;}}
        return $required<= $p->getInventory()->getSize()-count($p->getInventory()->getContents());
    }
    public function claim(Player $p,string $id,bool $force=false) : void{
        $id=strtolower($id);$r=$this->find($id);$uuid=FactionManager::uuid($p);
        if(!$this->core->isReady() || !$p->isConnected() || !$p->isAlive() || $this->core->getDeliveryManager()->pending($p) || $this->core->getLoggerManager()->isPending($p)){$p->sendMessage('§cYa hay una entrega en curso.');return;}
        if($r===null){$p->sendMessage('§cEse kit no existe.');return;}$category=$this->category($r['category']);
        if(!$force && (!$r['enabled'] || !($category['enabled']??false))){$p->sendMessage('§cEse kit esta deshabilitado.');return;}
        $free=$this->core->getGameplayManager()->eventRemaining('freekits')>0;
        if(!$force && !$free && (!self::permitted($p,$r['permission']) || !self::permitted($p,$category['permission']))){$p->sendMessage('§cNo tienes permiso para usar este kit.');return;}
        if(!$force && $this->remaining($p,$id)>0){$p->sendMessage('§cDebes esperar '.\RyzeMCBE\HardCoreFactions\presentation\ScoreRows::time($this->remaining($p,$id),true).'.');return;}
        $items=ItemCodec::decodeAll($r['items']);$armor=ItemCodec::decodeAll($r['armor']);
        if($items===[] && $armor===[]){$p->sendMessage('§cEse kit no contiene objetos.');return;}
        // DeliveryManager persists the inventory receipt first; overflow is dropped once after SQL confirmation.
        $now=time();$duration=self::effectiveCooldown((int)$r['cooldown'],$this->core->getGameplayManager()->sotw());
        $until=$force || $duration===0?0:$now+$duration;
        $previous=$this->cooldowns[$uuid][$id]??0;$previousClaimed=$this->claimedAt[$uuid][$id]??0;
        if($until>0){
            $this->cooldowns[$uuid][$id]=$until;$this->claimedAt[$uuid][$id]=$now;
            $this->storage->replace('kit-cooldowns',$this->cooldowns);
            $this->storage->replace('kit-claim-times',$this->claimedAt);
        }
        $this->core->getDeliveryManager()->queue($uuid,$items,$armor,messages:['§aRecibiste el kit '.DefaultCatalogue::text($r['format']).'§a.'],action:['type'=>'kit','kit'=>$id,'until'=>$until,'previous'=>$previous,'previousClaimed'=>$previousClaimed]);
    }
    public function deliveryFailed(string $uuid,array $action) : void{
        if(($action['until']??0)>0 && ($this->cooldowns[$uuid][$action['kit']]??0)===$action['until']){
            $this->cooldowns[$uuid][$action['kit']]=$action['previous']??0;
            if(($action['previousClaimed']??0)>0){$this->claimedAt[$uuid][$action['kit']]=$action['previousClaimed'];}
            else{unset($this->claimedAt[$uuid][$action['kit']]);}
            $this->storage->replace('kit-cooldowns',$this->cooldowns);$this->storage->replace('kit-claim-times',$this->claimedAt);
        }
    }
    public function execute(CommandSender $sender,string $command,array $args) : bool{
        try{
            if($command==='kitadmin'){
                if(!$sender instanceof Player){throw new DomainException('/kitadmin solo esta disponible en el juego.');}
                if($args!==[]){throw new DomainException('Usa /kitadmin sin subcomandos: toda la administracion esta en la GUI.');}
                (new KitAdminMenu($this->core,$this))->open($sender);return true;
            }
            if($command==='kit' && in_array(strtolower($args[0]??''),['create','delete','edit'],true)){
                (new KitAdmin($this->core,$this))->execute($sender,$args,true);return true;
            }
            if(!$sender instanceof Player){throw new DomainException('Este comando requiere un jugador.');}
            $menus=new KitMenus($this->core,$this);$sub=strtolower($args[0]??'');
            if($sub===''){$menus->open($sender);}elseif($sub==='preview'){$menus->preview($sender,strtolower($args[1]??''));}
            elseif($sub==='cooldowns'){foreach($this->kits() as $id=>$r){if(($left=$this->remaining($sender,$id))>0){$sender->sendMessage(DefaultCatalogue::text($r['format']).' §7: '.\RyzeMCBE\HardCoreFactions\presentation\ScoreRows::time($left,true));}}}
            elseif($this->find($sub)===null && $this->category($sub)!==null){$menus->open($sender,$sub);}else{$this->claim($sender,$sub);}
        }catch(DomainException $e){$sender->sendMessage('§c'.$e->getMessage());}return true;
    }
}
