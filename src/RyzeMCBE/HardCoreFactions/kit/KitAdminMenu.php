<?php
declare(strict_types=1);
namespace RyzeMCBE\HardCoreFactions\kit;

use DomainException;
use pocketmine\player\Player;
use RyzeMCBE\HardCoreFactions\catalogue\DefaultCatalogue;
use RyzeMCBE\HardCoreFactions\claim\ClaimManager;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;
use RyzeMCBE\HardCoreFactions\item\ItemCodec;
use RyzeMCBE\HardCoreFactions\ui\FormDialog;

/** One command, one dynamic chest, with forms reserved for text entry. */
final class KitAdminMenu{
    private const SLOTS=[10,11,12,13,14,15,16,19,20,21,22,23,24,25,28,29,30,31,32,33,34,37,38,39,40,41,42,43];
    public function __construct(private HardCoreFactions $core,private KitManager $kits){}

    private function allowed(Player $p) : bool{
        return $this->core->isReady() && $p->isConnected() && $p->isAlive() && $this->core->getServer()->isOp($p->getName());
    }
    private function requireAccess(Player $p) : void{
        if(!$this->allowed($p)){throw new DomainException('Solo un administrador OP puede usar /kitadmin.');}
    }
    private function item(string $material,string $name,array $lore=[]) : \pocketmine\item\Item{
        return DefaultCatalogue::material($material)->setCustomName($name)->setLore($lore);
    }
    private function recordIcon(array $r) : \pocketmine\item\Item{
        return ($r['icon']??'')!==''?ItemCodec::decode($r['icon'])->setCount(1):DefaultCatalogue::material('paper');
    }
    private function show(Player $p,array $items,\Closure $click) : void{
        $this->requireAccess($p);
        $items[49]=$this->item('barrier','§cCerrar');
        $this->core->getMenuManager()->catalogue($p,'§5LEGENDS §8| §fKIT ADMIN',$items,
            function(Player $viewer,int $slot) use($click):void{
                if(!$this->allowed($viewer)){$this->core->getMenuManager()->closeFor($viewer);return;}
                if($slot===49){$this->core->getMenuManager()->closeFor($viewer);return;}
                try{$click($viewer,$slot);}
                catch(DomainException $e){$viewer->sendMessage('§c'.$e->getMessage());}
            },exitSlot:null,scope:'kitadmin');
    }
    private function form(Player $p,array $fields,\Closure $callback,string $title) : void{
        $this->requireAccess($p);
        // A Bedrock form cannot be reliably shown while an InvMenu window is open.
        $this->core->getMenuManager()->closeFor($p);
        $p->sendForm(new FormDialog(['type'=>'custom_form','title'=>$title,'content'=>$fields],
            function(Player $viewer,array $data) use($callback):void{
                if(!$this->allowed($viewer)){return;}
                try{$callback($viewer,$data);}
                catch(DomainException $e){$viewer->sendMessage('§c'.$e->getMessage());}
            }));
    }
    private function confirm(Player $p,string $title,string $description,\Closure $accept) : void{
        $this->requireAccess($p);$this->core->getMenuManager()->closeFor($p);
        $p->sendForm(new FormDialog(['type'=>'form','title'=>$title,'content'=>$description,
            'buttons'=>[['text'=>'§cConfirmar'],['text'=>'§aCancelar']]],
            function(Player $viewer,int $selected) use($accept):void{
                if($selected!==0 || !$this->allowed($viewer)){return;}
                try{$accept($viewer);}catch(DomainException $e){$viewer->sendMessage('§c'.$e->getMessage());}
            }));
    }
    private function unchanged(int $version) : void{
        if($version!==$this->kits->revision()){throw new DomainException('El catalogo cambio. Vuelve a abrir /kitadmin.');}
    }
    private function snapshot(Player $p) : array{
        return [
            'items'=>ItemCodec::encodeAll(array_filter($p->getInventory()->getContents(),
                static fn(\pocketmine\item\Item $item):bool=>!ClaimManager::isTool($item))),
            'armor'=>ItemCodec::encodeAll($p->getArmorInventory()->getContents())
        ];
    }
    private function cooldown(string $value) : int{
        if(!ctype_digit($value) || strlen($value)>8 || (int)$value>31536000){throw new DomainException('Cooldown invalido: 0 a 31536000 segundos.');}
        return (int)$value;
    }
    public function open(Player $p,int $page=0) : void{
        $this->requireAccess($p);$definitions=$this->kits->kits();$pages=max(1,(int)ceil(count($definitions)/count(self::SLOTS)));
        $page=max(0,min($page,$pages-1));$items=[];$actions=[];
        foreach(array_slice($definitions,$page*count(self::SLOTS),count(self::SLOTS),true) as $id=>$r){
            $slot=self::SLOTS[count($actions)];$actions[$slot]=['kit',$id];
            $items[$slot]=$this->recordIcon($r)->setCustomName(DefaultCatalogue::text($r['format']))
                ->setLore(['§7ID: '.$id,'§7Categoria: '.$r['category'],
                    '§7Cooldown: '.$r['cooldown'].'s',$r['enabled']?'§aHabilitado':'§cDeshabilitado','§eToca para editar']);
        }
        $items[4]=$this->item('book','§dKits: '.count($definitions),['§7Pagina '.($page+1).'/'.$pages,'§7Cambios guardados en SQLite']);
        $items[45]=$this->item('arrow','§eAnterior');
        $items[46]=$this->item('chest','§bCategorias');
        $items[47]=$this->item('emerald','§aCrear kit',['§7Captura tu inventario y armadura actuales']);
        $items[48]=$this->item('paper','§dCrear categoria');
        $items[50]=$this->item('clock','§eConfigurar menu de categorias');
        $items[51]=$this->item('compass','§bOrganizar categorias');
        $items[53]=$this->item('arrow','§eSiguiente');
        $this->show($p,$items,function(Player $viewer,int $slot) use($actions,$page,$pages):void{
            if(isset($actions[$slot])){$this->kit($viewer,$actions[$slot][1]);return;}
            match($slot){
                45=>$this->open($viewer,($page+$pages-1)%$pages),
                46=>$this->categories($viewer),
                47=>$this->createKit($viewer),
                48=>$this->createCategory($viewer),
                50=>$this->menuSettings($viewer,'categories'),
                51=>$this->layout($viewer,null),
                53=>$this->open($viewer,($page+1)%$pages),
                default=>null
            };
        });
    }
    public function kit(Player $p,string $id) : void{
        $this->requireAccess($p);$r=$this->kits->find($id);
        if($r===null){throw new DomainException('Kit no encontrado.');}
        $items=[4=>$this->recordIcon($r)->setCustomName(DefaultCatalogue::text($r['format']))
            ->setLore(['§7ID: '.$id,'§7Categoria: '.$r['category'],'§7Permiso: '.($r['permission']?:'publico'),
                '§7Cooldown: '.$r['cooldown'].'s'])];
        $options=[
            10=>['book','§eEditar nombre, lore, permiso y cooldown'],
            11=>['chest','§bGuardar inventario actual como kit'],
            12=>['paper','§eUsar objeto de la mano como icono'],
            13=>[$r['enabled']?'redstone':'emerald','§6'.($r['enabled']?'Deshabilitar':'Habilitar').' kit'],
            14=>['diamond','§bEntregar a un jugador'],
            15=>['clock','§eReiniciar cooldown global'],
            16=>['barrier','§cEliminar kit'],
            19=>['map','§bVista previa'],
            20=>['chest','§eOrganizar kits de su categoria'],
            21=>['clock','§bReiniciar cooldown de un jugador'],
            48=>['arrow','§eVolver a todos los kits']
        ];
        foreach($options as $slot=>[$material,$label]){$items[$slot]=$this->item($material,$label);}
        $this->show($p,$items,function(Player $viewer,int $slot) use($id):void{
            $current=$this->kits->find($id);if($current===null){throw new DomainException('Kit eliminado.');}
            if($slot===48){$this->open($viewer);return;}
            if($slot===10){$this->editKit($viewer,$id);return;}
            if($slot===11){$this->kits->put($id,array_replace($current,$this->snapshot($viewer)));$viewer->sendMessage('§aContenido de '.$id.' guardado.');$this->kit($viewer,$id);return;}
            if($slot===12){
                $hand=$viewer->getInventory()->getItemInHand();if($hand->isNull()){throw new DomainException('Sostén un icono en la mano.');}
                $current['icon']=ItemCodec::encode((clone $hand)->setCount(1));$this->kits->put($id,$current);$this->kit($viewer,$id);return;
            }
            if($slot===13){$current['enabled']=!$current['enabled'];$this->kits->put($id,$current);$this->kit($viewer,$id);return;}
            if($slot===14){$this->give($viewer,$id);return;}
            if($slot===15){$version=$this->kits->revision();$this->confirm($viewer,'§eReiniciar cooldown','¿Reiniciar para todos el cooldown de '.$id.'?',function(Player $viewer) use($id,$version):void{
                $this->unchanged($version);$this->kits->reset(null,$id);$this->kit($viewer,$id);
            });return;}
            if($slot===16){$version=$this->kits->revision();$this->confirm($viewer,'§cEliminar kit','¿Eliminar permanentemente '.$id.'?',function(Player $viewer) use($id,$version):void{
                $this->unchanged($version);$this->kits->delete($id);$this->open($viewer);
            });return;}
            if($slot===19){$this->preview($viewer,$id);return;}
            if($slot===20){$this->layout($viewer,$current['category']);return;}
            if($slot===21){$this->resetPlayer($viewer,$id);return;}
        });
    }
    private function preview(Player $p,string $id) : void{
        $r=$this->kits->find($id);if($r===null){throw new DomainException('Kit inexistente.');}
        $items=[];
        foreach(array_values(ItemCodec::decodeAll($r['items'])) as $slot=>$item){if($slot<45){$items[$slot]=$item;}}
        foreach(ItemCodec::decodeAll($r['armor']) as $slot=>$item){if($slot>=0 && $slot<4){$items[45+$slot]=$item;}}
        $items[50]=$this->item('arrow','§eVolver a editar el kit');
        $items[53]=$this->item('book',DefaultCatalogue::text($r['format']),['§7Solo vista previa, no entrega objetos']);
        $this->show($p,$items,function(Player $viewer,int $slot) use($id):void{if($slot===50){$this->kit($viewer,$id);}});
    }
    private function editKit(Player $p,string $id) : void{
        $r=$this->kits->find($id);if($r===null){throw new DomainException('Kit inexistente.');}
        $categories=array_keys($this->kits->categories());$version=$this->kits->revision();
        $fields=[
            ['type'=>'input','text'=>'Nombre visible','default'=>$r['format']],
            ['type'=>'input','text'=>'Lore / descripcion','default'=>$r['description']],
            ['type'=>'input','text'=>'Permiso (none = publico)','default'=>$r['permission']?:'none'],
            ['type'=>'input','text'=>'Cooldown en segundos','default'=>(string)$r['cooldown']],
            ['type'=>'dropdown','text'=>'Categoria','options'=>$categories,'default'=>array_search($r['category'],$categories,true)?:0],
            ['type'=>'toggle','text'=>'Habilitado','default'=>$r['enabled']]
        ];
        $this->form($p,$fields,function(Player $viewer,array $data) use($id,$r,$categories,$version):void{
            $this->unchanged($version);
            if(!is_int($data[4]) || !isset($categories[$data[4]]) || !is_bool($data[5])){throw new DomainException('Formulario invalido.');}
            $next=$r;$next['format']=$data[0];$next['description']=$data[1];
            $next['permission']=strtolower(trim($data[2]))==='none'?'':trim($data[2]);
            $next['cooldown']=$this->cooldown($data[3]);$next['enabled']=$data[5];$next['category']=$categories[$data[4]];
            if($next['category']!==$r['category']){$next['slot']=-1;$next['order']=count($this->kits->inCategory($next['category']));}
            $this->kits->put($id,$next);$viewer->sendMessage('§aKit actualizado.');$this->kit($viewer,$id);
        },'§5LEGENDS | Editar '.$id);
    }
    private function createKit(Player $p) : void{
        $categories=array_keys($this->kits->categories());
        if($categories===[]){throw new DomainException('Primero crea una categoria.');}
        $version=$this->kits->revision();
        $this->form($p,[
            ['type'=>'input','text'=>'ID del kit (a-z, 0-9, _, -)','placeholder'=>'ejemplo: gladiador'],
            ['type'=>'input','text'=>'Nombre visible','placeholder'=>'Gladiador'],
            ['type'=>'dropdown','text'=>'Categoria','options'=>$categories],
            ['type'=>'input','text'=>'Cooldown en segundos','default'=>'3600'],
            ['type'=>'input','text'=>'Permiso (none = publico)','default'=>'none']
        ],function(Player $viewer,array $data) use($categories,$version):void{
            $this->unchanged($version);if(!is_int($data[2]) || !isset($categories[$data[2]])){throw new DomainException('Categoria invalida.');}
            $id=KitManager::id($data[0]);if($this->kits->find($id)!==null){throw new DomainException('Ya existe ese kit.');}
            $category=$categories[$data[2]];$content=$this->snapshot($viewer);
            $this->kits->put($id,['name'=>$id,'format'=>trim($data[1]),'description'=>'',
                'permission'=>strtolower(trim($data[4]))==='none'?'':trim($data[4]),
                'category'=>$category,'cooldown'=>$this->cooldown($data[3]),
                'slot'=>-1,'order'=>count($this->kits->inCategory($category)),
                'enabled'=>true,'icon'=>'',...$content]);
            $this->kit($viewer,$id);
        },'§5LEGENDS | Crear kit');
    }
    private function give(Player $p,string $id) : void{
        $version=$this->kits->revision();
        $this->form($p,[['type'=>'input','text'=>'Nombre exacto del jugador conectado','placeholder'=>'Nombre']],
            function(Player $viewer,array $data) use($id,$version):void{
                $this->unchanged($version);
                $target=$this->core->getServer()->getPlayerExact(trim($data[0]));
                if($target===null || !$target->isConnected()){throw new DomainException('Jugador no conectado.');}
                $this->kits->claim($target,$id,true);$this->kit($viewer,$id);
            },'§5LEGENDS | Entregar '.$id);
    }
    private function resetPlayer(Player $p,string $id) : void{
        $version=$this->kits->revision();
        $this->form($p,[['type'=>'input','text'=>'Jugador conectado','placeholder'=>'Nombre']],
            function(Player $viewer,array $data) use($id,$version):void{
                $this->unchanged($version);
                $target=$this->core->getServer()->getPlayerExact(trim($data[0]));
                if($target===null || !$target->isConnected()){throw new DomainException('Jugador no conectado.');}
                $this->kits->reset(\RyzeMCBE\HardCoreFactions\faction\FactionManager::uuid($target),$id);
                $viewer->sendMessage('§aCooldown de '.$id.' reiniciado para '.$target->getName().'.');$this->kit($viewer,$id);
            },'§5LEGENDS | Reset cooldown');
    }
    private function categories(Player $p) : void{
        $records=$this->kits->categories();$items=[4=>$this->item('book','§dCategorias de kits')];$actions=[];
        foreach($records as $id=>$r){$slot=self::SLOTS[count($actions)];if($slot===null){break;}$actions[$slot]=$id;
            $items[$slot]=$this->recordIcon($r)->setCustomName(DefaultCatalogue::text($r['format']))
                ->setLore(['§7ID: '.$id,'§7Kits: '.count($this->kits->inCategory($id)),$r['enabled']?'§aHabilitada':'§cDeshabilitada']);}
        $items[47]=$this->item('emerald','§aCrear categoria');
        $items[48]=$this->item('arrow','§eVolver a kits');
        $items[50]=$this->item('clock','§eEditar titulo y tamaño de menu');
        $items[51]=$this->item('compass','§bOrganizar iconos');
        $this->show($p,$items,function(Player $viewer,int $slot) use($actions):void{
            if(isset($actions[$slot])){$this->category($viewer,$actions[$slot]);return;}
            match($slot){
                47=>$this->createCategory($viewer),48=>$this->open($viewer),
                50=>$this->menuSettings($viewer,'categories'),51=>$this->layout($viewer,null),
                default=>null
            };
        });
    }
    private function category(Player $p,string $id) : void{
        $r=$this->kits->category($id);if($r===null){throw new DomainException('Categoria inexistente.');}
        $items=[
            4=>$this->recordIcon($r)->setCustomName(DefaultCatalogue::text($r['format'])),
            10=>$this->item('book','§eEditar nombre, descripcion y permiso'),
            11=>$this->item('paper','§bUsar icono de la mano'),
            12=>$this->item('redstone',$r['enabled']?'§cDeshabilitar':'§aHabilitar'),
            13=>$this->item('compass','§bOrganizar kits'),
            14=>$this->item('clock','§eConfigurar titulo y tamaño'),
            15=>$this->item('barrier','§cEliminar categoria',['§7Debe estar vacia']),
            48=>$this->item('arrow','§eVolver a categorias')
        ];
        $this->show($p,$items,function(Player $viewer,int $slot) use($id):void{
            $r=$this->kits->category($id);if($r===null){throw new DomainException('Categoria inexistente.');}
            if($slot===48){$this->categories($viewer);return;}
            if($slot===10){$this->editCategory($viewer,$id);return;}
            if($slot===11){$item=$viewer->getInventory()->getItemInHand();if($item->isNull()){throw new DomainException('Sostén un icono.');}
                $r['icon']=ItemCodec::encode((clone $item)->setCount(1));$this->kits->putCategory($id,$r);$this->category($viewer,$id);return;}
            if($slot===12){$r['enabled']=!$r['enabled'];$this->kits->putCategory($id,$r);$this->category($viewer,$id);return;}
            if($slot===13){$this->layout($viewer,$id);return;}
            if($slot===14){$this->menuSettings($viewer,$id);return;}
            if($slot===15){$version=$this->kits->revision();$this->confirm($viewer,'§cEliminar categoria',
                '¿Eliminar '.$id.'? La categoria debe estar vacia.',function(Player $viewer) use($id,$version):void{
                    $this->unchanged($version);$this->kits->delete($id,true);$this->categories($viewer);
                });return;}
        });
    }
    private function editCategory(Player $p,string $id) : void{
        $r=$this->kits->category($id);if($r===null){throw new DomainException('Categoria inexistente.');}
        $version=$this->kits->revision();
        $this->form($p,[
            ['type'=>'input','text'=>'Nombre visible','default'=>$r['format']],
            ['type'=>'input','text'=>'Descripcion','default'=>$r['description']],
            ['type'=>'input','text'=>'Permiso (none = publico)','default'=>$r['permission']?:'none'],
            ['type'=>'toggle','text'=>'Habilitada','default'=>$r['enabled']]
        ],function(Player $viewer,array $data) use($r,$id,$version):void{
            $this->unchanged($version);if(!is_bool($data[3])){throw new DomainException('Estado invalido.');}
            $r['format']=$data[0];$r['description']=$data[1];$r['permission']=strtolower(trim($data[2]))==='none'?'':trim($data[2]);
            $r['enabled']=$data[3];$this->kits->putCategory($id,$r);$this->category($viewer,$id);
        },'§5LEGENDS | Editar categoria');
    }
    private function createCategory(Player $p) : void{
        $version=$this->kits->revision();
        $this->form($p,[
            ['type'=>'input','text'=>'ID de categoria','placeholder'=>'ejemplo: premium'],
            ['type'=>'input','text'=>'Nombre visible','placeholder'=>'Premium']
        ],function(Player $viewer,array $data) use($version):void{
            $this->unchanged($version);$id=KitManager::id($data[0]);
            if($this->kits->category($id)!==null){throw new DomainException('La categoria ya existe.');}
            $r=KitManager::categoryRecord($id,trim($data[1]));$r['order']=count($this->kits->categories());
            $this->kits->putCategory($id,$r);$this->category($viewer,$id);
        },'§5LEGENDS | Crear categoria');
    }
    private function menuSettings(Player $p,string $id) : void{
        $r=$this->kits->menu($id);$version=$this->kits->revision();
        $this->form($p,[
            ['type'=>'input','text'=>'Titulo del menu','default'=>$r['title']],
            ['type'=>'dropdown','text'=>'Filas','options'=>['3 filas','6 filas'],'default'=>$r['rows']===3?0:1]
        ],function(Player $viewer,array $data) use($id,$r,$version):void{
            $this->unchanged($version);
            if(!is_int($data[1]) || !in_array($data[1],[0,1],true)){throw new DomainException('Numero de filas invalido.');}
            $r['title']=$data[0];$r['rows']=$data[1]===0?3:6;$this->kits->putMenu($id,$r);
            if($id==='categories'){$this->categories($viewer);}else{$this->category($viewer,$id);}
        },'§5LEGENDS | Menu');
    }
    private function layout(Player $p,?string $category) : void{
        $this->core->getMenuManager()->closeFor($p);
        (new KitMenus($this->core,$this->kits))->layout($p,$category);
    }
}
