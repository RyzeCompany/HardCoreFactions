<?php
declare(strict_types=1);
namespace RyzeMCBE\HardCoreFactions\airdrop;

use DomainException;
use pocketmine\item\Item;
use RyzeMCBE\HardCoreFactions\item\ItemCodec;

/** Finite form of the original shared-threshold draw, conditioned on nonempty eligibility. */
final class AirDropLoot{
    public const CHANCE = 'HCF_AirDropChance';
    public const COMMANDS = 'HCF_AirDropCommands';
    public static function percentage(string $value) : int{
        if(!ctype_digit($value) || strlen($value)>3 || (int)$value>100){throw new DomainException('airdrop_chance_invalid');}
        return (int)$value;
    }
    public static function commands(Item $item) : array{
        try{$commands=json_decode($item->getNamedTag()->getString(self::COMMANDS,'[]'),true,512,JSON_THROW_ON_ERROR);}
        catch(\JsonException){throw new DomainException('airdrop_commands_invalid');}
        if(!is_array($commands) || !array_is_list($commands) || count($commands)>32){throw new DomainException('airdrop_commands_invalid');}
        foreach($commands as &$command){$command=self::command($command);}
        return $commands;
    }
    public static function command(mixed $command) : string{
        if(!is_string($command) || strlen($command)>2048 || preg_match('/[\x00\r\n]/',$command)){
            throw new DomainException('airdrop_commands_invalid');
        }
        $command=ltrim(trim($command),'/');if(trim($command)===''){throw new DomainException('airdrop_commands_invalid');}return $command;
    }
    public static function entries(array $items) : array{
        $entries=[];
        foreach($items as $slot=>$item){
            if($item->isNull()){continue;}
            if(!is_int($slot) || $slot<0 || $slot>=54 || $item->getCount()>$item->getMaxStackSize() || $item->getCount()<1){throw new DomainException('airdrop_loot_invalid');}
            $chance=$item->getNamedTag()->getInt(self::CHANCE,100);
            if($chance<0 || $chance>100){throw new DomainException('airdrop_loot_chance_missing');}
            if(AirDropManager::isToken($item) || \RyzeMCBE\HardCoreFactions\claim\ClaimManager::isTool($item)){throw new DomainException('airdrop_loot_invalid');}
            $commands=self::commands($item);$clean=clone $item;
            $clean->getNamedTag()->removeTag(self::CHANCE);$clean->getNamedTag()->removeTag(self::COMMANDS);
            $entries[$slot]=['item'=>ItemCodec::encode($clean),'chance'=>$chance,'commands'=>$commands];
        }
        return $entries;
    }
    public static function editor(array $entries) : array{
        $items=[];
        foreach($entries as $slot=>$entry){
            $item=ItemCodec::decode($entry['item']);$item->getNamedTag()->setInt(self::CHANCE,$entry['chance'])
                ->setString(self::COMMANDS,json_encode($entry['commands'],JSON_THROW_ON_ERROR));$items[$slot]=$item;
        }
        return $items;
    }
    /** Shared uniform threshold 1..max chance preserves the original retry distribution, excluding 0%. */
    public static function draw(array $entries, ?\Closure $random=null) : array{
        $random??=static fn(int $min,int $max):int=>random_int($min,$max);
        $max=max([0,...array_column($entries,'chance')]);
        if($max===0){throw new DomainException('airdrop_loot_empty');}
        $threshold=$random(1,$max);$eligible=array_values(array_filter($entries,static fn(array $e):bool=>$e['chance']>0 && $e['chance']>=$threshold));
        $selected=[];
        while($eligible!==[] && count($selected)<9){$index=$random(0,count($eligible)-1);$selected[]=array_splice($eligible,$index,1)[0];}
        $items=[];$commands=[];
        foreach($selected as $entry){$items[]=$entry['item'];array_push($commands,...$entry['commands']);}
        return ['items'=>$items,'commands'=>$commands];
    }
    /** Net transfer for an accepted nine-slot container transaction; never trust client inventory grants. */
    public static function movement(array $before,array $after) : array{
        $totals=[];$templates=[];
        foreach([1=>$before,-1=>$after] as $sign=>$items){foreach($items as $item){
            if($item->isNull()){continue;}
            if($item->getCount()<1 || $item->getCount()>$item->getMaxStackSize()){throw new DomainException('airdrop_loot_invalid');}
            $one=(clone $item)->setCount(1);$key=ItemCodec::encode($one);$templates[$key]=$one;
            $totals[$key]=($totals[$key]??0)+$sign*$item->getCount();
        }}
        $give=[];$take=[];
        foreach($totals as $key=>$delta){
            $item=$templates[$key];
            while($delta!==0){$count=min(abs($delta),$item->getMaxStackSize());$stack=(clone $item)->setCount($count);
                if($delta>0){$give[]=$stack;$delta-=$count;}else{$take[]=$stack;$delta+=$count;}
            }
        }
        return [$give,$take];
    }
}
