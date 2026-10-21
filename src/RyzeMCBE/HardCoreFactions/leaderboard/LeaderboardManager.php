<?php
declare(strict_types=1);
namespace RyzeMCBE\HardCoreFactions\leaderboard;

use DomainException;
use pocketmine\command\CommandSender;
use pocketmine\entity\Location;
use pocketmine\entity\Skin;
use pocketmine\event\Listener;
use pocketmine\event\player\PlayerChangeSkinEvent;
use pocketmine\event\player\PlayerJoinEvent;
use pocketmine\player\Player;
use RyzeMCBE\HardCoreFactions\faction\FactionManager;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;
use RyzeMCBE\HardCoreFactions\hologram\Hologram;
use RyzeMCBE\HardCoreFactions\storage\StateStore;

final class LeaderboardManager implements Listener{
    private array $records;
    private array $skins;
    private array $rankings = [];
    private ?array $sources = null;
    /** @var array<string, TopNpc> */
    private array $entities = [];
    /** @var array<string, Hologram> */
    private array $holograms = [];
    private array $shownSkins = [];
    private int $refreshAt = 0;
    private bool $busy = false;
    private bool $stopped = false;
    private bool $onlineCaptured = false;

    public function __construct(private HardCoreFactions $core, private StateStore $storage){
        $this->records = $storage->collection('top-npcs');
        $this->skins = $storage->collection('top-skins');
    }

    private function refreshRankings() : void{
        $state = $this->core->getFactionManager()->state()->snapshot();
        $sources = [$this->core->getStatsManager()->all(), $state['users'], $state['factions']];
        if($this->sources !== $sources){
            $this->rankings = LeaderboardRanking::build(...$sources);
            $this->sources = $sources;
        }
        $this->refreshAt = $this->core->getServer()->getTick() + 200;
    }

    public function execute(CommandSender $sender, string $command, array $args) : bool{
        if(!$this->core->isReady() || $this->stopped){return true;}
        try{
            if($command === 'leaderboard'){
                $type = strtolower($args[0] ?? 'kills');
                if($type === 'kd'){$type = 'kdr';}
                if(count($args) > 1 || !in_array($type, ['kills', 'kdr', 'balance'], true)){throw new DomainException('leaderboard_usage');}
                $this->show($sender, $type);
                return true;
            }
            if(!$sender instanceof Player){throw new DomainException('command_requires_player');}
            if(!$this->core->getServer()->isOp($sender->getName())){throw new DomainException('command_no_permission');}
            if($this->busy){throw new DomainException('tops_busy');}
            $action = strtolower($args[0] ?? '');
            if($action === 'spawn' && count($args) === 2 && in_array(strtolower($args[1]), LeaderboardRanking::TYPES, true)){
                $this->spawn($sender, strtolower($args[1]));
            }elseif(in_array($action, ['kill', 'delete', 'remove'], true) && count($args) === 1){
                $this->removeWorld($sender);
            }else{throw new DomainException('tops_usage');}
        }catch(DomainException $e){$sender->sendMessage($this->core->getMessages()->get($e->getMessage()));}
        return true;
    }

    public function show(CommandSender $sender, string $type) : void{
        $this->refreshRankings();
        $messages = $this->core->getMessages();
        $sender->sendMessage($messages->get('leaderboard_header', ['type' => $messages->get('leaderboard_type_'.$type)]));
        $rows = $this->rankings[$type];
        if($rows === []){$sender->sendMessage($messages->get('leaderboard_empty'));}
        foreach($rows as $position => $row){
            $sender->sendMessage($messages->get('leaderboard_entry', ['position' => $position + 1,
                'positionColor' => $position === 0 ? '§c' : '§e', 'playerName' => $row['name'], 'value' => LeaderboardRanking::format($type, $row['value'])]));
        }
        $sender->sendMessage($messages->get('leaderboard_footer'));
    }

    /** @priority MONITOR */
    public function onJoin(PlayerJoinEvent $event) : void{
        if($this->core->isReady()){$this->rememberSkin($event->getPlayer(), $event->getPlayer()->getSkin());}
    }

    /** @priority MONITOR */
    public function onSkin(PlayerChangeSkinEvent $event) : void{
        if(!$event->isCancelled() && $this->core->isReady()){$this->rememberSkin($event->getPlayer(), $event->getNewSkin());}
    }

    private function rememberSkin(Player $player, Skin $skin) : void{
        $uuid = FactionManager::uuid($player);
        $record = TopSkin::encode($skin);
        if(($this->skins[$uuid] ?? null) === $record){return;}
        $this->skins[$uuid] = $record;
        $this->storage->replace('top-skins', $this->skins);
        $this->storage->flush();
    }

    private function captureOnlineSkins() : void{
        foreach($this->core->getServer()->getOnlinePlayers() as $player){$this->rememberSkin($player, $player->getSkin());}
        $this->onlineCaptured = true;
    }

    private function spawn(Player $player, string $type) : void{
        $this->captureOnlineSkins();
        $at = $player->getLocation();
        $id = bin2hex(random_bytes(16));
        $record = ['type' => $type, 'world' => $at->getWorld()->getFolderName(), 'x' => $at->x, 'y' => $at->y, 'z' => $at->z,
            'yaw' => $at->yaw, 'pitch' => $at->pitch, 'skin' => TopSkin::encode($player->getSkin())];
        $next = $this->records;
        $next[$id] = $record;
        $this->busy = true;
        $this->storage->replace('top-npcs', $next);
        $this->storage->afterCommit(function() use($player, $next) : void{
            $this->records = $next; $this->busy = false; $this->refreshAt = 0;
            if($this->stopped){return;}
            $this->tick();
            if($player->isConnected()){$player->sendMessage($this->core->getMessages()->get('tops_spawned'));}
        });
    }

    private function removeWorld(Player $player) : void{
        $world = $player->getWorld()->getFolderName();
        $next = array_filter($this->records, static fn(array $r) : bool => $r['world'] !== $world);
        $this->busy = true;
        $this->storage->replace('top-npcs', $next);
        $this->storage->afterCommit(function() use($player, $next) : void{
            $this->records = $next; $this->busy = false;
            if($this->stopped){return;}
            foreach(array_keys($this->entities) as $id){if(!isset($next[$id])){$this->removeEntity($id);}}
            if($player->isConnected()){$player->sendMessage($this->core->getMessages()->get('tops_removed'));}
        });
    }

    public function tick() : void{
        if($this->stopped || !$this->core->isReady()){return;}
        if($this->rankings === [] || $this->core->getServer()->getTick() >= $this->refreshAt){$this->refreshRankings();}
        if($this->records === []){return;}
        if(!$this->onlineCaptured){$this->captureOnlineSkins();}
        foreach($this->records as $id => $record){
            $world = $this->core->getServer()->getWorldManager()->getWorldByName($record['world']);
            $cx = ((int) floor($record['x'])) >> 4;
            $cz = ((int) floor($record['z'])) >> 4;
            $interested = false;
            if($world !== null){
                foreach($this->core->getServer()->getOnlinePlayers() as $viewer){
                    if($viewer->isConnected() && $viewer->getWorld() === $world && $viewer->hasReceivedChunk($cx, $cz)){$interested = true; break;}
                }
            }
            if(!$interested || $world === null || !$world->isLoaded() || !$world->isChunkLoaded($cx, $cz)){
                $this->removeEntity($id);
                continue;
            }
            $winner = $this->rankings[$record['type']][0] ?? null;
            $skinRecord = $winner === null ? $record['skin'] : ($this->skins[$winner['skinUuid']] ?? $record['skin']);
            $npc = $this->entities[$id] ?? null;
            if($npc === null || $npc->isClosed()){
                $this->removeEntity($id);
                $skin = TopSkin::decode($skinRecord) ?? TopSkin::decode($record['skin']);
                if($skin === null){continue;}
                $npc = new TopNpc(new Location($record['x'], $record['y'], $record['z'], $world, $record['yaw'], $record['pitch']), $skin,
                    function(Player $player) use($id, $record) : void{
                        $npc = $this->entities[$id] ?? null;
                        if(!$this->core->isReady() || $this->stopped || $npc === null || $npc->isClosed() || !$player->isConnected()
                            || $player->getWorld() !== $npc->getWorld() || $player->getPosition()->distanceSquared($npc->getPosition()) > 36){return;}
                        if($record['type'] === 'ftop'){$this->core->dispatchHcfCommand($player, 'f', ['top']);}
                        else{$this->show($player, $record['type']);}
                    });
                $this->entities[$id] = $npc;
                $this->shownSkins[$id] = $skinRecord;
                $npc->spawnToAll();
            }elseif(($this->shownSkins[$id] ?? null) !== $skinRecord){
                $skin = TopSkin::decode($skinRecord) ?? TopSkin::decode($record['skin']);
                if($skin !== null){$npc->setSkin($skin); $npc->sendSkin(); $this->shownSkins[$id] = $skinRecord;}
            }
            $lines = $this->lines($record['type'], $winner);
            $hologram = $this->holograms[$id] ?? null;
            if($hologram === null || $hologram->isRemoved()){
                $this->holograms[$id] = $this->core->getHologramService()->attachTo('tops:'.$id, $npc, $lines);
            }else{$hologram->setLines($lines);}
            $this->holograms[$id]->refresh();
        }
    }

    private function lines(string $type, ?array $winner) : array{
        $messages = $this->core->getMessages();
        $lines = [$messages->get('tops_title_'.$type), $messages->get('tops_name', ['name' => $winner['name'] ?? $messages->get('tops_empty')])];
        if($type === 'balance' && $winner !== null){$lines[] = $messages->get('tops_balance_value', ['balance' => LeaderboardRanking::format($type, $winner['value'])]);}
        $lines[] = $messages->get('tops_hint_'.$type);
        return $lines;
    }

    private function removeEntity(string $id) : void{
        if(isset($this->holograms[$id])){$this->holograms[$id]->remove();}
        if(isset($this->entities[$id]) && !$this->entities[$id]->isClosed()){$this->entities[$id]->close();}
        unset($this->entities[$id], $this->holograms[$id], $this->shownSkins[$id]);
    }

    public function shutdown() : void{
        $this->stopped = true;
        foreach(array_keys($this->entities) as $id){$this->removeEntity($id);}
    }
}
