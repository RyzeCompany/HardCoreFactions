<?php
declare(strict_types=1);
namespace RyzeMCBE\HardCoreFactions\item;

use DomainException;
use pocketmine\command\CommandSender;
use pocketmine\entity\Location;
use pocketmine\entity\Skin;
use pocketmine\event\Listener;
use pocketmine\event\player\PlayerQuitEvent;
use pocketmine\player\Player;
use pocketmine\utils\Config;
use pocketmine\item\VanillaItems;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;
use RyzeMCBE\HardCoreFactions\faction\FactionManager;
use RyzeMCBE\HardCoreFactions\npc\NpcEffectRegistry;
use RyzeMCBE\HardCoreFactions\npc\NpcService;
use RyzeMCBE\HardCoreFactions\storage\StateStore;

final class EnchantmentShopManager implements Listener{
    private const NPC_ID = 'enchants:shop';
    private array $prices;
    private ?array $record;
    private int $revision = 0;
    private bool $busy = false;
    private bool $stopped = false;
    private array $opened = [];

    public function __construct(private HardCoreFactions $core, private StateStore $store){
        $config = new Config($core->getDataFolder().'enchants.yml', Config::YAML);
        if($config->get('shop') === null){
            $config->set('shop', ['prices' => array_fill_keys(EnchantmentBook::keys(), null)]);
            if(!$config->save()){throw new \RuntimeException('No se pudo guardar la configuracion de la tienda de enchants.');}
        }
        $this->prices = self::prepare($config->getAll());
        $this->record = $store->collection('enchant-shop-npc')['npc'] ?? null;
    }

    /** Missing/null prices are deliberately unavailable until the owner sets a price. */
    public static function prepare(array $config) : array{
        $shop = $config['shop'] ?? [];
        if(!is_array($shop) || !is_array($prices = $shop['prices'] ?? [])){throw new DomainException('enchants.yml: shop.prices debe ser un mapa.');}
        foreach($prices as $key => $price){
            if(!in_array($key, EnchantmentBook::keys(), true) || ($price !== null && (!is_int($price) || $price < 1))){
                throw new DomainException('enchants.yml: precio invalido para '.$key.'. Usa un entero positivo o null.');
            }
        }
        return $prices;
    }

    public function applyConfiguration(array $prices) : void{$this->prices = self::prepare(['shop' => ['prices' => $prices]]); ++$this->revision;}
    private function message(CommandSender $p, string $key, array $fields = []) : void{$p->sendMessage($this->core->getMessages()->get($key, $fields));}
    private function available(Player $p) : bool{
        return !$this->stopped && $this->core->isReady() && $p->isConnected() && $p->isAlive() && !$p->isSpectator() &&
            !$this->core->isStaff($p) && !$this->core->staffPending($p) && $p->hasPermission('hardcorefactions.ceshop') &&
            !$this->core->getDeliveryManager()->pending($p) && !$this->core->getLoggerManager()->isPending($p);
    }

    public function execute(CommandSender $sender, array $args) : bool{
        try{
            if(!$sender instanceof Player){throw new DomainException('command_requires_player');}
            if($args === []){$this->open($sender); return true;}
            if(!$sender->hasPermission('hardcorefactions.ceshop.admin') && !$this->core->getServer()->isOp($sender->getName())){throw new DomainException('command_no_permission');}
            if(($args[0] ?? '') !== 'npc'){throw new DomainException('ce_shop_usage');}
            $action = strtolower($args[1] ?? ''); $value = $args[2] ?? null;
            if($action === 'list' && count($args) <= 3){
                if($value !== null && !in_array($value, ['emotes', 'particles'], true)){throw new DomainException('ce_shop_usage');}
                $this->listEffects($sender, $value); return true;
            }
            if($this->busy){throw new DomainException('ce_npc_busy');}
            if(in_array($action, ['setemote', 'setparticle'], true) && count($args) <= 3){
                $kind = $action === 'setemote' ? 'emote' : 'particle';
                if($value === null){$this->listEffects($sender, $kind === 'emote' ? 'emotes' : 'particles'); return true;}
                $value = NpcEffectRegistry::normalize($value);
                if(!($kind === 'emote' ? NpcEffectRegistry::isEmote($value) : NpcEffectRegistry::isParticle($value))){throw new DomainException('ce_npc_invalid_effect');}
                if($this->record === null){throw new DomainException('ce_npc_missing');}
                $this->persist($sender, array_replace($this->record, [$kind => $value]), 'ce_npc_effect_saved'); return true;
            }
            if(count($args) !== 2 || !in_array($action, ['spawn', 'despawn', 'tp', 'teleport'], true)){throw new DomainException('ce_shop_usage');}
            if($action === 'spawn' && $this->record !== null){throw new DomainException('ce_npc_exists');}
            if($action !== 'spawn' && $this->record === null){throw new DomainException('ce_npc_missing');}
            $next = $action === 'despawn' ? null : ($this->record ?? []);
            if($next !== null){
                $at = $sender->getLocation();
                $npc = $this->core->getNpcService()->get(self::NPC_ID);
                if($action !== 'spawn' && $npc !== null){
                    if(!$npc->teleport($at)){throw new DomainException('ce_npc_teleport_cancelled');}
                    $at = $npc->getLocation();
                }
                $next = array_replace($next, ['world' => $at->getWorld()->getFolderName(), 'x' => $at->x, 'y' => $at->y, 'z' => $at->z, 'yaw' => $at->yaw, 'pitch' => $at->pitch]);
                if($action === 'spawn'){
                    $skin = $sender->getSkin();
                    $next['skin'] = ['id' => $skin->getSkinId(), 'data' => base64_encode($skin->getSkinData()), 'cape' => base64_encode($skin->getCapeData()),
                        'geometry' => $skin->getGeometryName(), 'geometryData' => base64_encode($skin->getGeometryData())];
                    $next['emote'] = $next['particle'] = NpcEffectRegistry::NONE;
                }
            }
            $this->persist($sender, $next, $action === 'despawn' ? 'ce_npc_removed' : ($action === 'spawn' ? 'ce_npc_created' : 'ce_npc_moved'));
        }catch(DomainException $e){$this->message($sender, $e->getMessage());}
        return true;
    }

    private function persist(Player $p, ?array $next, string $message) : void{
        if($this->busy){throw new DomainException('ce_npc_busy');}
        $this->busy = true; $this->store->replace('enchant-shop-npc', $next === null ? [] : ['npc' => $next]);
        $this->store->afterCommit(function() use ($p, $next, $message) : void{
            $this->record = $next; $this->busy = false;
            if($this->stopped){return;}
            $npc = $this->core->getNpcService()->get(self::NPC_ID);
            if($next === null){$this->core->getNpcService()->remove(self::NPC_ID);}
            elseif($npc !== null){$this->core->getNpcService()->setEffects(self::NPC_ID, $next);}
            $this->tick();
            if($p->isConnected()){$this->message($p, $message);}
        });
    }

    private function listEffects(Player $p, ?string $category) : void{
        foreach($category === null ? ['emotes', 'particles'] : [$category] as $kind){
            $values = $kind === 'emotes' ? NpcEffectRegistry::emotes() : NpcEffectRegistry::particles();
            $selected = NpcService::selectedEffect($this->record ?? [], $kind === 'emotes' ? 'emote' : 'particle');
            $this->message($p, 'ce_npc_effect_list', ['category' => $kind, 'selected' => $selected]);
            foreach(array_chunk($values, 6) as $row){$p->sendMessage('§7'.implode(', ', $row));}
        }
    }

    public function open(Player $p) : void{
        if(!$p->hasPermission('hardcorefactions.ceshop')){$this->message($p, 'command_no_permission'); return;}
        if(!$this->available($p)){return;}
        $now = $this->core->getServer()->getTick(); $uuid = FactionManager::uuid($p);
        if(($this->opened[$uuid] ?? -20) > $now - 10){return;}
        $this->opened[$uuid] = $now; $icons = []; $keys = EnchantmentBook::keys(); $revision = $this->revision;
        foreach($keys as $slot => $key){
            $book = EnchantmentBook::create($key); $price = $this->prices[$key] ?? null;
            $book->setLore(array_merge($book->getLore(), [$price === null ?
                $this->core->getMessages()->get('ce_shop_no_price') : $this->core->getMessages()->get('ce_shop_price', ['price' => $price])]));
            $icons[10 + intdiv($slot, 7) * 9 + $slot % 7] = $book;
        }
        $icons[45] = VanillaItems::PAPER()->setCustomName($this->core->getMessages()->get('ce_shop_balance', ['balance' => $this->core->getFactionManager()->state()->balance($uuid)]));
        $icons[49] = VanillaItems::PAPER()->setCustomName($this->core->getMessages()->get('ce_shop_close'));
        $this->core->getMenuManager()->catalogue($p, $this->core->getMessages()->get('ce_shop_title'), $icons,
            function(Player $buyer, int $slot) use ($revision, $keys) : void{
                $row = intdiv($slot, 9) - 1; $col = $slot % 9 - 1;
                if($row < 0 || $row > 1 || $col < 0 || $col > 6){return;}
                if(isset($keys[$index = $row * 7 + $col])){$this->buy($buyer, $keys[$index], $revision);}
            });
    }

    public function buy(Player $p, string $key, int $revision) : void{
        if(!$this->available($p) || $revision !== $this->revision || !in_array($key, EnchantmentBook::keys(), true)){return;}
        try{
            $price = $this->prices[$key] ?? null;
            if($price === null){throw new DomainException('ce_shop_no_price');}
            $book = EnchantmentBook::create($key, 1);
            if(!$p->getInventory()->canAddItem($book)){throw new DomainException('shop_inventory_is_full');}
            $uuid = FactionManager::uuid($p);
            $this->core->getFactionManager()->state()->adjustBalance($uuid, -$price);
            $this->core->getFactionManager()->flush(false);
            $this->core->getDeliveryManager()->queue($uuid, [$book], messages: [
                $this->core->getMessages()->get('ce_shop_bought', ['enchant' => EnchantmentBook::type($key)->getName(), 'price' => $price])]);
        }catch(DomainException $e){$this->message($p, $e->getMessage());}
    }

    public function tick() : void{
        if($this->stopped || !$this->core->isReady() || $this->record === null){return;}
        $service = $this->core->getNpcService();
        if($service->get(self::NPC_ID) !== null){return;}
        $r = $this->record; $world = $this->core->getServer()->getWorldManager()->getWorldByName($r['world']);
        if($world === null){return;}
        $cx = (int) floor($r['x']) >> 4; $cz = (int) floor($r['z']) >> 4;
        $interested = false;
        foreach($this->core->getServer()->getOnlinePlayers() as $viewer){
            if($viewer->isConnected() && $viewer->getWorld() === $world && $viewer->hasReceivedChunk($cx, $cz)){$interested = true; break;}
        }
        if(!$interested || (!$world->isChunkLoaded($cx, $cz) && $world->loadChunk($cx, $cz) === null)){return;}
        $s = $r['skin']; $skin = new Skin($s['id'], base64_decode($s['data'], true), base64_decode($s['cape'], true), $s['geometry'], base64_decode($s['geometryData'], true));
        $service->create(self::NPC_ID, new Location($r['x'], $r['y'], $r['z'], $world, $r['yaw'], $r['pitch']), $skin,
            function(Player $p) : void{
                $npc = $this->core->getNpcService()->get(self::NPC_ID);
                if($npc !== null && $p->getWorld() === $npc->getWorld() && $p->getPosition()->distanceSquared($npc->getPosition()) <= 36){$this->open($p);}
            });
        $service->setEffects(self::NPC_ID, $r);
        $service->setHologram(self::NPC_ID, [$this->core->getMessages()->get('ce_shop_title')]);
    }

    public function onQuit(PlayerQuitEvent $event) : void{unset($this->opened[FactionManager::uuid($event->getPlayer())]);}
    public function shutdown() : void{$this->stopped = true; $this->core->getNpcService()->remove(self::NPC_ID);}
}
