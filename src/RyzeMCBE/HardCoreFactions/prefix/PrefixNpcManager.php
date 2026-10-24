<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\prefix;

use DomainException;
use pocketmine\entity\Location;
use pocketmine\entity\Skin;
use pocketmine\player\Player;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;
use RyzeMCBE\HardCoreFactions\npc\NpcEffectRegistry;
use RyzeMCBE\HardCoreFactions\npc\NpcService;
use RyzeMCBE\HardCoreFactions\storage\StateStore;

/** One persisted shop placement, rendered and cleaned up by the shared NPC service. */
final class PrefixNpcManager{
    private const NPC_ID = 'prefixes:shop';
    private ?array $record;
    private bool $busy = false;
    private bool $stopped = false;

    public function __construct(private HardCoreFactions $core, private StateStore $store){
        $this->record = $store->collection('prefix-npc')['npc'] ?? null;
    }

    public function execute(Player $player, array $args) : void{
        try{
            if(!$player->hasPermission('hardcorefactions.prefix.npc.admin') && !$this->core->getServer()->isOp($player->getName())){
                throw new DomainException('command_no_permission');
            }
            if($this->stopped || !$this->core->isReady() || !$player->isConnected()){return;}
            $action = strtolower($args[0] ?? ''); $value = $args[1] ?? null;
            if($action === 'list' && count($args) <= 2){
                if($value !== null && !in_array($value, ['emotes', 'particles'], true)){throw new DomainException('prefix_usage');}
                $this->listEffects($player, $value); return;
            }
            if($this->busy){throw new DomainException('prefix_npc_busy');}
            if(in_array($action, ['setemote', 'setparticle'], true) && count($args) <= 2){
                $kind = $action === 'setemote' ? 'emote' : 'particle';
                if($value === null){$this->listEffects($player, $kind === 'emote' ? 'emotes' : 'particles'); return;}
                $value = NpcEffectRegistry::normalize($value);
                if(!($kind === 'emote' ? NpcEffectRegistry::isEmote($value) : NpcEffectRegistry::isParticle($value))){throw new DomainException('prefix_npc_invalid_effect');}
                if($this->record === null){throw new DomainException('prefix_npc_missing');}
                $this->persist($player, array_replace($this->record, [$kind => $value]), 'prefix_npc_effect_saved'); return;
            }
            if(count($args) !== 1 || !in_array($action, ['spawn', 'despawn', 'tp', 'teleport'], true)){throw new DomainException('prefix_usage');}
            if($action === 'spawn' && $this->record !== null){throw new DomainException('prefix_npc_exists');}
            if($action !== 'spawn' && $this->record === null){throw new DomainException('prefix_npc_missing');}
            $next = $action === 'despawn' ? null : ($this->record ?? []);
            if($next !== null){
                $at = $player->getLocation();
                $next = array_replace($next, ['world' => $at->getWorld()->getFolderName(), 'x' => $at->x, 'y' => $at->y, 'z' => $at->z, 'yaw' => $at->yaw, 'pitch' => $at->pitch]);
                if($action === 'spawn'){
                    $skin = $player->getSkin();
                    $next['skin'] = ['id' => $skin->getSkinId(), 'data' => base64_encode($skin->getSkinData()), 'cape' => base64_encode($skin->getCapeData()),
                        'geometry' => $skin->getGeometryName(), 'geometryData' => base64_encode($skin->getGeometryData())];
                    $next['emote'] = $next['particle'] = NpcEffectRegistry::NONE;
                }
            }
            $this->persist($player, $next, $action === 'despawn' ? 'prefix_npc_removed' : ($action === 'spawn' ? 'prefix_npc_created' : 'prefix_npc_moved'), true);
        }catch(DomainException $e){$this->message($player, $e->getMessage());}
    }

    private function persist(Player $player, ?array $next, string $message, bool $replaceEntity = false) : void{
        $this->busy = true;
        $this->store->replace('prefix-npc', $next === null ? [] : ['npc' => $next]);
        $this->store->afterCommit(function() use ($player, $next, $message, $replaceEntity) : void{
            $this->record = $next; $this->busy = false;
            if($this->stopped || !$this->core->isReady()){return;}
            // Apply placement only after SQL confirms it, including moves and removal.
            if($replaceEntity){$this->core->getNpcService()->remove(self::NPC_ID);}
            else{$this->core->getNpcService()->setEffects(self::NPC_ID, $next ?? []);}
            $this->tick();
            if($player->isConnected()){$this->message($player, $message);}
        });
    }

    private function message(Player $player, string $key, array $fields = []) : void{
        $player->sendMessage($this->core->getMessages()->get($key, $fields));
    }

    private function listEffects(Player $player, ?string $category) : void{
        foreach($category === null ? ['emotes', 'particles'] : [$category] as $kind){
            $this->message($player, 'prefix_npc_effect_list', ['category' => $kind,
                'selected' => NpcService::selectedEffect($this->record ?? [], $kind === 'emotes' ? 'emote' : 'particle')]);
            foreach(array_chunk($kind === 'emotes' ? NpcEffectRegistry::emotes() : NpcEffectRegistry::particles(), 6) as $row){
                $player->sendMessage('§7' . implode(', ', $row));
            }
        }
    }

    public function tick() : void{
        if($this->stopped || !$this->core->isReady() || $this->record === null){return;}
        $service = $this->core->getNpcService();
        if($service->get(self::NPC_ID) !== null){
            $service->setHologram(self::NPC_ID, [$this->core->getMessages()->get('prefix_npc_title')]); return;
        }
        $r = $this->record; $world = $this->core->getServer()->getWorldManager()->getWorldByName($r['world']);
        if($world === null){return;}
        $cx = (int) floor($r['x']) >> 4; $cz = (int) floor($r['z']) >> 4; $interested = false;
        foreach($this->core->getServer()->getOnlinePlayers() as $viewer){
            if($viewer->isConnected() && $viewer->getWorld() === $world && $viewer->hasReceivedChunk($cx, $cz)){$interested = true; break;}
        }
        if(!$interested || (!$world->isChunkLoaded($cx, $cz) && $world->loadChunk($cx, $cz) === null)){return;}
        $s = $r['skin'];
        $skin = new Skin($s['id'], base64_decode($s['data'], true), base64_decode($s['cape'], true), $s['geometry'], base64_decode($s['geometryData'], true));
        $service->create(self::NPC_ID, new Location($r['x'], $r['y'], $r['z'], $world, $r['yaw'], $r['pitch']), $skin,
            function(Player $player) : void{
                $npc = $this->core->getNpcService()->get(self::NPC_ID);
                if(!$this->stopped && $npc !== null && $player->getWorld() === $npc->getWorld() &&
                    $player->getPosition()->distanceSquared($npc->getPosition()) <= 36){$this->core->getPrefixManager()->open($player);}
            });
        $service->setEffects(self::NPC_ID, $r);
        $service->setHologram(self::NPC_ID, [$this->core->getMessages()->get('prefix_npc_title')]);
    }

    public function shutdown() : void{$this->stopped = true; $this->core->getNpcService()->remove(self::NPC_ID);}
}
