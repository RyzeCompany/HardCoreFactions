<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\player;

use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\event\player\PlayerDeathEvent;
use pocketmine\player\Player;
use RyzeMCBE\HardCoreFactions\faction\FactionManager;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;
use RyzeMCBE\HardCoreFactions\item\ItemCodec;
use RyzeMCBE\HardCoreFactions\storage\StateStore;

final class StatsManager{
    private array $records;
    public function __construct(private HardCoreFactions $core, private StateStore $storage){$this->records = $storage->collection("stats");}
    public function data(string $uuid) : array{return $this->records[$uuid] ?? ["kills" => 0, "deaths" => 0];}
    public function recordDeath(string $owner, ?string $killer, ?array $backup = null, bool $enqueue = true, bool $logger = false) : void{
        $r = $this->data($owner); ++$r["deaths"];
        if($backup !== null){$r["deathBackup"] = $backup;}
        $this->records[$owner] = $r;
        if(!$logger || $killer !== null){$this->core->getFactionManager()->state()->addPoints($owner, -1);}
        if($killer !== null && $killer !== $owner){
            $r = $this->data($killer); ++$r["kills"]; $this->records[$killer] = $r;
            if(!$logger){$this->core->getFactionManager()->state()->addPoints($killer, 1);}
        }
        $this->storage->replace("stats", $this->records);
        $this->core->getFactionManager()->flush(false);
        if($enqueue){$this->storage->flush();}
    }
    public function takeBackup(string $uuid) : array{
        $record = $this->records[$uuid] ?? []; $backup = $record["deathBackup"] ?? null;
        if($backup === null){throw new \DomainException("No hay un inventario de muerte pendiente.");}
        unset($record["deathBackup"]); $this->records[$uuid] = $record;
        $this->storage->replace("stats", $this->records);
        return $backup;
    }
    public function playerDeath(Player $player, PlayerDeathEvent $event) : void{
        if(!$this->core->isReady()){return;}
        $cause = $player->getLastDamageCause();
        $killer = $cause instanceof EntityDamageByEntityEvent && $cause->getDamager() instanceof Player ? $cause->getDamager() : null;
        $this->recordDeath(FactionManager::uuid($player), $killer === null ? null : FactionManager::uuid($killer),
            ["items" => ItemCodec::encodeAll($player->getInventory()->getContents()), "armor" => ItemCodec::encodeAll($player->getArmorInventory()->getContents()), "at" => time()]);
        if($killer !== null){
            $event->setDeathMessage("§4" . $player->getName() . "§7[§e" . $this->data(FactionManager::uuid($player))["kills"] . "§7]§7[§c0§7]§e was killed by §r§c" .
                $killer->getName() . "§7[§e" . $this->data(FactionManager::uuid($killer))["kills"] . "§7]§7[§c" . $killer->getHealth() . "§7]§e using §b" . $killer->getInventory()->getItemInHand()->getName());
        }
    }
}
