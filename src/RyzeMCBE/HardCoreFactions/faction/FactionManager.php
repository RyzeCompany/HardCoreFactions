<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\faction;

use pocketmine\player\Player;
use pocketmine\Server;
use pocketmine\plugin\PluginBase;
use pocketmine\utils\Config;
use RyzeMCBE\HardCoreFactions\storage\StateStore;
use function time;

final class FactionManager{

    private FactionState $state;
    private array $factionChat = [];
    private array $focus = [];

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
            (float) $settings->get("maximum-faction-dtr", 5),
            (int) $settings->get("maximum-faction-members", 8)
        );
        $plugin->saveResource("faction-settings.yml");
        $permissionConfig = new Config($plugin->getDataFolder()."faction-settings.yml", Config::YAML);
        $this->state->configurePermissionDefaults($permissionConfig->get("permissions", []));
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

    public function death(Player $player, bool $enqueue = true) : ?float{
        if(!$this->storage->isReady()){
            return null;
        }
        $result = $this->state->death(self::uuid($player), time());
        $this->flush($enqueue);
        return $result;
    }

    public function setFactionChat(Player $player, bool $enabled) : void{$this->factionChat[self::uuid($player)] = $enabled;}
    public function isFactionChat(Player $player) : bool{
        return $this->state->getFactionId(self::uuid($player)) !== null && ($this->factionChat[self::uuid($player)] ?? false);
    }
    public function focus(Player $player, ?string $name) : void{
        if($name === null){unset($this->focus[self::uuid($player)]); return;}
        $this->state->requirePermission(self::uuid($player),'focus');
        $this->focus[self::uuid($player)] = $this->state->info($name, time())["id"];
    }
    public function focused(Player $player) : ?array{
        $id = $this->focus[self::uuid($player)] ?? null;
        if($id === null){return null;}
        try{return $this->state->info($id, time());}catch(\DomainException){unset($this->focus[self::uuid($player)]); return null;}
    }
    public function forgetSession(Player $player) : void{unset($this->factionChat[self::uuid($player)], $this->focus[self::uuid($player)]);}

    public function sameFaction(Player $a, Player $b) : bool{
        $aId = $this->state->getFactionId(self::uuid($a));
        return $aId !== null && $aId === $this->state->getFactionId(self::uuid($b));
    }

    public function renameFaction(string $oldId, string $newId) : void{
        if($oldId === $newId){return;}
        foreach($this->focus as &$id){if($id === $oldId){$id = $newId;}}
        unset($id);
    }

    /** One block-precision refresh each second; only changed coordinates are written. */
    public function tick() : void{
        if(!$this->storage->isReady()){return;}
        $owners = $this->state->rallyOwners();
        if($owners === []){return;}
        $online = [];
        foreach(Server::getInstance()->getOnlinePlayers() as $player){
            if($player->isConnected()){$online[self::uuid($player)] = $player;}
        }
        foreach($owners as $factionId => $uuid){
            $player = $online[$uuid] ?? null;
            if($player === null || $this->state->getFactionId($uuid) !== $factionId){continue;}
            $p = $player->getPosition();
            $this->state->updateRally($uuid, [
                "world" => $p->getWorld()->getFolderName(),
                "x" => $p->getFloorX(), "y" => $p->getFloorY(), "z" => $p->getFloorZ()
            ]);
        }
        $this->flush();
    }

    public function flush(bool $enqueue = true) : void{
        if(!$this->storage->isReady()){
            return;
        }
        if(!$this->state->consumeDirty()){
            return;
        }
        foreach($this->state->snapshot() as $scope => $records){
            $this->storage->replace($scope, $records);
        }
        if($enqueue){$this->storage->flush();}
    }
}

