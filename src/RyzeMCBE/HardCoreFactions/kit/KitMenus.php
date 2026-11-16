<?php
declare(strict_types=1);
namespace RyzeMCBE\HardCoreFactions\kit;

use DomainException;
use pocketmine\item\Item;
use pocketmine\player\Player;
use RyzeMCBE\HardCoreFactions\catalogue\DefaultCatalogue;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;
use RyzeMCBE\HardCoreFactions\item\ItemCodec;
use RyzeMCBE\HardCoreFactions\libs\invmenu\InvMenu;
use RyzeMCBE\HardCoreFactions\ui\FormDialog;

final class KitMenus{
    private const KIT_SLOTS=[10,11,12,13,14,15,16,19,20,21,22,23,24,25];
    private const CATEGORY_SLOTS=[37,38,39,40,41,42,43];
    public function __construct(private HardCoreFactions $core,private KitManager $kits){}
    private function icon(array $r,string $fallback) : Item{return ($r['icon']??'')!==''?ItemCodec::decode($r['icon'])->setCount(1):DefaultCatalogue::material($fallback);}
    private function available(Player $p,string $id,array $r) : string{
        if(!KitManager::permitted($p,$r['permission'])){return '§cSin permiso';}$left=$this->kits->remaining($p,$id);
        return $left>0?'§eDisponible en '.\RyzeMCBE\HardCoreFactions\presentation\ScoreRows::time($left,true):'§aDisponible ahora';
    }
    public function open(Player $p,?string $category=null) : void{
        $categories=array_filter($this->kits->categories(),static fn(array $r):bool=>$r['enabled'] && KitManager::permitted($p,$r['permission']));
        if($categories===[]){throw new DomainException('No hay categorias de kits disponibles.');}
        if($category!==null && !isset($categories[$category])){throw new DomainException('Esa categoria no esta disponible.');}
        $selected=$category??array_key_first($categories);
        if(($p->getPlayerInfo()->getExtraData()['UIProfile']??0)===1){$this->form($p,$categories,$category);return;}
        $items=[];$actions=[];$black=DefaultCatalogue::material('black_stained_glass_pane')->setCustomName(' ');$gray=DefaultCatalogue::material('gray_stained_glass_pane')->setCustomName(' ');
        foreach([0,1,2,3,4,5,6,7,8,9,17,18,26,27,35,36,44,45,46,47,48,50,51,52,53] as $slot){$items[$slot]=clone $black;}
        foreach([28,29,30,31,32,33,34] as $slot){$items[$slot]=clone $gray;}$items[49]=DefaultCatalogue::material('barrier')->setCustomName('§cSalir');
        foreach($categories as $id=>$r){$slot=$this->slot($r['slot'],self::CATEGORY_SLOTS,$items);if($slot===null){continue;}
            $items[$slot]=$this->icon($r,'chest')->setCustomName(($id===$selected?'§a':'').DefaultCatalogue::text($r['format']))->setLore([DefaultCatalogue::text($r['description'])]);$actions[$slot]=['category',$id];}
        $definitions=array_filter($this->kits->inCategory($selected),static fn(array $r):bool=>$r['enabled']);
        foreach($definitions as $id=>$r){$slot=$this->slot($r['slot'],self::KIT_SLOTS,$items);if($slot===null){continue;}
            $items[$slot]=$this->icon($r,'paper')->setCustomName(DefaultCatalogue::text($r['format']))->setLore([DefaultCatalogue::text($r['description']),'§7Cooldown: '.\RyzeMCBE\HardCoreFactions\presentation\ScoreRows::time(KitManager::effectiveCooldown((int)$r['cooldown'],$this->core->getGameplayManager()->sotw()),true),$this->available($p,$id,$r),'§7Haz clic para reclamar.']);$actions[$slot]=['kit',$id];}
        if($definitions===[]){$items[22]=DefaultCatalogue::material('barrier')->setCustomName('§cSin kits disponibles');}
        $this->core->getMenuManager()->catalogue($p,DefaultCatalogue::text($this->kits->menu('categories')['title']),$items,function(Player $p,int $slot) use($actions):void{
            if(!isset($actions[$slot])){return;}[$type,$id]=$actions[$slot];
            if($type==='category'){try{$this->open($p,$id);}catch(DomainException $e){$p->sendMessage('§c'.$e->getMessage());}}
            else{$this->core->getMenuManager()->closeFor($p);$this->kits->claim($p,$id);}
        },scope:'kits');
    }
    private function slot(int $configured,array $slots,array $items) : ?int{
        if($configured>=0 && $configured<54 && !isset($items[$configured])){return $configured;}
        foreach($slots as $slot){if(!isset($items[$slot])){return $slot;}}return null;
    }
    private function form(Player $p,array $categories,?string $category) : void{
        if($category===null){$ids=array_keys($categories);$p->sendForm(new FormDialog(['type'=>'form','title'=>DefaultCatalogue::text($this->kits->menu('categories')['title']),'content'=>'§7Selecciona una categoria','buttons'=>array_map(static fn(array $r):array=>['text'=>DefaultCatalogue::text($r['format'])],array_values($categories))],function(Player $p,int $index) use($ids):void{try{$this->open($p,$ids[$index]);}catch(DomainException $e){$p->sendMessage('§c'.$e->getMessage());}}));return;}
        $records=array_filter($this->kits->inCategory($category),static fn(array $r):bool=>$r['enabled']);$ids=array_keys($records);$buttons=[['text'=>'§eVolver']];
        foreach($records as $id=>$r){$buttons[]=['text'=>DefaultCatalogue::text($r['format'])."\n".$this->available($p,$id,$r)];}
        $p->sendForm(new FormDialog(['type'=>'form','title'=>DefaultCatalogue::text($this->kits->menu($category)['title']),'content'=>'§7Selecciona un kit','buttons'=>$buttons],function(Player $p,int $index) use($ids):void{if($index===0){$this->open($p);}elseif(isset($ids[$index-1])){$this->kits->claim($p,$ids[$index-1]);}}));
    }
    public function preview(Player $p,string $id) : void{
        $r=$this->kits->find($id);$category=$r===null?null:$this->kits->category($r['category']);
        if($r===null || !$r['enabled'] || !($category['enabled']??false) || !KitManager::permitted($p,$category['permission'])){throw new DomainException('Ese kit no esta disponible.');}
        if(($p->getPlayerInfo()->getExtraData()['UIProfile']??0)===1){
            $p->sendForm(new FormDialog(['type'=>'form','title'=>'§6Vista previa: '.DefaultCatalogue::text($r['format']),'content'=>'§7Categoria: '.$r['category']."\n§7Cooldown: ".$r['cooldown']."s\n§7Objetos: ".count($r['items'])."\n§7Armadura: ".count($r['armor']),'buttons'=>[['text'=>'§cCerrar']]],static function():void{}));return;
        }
        $items=array_values(ItemCodec::decodeAll($r['items']));foreach(ItemCodec::decodeAll($r['armor']) as $slot=>$item){$items[45+$slot]=$item;}
        $items[53]=DefaultCatalogue::material('book')->setCustomName(DefaultCatalogue::text($r['format']))->setLore(['§7Categoria: '.$r['category'],'§7Cooldown: '.$r['cooldown'].'s',$r['permission']===''?'§aKit publico':'§7Permiso: '.$r['permission']]);
        $this->core->getMenuManager()->catalogue($p,'§8Vista previa: '.DefaultCatalogue::text($r['format']),$items,exitSlot:null,scope:'kits');
    }
    public function layout(Player $p,?string $category) : void{
        $records=$category===null?$this->kits->categories():$this->kits->inCategory($category);if($records===[]){throw new DomainException('No hay iconos para organizar.');}
        $revision=$this->kits->revision();$settings=$this->kits->menu($category??'categories');$items=[];$size=$settings['rows']*9;
        foreach($records as $id=>$r){$slot=$r['slot'];if($slot<0 || $slot>=$size || isset($items[$slot])){for($slot=0;$slot<$size && isset($items[$slot]);++$slot){}}if($slot>=$size){throw new DomainException('No hay espacio para todos los iconos.');}
            $item=$this->icon($r,'paper')->setCustomName(DefaultCatalogue::text($r['format']));$item->getNamedTag()->setString('HCF_KitLayout',$id);$items[$slot]=$item;}
        $this->core->getMenuManager()->editInventory($p,'§8Editor: '.DefaultCatalogue::text($settings['title']),$items,
            fn(Player $v):bool=>$this->core->getServer()->isOp($v->getName()),function(Player $v,array $items) use($category,$revision):void{
                try{$slots=[];foreach($items as $slot=>$item){if($item->isNull()){continue;}$id=$item->getNamedTag()->getString('HCF_KitLayout','');if($id==='' || isset($slots[$id]) || $item->getCount()!==1){throw new DomainException('Cada icono debe aparecer una vez.');}$slots[$id]=$slot;}$this->kits->layout($category,$slots,$revision);$v->sendMessage('§aDistribucion guardada.');}catch(DomainException $e){$v->sendMessage('§c'.$e->getMessage());}
            },type:$settings['rows']===3?InvMenu::TYPE_CHEST:InvMenu::TYPE_DOUBLE_CHEST,internalOnly:true);
        $p->sendMessage('§eMueve los iconos dentro del menu y cierralo para guardar.');
    }
}
