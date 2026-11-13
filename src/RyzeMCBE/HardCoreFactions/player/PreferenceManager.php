<?php
declare(strict_types=1);
namespace RyzeMCBE\HardCoreFactions\player;

use pocketmine\player\Player;
use pocketmine\item\VanillaItems;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;
use RyzeMCBE\HardCoreFactions\faction\FactionManager;
use RyzeMCBE\HardCoreFactions\storage\StateStore;

/** UUID preferences share the core's ordered asynchronous commits. */
final class PreferenceManager{
    public const DEFAULTS = ['chat'=>true,'diamonds'=>true,'scoreboard'=>true,'claim'=>true,'nametag'=>true,
        'cooldown:SpecialItem'=>true,'cooldown:AntiTrapperTarget'=>true,'cooldown:StormBreaker'=>true,
        'cooldown:NinjaShear'=>true,'cooldown:PotionCounter'=>true,'cooldown:EggPort'=>true,
        'color'=>'default','f-sort'=>'online-desc'];
    public const COLORS = ['default'=>'Original','6'=>'Dorado','e'=>'Amarillo','b'=>'Aqua','a'=>'Verde','d'=>'Rosa','9'=>'Azul','f'=>'Blanco','c'=>'Rojo'];
    public const ORDERS = ['online-desc'=>'Conectados: mayor a menor','online-asc'=>'Conectados: menor a mayor',
        'dtr-desc'=>'DTR: mayor a menor','dtr-asc'=>'DTR: menor a mayor'];
    private array $records;
    public function __construct(private HardCoreFactions $core,private StateStore $store){$this->records=$store->collection('preferences');}
    public function get(Player|string $owner,string $key) : bool|string{
        $id=$owner instanceof Player ? FactionManager::uuid($owner) : $owner;
        return $this->records[$id][$key] ?? self::DEFAULTS[$key] ?? throw new \InvalidArgumentException('Preferencia desconocida');
    }
    public function set(Player|string $owner,string $key,bool|string $value) : void{
        $default=self::DEFAULTS[$key] ?? throw new \InvalidArgumentException('Preferencia desconocida');
        if(gettype($value)!==gettype($default) || ($key==='color' && !isset(self::COLORS[$value])) || ($key==='f-sort' && !isset(self::ORDERS[$value]))){throw new \InvalidArgumentException('Valor de preferencia invalido');}
        $id=$owner instanceof Player ? FactionManager::uuid($owner) : $owner;
        $this->records[$id][$key]=$value;$this->store->replace('preferences',$this->records);$this->store->flush();
    }
    public function open(Player $p,string $kind='settings') : void{
        $choices=match($kind){'scoreboard'=>self::COLORS,'sort'=>self::ORDERS,default=>[
            'chat'=>'Chat publico','diamonds'=>'Avisos de diamantes','scoreboard'=>'Scoreboard','claim'=>'Territorio en scoreboard','nametag'=>'Detalles de faccion en nametags',
            'cooldown:SpecialItem'=>'Cooldown general de abilities','cooldown:AntiTrapperTarget'=>'AntiTrapper','cooldown:StormBreaker'=>'StormBreaker',
            'cooldown:NinjaShear'=>'NinjaShear','cooldown:PotionCounter'=>'PotionCounter','cooldown:EggPort'=>'EggPort']};
        $items=[];$keys=array_keys($choices);
        foreach($choices as $key=>$label){$selected=$kind==='settings' ? $this->get($p,$key) : $this->get($p,$kind==='sort'?'f-sort':'color')===$key;
            $items[]=VanillaItems::PAPER()->setCustomName(($selected?'§a':'§7').$label)->setLore([$selected?'§aActivado / seleccionado':'§7Desactivado','§ePulsa para cambiar']);}
        $items[49]=VanillaItems::PAPER()->setCustomName('§cCerrar');
        $this->core->getMenuManager()->catalogue($p,match($kind){'scoreboard'=>'Color del scoreboard','sort'=>'Orden de F-list',default=>'Preferencias'},$items,
            function(Player $p,int $slot) use($kind,$keys):void{
                if(!isset($keys[$slot])){return;}$key=$keys[$slot];
                $this->set($p,$kind==='sort'?'f-sort':($kind==='scoreboard'?'color':$key),$kind==='settings'?!$this->get($p,$key):$key);
                $this->open($p,$kind);
            },scope:'settings:'.$kind);
    }
}
