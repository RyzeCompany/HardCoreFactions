<?php
declare(strict_types=1);
namespace RyzeMCBE\HardCoreFactions\gameplay;

use DomainException;
use pocketmine\command\CommandSender;
use pocketmine\player\Player;
use pocketmine\item\Item;
use pocketmine\item\VanillaItems;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;
use RyzeMCBE\HardCoreFactions\faction\FactionManager;
use RyzeMCBE\HardCoreFactions\item\ItemCodec;
use RyzeMCBE\HardCoreFactions\storage\StateStore;

/** Read-only chest buttons; prices never become part of the traded item. */
final class ChestShopManager{
    private array $catalogues;
    public function __construct(private HardCoreFactions $core,private StateStore $store){
        $this->catalogues=$store->collection('shop-catalogue');
        if($this->catalogues!==[]){return;}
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
