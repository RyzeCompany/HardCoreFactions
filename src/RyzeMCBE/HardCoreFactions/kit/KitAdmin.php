<?php
declare(strict_types=1);
namespace RyzeMCBE\HardCoreFactions\kit;

use DomainException;
use pocketmine\command\CommandSender;
use pocketmine\player\Player;
use RyzeMCBE\HardCoreFactions\faction\FactionManager;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;
use RyzeMCBE\HardCoreFactions\item\ItemCodec;
use RyzeMCBE\HardCoreFactions\claim\ClaimManager;
use RyzeMCBE\HardCoreFactions\ui\FormDialog;

final class KitAdmin{
    public function __construct(private HardCoreFactions $core,private KitManager $kits){}
    private function allowed(CommandSender $p) : bool{return $p instanceof Player?$this->core->getServer()->isOp($p->getName()):$p->hasPermission('hardcorefactions.kit.admin');}
    private function player(CommandSender $p) : Player{if(!$p instanceof Player){throw new DomainException('Este comando requiere un jugador.');}return $p;}
    private function seconds(string $input) : int{if(!ctype_digit($input) || strlen($input)>8 || (int)$input>31536000){throw new DomainException('Cooldown: 0..31536000 segundos.');}return (int)$input;}
    private function permission(string $value) : string{return strtolower($value)==='none'?'':$value;}
    private function snapshot(Player $p) : array{return ['items'=>ItemCodec::encodeAll(array_filter($p->getInventory()->getContents(),static fn($i):bool=>!ClaimManager::isTool($i))),'armor'=>ItemCodec::encodeAll($p->getArmorInventory()->getContents())];}
    public function execute(CommandSender $s,array $args,bool $legacy=false) : void{
        if(!$this->allowed($s)){throw new DomainException('You have not permissions to use this command');}
        $sub=strtolower($args[0]??'');$id=strtolower($args[1]??'');
        if($sub==='category'){$this->category($s,array_slice($args,1));return;}
        if($sub==='list'){foreach($this->kits->kits() as $id=>$r){if(!isset($args[1]) || $r['category']===strtolower($args[1])){$s->sendMessage('§e'.$id.' §7| '.$r['category'].' | '.$r['cooldown'].'s | '.($r['enabled']?'activo':'deshabilitado'));}}return;}
        if($sub==='refresh'){$s->sendMessage('§aEl catalogo esta actualizado en SQLite.');return;}
        if($sub==='layout'){if($this->kits->category($id)===null){throw new DomainException('La categoria no existe.');}(new KitMenus($this->core,$this->kits))->layout($this->player($s),$id);return;}
        if(in_array($sub,['setsize','settitle'],true)){$this->menu($id,$sub,implode(' ',array_slice($args,2)));$s->sendMessage('§aMenu actualizado.');return;}
        if($sub==='create'){
            $p=$this->player($s);$id=KitManager::id($id);if($this->kits->find($id)!==null){throw new DomainException('Ese kit ya existe.');}
            if($legacy){if(count($args)<4){throw new DomainException('/kit create <kit> <permiso> <nombre>');}$category='general';if($this->kits->category($category)===null){$this->kits->putCategory($category,KitManager::categoryRecord($category,'&6General'));}$permission=$this->permission($args[2]);$seconds=14400;$name=implode(' ',array_slice($args,3));}
            else{if(count($args)!==5){throw new DomainException('/kitadmin create <kit> <categoria> <segundos> <permiso|none>');}$category=strtolower($args[2]);$seconds=$this->seconds($args[3]);$permission=$this->permission($args[4]);$name=$id;}
            $r=['name'=>$id,'format'=>$name,'description'=>'','permission'=>$permission,'category'=>$category,'cooldown'=>$seconds,'slot'=>-1,'order'=>count($this->kits->inCategory($category)),'enabled'=>true,'icon'=>'',...$this->snapshot($p)];$this->kits->put($id,$r);$s->sendMessage('§aKit creado.');return;
        }
        if(in_array($sub,['give','giveforce','resetcooldown','resetcooldowns'],true)){
            $p=$this->core->getServer()->getPlayerExact($args[1]??'');if($p===null){throw new DomainException('El jugador no esta conectado.');}$key=strtolower($args[2]??'');
            if($sub==='resetcooldowns'){$this->kits->reset(FactionManager::uuid($p),null);}
            elseif($sub==='resetcooldown'){if($this->kits->find($key)===null){throw new DomainException('Ese kit no existe.');}$this->kits->reset(FactionManager::uuid($p),$key);}
            else{$this->kits->claim($p,$key,true);}return;
        }
        if($sub===''){$s->sendMessage('§e/kitadmin create, save, edit, delete, list, setdisplay, setdescription, setpermission, setcooldown, setcategory, seticon, enable, disable, give, giveforce, resetcooldown, resetcooldowns, resetglobal, layout, setsize, settitle, category');return;}
        $r=$this->kits->find($id);if($r===null){throw new DomainException('Ese kit no existe.');}
        if($sub==='delete'){$this->confirmDelete($this->player($s),$id,false);return;}
        if($sub==='resetglobal'){$this->kits->reset(null,$id);$s->sendMessage('§aCooldown reiniciado para todos.');return;}
        if($sub==='edit' && !$legacy){$this->edit($this->player($s),$id,$r,false);return;}
        if($legacy && $sub==='edit'){
            $field=$args[2]??'';
            if($field==='items'){$r=array_replace($r,$this->snapshot($this->player($s)));}
            elseif(in_array($field,['format','permission'],true) && isset($args[3])){$r[$field]=implode(' ',array_slice($args,3));}
            else{throw new DomainException('/kit edit <kit> <items|permission|format> [valor]');}
        }elseif($sub==='save'){$r=array_replace($r,$this->snapshot($this->player($s)));}
        elseif($sub==='seticon'){$item=$this->player($s)->getInventory()->getItemInHand();if($item->isNull()){throw new DomainException('Sostén el icono en la mano.');}$r['icon']=ItemCodec::encode((clone $item)->setCount(1));}
        elseif(in_array($sub,['enable','disable'],true)){$r['enabled']=$sub==='enable';}
        elseif($sub==='setcooldown'){$r['cooldown']=$this->seconds($args[2]??'');}
        elseif($sub==='setcategory'){$r['category']=strtolower($args[2]??'');$r['slot']=-1;$r['order']=count($this->kits->inCategory($r['category']));}
        elseif(in_array($sub,['setdisplay','setdescription','setpermission'],true)){$field=['setdisplay'=>'format','setdescription'=>'description','setpermission'=>'permission'][$sub];$value=implode(' ',array_slice($args,2));$r[$field]=$field==='permission'?$this->permission($value):$value;}
        else{throw new DomainException('Subcomando de kits desconocido.');}
        $this->kits->put($id,$r);$s->sendMessage('§aKit actualizado.');
    }
    private function category(CommandSender $s,array $args) : void{
        $sub=strtolower($args[0]??'');$id=strtolower($args[1]??'');
        if($sub==='list'){foreach($this->kits->categories() as $id=>$r){$s->sendMessage('§e'.$id.' §7: '.str_replace('&','§',$r['format']));}return;}
        if($sub==='layout'){(new KitMenus($this->core,$this->kits))->layout($this->player($s),null);return;}
        if($sub==='setsize' || $sub==='settitle'){$this->menu('categories',$sub,implode(' ',array_slice($args,1)));$s->sendMessage('§aMenu actualizado.');return;}
        if($sub==='create'){$id=KitManager::id($id);if($this->kits->category($id)!==null){throw new DomainException('La categoria ya existe.');}$r=KitManager::categoryRecord($id,implode(' ',array_slice($args,2)));$r['order']=count($this->kits->categories());$this->kits->putCategory($id,$r);$s->sendMessage('§aCategoria creada.');return;}
        $r=$this->kits->category($id);if($r===null){throw new DomainException('La categoria no existe.');}
        if($sub==='delete'){$this->confirmDelete($this->player($s),$id,true);return;}
        if($sub==='edit'){$this->edit($this->player($s),$id,$r,true);return;}
        if($sub==='seticon'){$item=$this->player($s)->getInventory()->getItemInHand();if($item->isNull()){throw new DomainException('Sostén el icono.');}$r['icon']=ItemCodec::encode((clone $item)->setCount(1));}
        elseif($sub==='enable' || $sub==='disable'){$r['enabled']=$sub==='enable';}else{throw new DomainException('Subcomando de categorias desconocido.');}
        $this->kits->putCategory($id,$r);$s->sendMessage('§aCategoria actualizada.');
    }
    private function menu(string $id,string $action,string $value) : void{
        if($id!=='categories' && $this->kits->category($id)===null){throw new DomainException('La categoria no existe.');}$r=$this->kits->menu($id);
        if($action==='setsize'){if(!in_array($value,['3','6'],true)){throw new DomainException('Filas: 3 o 6.');}$r['rows']=(int)$value;}else{$r['title']=$value;}$this->kits->putMenu($id,$r);
    }
    private function confirmDelete(Player $p,string $id,bool $category) : void{
        $revision=$this->kits->revision();$p->sendForm(new FormDialog(['type'=>'form','title'=>'§cEliminar '.($category?'categoria':'kit'),'content'=>'¿Eliminar '.$id.'?','buttons'=>[['text'=>'§cEliminar'],['text'=>'§aCancelar']]],function(Player $p,int $choice) use($id,$category,$revision):void{
            if($choice!==0 || !$this->core->isReady() || !$this->allowed($p)){return;}try{if($revision!==$this->kits->revision()){throw new DomainException('El catalogo cambio. Repite la operacion.');}$this->kits->delete($id,$category);$p->sendMessage('§aEliminado.');}catch(DomainException $e){$p->sendMessage('§c'.$e->getMessage());}}));
    }
    private function edit(Player $p,string $id,array $r,bool $category) : void{
        $revision=$this->kits->revision();$fields=[];foreach(['format'=>'Nombre visible','description'=>'Descripcion','permission'=>'Permiso (none = publico)'] as $field=>$label){$fields[]=['type'=>'input','text'=>$label,'default'=>$r[$field]];}
        $categories=array_keys($this->kits->categories());
        if(!$category){$fields[]=['type'=>'input','text'=>'Cooldown en segundos','default'=>(string)$r['cooldown']];$fields[]=['type'=>'dropdown','text'=>'Categoria','options'=>$categories,'default'=>array_search($r['category'],$categories,true)?:0];}
        $fields[]=['type'=>'toggle','text'=>'Habilitado','default'=>$r['enabled']];
        $p->sendForm(new FormDialog(['type'=>'custom_form','title'=>'§6Editar '.$id,'content'=>$fields],function(Player $p,array $data) use($id,$r,$category,$categories,$revision):void{
            if(!$this->core->isReady() || !$this->allowed($p)){return;}
            try{if($revision!==$this->kits->revision()){throw new DomainException('El catalogo cambio. Abre el formulario otra vez.');}$next=$r;$next['format']=$data[0];$next['description']=$data[1];$next['permission']=$this->permission($data[2]);$toggle=$category?3:5;
                if(!is_bool($data[$toggle])){throw new DomainException('Estado invalido.');}$next['enabled']=$data[$toggle];
                if(!$category){$next['cooldown']=$this->seconds($data[3]);if(!is_int($data[4]) || !isset($categories[$data[4]])){throw new DomainException('Categoria invalida.');}$next['category']=$categories[$data[4]];if($next['category']!==$r['category']){$next['slot']=-1;}$this->kits->put($id,$next);}else{$this->kits->putCategory($id,$next);}$p->sendMessage('§aCambios guardados.');
            }catch(DomainException $e){$p->sendMessage('§c'.$e->getMessage());}}));
    }
}
