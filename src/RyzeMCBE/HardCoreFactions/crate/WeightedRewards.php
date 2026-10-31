<?php
declare(strict_types=1);
namespace RyzeMCBE\HardCoreFactions\crate;

use DomainException;
use pocketmine\item\Item;
use RyzeMCBE\HardCoreFactions\item\ItemCodec;

final class WeightedRewards{
    private const FLAGS = ['HCF_RewardType','HCF_RewardWeight','HCF_RewardCommands'];
    public static function weight(mixed $value) : float{
        if(!is_numeric($value) || !is_finite((float)$value) || $value < 0 || $value > 100){throw new DomainException('El peso debe estar entre 0 y 100.');}
        return (float)$value;
    }
    /** Weighted sampling without replacement; a zero weight or decoration cannot win. */
    public static function select(array $entries, int $amount, ?\Closure $random = null) : array{
        $pool=[];
        foreach($entries as $r){$r['weight']=self::weight($r['weight']??100);if(($r['type']??'ITEM')!=='DECORATION' && $r['weight']>0){$pool[]=$r;}}
        if($amount<1 || count($pool)<$amount){throw new DomainException('No hay suficientes premios distintos para esta apertura.');}
        $random ??= static fn():float=>random_int(0,PHP_INT_MAX-1)/PHP_INT_MAX;
        $result=[];
        for($i=0;$i<$amount;++$i){
            $total=array_sum(array_column($pool,'weight'));$roll=$random()*$total;$index=count($pool)-1;
            foreach($pool as $j=>$reward){$roll-=$reward['weight'];if($roll<0){$index=$j;break;}}
            $result[]=$pool[$index];array_splice($pool,$index,1);
        }
        return $result;
    }
    public static function clean(Item $item) : Item{foreach(self::FLAGS as $flag){$item->getNamedTag()->removeTag($flag);}return $item;}
    public static function fromItem(Item $item) : array{
        $tag=$item->getNamedTag();$type=$tag->getString('HCF_RewardType','ITEM');
        if(!in_array($type,['ITEM','COMMAND','DECORATION'],true)){throw new DomainException('Tipo de premio invalido.');}
        $commands=json_decode($tag->getString('HCF_RewardCommands','[]'),true,512,JSON_THROW_ON_ERROR);
        if(!is_array($commands) || ($type==='COMMAND' && $commands===[])){throw new DomainException('Faltan comandos del premio.');}
        foreach($commands as $command){
            if(!is_array($command) || !in_array($command['mode']??'', ['PLAYER','CONSOLE'],true) || !is_string($command['command']??null) || trim($command['command'])===''){throw new DomainException('Comando de premio invalido.');}
        }
        return ['item'=>ItemCodec::encode(self::clean(clone $item)),'type'=>$type,'weight'=>$type==='DECORATION'?0.0:self::weight($tag->getDouble('HCF_RewardWeight',100.0)),'commands'=>$commands];
    }
    public static function toItem(array $entry) : Item{
        $item=ItemCodec::decode($entry['item']);$item->getNamedTag()->setString('HCF_RewardType',$entry['type'])->setDouble('HCF_RewardWeight',(float)$entry['weight'])
            ->setString('HCF_RewardCommands',json_encode($entry['commands'],JSON_THROW_ON_ERROR));return $item;
    }
}
