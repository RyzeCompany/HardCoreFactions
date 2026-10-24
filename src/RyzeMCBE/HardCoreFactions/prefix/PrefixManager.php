<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\prefix;

use DomainException;
use pocketmine\command\CommandSender;
use pocketmine\item\Item;
use pocketmine\item\StringToItemParser;
use pocketmine\item\VanillaItems;
use pocketmine\player\Player;
use pocketmine\utils\Config;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;
use RyzeMCBE\HardCoreFactions\faction\FactionManager;
use RyzeMCBE\HardCoreFactions\storage\StateStore;

/** Cosmetic chat tags. Paid ownership and the current selection are acknowledged only after COMMIT. */
final class PrefixManager{
    private array $definitions;
    private array $records;
    private array $pending = [];
    private int $revision = 0;
    private PrefixNpcManager $npc;

    public function __construct(private HardCoreFactions $core, private StateStore $store){
        $core->saveResource('prefixes.yml');
        $this->definitions = self::prepare((new Config($core->getDataFolder() . 'prefixes.yml', Config::YAML))->getAll());
        $this->records = $store->collection('prefixes');
        $this->npc = new PrefixNpcManager($core, $store);
        foreach($this->records as $uuid => $record){
            if(!is_string($uuid) || !is_array($record) || !is_array($record['owned'] ?? null) ||
                !array_is_list($record['owned']) || !array_key_exists('selected', $record) ||
                ($record['selected'] !== null && !is_string($record['selected']))){
                throw new DomainException('Registro de prefijos invalido.');
            }
            foreach($record['owned'] as $id){if(!is_string($id)){throw new DomainException('Compra de prefijo invalida.');}}
        }
    }

    public static function prepare(array $config) : array{
        $definitions = $config['prefixes'] ?? [];
        if(!is_array($definitions)){throw new DomainException('prefixes.yml: prefixes debe ser un mapa.');}
        $result = [];
        foreach($definitions as $id => $entry){
            if(!is_string($id) || preg_match('/^[a-z0-9][a-z0-9_-]*$/D', $id) !== 1 || !is_array($entry)){
                throw new DomainException('prefixes.yml: identificador de prefijo invalido.');
            }
            $entry += ['enabled' => true, 'icon' => 'paper', 'price' => null, 'permission' => 'hardcorefactions.prefix.' . $id];
            if(!is_bool($entry['enabled']) || !is_string($entry['text'] ?? null) || trim($entry['text']) === '' ||
                strpbrk($entry['text'], "\r\n") !== false || !is_string($entry['icon']) ||
                ($entry['price'] !== null && (!is_int($entry['price']) || $entry['price'] <= 0)) ||
                !is_string($entry['permission']) || preg_match('/^[a-z0-9_.-]+$/D', $entry['permission']) !== 1){
                throw new DomainException('prefixes.yml: definicion invalida en ' . $id . '.');
            }
            $item = StringToItemParser::getInstance()->parse($entry['icon']);
            if($item === null || $item->isNull()){throw new DomainException('prefixes.yml: icono invalido en ' . $id . '.');}
            $entry['text'] = str_replace('&', '§', $entry['text']);
            $result[$id] = $entry;
        }
        return $result;
    }

    /** Receives the fully validated catalogue, before any running settings are changed. */
    public function applyConfiguration(array $definitions) : void{
        $this->definitions = $definitions;
        ++$this->revision;
    }

    public function execute(CommandSender $sender, array $args) : bool{
        if(!$sender instanceof Player){$this->message($sender, 'command_requires_player'); return true;}
        if(($args[0] ?? '') === 'npc'){$this->npc->execute($sender, array_slice($args, 1)); return true;}
        if($args !== []){$this->message($sender, 'prefix_usage'); return true;}
        $this->open($sender);
        return true;
    }

    private function message(CommandSender $sender, string $key, array $fields = []) : void{
        $sender->sendMessage($this->core->getMessages()->get($key, $fields));
    }

    public function tick() : void{$this->npc->tick();}
    public function shutdown() : void{$this->npc->shutdown();}

    private function available(Player $player) : bool{
        if(!$player->hasPermission('hardcorefactions.prefix.use')){$this->message($player, 'command_no_permission'); return false;}
        if(!$this->core->isReady() || !$player->isConnected() || !$player->isAlive()){return false;}
        if(isset($this->pending[FactionManager::uuid($player)]) || $this->core->staffPending($player) ||
            $this->core->getLoggerManager()->isPending($player) || $this->core->getDeliveryManager()->pending($player)){
            $this->message($player, 'prefix_pending'); return false;
        }
        return true;
    }

    private function definition(string $id) : ?array{
        $definition = $this->definitions[$id] ?? null;
        return $definition !== null && $definition['enabled'] ? $definition : null;
    }

    private function record(Player $player) : array{
        return $this->records[FactionManager::uuid($player)] ?? ['owned' => [], 'selected' => null];
    }

    public function owns(Player $player, string $id) : bool{
        return in_array($id, $this->record($player)['owned'], true);
    }

    public function canUse(Player $player, string $id) : bool{
        $definition = $this->definition($id);
        return $definition !== null && ($this->owns($player, $id) || $player->hasPermission($definition['permission']));
    }

    /** Used only by public chat; never changes ranks, permission attachments or nametags. */
    public function chatText(Player $player) : string{
        if(!$this->core->isReady()){return '';}
        $id = $this->record($player)['selected'];
        if($id === null || !$this->canUse($player, $id)){return '';}
        return '§r' . str_replace('&', '§', $this->definitions[$id]['text']) . '§r ';
    }

    private function icon(array $definition) : Item{
        return StringToItemParser::getInstance()->parse($definition['icon'])->setCount(1)
            ->setCustomName($this->core->getMessages()->get('prefix_item_name', ['prefix' => $definition['text']]));
    }

    public function open(Player $player, int $page = 0) : void{
        if(!$this->available($player)){return;}
        $entries = array_filter($this->definitions, static fn(array $definition) : bool => $definition['enabled']);
        $ids = array_keys($entries); $pages = max(1, (int) ceil(count($ids) / 45));
        $page = max(0, min($page, $pages - 1)); $icons = []; $revision = $this->revision;
        foreach(array_slice($ids, $page * 45, 45) as $slot => $id){
            $definition = $entries[$id]; $accessible = $this->canUse($player, $id);
            $state = $accessible ? ($this->record($player)['selected'] === $id ? 'prefix_state_selected' :
                ($this->owns($player, $id) ? 'prefix_state_owned' : 'prefix_state_permission')) :
                ($definition['price'] === null ? 'prefix_state_locked' : 'prefix_state_buy');
            $lore = [$this->core->getMessages()->get('prefix_item_preview', ['prefix' => $definition['text']])];
            if(!$accessible){$lore[] = $this->core->getMessages()->get($definition['price'] === null ? 'prefix_permission_only' : 'prefix_item_price', ['price' => $definition['price']]);}
            $lore[] = $this->core->getMessages()->get($state);
            $icons[$slot] = $this->icon($definition)->setLore($lore);
        }
        if($ids === []){$icons[22] = VanillaItems::PAPER()->setCustomName($this->core->getMessages()->get('prefix_empty'));}
        if($page > 0){$icons[45] = VanillaItems::ARROW()->setCustomName($this->core->getMessages()->get('prefix_previous'));}
        if($page + 1 < $pages){$icons[53] = VanillaItems::ARROW()->setCustomName($this->core->getMessages()->get('prefix_next'));}
        $icons[46] = VanillaItems::PAPER()->setCustomName($this->core->getMessages()->get('prefix_balance', [
            'balance' => $this->core->getFactionManager()->state()->balance(FactionManager::uuid($player))]));
        $icons[48] = VanillaItems::PAPER()->setCustomName($this->core->getMessages()->get('prefix_remove'));
        $icons[49] = VanillaItems::PAPER()->setCustomName($this->core->getMessages()->get('prefix_close'));
        $this->core->getMenuManager()->catalogue($player, $this->core->getMessages()->get('prefix_title', ['page' => $page + 1, 'pages' => $pages]), $icons,
            function(Player $viewer, int $slot) use ($ids, $page, $revision) : void{
                if(!$this->available($viewer)){return;}
                if($revision !== $this->revision){$this->message($viewer, 'prefix_catalogue_changed'); $this->open($viewer, $page); return;}
                if($slot === 45 || $slot === 53){$this->open($viewer, $page + ($slot === 45 ? -1 : 1)); return;}
                if($slot === 48){$this->equip($viewer, null, $revision, $page); return;}
                if($slot < 0 || $slot >= 45 || !isset($ids[$page * 45 + $slot])){return;}
                $id = $ids[$page * 45 + $slot];
                if($this->canUse($viewer, $id)){$this->equip($viewer, $id, $revision, $page);}
                elseif($this->definition($id)['price'] !== null){$this->confirm($viewer, $id, $revision, $page);}
                else{$this->message($viewer, 'prefix_no_access');}
            });
    }

    private function confirm(Player $player, string $id, int $revision, int $page) : void{
        $definition = $this->definition($id);
        if($definition === null || $definition['price'] === null){return;}
        $icons = [
            22 => $this->icon($definition)->setLore([$this->core->getMessages()->get('prefix_item_price', ['price' => $definition['price']])]),
            30 => VanillaItems::EMERALD()->setCustomName($this->core->getMessages()->get('prefix_confirm_buy', ['price' => $definition['price']])),
            32 => VanillaItems::ARROW()->setCustomName($this->core->getMessages()->get('prefix_back')),
            49 => VanillaItems::PAPER()->setCustomName($this->core->getMessages()->get('prefix_close'))
        ];
        $this->core->getMenuManager()->catalogue($player, $this->core->getMessages()->get('prefix_confirm_title'), $icons,
            function(Player $buyer, int $slot) use ($id, $revision, $page) : void{
                if($slot === 30){$this->buy($buyer, $id, $revision, $page);}
                elseif($slot === 32){$this->open($buyer, $page);}
            });
    }

    public function buy(Player $player, string $id, int $revision, int $page = 0) : void{
        if(!$this->available($player)){return;}
        if($revision !== $this->revision){$this->message($player, 'prefix_catalogue_changed'); return;}
        $definition = $this->definition($id);
        if($definition === null){$this->message($player, 'prefix_no_access'); return;}
        if($this->canUse($player, $id)){$this->message($player, 'prefix_already_available'); $this->open($player, $page); return;}
        if($definition['price'] === null){$this->message($player, 'prefix_no_access'); return;}
        try{
            $uuid = FactionManager::uuid($player);
            $this->core->getFactionManager()->state()->adjustBalance($uuid, -$definition['price']);
            // Do not enqueue the debit until the purchased ownership is staged too.
            $this->core->getFactionManager()->flush(false);
            $next = $this->record($player); $next['owned'][] = $id;
            $this->persist($player, $next, 'prefix_bought', ['prefix' => $definition['text'], 'price' => $definition['price']], $page);
        }catch(DomainException $e){$this->message($player, $e->getMessage());}
    }

    public function equip(Player $player, ?string $id, int $revision, int $page = 0) : void{
        if(!$this->available($player)){return;}
        if($revision !== $this->revision){$this->message($player, 'prefix_catalogue_changed'); return;}
        if($id !== null && !$this->canUse($player, $id)){$this->message($player, 'prefix_no_access'); return;}
        $next = $this->record($player);
        if($next['selected'] === $id){return;}
        $next['selected'] = $id;
        $this->persist($player, $next, $id === null ? 'prefix_removed' : 'prefix_equipped',
            $id === null ? [] : ['prefix' => $this->definitions[$id]['text']], $page);
    }

    private function persist(Player $player, array $next, string $message, array $fields, int $page) : void{
        $uuid = FactionManager::uuid($player); $window = $player->getCurrentWindow();
        $this->pending[$uuid] = true;
        $records = $this->store->collection('prefixes'); $records[$uuid] = $next;
        $this->store->replace('prefixes', $records);
        $this->store->afterCommit(function() use ($player, $uuid, $next, $message, $fields, $page, $window) : void{
            $this->records[$uuid] = $next; unset($this->pending[$uuid]);
            if(!$this->core->isReady() || !$player->isConnected()){return;}
            if($message === 'prefix_equipped' && !$this->canUse($player, $next['selected'])){$this->message($player, 'prefix_no_access');}
            else{$this->message($player, $message, $fields);}
            // A delayed SQL result must not reopen a closed or replaced menu.
            if($window !== null && $player->getCurrentWindow() === $window){$this->open($player, $page);}
        });
    }
}
