<?php
declare(strict_types=1);
namespace RyzeMCBE\HardCoreFactions\crate;

use DomainException;
use pocketmine\command\CommandSender;
use pocketmine\console\ConsoleCommandSender;
use pocketmine\item\Item;
use pocketmine\item\LegacyStringToItemParser;
use pocketmine\item\StringToItemParser;
use pocketmine\player\Player;
use pocketmine\utils\Config;
use pocketmine\world\Position;
use RyzeMCBE\HardCoreFactions\catalogue\DefaultCatalogue;
use RyzeMCBE\HardCoreFactions\faction\FactionManager;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;
use RyzeMCBE\HardCoreFactions\item\ItemCodec;
use RyzeMCBE\HardCoreFactions\libs\invmenu\InvMenu;
use RyzeMCBE\HardCoreFactions\storage\StateStore;
use RyzeMCBE\HardCoreFactions\ui\FormDialog;

final class CrateManager{
    public const EFFECTS=CrateEffectDesign::EFFECTS;
    public const EDIT_FIELDS=['content','rewards','keyitem','hologram','effect'];
    private const EDIT_USAGE='/crate edit <content|rewards|keyitem|hologram|effect> <namecrate> [valor]';
    private array $crates;
    private array $placing=[];
    private array $recent=[];
    private array $holograms=[];
    private array $settings;
    private ?string $editor=null;
    private CrateEffectRenderer $effects;
    public function __construct(private HardCoreFactions $core,private StateStore $storage){
        $this->crates=$storage->collection('crates');$core->saveResource('crates.yml');
        $this->settings=(new Config($core->getDataFolder().'crates.yml',Config::YAML))->getAll();
        $this->effects=new CrateEffectRenderer($core);$this->effects->configure($this->settings['effects']??[]);$this->registerHolograms();
    }
    public function installDefaults(DefaultCatalogue $catalogue) : void{
        $markers=$this->storage->collection('catalogue-state');if(isset($markers['crates'])){return;}$added=[];
        // Stage templates first: Infernal and KOTH contain keys for another crate.
        foreach($catalogue->data['crates'] as $id=>$r){
            if(isset($this->crates[$id])){continue;}$added[$id]=$r;
            $r['key']=ItemCodec::encode($catalogue->item($r['key']));$r['keyFormat']=$r['keyFormat']??$r['color'].$r['name'].' Key';
            $r['keyId']='tripwire_hook';$r['position']=null;$r['version']=bin2hex(random_bytes(8));$r['entries']=[];$r['items']=[];$this->crates[$id]=$r;
        }
        foreach($added as $id=>$r){foreach($r['entries'] as $slot=>$entry){$entry['item']=ItemCodec::encode($catalogue->item($entry['item']));$this->crates[$id]['entries'][$slot]=$entry;}}
        $markers['crates']=['version'=>1];$this->storage->replace('crates',$this->crates);$this->storage->replace('catalogue-state',$markers);$this->storage->flush();$this->registerHolograms();
    }
    public function definitions() : array{return $this->crates;}
    public function exists(string $name) : bool{return isset($this->crates[strtolower($name)]);}
    private function admin(CommandSender $p) : bool{return $p instanceof Player?$this->core->getServer()->isOp($p->getName()):$p->hasPermission('hardcorefactions.crate.admin');}
    private function save() : void{$this->storage->replace('crates',$this->crates);$this->storage->flush();$this->registerHolograms();}
    private function requireCrate(string $id) : array{if(!isset($this->crates[$id])){throw new DomainException('The crate does not exist! '.$id);}return $this->crates[$id];}
    public function at(Position $p) : ?string{
        foreach($this->crates as $id=>$crate){$r=$crate['position']??null;
            if($r!==null && $r['world']===$p->getWorld()->getFolderName() && $r['x']===$p->getFloorX() && $r['y']===$p->getFloorY() && $r['z']===$p->getFloorZ()){return $id;}}return null;
    }
    public function applyConfiguration(array $settings) : void{$this->effects->configure($settings['effects']??[]);$this->settings=$settings;$this->placing=[];$this->registerHolograms();}
    private static function menuType(string $type) : string{return match(strtoupper($type)){'1','HOPPER'=>InvMenu::TYPE_HOPPER,'2','CHEST'=>InvMenu::TYPE_CHEST,'3','DOUBLE','DOUBLE_CHEST'=>InvMenu::TYPE_DOUBLE_CHEST,default=>throw new DomainException('Menu: HOPPER, CHEST o DOUBLE_CHEST.')};}
    private static function capacity(string $type) : int{return match(self::menuType($type)){InvMenu::TYPE_HOPPER=>5,InvMenu::TYPE_CHEST=>27,default=>54};}
    private function entries(array $crate) : array{
        if(isset($crate['entries'])){return $crate['entries'];}$entries=[];
        foreach($crate['items']??[] as $slot=>$encoded){$item=ItemCodec::decode($encoded);$entries[$slot]=['item'=>$encoded,'type'=>str_contains(strtolower($item->getName()),'glass pane')?'DECORATION':'ITEM','weight'=>100.0,'commands'=>[]];}return $entries;
    }
    public function key(string $name,int $amount=1,string $spawned='Console') : Item{
        $id=strtolower($name);$r=$this->requireCrate($id);$item=WeightedRewards::clean(ItemCodec::decode($r['key']))->setCount($amount)->setCustomName(DefaultCatalogue::text($r['keyFormat']));
        $item->getNamedTag()->setString('HCF_Crate',$id)->setInt('HCF_CrateVersion',1);
        $lore=$r['keyLore']??[(string)($this->settings['key-lore']??'&7Given by {spawned}')];$item->setLore(array_map(static fn(string $line):string=>DefaultCatalogue::text(strtr($line,['{spawned}'=>$spawned,'{line}'=>"\n"])), $lore));return $item;
    }
    public function giveKey(Player $player,string $name,int $amount,string $spawned='Console') : void{
        if($amount<1 || $amount>2304){throw new DomainException('La cantidad de llaves debe estar entre 1 y 2304.');}
        $template=$this->key($name);$items=[];$max=$template->getMaxStackSize();for($left=$amount;$left>0;$left-=$max){$items[]=(clone $template)->setCount(min($max,$left));}
        $this->core->getDeliveryManager()->queue(FactionManager::uuid($player),$items,messages:[$this->core->getMessages()->get('crate_keys_received',['amount'=>$amount,'crateName'=>$this->crates[strtolower($name)]['name']])]);
    }
    public function interact(Player $player,Position $p,Item $hand,bool $preview) : bool{
        if($this->placementAction($player,$p)){return true;}$id=$this->at($p);if($id===null){return false;}
        if(!$this->core->isReady() || $this->core->getDeliveryManager()->pending($player) || $this->core->getLoggerManager()->isPending($player)){return true;}
        $uuid=FactionManager::uuid($player);$now=microtime(true);$channel=$uuid.':'.($preview?'preview':'open');
        if($now-($this->recent[$channel]??0)<($preview?0.5:0.35)){return true;}$this->recent[$channel]=$now;
        if($preview){$this->preview($player,$id);return true;}$r=$this->crates[$id];
        if($hand->getNamedTag()->getString('HCF_Crate','')!==$id){$player->sendMessage($this->core->getMessages()->get('crate_no_key',['crateName'=>DefaultCatalogue::text($r['format'])]));return true;}
        try{$selected=WeightedRewards::select($this->entries($r),(int)($r['rewards']??$this->settings['rewards-per-key']??3));}catch(DomainException $e){$player->sendMessage('§c'.$e->getMessage());return true;}
        $items=[];$commands=[];foreach($selected as $entry){if($entry['type']==='ITEM'){$items[]=WeightedRewards::clean(ItemCodec::decode($entry['item']));}else{array_push($commands,...$entry['commands']);}}
        $this->core->getDeliveryManager()->queue($uuid,$items,[],debitCrate:$id,messages:['§aAbriste '.DefaultCatalogue::text($r['format']).'§a y recibiste '.count($selected).' premio(s).'],action:['type'=>'crate','crate'=>$id,'commands'=>$commands]);return true;
    }
    public function preview(Player $player,string $id) : void{
        $r=$this->requireCrate($id);$items=[];$entries=$this->entries($r);$total=0;foreach($entries as $entry){if($entry['type']!=='DECORATION'){$total+=$entry['weight'];}}
        foreach($entries as $slot=>$entry){$item=ItemCodec::decode($entry['item']);$lore=$item->getLore();
            $lore[]=$entry['type']==='DECORATION'?'§8Decoracion':((($r['rewards']??1)===1)?'§7Probabilidad: '.number_format($total>0?$entry['weight']*100/$total:0,2).'%':'§7Peso: '.$entry['weight']);
            if($entry['type']==='COMMAND'){$lore[]='§7Recompensa ejecutada por comando';}$items[$slot]=$item->setLore($lore);}
        $this->core->getMenuManager()->catalogue($player,'§8Premios: '.DefaultCatalogue::text($r['format']),$items,type:self::menuType($r['menu']??'CHEST'),exitSlot:null);
    }
    private function editItems(Player $player,string $id) : void{
        if($this->editor!==null){throw new DomainException('Otro administrador esta usando el editor de crates.');}
        $r=$this->requireCrate($id);$version=$r['version'];$items=[];foreach($this->entries($r) as $slot=>$entry){$items[$slot]=WeightedRewards::toItem($entry);}$this->editor=FactionManager::uuid($player);
        $this->core->getMenuManager()->editInventory($player,'§8Editor: '.DefaultCatalogue::text($r['format']),$items,$this->admin(...),function(Player $p,array $items) use($id,$version):void{
            if(($this->crates[$id]['version']??null)!==$version){$p->sendMessage('§cLa crate cambio; abre el editor otra vez.');return;}
            try{$entries=[];foreach($items as $slot=>$item){if(!$item->isNull()){$entries[$slot]=WeightedRewards::fromItem($item);}}$this->crates[$id]['entries']=$entries;$this->changed($id);$p->sendMessage('§aPremios de la crate guardados.');}
            catch(\Throwable $e){$p->sendMessage('§cNo se guardo el editor: '.$e->getMessage());}
        },type:self::menuType($r['menu']??'CHEST'),closed:function():void{$this->editor=null;});
    }
    private function changed(string $id) : void{$this->crates[$id]['version']=bin2hex(random_bytes(8));$this->save();$this->refresh($id);}
    /** A definition owns one persisted location; pending SQL changes also reserve it. */
    private function placementAction(Player $p,Position $position) : bool{
        $uuid=FactionManager::uuid($p);$id=$this->placing[$uuid]??null;if($id===null){return false;}
        unset($this->placing[$uuid]);if(!$this->admin($p)){return true;}
        if(!isset($this->crates[$id])){return true;}if(($this->crates[$id]['position']??null)!==null){$p->sendMessage('§cEsta crate ya esta colocada. Retirala primero con /crate remove '.$id.'.');return true;}
        if($this->at($position)!==null){$p->sendMessage('§cYa hay una crate en ese bloque.');return true;}
        $this->crates[$id]['position']=['world'=>$position->getWorld()->getFolderName(),'x'=>$position->getFloorX(),'y'=>$position->getFloorY(),'z'=>$position->getFloorZ()];$this->changed($id);$this->refresh($id);$p->sendMessage('§aCrate colocada correctamente.');return true;
    }
    public function breakBlock(Player $p,Position $position) : bool{if($this->placementAction($p,$position)){return true;}return $this->at($position)!==null;}
    public function execute(CommandSender $sender,string $command,array $args) : bool{
        try{
            if(!$this->admin($sender)){throw new DomainException('You have not permissions to use this command');}
            if($command==='key'){return $this->keyCommand($sender,$args);}if($command==='crateitem'){$this->itemCommand($this->player($sender),$args);return true;}
            $sub=strtolower($args[0]??'');$id=strtolower($args[1]??'');
            if($sub==='create'){$p=$this->player($sender);if(count($args)===1){$this->createForm($p);return true;}if(count($args)!==5){throw new DomainException('/crate create <nombre> <color> <premios> <HOPPER|CHEST|DOUBLE_CHEST>');}$this->create($id,$args[1],$args[2],$args[3],$args[4]);$this->editItems($p,$id);}
            elseif($sub==='list'){foreach($this->crates as $id=>$r){$sender->sendMessage(DefaultCatalogue::text($r['format']).' §7('.$id.') | '.($r['menu']??'CHEST').' | '.($r['rewards']??$this->settings['rewards-per-key']).' premio(s)');}}
            elseif($sub==='effects'){
                $sender->sendMessage('§6Efectos de crates: §f'.(count(self::EFFECTS)-1).' §7(NONE los desactiva)');
                foreach(array_chunk(self::EFFECTS,6) as $names){$sender->sendMessage('§e'.implode('§7, §e',$names));}
                $sender->sendMessage('§7/crate edit effect <namecrate> <efecto>');
            }
            elseif(in_array($sub,['probability','set_chance'],true)){$p=$this->player($sender);$item=$this->held($p);$item->getNamedTag()->setDouble('HCF_RewardWeight',WeightedRewards::weight($args[1]??''));if($item->getNamedTag()->getString('HCF_RewardType','')==='DECORATION'){$item->getNamedTag()->setString('HCF_RewardType','ITEM');}$p->getInventory()->setItemInHand($item);$p->sendMessage('§aPeso del objeto actualizado.');}
            elseif($sub==='reload'){$this->applyConfiguration((new Config($this->core->getDataFolder().'crates.yml',Config::YAML))->getAll());$sender->sendMessage('§aConfiguracion de crates recargada.');}
            else{
                $field='';if($sub==='edit'){
                    if(count($args)<3){throw new DomainException(self::EDIT_USAGE);}
                    if(in_array($id,self::EDIT_FIELDS,true)){$field=$id;$id=strtolower($args[2]);}else{$field=$args[2];}
                    if(!in_array($field,[...self::EDIT_FIELDS,'items','format','keyFormat','keyId'],true) ||
                        (in_array($field,['content','items','keyitem'],true)?count($args)!==3:count($args)<4)){
                        throw new DomainException(self::EDIT_USAGE);
                    }
                }
                if($sub==='remove' && count($args)!==2){throw new DomainException('/crate remove <namecrate>');}
                if($sub===''){$sender->sendMessage('§e/crate create, list, effects, place <crate>, remove <namecrate>, delete, preview, edit, probability, reload');return true;}$r=$this->requireCrate($id);
                if($sub==='remove'){
                    if(($r['position']??null)===null){throw new DomainException('Esta crate no esta colocada.');}
                    if($sender instanceof Player){unset($this->placing[FactionManager::uuid($sender)]);}
                    foreach($this->placing as $uuid=>$pending){if($pending===$id){unset($this->placing[$uuid]);}}
                    $this->hide($id);$this->crates[$id]['position']=null;$this->changed($id);$sender->sendMessage('§aUbicacion de la crate '.$r['name'].' retirada.');
                }
                elseif($sub==='place'){$p=$this->player($sender);if(($r['position']??null)!==null){throw new DomainException('Esta crate ya esta colocada. Retirala primero con /crate remove '.$id.'.');}$this->placing[FactionManager::uuid($p)]=$id;$p->sendMessage('§eHaz clic en un bloque existente para colocar la crate.');}
                elseif($sub==='delete'){if($id==='koth' && ($this->core->getKothManager()->display()['name']??'')!==''){throw new DomainException('Deten KOTH antes de eliminar su crate.');}$this->hide($id,true);unset($this->crates[$id]);$this->save();$sender->sendMessage('§aCrate eliminada.');}
                elseif($sub==='preview'){$this->preview($this->player($sender),$id);}
                elseif($sub==='items'){$items=[];foreach($this->entries($r) as $entry){if($entry['type']==='ITEM'){$items[]=ItemCodec::decode($entry['item']);}}$this->core->getDeliveryManager()->queue(FactionManager::uuid($this->player($sender)),$items);}
                elseif($sub==='info'){$sender->sendMessage('§e'.$id.' | '.($r['menu']??'CHEST').' | '.count($this->entries($r)).' entradas | '.(($r['position']??null)===null?'Sin colocar':json_encode($r['position'])));}
                elseif($sub==='edit'){
                    if(in_array($field,['content','items'],true)){$this->editItems($this->player($sender),$id);return true;}$value=implode(' ',array_slice($args,3));
                    if($field==='rewards'){$this->crates[$id]['rewards']=$this->amount($value,1,self::capacity($r['menu']??'CHEST'));}
                    elseif($field==='keyitem'){$this->crates[$id]['key']=ItemCodec::encode(WeightedRewards::clean($this->held($this->player($sender))));}
                    elseif($field==='hologram'){$lines=array_values(array_filter(array_map('trim',preg_split('/\{n\}|:/',$value))));if($lines===[] || count($lines)>20){throw new DomainException('Indica entre 1 y 20 lineas.');}$this->crates[$id]['hologram']=$lines;}
                    elseif($field==='effect'){$value=CrateEffectDesign::normalize($value);if(!in_array($value,self::EFFECTS,true)){throw new DomainException('Efecto desconocido. Usa /crate effects.');}$this->crates[$id]['effect']=$value;}
                    elseif(in_array($field,['format','keyFormat','keyId'],true) && $value!==''){if($field==='keyId'){$this->crates[$id]['key']=ItemCodec::encode($this->parseItem($value));}$this->crates[$id][$field]=$value;}
                    else{throw new DomainException(self::EDIT_USAGE);}$this->changed($id);$sender->sendMessage('§aCrate actualizada.');
                }else{throw new DomainException('Subcomando de crates desconocido.');}
            }
        }catch(DomainException $e){$sender->sendMessage('§c'.$e->getMessage());}return true;
    }
    private function create(string $id,string $name,string $color,string $rewards,string $menu) : void{
        if(!preg_match('/^[a-z0-9_-]{1,32}$/',$id)){throw new DomainException('Nombre de crate invalido.');}if(isset($this->crates[$id])){throw new DomainException('La crate ya existe.');}self::menuType($menu);$amount=$this->amount($rewards,1,self::capacity($menu));
        $this->crates[$id]=['name'=>$name,'color'=>$color,'format'=>$color.$name,'key'=>ItemCodec::encode(DefaultCatalogue::material('tripwire_hook')),'keyFormat'=>$color.$name.' Key','keyId'=>'tripwire_hook','menu'=>strtoupper($menu),'rewards'=>$amount,'effect'=>'LAVA','hologram'=>[],'entries'=>[],'items'=>[],'position'=>null,'version'=>bin2hex(random_bytes(8))];$this->save();
    }
    private function createForm(Player $p) : void{
        $p->sendForm(new FormDialog(['type'=>'custom_form','title'=>'§6Crate Create','content'=>array_map(static fn(string $s):array=>['type'=>'input','text'=>$s],['Crate Name','Crate Format','Key Format','Key Id'])],function(Player $p,array $d):void{
            if(!$this->core->isReady() || !$this->admin($p)){return;}try{$id=strtolower(trim($d[0]));$key=$this->parseItem($d[3]);$this->create($id,$d[0],'',(string)($this->settings['rewards-per-key']??3),'CHEST');$this->crates[$id]['format']=$d[1];$this->crates[$id]['keyFormat']=$d[2];$this->crates[$id]['key']=ItemCodec::encode($key);$this->crates[$id]['keyId']=$d[3];$this->changed($id);$this->editItems($p,$id);}catch(DomainException $e){$p->sendMessage('§c'.$e->getMessage());}}));
    }
    private function keyCommand(CommandSender $sender,array $args) : bool{
        $sub=strtolower($args[0]??'');$targets=[];
        if($sub==='giveall'){$name=$args[1]??'';$amount=$this->amount($args[2]??'1',1,256);$targets=$this->core->getServer()->getOnlinePlayers();}
        elseif($sub==='give' && count($args)===4 && ctype_digit($args[2])){$name=$args[1];$amount=$this->amount($args[2],1,256);$target=$this->core->getServer()->getPlayerExact($args[3]);if($target===null){throw new DomainException('Jugador no conectado.');}$targets=[$target];}
        elseif($sub==='give' && count($args)===3 && $sender instanceof Player){$name=$args[1];$amount=$this->amount($args[2],1,2304);$targets=[$sender];}
        elseif($sub==='give' && count($args)===4){$name=$args[2];$amount=$this->amount($args[3],1,2304);$targets=strtolower($args[1])==='all'?$this->core->getServer()->getOnlinePlayers():[$this->core->getServer()->getPlayerExact($args[1])];}
        else{throw new DomainException('/key give <crate> <cantidad> <jugador> | /key giveall <crate> [cantidad]');}$this->requireCrate(strtolower($name));
        foreach($targets as $target){if(!$target instanceof Player){throw new DomainException('Jugador no conectado.');}$this->giveKey($target,$name,$amount,$sender->getName());}return true;
    }
    private function itemCommand(Player $p,array $args) : void{
        $item=$this->held($p);$sub=strtolower($args[0]??'');$tag=$item->getNamedTag();$value=implode(' ',array_slice($args,1));
        if($sub==='setname' && $value!==''){$item->setCustomName(DefaultCatalogue::text($value));}
        elseif($sub==='setlore'){$item->setLore(array_map(DefaultCatalogue::text(...),explode('{n}',$value)));}
        elseif($sub==='setdecorative'){$tag->setString('HCF_RewardType','DECORATION')->removeTag('HCF_RewardCommands');}
        elseif($sub==='clearflags'){WeightedRewards::clean($item);}
        elseif($sub==='clearcommands'){$tag->removeTag('HCF_RewardCommands');if($tag->getString('HCF_RewardType','')==='COMMAND'){$tag->setString('HCF_RewardType','ITEM');}}
        elseif($sub==='setcommand'){$mode=strtoupper($args[1]??'');$command=ltrim(trim(implode(' ',array_slice($args,2))),'/');if(!in_array($mode,['PLAYER','CONSOLE'],true) || $command===''){throw new DomainException('/crateitem setcommand <PLAYER|CONSOLE> <comando>');}
            $commands=json_decode($tag->getString('HCF_RewardCommands','[]'),true,512,JSON_THROW_ON_ERROR);$commands[]=['mode'=>$mode,'command'=>$command];$tag->setString('HCF_RewardType','COMMAND')->setString('HCF_RewardCommands',json_encode($commands,JSON_THROW_ON_ERROR));}
        else{throw new DomainException('/crateitem setname, setlore, setcommand, clearcommands, setdecorative, clearflags');}$p->getInventory()->setItemInHand($item);$p->sendMessage('§aObjeto del editor actualizado.');
    }
    private function held(Player $p) : Item{$i=$p->getInventory()->getItemInHand();if($i->isNull()){throw new DomainException('Sostén un objeto en la mano.');}return $i;}
    private function player(CommandSender $s) : Player{if(!$s instanceof Player){throw new DomainException('Este comando requiere un jugador.');}return $s;}
    private function amount(string $v,int $min,int $max) : int{if(!ctype_digit($v) || strlen($v)>9 || (int)$v<$min || (int)$v>$max){throw new DomainException('Cantidad fuera de '.$min.'..'.$max.'.');}return (int)$v;}
    private function parseItem(string $value) : Item{try{$item=StringToItemParser::getInstance()->parse($value)??LegacyStringToItemParser::getInstance()->parse($value);}catch(\Throwable){$item=null;}if($item===null || $item->isNull()){throw new DomainException('Key Id invalido.');}return $item;}
    /** Execute after the durable outbox has claimed the commands, preventing replay. */
    public function executeRewards(Player $p,array $action) : void{
        foreach($action['commands']??[] as $r){$command=strtr($r['command'],['{player}'=>$p->getName(),'{crate}'=>$action['crate']]);
            try{$sender=$r['mode']==='PLAYER'?$p:new ConsoleCommandSender($this->core->getServer(),$this->core->getServer()->getLanguage());$this->core->getServer()->dispatchCommand($sender,$command);}catch(\Throwable $e){$this->core->getLogger()->error('Crate command failed: '.$e->getMessage());}}
    }
    private function lines(string $id) : array{return ($this->crates[$id]['hologram']??[]) ?: array_values($this->settings['hologram-lines']??[]);}
    private function registerHolograms() : void{
        $service=$this->core->getHologramService();foreach($this->crates as $id=>$crate){
            if(!isset($this->holograms[$id])){$this->holograms[$id]=$service->createAt('crate:'.$id,function() use($id,$service):?Position{$r=$this->crates[$id]['position']??null;return $r===null?null:$service->resolvePosition($r['world'],$r['x']+.5,$r['y']+1.63,$r['z']+.5);},$this->lines($id))->setAlignment('top')->setRenderer(fn(Player $p,string $line):string=>strtr($line,['{format}'=>$this->crates[$id]['format'],'{crate}'=>$this->crates[$id]['name'],'{color}'=>$this->crates[$id]['color']??'']));}$this->holograms[$id]->setLines($this->lines($id));}
    }
    private function refresh(string $id) : void{$this->registerHolograms();$this->holograms[$id]->hide();$this->holograms[$id]->refresh();}
    private function hide(string $id,bool $forget=false) : void{if(!isset($this->holograms[$id])){return;}if($forget){$this->holograms[$id]->remove();unset($this->holograms[$id]);}else{$this->holograms[$id]->hide();}}
    public function tick() : void{
        $this->registerHolograms();foreach($this->holograms as $h){$h->refresh();}
    }
    public function tickEffects() : void{$this->effects->tick($this->crates);}
    public function quit(Player $p) : void{$id=FactionManager::uuid($p);unset($this->placing[$id],$this->recent[$id.':open'],$this->recent[$id.':preview']);}
    public function shutdown() : void{$this->effects->shutdown();foreach($this->holograms as $h){$h->remove();}$this->holograms=$this->placing=$this->recent=[];$this->editor=null;}
}
