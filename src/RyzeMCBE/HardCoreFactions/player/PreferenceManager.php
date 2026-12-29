<?php
declare(strict_types=1);
namespace RyzeMCBE\HardCoreFactions\player;

use pocketmine\player\Player;
use pocketmine\item\Item;
use pocketmine\utils\Config;
use RyzeMCBE\HardCoreFactions\catalogue\DefaultCatalogue;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;
use RyzeMCBE\HardCoreFactions\faction\FactionManager;
use RyzeMCBE\HardCoreFactions\storage\StateStore;

/** Legends preferences rendered through the HCF-only dynamic InvMenu session. */
final class PreferenceManager{
    public const DEFAULTS = ['chat'=>true,'diamonds'=>true,'scoreboard'=>true,'claim'=>true,'nametag'=>true,
        'cooldown:SpecialItem'=>true,'cooldown:AntiTrapperTarget'=>true,'cooldown:StormBreaker'=>true,
        'cooldown:NinjaShear'=>true,'cooldown:PotionCounter'=>true,'cooldown:EggPort'=>true,
        'color'=>'default','f-sort'=>'online-desc','one-tap-pearl'=>true,'one-tap-potion'=>true];
    public const COLORS = ['default'=>'Original','6'=>'Dorado','e'=>'Amarillo','b'=>'Aqua','a'=>'Verde','d'=>'Rosa','9'=>'Azul','f'=>'Blanco','c'=>'Rojo'];
    public const ORDERS = ['online-desc'=>'Conectados: mayor a menor','online-asc'=>'Conectados: menor a mayor',
        'dtr-desc'=>'DTR: mayor a menor','dtr-asc'=>'DTR: menor a mayor'];
    private const TOGGLES=[11=>'chat',12=>'diamonds',13=>'scoreboard',14=>'claim',15=>'nametag',
        28=>'cooldown:SpecialItem',29=>'cooldown:AntiTrapperTarget',30=>'cooldown:StormBreaker',
        32=>'cooldown:NinjaShear',33=>'cooldown:PotionCounter',34=>'cooldown:EggPort',
        37=>'one-tap-pearl',39=>'one-tap-potion'];
    private const COLOR_SLOTS=[10=>'default',11=>'6',12=>'e',13=>'b',14=>'a',15=>'d',16=>'9',21=>'f',23=>'c'];
    private const COLOR_ITEMS=['default'=>'paper','6'=>'orange_dye','e'=>'yellow_dye','b'=>'light_blue_dye','a'=>'lime_dye',
        'd'=>'pink_dye','9'=>'blue_dye','f'=>'white_dye','c'=>'red_dye'];
    private const SORT_SLOTS=[20=>'online-desc',21=>'online-asc',23=>'dtr-desc',24=>'dtr-asc'];
    private array $records;
    private array $style;

    public function __construct(private HardCoreFactions $core,private StateStore $store){
        $this->records=$store->collection('preferences');
        $core->saveResource('settings.yml');
        $this->style=(new Config($core->getDataFolder().'settings.yml',Config::YAML))->getAll();
    }

    public function get(Player|string $owner,string $key) : bool|string{
        $id=$owner instanceof Player ? FactionManager::uuid($owner) : $owner;
        return $this->records[$id][$key] ?? self::DEFAULTS[$key] ?? throw new \InvalidArgumentException('Preferencia desconocida');
    }
    public function set(Player|string $owner,string $key,bool|string $value) : void{
        $default=self::DEFAULTS[$key] ?? throw new \InvalidArgumentException('Preferencia desconocida');
        if(gettype($value)!==gettype($default) || ($key==='color' && !isset(self::COLORS[$value])) || ($key==='f-sort' && !isset(self::ORDERS[$value]))){
            throw new \InvalidArgumentException('Valor de preferencia invalido');
        }
        $id=$owner instanceof Player ? FactionManager::uuid($owner) : $owner;
        $this->records[$id][$key]=$value;
        $this->store->replace('preferences',$this->records);
        $this->store->flush();
    }
    private static function item(string $material,string $name,array $description=[]) : Item{
        try{$item=DefaultCatalogue::material($material);}
        catch(\Throwable){$item=DefaultCatalogue::material('paper');}
        $item->setCustomName('§r'.$name);
        $item->setLore(array_map(static fn(string $line):string=>'§r'.$line,$description));
        return $item;
    }
    private function option(string $key) : array{
        $options=$this->style['options'][$key]??null;
        return is_array($options)?$options:[];
    }
    private function optionItem(string $key,bool $enabled) : Item{
        $o=$this->option($key);
        $label=(string)($o['label']??$key);
        return self::item((string)($o['icon']??'paper'),
            ($enabled?'§a✔ §l':'§c✘ §7').$label,[(string)($o['description']??''),'',
                '§8Estado: '.($enabled?'§aActivado':'§cDesactivado'),
                $enabled?'§ePulsa para desactivar.':'§ePulsa para activar.']);
    }
    private function selectorItem(string $key,string $value) : Item{
        $o=$this->option($key);
        return self::item((string)($o['icon']??'paper'),'§d✦ §l'.($o['label']??$key),
            [(string)($o['description']??''),'','§7Seleccionado: §f'.$value,'§ePulsa para elegir.']);
    }
    private function isAutoFeed(Player $p) : bool{
        $events=$this->store->collection('events');
        return !empty($events['autofeed'][FactionManager::uuid($p)]);
    }
    public function open(Player $p,string $kind='settings') : void{
        if(!$this->core->isReady() || !$p->isConnected() || !$p->isAlive()){return;}
        if(!in_array($kind,['settings','scoreboard','sort'],true)){$kind='settings';}
        $title=str_replace('&','§',(string)($this->style['titles'][$kind]??'&l&5LEGENDS &8| &fAJUSTES'));
        $items=[];
        $items[4]=self::item('nether_star',$title,
            $kind==='settings'?['§7Personaliza tu experiencia de Legends.','§7Los cambios se guardan automaticamente.']:
                ['§7Elige una opcion.','§7Usa la flecha para volver.']);
        if($kind==='settings'){
            foreach(self::TOGGLES as $slot=>$key){
                $items[$slot]=$this->optionItem($key,(bool)$this->get($p,$key));
            }
            $items[20]=$this->selectorItem('color',self::COLORS[$this->get($p,'color')]);
            $items[22]=$this->selectorItem('sort',self::ORDERS[$this->get($p,'f-sort')]);
            if($p->hasPermission('autofeed.command.use')){
                $items[24]=$this->optionItem('autofeed',$this->isAutoFeed($p));
            }else{
                $items[24]=self::item('barrier','§8✘ §7Auto Feed',['§cNo tienes permiso para usar esta opcion.']);
            }
        }elseif($kind==='scoreboard'){
            $selected=$this->get($p,'color');
            foreach(self::COLOR_SLOTS as $slot=>$color){
                $active=$selected===$color;
                $items[$slot]=self::item(self::COLOR_ITEMS[$color],
                    ($active?'§a✔ §l':'§7• ').self::COLORS[$color],
                    [$active?'§aSeleccionado':'§7Disponible',$active?'§7Este es tu color actual.':'§ePulsa para seleccionar.']);
            }
            $items[31]=self::item('map','§d✦ §lVista previa',
                ['§7Color: §f'.self::COLORS[$selected], '§'.($selected==='default'?'5':$selected).'§l|§r §fKOTH: North']);
        }else{
            $selected=$this->get($p,'f-sort');
            foreach(self::SORT_SLOTS as $slot=>$order){
                $active=$selected===$order;
                $items[$slot]=self::item('book',($active?'§a✔ §l':'§7• ').self::ORDERS[$order],
                    [$active?'§aSeleccionado':'§7Disponible',$active?'§7Este es el orden actual.':'§ePulsa para seleccionar.']);
            }
        }
        if($kind!=='settings'){$items[45]=self::item('arrow','§d➜ Volver',['§7Regresa a tus ajustes.']);}
        $items[49]=self::item('barrier','§c✘ Cerrar');
        // Shared scope preserves the same native container in /settings, /scoreboard and selectors.
        $this->core->getMenuManager()->catalogue($p,$title,$items,
            function(Player $viewer,int $slot) use($kind):void{
                if($slot===45 && $kind!=='settings'){$this->open($viewer,'settings');return;}
                if($kind==='settings'){
                    if(isset(self::TOGGLES[$slot])){
                        $key=self::TOGGLES[$slot];$this->set($viewer,$key,!$this->get($viewer,$key));
                        $this->open($viewer);return;
                    }
                    if($slot===20){$this->open($viewer,'scoreboard');return;}
                    if($slot===22){$this->open($viewer,'sort');return;}
                    if($slot===24 && $viewer->hasPermission('autofeed.command.use')){
                        $this->core->dispatchHcfCommand($viewer,'autofeed',[]);
                        $this->open($viewer);
                    }
                }elseif($kind==='scoreboard' && isset(self::COLOR_SLOTS[$slot])){
                    $this->set($viewer,'color',self::COLOR_SLOTS[$slot]);
                    $this->open($viewer,'scoreboard');
                }elseif($kind==='sort' && isset(self::SORT_SLOTS[$slot])){
                    $this->set($viewer,'f-sort',self::SORT_SLOTS[$slot]);
                    $this->open($viewer,'sort');
                }
            },scope:'settings');
    }
}
