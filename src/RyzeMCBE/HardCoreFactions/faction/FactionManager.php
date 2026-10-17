<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\faction;

use pocketmine\player\Player;
use pocketmine\plugin\PluginBase;
use pocketmine\utils\Config;
use RyzeMCBE\HardCoreFactions\storage\StateStore;
use function time;

final class FactionManager{

    private FactionState $state;

    public function __construct(PluginBase $plugin, private StateStore $storage){
        $plugin->saveResource("hcf.yml");
        $settings = new Config($plugin->getDataFolder() . "hcf.yml", Config::YAML);
        $this->state = new FactionState(
            ["factions" => $storage->collection("factions"), "users" => $storage->collection("users"),
                "invites" => $storage->collection("invites"), "system-claims" => $storage->collection("system-claims"),
                "subclaims" => $storage->collection("subclaims")],
            (int) $settings->get("dtr-recovery-seconds", 1800),
            (float) $settings->get("dtr-loss-on-death", 1),
            (float) $settings->get("minimum-dtr", -1),
            (float) $settings->get("dtr-per-member", 1),
            (float) $settings->get("maximum-faction-dtr", 5)
        );
        $this->flush();
    }

    public static function uuid(Player $player) : string{
        return strtolower($player->getUniqueId()->toString());
    }

    public function state() : FactionState{
        return $this->state;
    }

    public function observe(Player $player) : void{
        if(!$this->storage->isReady()){
            return;
        }
        $this->state->observe(self::uuid($player), $player->getName());
        $this->flush();
    }

    public function death(Player $player) : ?float{
        if(!$this->storage->isReady()){
            return null;
        }
        $result = $this->state->death(self::uuid($player), time());
        $this->flush();
        return $result;
    }

    public function sameFaction(Player $a, Player $b) : bool{
        $aId = $this->state->getFactionId(self::uuid($a));
        return $aId !== null && $aId === $this->state->getFactionId(self::uuid($b));
    }

    public function flush() : void{
        if(!$this->storage->isReady()){
            return;
        }
        if(!$this->state->consumeDirty()){
            return;
        }
        foreach($this->state->snapshot() as $scope => $records){
            $this->storage->replace($scope, $records);
        }
        $this->storage->flush();
    }
}

