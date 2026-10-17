<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\faction;

use pocketmine\player\Player;
use pocketmine\plugin\PluginBase;
use pocketmine\utils\Config;
use function mkdir;
use function is_dir;
use function time;

final class FactionManager{

    private Config $storage;
    private FactionState $state;

    public function __construct(PluginBase $plugin){
        $plugin->saveResource("hcf.yml");
        $settings = new Config($plugin->getDataFolder() . "hcf.yml", Config::YAML);
        $folder = $plugin->getDataFolder() . "db";
        if(!is_dir($folder) && !mkdir($folder, 0755, true) && !is_dir($folder)){
            throw new \RuntimeException("No se pudo crear db/");
        }
        $this->storage = new Config($folder . "/factions.yml", Config::YAML, [
            "factions" => [], "users" => [], "invites" => []
        ]);
        $this->state = new FactionState(
            $this->storage->getAll(),
            (int) $settings->get("dtr-recovery-seconds", 1800),
            (float) $settings->get("dtr-loss-on-death", 1),
            (float) $settings->get("minimum-dtr", -1),
            (float) $settings->get("dtr-per-member", 1),
            (float) $settings->get("maximum-faction-dtr", 5)
        );
    }

    public static function uuid(Player $player) : string{
        return strtolower($player->getUniqueId()->toString());
    }

    public function state() : FactionState{
        return $this->state;
    }

    public function observe(Player $player) : void{
        $this->state->observe(self::uuid($player), $player->getName());
        $this->flush();
    }

    public function death(Player $player) : ?float{
        $result = $this->state->death(self::uuid($player), time());
        $this->flush();
        return $result;
    }

    public function sameFaction(Player $a, Player $b) : bool{
        $aId = $this->state->getFactionId(self::uuid($a));
        return $aId !== null && $aId === $this->state->getFactionId(self::uuid($b));
    }

    public function flush() : void{
        if(!$this->state->consumeDirty()){
            return;
        }
        $this->storage->setAll($this->state->snapshot());
        $this->storage->save();
    }
}
