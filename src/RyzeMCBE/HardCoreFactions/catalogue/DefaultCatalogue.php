<?php
declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\catalogue;

use pocketmine\color\Color;
use pocketmine\item\Item;
use pocketmine\item\StringToItemParser;
use pocketmine\item\enchantment\EnchantmentInstance;
use pocketmine\item\enchantment\StringToEnchantmentParser;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;
use RyzeMCBE\HardCoreFactions\item\ItemCodec;

/** Source inventory descriptors are independent of either server's NBT encoding. */
final class DefaultCatalogue{
    public readonly array $data;
    public function __construct(private HardCoreFactions $core){
        $stream = $core->getResource('default-catalogue.json');
        if($stream === null){throw new \RuntimeException('Falta default-catalogue.json.');}
        try{$this->data = json_decode(stream_get_contents($stream), true, 512, JSON_THROW_ON_ERROR);}
        finally{fclose($stream);}
    }
    public static function material(string $identifier) : Item{
        $id = str_replace('minecraft:', '', $identifier);
        // These source menu icons have no obtainable item in PocketMine.
        $id = ['grass_block'=>'grass', 'music_disc_blocks'=>'record_blocks', 'fire'=>'fire_charge', 'portal'=>'end_portal_frame', 'web'=>'cobweb', 'stonebrick'=>'stone_bricks', 'fence_gate'=>'oak_fence_gate'][$id] ?? $id;
        $item = StringToItemParser::getInstance()->parse($id);
        if($item === null || $item->isNull()){throw new \RuntimeException('Material de catalogo no disponible: '.$identifier);}
        return $item;
    }
    public function item(array $spec) : Item{
        $amount = (int) ($spec['amount'] ?? 1);
        if(($spec['ability'] ?? '') !== ''){$item = $this->core->getRewardAbilityManager()->create($spec['ability'], $amount);}
        elseif(($spec['special'] ?? '') === 'package'){$item = $this->core->getPartnerPackageManager()->item($amount);}
        elseif(($spec['special'] ?? '') === 'airdrop'){$item = $this->core->getAirDropManager()->token($amount);}
        elseif(($spec['crate'] ?? '') !== ''){$item = $this->core->getCrateManager()->key($spec['crate'], $amount);}
        else{$item = self::material($spec['item'])->setCount($amount);}
        if(($spec['name'] ?? '') !== ''){$item->setCustomName(self::text($spec['name']));}
        foreach(['vanilla','custom'] as $kind){
            foreach(array_filter(explode(',', $spec[$kind] ?? '')) as $pair){
                [$name,$level] = array_pad(explode(':',$pair),2,'1');
                $type = StringToEnchantmentParser::getInstance()->parse(strtolower($name));
                if($type === null){throw new \RuntimeException('Enchant de catalogo no disponible: '.$name);}
                $item->addEnchantment(new EnchantmentInstance($type,(int)$level));
            }
        }
        if(($spec['potion'] ?? '') !== ''){
            $type = constant(\pocketmine\item\PotionType::class.'::'.$spec['potion']);
            $item->setType($type);
        }
        if(($spec['color'] ?? '') !== ''){$item->setCustomColor(Color::fromRGB(((int)$spec['color']) & 0xffffff));}
        return $item;
    }
    public function encode(array $specs) : array{
        $items=[];foreach($specs as $slot=>$spec){$items[(int)$slot]=$this->item($spec);}
        return ItemCodec::encodeAll($items);
    }
    public static function text(string $value) : string{return str_replace('&','§',$value);}
}
