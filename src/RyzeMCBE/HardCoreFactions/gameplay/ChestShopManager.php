<?php
declare(strict_types=1);
namespace RyzeMCBE\HardCoreFactions\gameplay;

use DomainException;
use pocketmine\command\CommandSender;
use pocketmine\player\Player;
use pocketmine\item\Item;
use pocketmine\item\VanillaItems;
use pocketmine\utils\Config;
use RyzeMCBE\HardCoreFactions\catalogue\DefaultCatalogue;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;
use RyzeMCBE\HardCoreFactions\faction\FactionManager;
use RyzeMCBE\HardCoreFactions\item\ItemCodec;
use RyzeMCBE\HardCoreFactions\storage\StateStore;

/** Read-only chest buttons; prices never become part of the traded item. */
final class ChestShopManager{
    private array $catalogues;
    private bool $freshCatalogue=false;
    public function __construct(private HardCoreFactions $core,private StateStore $store){
        $this->catalogues=$store->collection('shop-catalogue');
        if($this->catalogues!==[]){return;}
        $this->freshCatalogue=$store->collection('shops')===[];
        $this->catalogues=['shop'=>['revision'=>1,'entries'=>[]],'sell'=>['revision'=>1,'entries'=>[]]];
        $seen=[];
        foreach($store->collection('shops') as $source=>$old){
            $kind=($old['type']??'')==='buy'?'shop':'sell';
            $item=ItemCodec::decode($old['item']);$quantity=$item->getCount();$item->setCount(1);
            $signature=hash('sha256',serialize([$kind,ItemCodec::encode($item),$quantity,$old['price']]));
            if(isset($seen[$signature])){continue;}$seen[$signature]=true;
            $this->catalogues[$kind]['entries'][]=['id'=>$signature,'item'=>ItemCodec::encode($item),'quantity'=>$quantity,'price'=>$old['price'],'source'=>$source];
        }
        $this->store->replace('shop-catalogue',$this->catalogues);$this->store->flush();
    }

    /** Seed exactly the eight Java HCF categories and seven sell prices on a new core. */
    public function installDefaults() : void{
        if(!$this->freshCatalogue){return;}
        $this->core->saveResource('shops.yml');
        $catalogue=(new Config($this->core->getDataFolder().'shops.yml',Config::YAML))->getAll();
        $categories=$catalogue['categories']??null;
        $salePrices=$catalogue['sell-prices']??null;
        if(!is_array($categories) || !is_array($salePrices) || $categories===[]){throw new DomainException('shops.yml: catalogo incompleto.');}
        $buy=[];$sell=[];$categoryList=[];$seen=[];
        foreach($categories as $category){
            $id=$category['id']??null;
            if(!is_string($id) || !preg_match('/^[a-z0-9_-]+$/',$id) || isset($seen[$id])){throw new DomainException('shops.yml: categoria invalida.');}
            $seen[$id]=true;
            $categoryList[]=['id'=>$id,'name'=>self::label($id)];
            foreach($category['products']??[] as $product){
                $itemId=$product['item']??null;$name=$product['id']??null;
                $amount=$product['amount']??null;$price=$product['buy']??null;
                if(!is_string($itemId)||!is_string($name)||!is_int($amount)||!is_int($price)||$price<1 || $amount<1){
                    throw new DomainException('shops.yml: producto invalido en '.$id);
                }
                $item=DefaultCatalogue::material($itemId);
                if(isset($product['potion-type'])){
                    if(!$item instanceof \pocketmine\item\Potion && !$item instanceof \pocketmine\item\SplashPotion){
                        throw new DomainException('shops.yml: potion-type invalido para '.$name);
                    }
                    $type=constant(\pocketmine\item\PotionType::class.'::'.strtoupper($product['potion-type']));
                    $item->setType($type);
                }
                if($amount>$item->getMaxStackSize()){throw new DomainException('shops.yml: stack invalido: '.$name);}
                $buy[]=['id'=>$id.':'.$name,'category'=>$id,'label'=>self::label($name),
                    'item'=>ItemCodec::encode($item->setCount(1)),'quantity'=>$amount,'price'=>$price];
            }
        }
        foreach($salePrices as $row){
            if(!is_string($row['item']??null)||!is_int($row['price']??null)||$row['price']<1){throw new DomainException('shops.yml: precio de venta invalido.');}
            $item=DefaultCatalogue::material($row['item']);
            $id=str_replace('minecraft:','',$row['item']);
            $sell[]=['id'=>'sell:'.$id,'category'=>'sell','label'=>self::label($id),
                'item'=>ItemCodec::encode($item->setCount(1)),'quantity'=>1,'price'=>$row['price']];
        }
        $this->catalogues=['shop'=>['revision'=>1,'entries'=>$buy],
            'sell'=>['revision'=>1,'entries'=>$sell],'categories'=>$categoryList];
        $this->store->replace('shop-catalogue',$this->catalogues);
        $this->store->flush();
        $this->freshCatalogue=false;
    }

    private static function label(string $id) : string{
        return ucwords(str_replace(['_','-'],[' ',' '],$id));
    }

    private function categories() : array{
        $categories=$this->catalogues['categories']??[];
        if(!is_array($categories)){$categories=[];}
        foreach($this->entries('shop') as $entry){
            $id=$entry['category']??'custom';
            if(!is_string($id)){$id='custom';}
            if(!in_array($id,array_column($categories,'id'),true)){
                $categories[]=['id'=>$id,'name'=>self::label($id)];
            }
        }
        return $categories;
    }

    /** One native inventory throughout category selection and page navigation. */
    private function openCatalog(Player $player,?string $category=null,int $page=0,int $categoryPage=0) : void{
        if(!$this->available($player)){return;}
        $categories=$this->categories();
        if($categories===[]){$player->sendMessage('§eNo hay productos en la tienda.');return;}
        $categoryPage=max(0,min($categoryPage,(int)max(0,ceil(count($categories)/7)-1)));
        $visibleCategories=array_slice($categories,$categoryPage*7,7);
        if($category===null || !in_array($category,array_column($categories,'id'),true)){
            $category=$visibleCategories[0]['id'];
        }
        $entries=array_values(array_filter($this->entries('shop'),
            static fn(array $e):bool=>($e['category']??'custom')===$category));
        $pages=max(1,(int)ceil(count($entries)/18));$page=max(0,min($page,$pages-1));
        $revision=$this->catalogues['shop']['revision'];
        $items=[];
        $items[4]=DefaultCatalogue::material('emerald')->setCustomName('§r§l§5LEGENDS §8| §fSHOP')->setLore([
            '§r§7Balance: §areturn $p->hasPermission('hardcorefactions.shop.admin') || $this->core->getServer()->isOp($p->getName());}
    public function execute(CommandSender $sender,string $kind,array $args) : bool{
        if(!$sender instanceof Player){$sender->sendMessage('§cEste comando requiere un jugador.');return true;}
        $edit=$args===['edit'];
        if(($args!==[]&&!$edit) || ($edit&&!$this->admin($sender))){$sender->sendMessage('§cUso: /'.$kind.($this->admin($sender)?' [edit]':''));return true;}
        if($kind==='shop' && !$edit){$this->openCatalog($sender);}
        else{$this->open($sender,$kind,0,$edit);}return true;
    }
    public function entries(string $kind) : array{return $this->catalogues[$kind]['entries'];}
    private function available(Player $p) : bool{
        return $this->core->isReady() && $p->isConnected() && $p->isAlive() && !$this->core->isStaff($p) && $p->hasPermission('hardcorefactions.shop') &&
            !$this->core->getDeliveryManager()->pending($p) && !$this->core->getLoggerManager()->isPending($p);
    }
    private function open(Player $p,string $kind,int $page,bool $edit) : void{
        $entries=$this->entries($kind);$revision=$this->catalogues[$kind]['revision'];
        $pages=max(1,(int)ceil((count($entries)+($edit?1:0))/45));$page=max(0,min($page,$pages-1));$icons=[];
        for($slot=0;$slot<45;++$slot){$entry=$entries[$page*45+$slot]??null;
            if($entry===null){if($edit){$icons[$slot]=VanillaItems::PAPER()->setCustomName('§aAñadir objeto de la mano');}continue;}
            $item=ItemCodec::decode($entry['item']);$icons[$slot]=$item->setCount($entry['quantity'])->setLore(array_merge($item->getLore(),['§eCantidad: '.$entry['quantity'],'§6Precio: $'.$entry['price'],$edit?'§7Pulsa para editar':'§aPulsa para '.($kind==='shop'?'comprar':'vender')]));
        }
        $icons[45]=VanillaItems::ARROW()->setCustomName('§ePagina anterior');$icons[53]=VanillaItems::ARROW()->setCustomName('§ePagina siguiente');
        $icons[49]=VanillaItems::PAPER()->setCustomName('§cCerrar');
        $this->core->getMenuManager()->catalogue($p,($edit?'Editar ':'').ucfirst($kind).' '.($page+1).'/'.$pages,$icons,
            function(Player $p,int $slot) use($kind,$page,$edit,$revision,$entries):void{
                if($slot===45||$slot===53){$this->open($p,$kind,$page+($slot===45?-1:1),$edit);return;}
                if($slot>=45){return;}$entry=$entries[$page*45+$slot]??null;
                if($revision!==$this->catalogues[$kind]['revision']){$p->sendMessage('§eEl catalogo cambio. Vuelve a seleccionar.');$this->open($p,$kind,$page,$edit);return;}
                if($edit){
                    if(!$this->admin($p)){return;}
                    if($entry===null){$item=$p->getInventory()->getItemInHand();if($item->isNull()||$item->getNamedTag()->getString('HCF_Staff','')!==''){$p->sendMessage('§cSujeta el objeto que quieres añadir.');return;}
                        $quantity=$item->getCount();$item->setCount(1);$entry=['id'=>bin2hex(random_bytes(16)),'category'=>'custom','item'=>ItemCodec::encode($item),'quantity'=>$quantity,'price'=>1];}
                    $this->edit($p,$kind,$entry,$revision,$page);return;
                }
                if($entry!==null){$this->trade($p,$kind,$entry,$revision);}
            },scope:'shop:'.$kind);
    }
    private function edit(Player $p,string $kind,array $entry,int $revision,int $page) : void{
        if(!$this->admin($p)){return;}
        $icons=[4=>ItemCodec::decode($entry['item'])->setCount($entry['quantity'])->setLore(['§eCantidad: '.$entry['quantity'],'§6Precio: $'.$entry['price']])];
        $changes=[10=>-100,11=>-10,12=>-1,14=>1,15=>10,16=>100];
        foreach($changes as $slot=>$n){$icons[$slot]=VanillaItems::GOLD_INGOT()->setCustomName('§ePrecio '.($n>0?'+':'').$n);}
        $icons[28]=VanillaItems::PAPER()->setCustomName('§eCantidad -1');$icons[34]=VanillaItems::PAPER()->setCustomName('§eCantidad +1');
        $icons[40]=VanillaItems::EMERALD()->setCustomName('§aGuardar');$icons[42]=VanillaItems::REDSTONE_DUST()->setCustomName('§cEliminar producto');$icons[49]=VanillaItems::PAPER()->setCustomName('§cCancelar');
        $this->core->getMenuManager()->catalogue($p,'Precio y cantidad',$icons,function(Player $p,int $slot) use($kind,$entry,$revision,$page,$changes):void{
            if(!$this->admin($p) || $revision!==$this->catalogues[$kind]['revision']){$p->sendMessage('§cEdicion caducada o sin permisos.');return;}
            if(isset($changes[$slot])){$entry['price']=max(1,min(2147483647,$entry['price']+$changes[$slot]));}
            elseif($slot===28||$slot===34){$entry['quantity']=max(1,min(ItemCodec::decode($entry['item'])->getMaxStackSize(),$entry['quantity']+($slot===28?-1:1)));}
            elseif($slot===40||$slot===42){
                $rows=$this->entries($kind);$index=null;foreach($rows as $i=>$row){if($row['id']===$entry['id']){$index=$i;break;}}
                if($slot===42){if($index!==null){array_splice($rows,$index,1);}}elseif($index===null){$rows[]=$entry;}else{$rows[$index]=$entry;}
                $this->catalogues[$kind]=['revision'=>$revision+1,'entries'=>$rows];$this->store->replace('shop-catalogue',$this->catalogues);
                $this->store->afterCommit(function() use($p,$kind,$page):void{if($this->core->isReady()&&$p->isConnected()&&$this->admin($p)){$p->sendMessage('§aCatalogo guardado.');$this->open($p,$kind,$page,true);}});return;
            }else{return;}
            $this->edit($p,$kind,$entry,$revision,$page);
        },scope:'shop:'.$kind);
    }
    /** The same SQL revision contains the debit and its inventory delivery. */
    public function trade(Player $p,string $kind,array $entry,int $revision) : void{
        if(!$this->available($p) || $revision!==$this->catalogues[$kind]['revision']){return;}
        $current=null;foreach($this->entries($kind) as $candidate){if($candidate['id']===$entry['id']){$current=$candidate;break;}}
        if($current!==$entry){return;}
        try{
            $item=ItemCodec::decode($entry['item'])->setCount($entry['quantity']);$price=$entry['price'];
            if(!is_int($price)||$price<1||$item->getCount()<1||$item->getCount()>$item->getMaxStackSize()){throw new DomainException('Producto invalido.');}
            $state=$this->core->getFactionManager()->state();$uuid=FactionManager::uuid($p);
            $message=$this->core->getMessages()->get($kind==='shop'?'shop_correctly_bought_the_item':'shop_successfully_sold_the_item',['itemName'=>$item->getName()]);
            if($kind==='shop'){
                if(!$p->getInventory()->canAddItem($item)){throw new DomainException('shop_inventory_is_full');}
                $state->adjustBalance($uuid,-$price);$this->core->getFactionManager()->flush(false);
                $this->core->getDeliveryManager()->queue($uuid,[$item],messages:[$message]);
            }else{
                $count=0;foreach($p->getInventory()->getContents() as $stack){if($stack->equals($item,true,true)){$count+=$stack->getCount();}}
                if($count<$item->getCount()){throw new DomainException('shop_dont_have_that_item');}
                if($state->balance($uuid)>PHP_INT_MAX-$price){throw new DomainException('Saldo maximo alcanzado.');}
                $this->core->getDeliveryManager()->queue($uuid,[],debitItems:[$item],credit:$price,messages:[$message]);
            }
        }catch(DomainException $e){$p->sendMessage($this->core->getMessages()->get($e->getMessage()));}
    }
}
.number_format($this->core->getFactionManager()->state()->balance(FactionManager::uuid($player))),
            '§r§7Categoria: §f'.self::label($category),
            '§r§7Pagina: §f'.($page+1).'/'.$pages]);
        $icons=['blocks'=>'stone','glass'=>'glass','decoration'=>'flower_pot','traps'=>'cobweb',
            'redstone'=>'redstone','base'=>'chest','pvp'=>'diamond_sword','farming'=>'wheat','custom'=>'paper'];
        foreach($visibleCategories as $i=>$c){
            $slot=10+$i;$active=$c['id']===$category;
            try{$icon=DefaultCatalogue::material($icons[$c['id']]??'chest');}
            catch(\Throwable){$icon=DefaultCatalogue::material('paper');}
            $items[$slot]=$icon->setCustomName(($active?'§r§a§l':'§r§7').$c['name'])
                ->setLore([$active?'§r§aSeleccionada':'§r§ePulsa para abrir.']);
            $items[$slot+9]=DefaultCatalogue::material($active?'lime_stained_glass_pane':'gray_stained_glass_pane')->setCustomName(' ');
        }
        $items[9]=DefaultCatalogue::material('arrow')->setCustomName('§eCategorias anteriores');
        $items[17]=DefaultCatalogue::material('arrow')->setCustomName('§eMas categorias');
        foreach(array_slice($entries,$page*18,18) as $i=>$entry){
            $item=ItemCodec::decode($entry['item'])->setCount($entry['quantity']);
            $items[27+$i]=$item->setCustomName('§r§f'.($entry['label']??$item->getName()))
                ->setLore(['§r§7Cantidad: §f'.$entry['quantity'],'§r§6Precio: §ereturn $p->hasPermission('hardcorefactions.shop.admin') || $this->core->getServer()->isOp($p->getName());}
    public function execute(CommandSender $sender,string $kind,array $args) : bool{
        if(!$sender instanceof Player){$sender->sendMessage('§cEste comando requiere un jugador.');return true;}
        $edit=$args===['edit'];
        if(($args!==[]&&!$edit) || ($edit&&!$this->admin($sender))){$sender->sendMessage('§cUso: /'.$kind.($this->admin($sender)?' [edit]':''));return true;}
        $this->open($sender,$kind,0,$edit);return true;
    }
    public function entries(string $kind) : array{return $this->catalogues[$kind]['entries'];}
    private function available(Player $p) : bool{
        return $this->core->isReady() && $p->isConnected() && $p->isAlive() && !$this->core->isStaff($p) && $p->hasPermission('hardcorefactions.shop') &&
            !$this->core->getDeliveryManager()->pending($p) && !$this->core->getLoggerManager()->isPending($p);
    }
    private function open(Player $p,string $kind,int $page,bool $edit) : void{
        $entries=$this->entries($kind);$revision=$this->catalogues[$kind]['revision'];
        $pages=max(1,(int)ceil((count($entries)+($edit?1:0))/45));$page=max(0,min($page,$pages-1));$icons=[];
        for($slot=0;$slot<45;++$slot){$entry=$entries[$page*45+$slot]??null;
            if($entry===null){if($edit){$icons[$slot]=VanillaItems::PAPER()->setCustomName('§aAñadir objeto de la mano');}continue;}
            $item=ItemCodec::decode($entry['item']);$icons[$slot]=$item->setCount($entry['quantity'])->setLore(array_merge($item->getLore(),['§eCantidad: '.$entry['quantity'],'§6Precio: $'.$entry['price'],$edit?'§7Pulsa para editar':'§aPulsa para '.($kind==='shop'?'comprar':'vender')]));
        }
        $icons[45]=VanillaItems::ARROW()->setCustomName('§ePagina anterior');$icons[53]=VanillaItems::ARROW()->setCustomName('§ePagina siguiente');
        $icons[49]=VanillaItems::PAPER()->setCustomName('§cCerrar');
        $this->core->getMenuManager()->catalogue($p,($edit?'Editar ':'').ucfirst($kind).' '.($page+1).'/'.$pages,$icons,
            function(Player $p,int $slot) use($kind,$page,$edit,$revision,$entries):void{
                if($slot===45||$slot===53){$this->open($p,$kind,$page+($slot===45?-1:1),$edit);return;}
                if($slot>=45){return;}$entry=$entries[$page*45+$slot]??null;
                if($revision!==$this->catalogues[$kind]['revision']){$p->sendMessage('§eEl catalogo cambio. Vuelve a seleccionar.');$this->open($p,$kind,$page,$edit);return;}
                if($edit){
                    if(!$this->admin($p)){return;}
                    if($entry===null){$item=$p->getInventory()->getItemInHand();if($item->isNull()||$item->getNamedTag()->getString('HCF_Staff','')!==''){$p->sendMessage('§cSujeta el objeto que quieres añadir.');return;}
                        $quantity=$item->getCount();$item->setCount(1);$entry=['id'=>bin2hex(random_bytes(16)),'item'=>ItemCodec::encode($item),'quantity'=>$quantity,'price'=>1];}
                    $this->edit($p,$kind,$entry,$revision,$page);return;
                }
                if($entry!==null){$this->trade($p,$kind,$entry,$revision);}
            },scope:'shop:'.$kind);
    }
    private function edit(Player $p,string $kind,array $entry,int $revision,int $page) : void{
        if(!$this->admin($p)){return;}
        $icons=[4=>ItemCodec::decode($entry['item'])->setCount($entry['quantity'])->setLore(['§eCantidad: '.$entry['quantity'],'§6Precio: $'.$entry['price']])];
        $changes=[10=>-100,11=>-10,12=>-1,14=>1,15=>10,16=>100];
        foreach($changes as $slot=>$n){$icons[$slot]=VanillaItems::GOLD_INGOT()->setCustomName('§ePrecio '.($n>0?'+':'').$n);}
        $icons[28]=VanillaItems::PAPER()->setCustomName('§eCantidad -1');$icons[34]=VanillaItems::PAPER()->setCustomName('§eCantidad +1');
        $icons[40]=VanillaItems::EMERALD()->setCustomName('§aGuardar');$icons[42]=VanillaItems::REDSTONE_DUST()->setCustomName('§cEliminar producto');$icons[49]=VanillaItems::PAPER()->setCustomName('§cCancelar');
        $this->core->getMenuManager()->catalogue($p,'Precio y cantidad',$icons,function(Player $p,int $slot) use($kind,$entry,$revision,$page,$changes):void{
            if(!$this->admin($p) || $revision!==$this->catalogues[$kind]['revision']){$p->sendMessage('§cEdicion caducada o sin permisos.');return;}
            if(isset($changes[$slot])){$entry['price']=max(1,min(2147483647,$entry['price']+$changes[$slot]));}
            elseif($slot===28||$slot===34){$entry['quantity']=max(1,min(ItemCodec::decode($entry['item'])->getMaxStackSize(),$entry['quantity']+($slot===28?-1:1)));}
            elseif($slot===40||$slot===42){
                $rows=$this->entries($kind);$index=null;foreach($rows as $i=>$row){if($row['id']===$entry['id']){$index=$i;break;}}
                if($slot===42){if($index!==null){array_splice($rows,$index,1);}}elseif($index===null){$rows[]=$entry;}else{$rows[$index]=$entry;}
                $this->catalogues[$kind]=['revision'=>$revision+1,'entries'=>$rows];$this->store->replace('shop-catalogue',$this->catalogues);
                $this->store->afterCommit(function() use($p,$kind,$page):void{if($this->core->isReady()&&$p->isConnected()&&$this->admin($p)){$p->sendMessage('§aCatalogo guardado.');$this->open($p,$kind,$page,true);}});return;
            }else{return;}
            $this->edit($p,$kind,$entry,$revision,$page);
        },scope:'shop:'.$kind);
    }
    /** The same SQL revision contains the debit and its inventory delivery. */
    public function trade(Player $p,string $kind,array $entry,int $revision) : void{
        if(!$this->available($p) || $revision!==$this->catalogues[$kind]['revision']){return;}
        $current=null;foreach($this->entries($kind) as $candidate){if($candidate['id']===$entry['id']){$current=$candidate;break;}}
        if($current!==$entry){return;}
        try{
            $item=ItemCodec::decode($entry['item'])->setCount($entry['quantity']);$price=$entry['price'];
            if(!is_int($price)||$price<1||$item->getCount()<1||$item->getCount()>$item->getMaxStackSize()){throw new DomainException('Producto invalido.');}
            $state=$this->core->getFactionManager()->state();$uuid=FactionManager::uuid($p);
            $message=$this->core->getMessages()->get($kind==='shop'?'shop_correctly_bought_the_item':'shop_successfully_sold_the_item',['itemName'=>$item->getName()]);
            if($kind==='shop'){
                if(!$p->getInventory()->canAddItem($item)){throw new DomainException('shop_inventory_is_full');}
                $state->adjustBalance($uuid,-$price);$this->core->getFactionManager()->flush(false);
                $this->core->getDeliveryManager()->queue($uuid,[$item],messages:[$message]);
            }else{
                $count=0;foreach($p->getInventory()->getContents() as $stack){if($stack->equals($item,true,true)){$count+=$stack->getCount();}}
                if($count<$item->getCount()){throw new DomainException('shop_dont_have_that_item');}
                if($state->balance($uuid)>PHP_INT_MAX-$price){throw new DomainException('Saldo maximo alcanzado.');}
                $this->core->getDeliveryManager()->queue($uuid,[],debitItems:[$item],credit:$price,messages:[$message]);
            }
        }catch(DomainException $e){$p->sendMessage($this->core->getMessages()->get($e->getMessage()));}
    }
}
.number_format($entry['price']),
                    '§r§ePulsa para comprar.']);
        }
        $items[45]=DefaultCatalogue::material('arrow')->setCustomName('§ePagina anterior');
        $items[48]=DefaultCatalogue::material('diamond_ore')->setCustomName('§aVender todo')
            ->setLore(['§7Vende objetos con precio de venta configurado.']);
        $items[49]=DefaultCatalogue::material('barrier')->setCustomName('§cCerrar');
        $items[53]=DefaultCatalogue::material('arrow')->setCustomName('§ePagina siguiente');
        $this->core->getMenuManager()->catalogue($player,'§l§5LEGENDS §8| §fSHOP',$items,
            function(Player $viewer,int $slot) use($categories,$visibleCategories,$category,$page,$pages,$categoryPage,$entries,$revision):void{
                if(!$this->available($viewer)){return;}
                if($slot>=10 && $slot<17 && isset($visibleCategories[$slot-10])){
                    $this->openCatalog($viewer,$visibleCategories[$slot-10]['id'],0,$categoryPage);return;
                }
                if($slot===9 && $categoryPage>0){
                    $this->openCatalog($viewer,null,0,$categoryPage-1);return;
                }
                if($slot===17 && ($categoryPage+1)*7<count($categories)){
                    $this->openCatalog($viewer,null,0,$categoryPage+1);return;
                }
                if($slot===45){$this->openCatalog($viewer,$category,$page-1,$categoryPage);return;}
                if($slot===53){$this->openCatalog($viewer,$category,$page+1,$categoryPage);return;}
                if($slot===48){$this->sellAll($viewer);$this->openCatalog($viewer,$category,$page,$categoryPage);return;}
                if($slot<27 || $slot>44){return;}
                if($revision!==$this->catalogues['shop']['revision']){$this->openCatalog($viewer,$category,$page,$categoryPage);return;}
                $entry=$entries[$page*18+$slot-27]??null;
                if($entry!==null){$this->trade($viewer,'shop',$entry,$revision);}
            },scope:'shop:shop');
    }

    /** Reuse the existing SQL outbox: one debit batch, one balance credit. */
    public function sellAll(Player $player) : void{
        if(!$this->available($player)){return;}
        $debits=[];$credit=0;$count=0;
        foreach($player->getInventory()->getContents() as $stack){
            if($stack->isNull()){continue;}
            foreach($this->entries('sell') as $entry){
                $template=ItemCodec::decode($entry['item']);
                if(!$stack->equals($template,true,true)){continue;}
                $price=$entry['price'];$size=$stack->getCount();
                if(!is_int($price)||$price<1||$size<1||$size>PHP_INT_MAX/$price ||
                    $credit>PHP_INT_MAX-$price*$size){
                    $player->sendMessage('§cEl valor de venta supera el saldo permitido.');return;
                }
                $debits[]=clone $stack;$count+=$size;$credit+=$price*$size;
                break;
            }
        }
        if($debits===[]){$player->sendMessage('§eNo tienes objetos vendibles.');return;}
        $uuid=FactionManager::uuid($player);
        $balance=$this->core->getFactionManager()->state()->balance($uuid);
        if($balance>PHP_INT_MAX-$credit){$player->sendMessage('§cSaldo maximo alcanzado.');return;}
        $this->core->getDeliveryManager()->queue($uuid,[],debitItems:$debits,credit:$credit,
            messages:['§aVendiste '.$count.' objetos por return $p->hasPermission('hardcorefactions.shop.admin') || $this->core->getServer()->isOp($p->getName());}
    public function execute(CommandSender $sender,string $kind,array $args) : bool{
        if(!$sender instanceof Player){$sender->sendMessage('§cEste comando requiere un jugador.');return true;}
        $edit=$args===['edit'];
        if(($args!==[]&&!$edit) || ($edit&&!$this->admin($sender))){$sender->sendMessage('§cUso: /'.$kind.($this->admin($sender)?' [edit]':''));return true;}
        $this->open($sender,$kind,0,$edit);return true;
    }
    public function entries(string $kind) : array{return $this->catalogues[$kind]['entries'];}
    private function available(Player $p) : bool{
        return $this->core->isReady() && $p->isConnected() && $p->isAlive() && !$this->core->isStaff($p) && $p->hasPermission('hardcorefactions.shop') &&
            !$this->core->getDeliveryManager()->pending($p) && !$this->core->getLoggerManager()->isPending($p);
    }
    private function open(Player $p,string $kind,int $page,bool $edit) : void{
        $entries=$this->entries($kind);$revision=$this->catalogues[$kind]['revision'];
        $pages=max(1,(int)ceil((count($entries)+($edit?1:0))/45));$page=max(0,min($page,$pages-1));$icons=[];
        for($slot=0;$slot<45;++$slot){$entry=$entries[$page*45+$slot]??null;
            if($entry===null){if($edit){$icons[$slot]=VanillaItems::PAPER()->setCustomName('§aAñadir objeto de la mano');}continue;}
            $item=ItemCodec::decode($entry['item']);$icons[$slot]=$item->setCount($entry['quantity'])->setLore(array_merge($item->getLore(),['§eCantidad: '.$entry['quantity'],'§6Precio: $'.$entry['price'],$edit?'§7Pulsa para editar':'§aPulsa para '.($kind==='shop'?'comprar':'vender')]));
        }
        $icons[45]=VanillaItems::ARROW()->setCustomName('§ePagina anterior');$icons[53]=VanillaItems::ARROW()->setCustomName('§ePagina siguiente');
        $icons[49]=VanillaItems::PAPER()->setCustomName('§cCerrar');
        $this->core->getMenuManager()->catalogue($p,($edit?'Editar ':'').ucfirst($kind).' '.($page+1).'/'.$pages,$icons,
            function(Player $p,int $slot) use($kind,$page,$edit,$revision,$entries):void{
                if($slot===45||$slot===53){$this->open($p,$kind,$page+($slot===45?-1:1),$edit);return;}
                if($slot>=45){return;}$entry=$entries[$page*45+$slot]??null;
                if($revision!==$this->catalogues[$kind]['revision']){$p->sendMessage('§eEl catalogo cambio. Vuelve a seleccionar.');$this->open($p,$kind,$page,$edit);return;}
                if($edit){
                    if(!$this->admin($p)){return;}
                    if($entry===null){$item=$p->getInventory()->getItemInHand();if($item->isNull()||$item->getNamedTag()->getString('HCF_Staff','')!==''){$p->sendMessage('§cSujeta el objeto que quieres añadir.');return;}
                        $quantity=$item->getCount();$item->setCount(1);$entry=['id'=>bin2hex(random_bytes(16)),'item'=>ItemCodec::encode($item),'quantity'=>$quantity,'price'=>1];}
                    $this->edit($p,$kind,$entry,$revision,$page);return;
                }
                if($entry!==null){$this->trade($p,$kind,$entry,$revision);}
            },scope:'shop:'.$kind);
    }
    private function edit(Player $p,string $kind,array $entry,int $revision,int $page) : void{
        if(!$this->admin($p)){return;}
        $icons=[4=>ItemCodec::decode($entry['item'])->setCount($entry['quantity'])->setLore(['§eCantidad: '.$entry['quantity'],'§6Precio: $'.$entry['price']])];
        $changes=[10=>-100,11=>-10,12=>-1,14=>1,15=>10,16=>100];
        foreach($changes as $slot=>$n){$icons[$slot]=VanillaItems::GOLD_INGOT()->setCustomName('§ePrecio '.($n>0?'+':'').$n);}
        $icons[28]=VanillaItems::PAPER()->setCustomName('§eCantidad -1');$icons[34]=VanillaItems::PAPER()->setCustomName('§eCantidad +1');
        $icons[40]=VanillaItems::EMERALD()->setCustomName('§aGuardar');$icons[42]=VanillaItems::REDSTONE_DUST()->setCustomName('§cEliminar producto');$icons[49]=VanillaItems::PAPER()->setCustomName('§cCancelar');
        $this->core->getMenuManager()->catalogue($p,'Precio y cantidad',$icons,function(Player $p,int $slot) use($kind,$entry,$revision,$page,$changes):void{
            if(!$this->admin($p) || $revision!==$this->catalogues[$kind]['revision']){$p->sendMessage('§cEdicion caducada o sin permisos.');return;}
            if(isset($changes[$slot])){$entry['price']=max(1,min(2147483647,$entry['price']+$changes[$slot]));}
            elseif($slot===28||$slot===34){$entry['quantity']=max(1,min(ItemCodec::decode($entry['item'])->getMaxStackSize(),$entry['quantity']+($slot===28?-1:1)));}
            elseif($slot===40||$slot===42){
                $rows=$this->entries($kind);$index=null;foreach($rows as $i=>$row){if($row['id']===$entry['id']){$index=$i;break;}}
                if($slot===42){if($index!==null){array_splice($rows,$index,1);}}elseif($index===null){$rows[]=$entry;}else{$rows[$index]=$entry;}
                $this->catalogues[$kind]=['revision'=>$revision+1,'entries'=>$rows];$this->store->replace('shop-catalogue',$this->catalogues);
                $this->store->afterCommit(function() use($p,$kind,$page):void{if($this->core->isReady()&&$p->isConnected()&&$this->admin($p)){$p->sendMessage('§aCatalogo guardado.');$this->open($p,$kind,$page,true);}});return;
            }else{return;}
            $this->edit($p,$kind,$entry,$revision,$page);
        },scope:'shop:'.$kind);
    }
    /** The same SQL revision contains the debit and its inventory delivery. */
    public function trade(Player $p,string $kind,array $entry,int $revision) : void{
        if(!$this->available($p) || $revision!==$this->catalogues[$kind]['revision']){return;}
        $current=null;foreach($this->entries($kind) as $candidate){if($candidate['id']===$entry['id']){$current=$candidate;break;}}
        if($current!==$entry){return;}
        try{
            $item=ItemCodec::decode($entry['item'])->setCount($entry['quantity']);$price=$entry['price'];
            if(!is_int($price)||$price<1||$item->getCount()<1||$item->getCount()>$item->getMaxStackSize()){throw new DomainException('Producto invalido.');}
            $state=$this->core->getFactionManager()->state();$uuid=FactionManager::uuid($p);
            $message=$this->core->getMessages()->get($kind==='shop'?'shop_correctly_bought_the_item':'shop_successfully_sold_the_item',['itemName'=>$item->getName()]);
            if($kind==='shop'){
                if(!$p->getInventory()->canAddItem($item)){throw new DomainException('shop_inventory_is_full');}
                $state->adjustBalance($uuid,-$price);$this->core->getFactionManager()->flush(false);
                $this->core->getDeliveryManager()->queue($uuid,[$item],messages:[$message]);
            }else{
                $count=0;foreach($p->getInventory()->getContents() as $stack){if($stack->equals($item,true,true)){$count+=$stack->getCount();}}
                if($count<$item->getCount()){throw new DomainException('shop_dont_have_that_item');}
                if($state->balance($uuid)>PHP_INT_MAX-$price){throw new DomainException('Saldo maximo alcanzado.');}
                $this->core->getDeliveryManager()->queue($uuid,[],debitItems:[$item],credit:$price,messages:[$message]);
            }
        }catch(DomainException $e){$p->sendMessage($this->core->getMessages()->get($e->getMessage()));}
    }
}
.number_format($credit).'.']);
    }

    private function admin(Player $p) : bool{return $p->hasPermission('hardcorefactions.shop.admin') || $this->core->getServer()->isOp($p->getName());}
    public function execute(CommandSender $sender,string $kind,array $args) : bool{
        if(!$sender instanceof Player){$sender->sendMessage('§cEste comando requiere un jugador.');return true;}
        $edit=$args===['edit'];
        if(($args!==[]&&!$edit) || ($edit&&!$this->admin($sender))){$sender->sendMessage('§cUso: /'.$kind.($this->admin($sender)?' [edit]':''));return true;}
        $this->open($sender,$kind,0,$edit);return true;
    }
    public function entries(string $kind) : array{return $this->catalogues[$kind]['entries'];}
    private function available(Player $p) : bool{
        return $this->core->isReady() && $p->isConnected() && $p->isAlive() && !$this->core->isStaff($p) && $p->hasPermission('hardcorefactions.shop') &&
            !$this->core->getDeliveryManager()->pending($p) && !$this->core->getLoggerManager()->isPending($p);
    }
    private function open(Player $p,string $kind,int $page,bool $edit) : void{
        $entries=$this->entries($kind);$revision=$this->catalogues[$kind]['revision'];
        $pages=max(1,(int)ceil((count($entries)+($edit?1:0))/45));$page=max(0,min($page,$pages-1));$icons=[];
        for($slot=0;$slot<45;++$slot){$entry=$entries[$page*45+$slot]??null;
            if($entry===null){if($edit){$icons[$slot]=VanillaItems::PAPER()->setCustomName('§aAñadir objeto de la mano');}continue;}
            $item=ItemCodec::decode($entry['item']);$icons[$slot]=$item->setCount($entry['quantity'])->setLore(array_merge($item->getLore(),['§eCantidad: '.$entry['quantity'],'§6Precio: $'.$entry['price'],$edit?'§7Pulsa para editar':'§aPulsa para '.($kind==='shop'?'comprar':'vender')]));
        }
        $icons[45]=VanillaItems::ARROW()->setCustomName('§ePagina anterior');$icons[53]=VanillaItems::ARROW()->setCustomName('§ePagina siguiente');
        $icons[49]=VanillaItems::PAPER()->setCustomName('§cCerrar');
        $this->core->getMenuManager()->catalogue($p,($edit?'Editar ':'').ucfirst($kind).' '.($page+1).'/'.$pages,$icons,
            function(Player $p,int $slot) use($kind,$page,$edit,$revision,$entries):void{
                if($slot===45||$slot===53){$this->open($p,$kind,$page+($slot===45?-1:1),$edit);return;}
                if($slot>=45){return;}$entry=$entries[$page*45+$slot]??null;
                if($revision!==$this->catalogues[$kind]['revision']){$p->sendMessage('§eEl catalogo cambio. Vuelve a seleccionar.');$this->open($p,$kind,$page,$edit);return;}
                if($edit){
                    if(!$this->admin($p)){return;}
                    if($entry===null){$item=$p->getInventory()->getItemInHand();if($item->isNull()||$item->getNamedTag()->getString('HCF_Staff','')!==''){$p->sendMessage('§cSujeta el objeto que quieres añadir.');return;}
                        $quantity=$item->getCount();$item->setCount(1);$entry=['id'=>bin2hex(random_bytes(16)),'item'=>ItemCodec::encode($item),'quantity'=>$quantity,'price'=>1];}
                    $this->edit($p,$kind,$entry,$revision,$page);return;
                }
                if($entry!==null){$this->trade($p,$kind,$entry,$revision);}
            },scope:'shop:'.$kind);
    }
    private function edit(Player $p,string $kind,array $entry,int $revision,int $page) : void{
        if(!$this->admin($p)){return;}
        $icons=[4=>ItemCodec::decode($entry['item'])->setCount($entry['quantity'])->setLore(['§eCantidad: '.$entry['quantity'],'§6Precio: $'.$entry['price']])];
        $changes=[10=>-100,11=>-10,12=>-1,14=>1,15=>10,16=>100];
        foreach($changes as $slot=>$n){$icons[$slot]=VanillaItems::GOLD_INGOT()->setCustomName('§ePrecio '.($n>0?'+':'').$n);}
        $icons[28]=VanillaItems::PAPER()->setCustomName('§eCantidad -1');$icons[34]=VanillaItems::PAPER()->setCustomName('§eCantidad +1');
        $icons[40]=VanillaItems::EMERALD()->setCustomName('§aGuardar');$icons[42]=VanillaItems::REDSTONE_DUST()->setCustomName('§cEliminar producto');$icons[49]=VanillaItems::PAPER()->setCustomName('§cCancelar');
        $this->core->getMenuManager()->catalogue($p,'Precio y cantidad',$icons,function(Player $p,int $slot) use($kind,$entry,$revision,$page,$changes):void{
            if(!$this->admin($p) || $revision!==$this->catalogues[$kind]['revision']){$p->sendMessage('§cEdicion caducada o sin permisos.');return;}
            if(isset($changes[$slot])){$entry['price']=max(1,min(2147483647,$entry['price']+$changes[$slot]));}
            elseif($slot===28||$slot===34){$entry['quantity']=max(1,min(ItemCodec::decode($entry['item'])->getMaxStackSize(),$entry['quantity']+($slot===28?-1:1)));}
            elseif($slot===40||$slot===42){
                $rows=$this->entries($kind);$index=null;foreach($rows as $i=>$row){if($row['id']===$entry['id']){$index=$i;break;}}
                if($slot===42){if($index!==null){array_splice($rows,$index,1);}}elseif($index===null){$rows[]=$entry;}else{$rows[$index]=$entry;}
                $this->catalogues[$kind]=['revision'=>$revision+1,'entries'=>$rows];$this->store->replace('shop-catalogue',$this->catalogues);
                $this->store->afterCommit(function() use($p,$kind,$page):void{if($this->core->isReady()&&$p->isConnected()&&$this->admin($p)){$p->sendMessage('§aCatalogo guardado.');$this->open($p,$kind,$page,true);}});return;
            }else{return;}
            $this->edit($p,$kind,$entry,$revision,$page);
        },scope:'shop:'.$kind);
    }
    /** The same SQL revision contains the debit and its inventory delivery. */
    public function trade(Player $p,string $kind,array $entry,int $revision) : void{
        if(!$this->available($p) || $revision!==$this->catalogues[$kind]['revision']){return;}
        $current=null;foreach($this->entries($kind) as $candidate){if($candidate['id']===$entry['id']){$current=$candidate;break;}}
        if($current!==$entry){return;}
        try{
            $item=ItemCodec::decode($entry['item'])->setCount($entry['quantity']);$price=$entry['price'];
            if(!is_int($price)||$price<1||$item->getCount()<1||$item->getCount()>$item->getMaxStackSize()){throw new DomainException('Producto invalido.');}
            $state=$this->core->getFactionManager()->state();$uuid=FactionManager::uuid($p);
            $message=$this->core->getMessages()->get($kind==='shop'?'shop_correctly_bought_the_item':'shop_successfully_sold_the_item',['itemName'=>$item->getName()]);
            if($kind==='shop'){
                if(!$p->getInventory()->canAddItem($item)){throw new DomainException('shop_inventory_is_full');}
                $state->adjustBalance($uuid,-$price);$this->core->getFactionManager()->flush(false);
                $this->core->getDeliveryManager()->queue($uuid,[$item],messages:[$message]);
            }else{
                $count=0;foreach($p->getInventory()->getContents() as $stack){if($stack->equals($item,true,true)){$count+=$stack->getCount();}}
                if($count<$item->getCount()){throw new DomainException('shop_dont_have_that_item');}
                if($state->balance($uuid)>PHP_INT_MAX-$price){throw new DomainException('Saldo maximo alcanzado.');}
                $this->core->getDeliveryManager()->queue($uuid,[],debitItems:[$item],credit:$price,messages:[$message]);
            }
        }catch(DomainException $e){$p->sendMessage($this->core->getMessages()->get($e->getMessage()));}
    }
}
