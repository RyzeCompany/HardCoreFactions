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
    private const PRODUCT_SLOTS = [10, 11, 12, 13, 14, 15, 16, 19, 20, 21, 22, 23, 24, 25, 28, 29, 30, 31, 32, 33, 34, 37, 38, 39, 40, 41, 42, 43];
    private array $definitions;
    private array $menu;
    private array $records;
    private array $pending = [];
    private int $revision = 0;
    private PrefixNpcManager $npc;

    public function __construct(private HardCoreFactions $core, private StateStore $store){
        $core->saveResource('prefixes.yml');
        $configuration = (new Config($core->getDataFolder() . 'prefixes.yml', Config::YAML))->getAll();
        $this->definitions = self::prepare($configuration);
        $resource = $core->getResource('prefixes.yml');
        try{$defaults = yaml_parse(stream_get_contents($resource));}finally{fclose($resource);}
        $this->menu = self::prepareMenu($configuration, $defaults);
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

    /** Merge missing presentation fields, replacing each supplied lore list as a whole. */
    public static function prepareMenu(array $config, array $defaults = []) : array{
        $menu = array_key_exists('menu', $config) ? $config['menu'] : [];
        if(!is_array($menu)){throw new DomainException('prefixes.yml: menu debe ser un mapa.');}
        $base = $defaults['menu'] ?? []; $menu += $base;
        foreach(['states', 'lore', 'confirmation'] as $section){
            if(!is_array($menu[$section] ?? null)){throw new DomainException('prefixes.yml: menu.' . $section . ' debe ser un mapa.');}
            $menu[$section] += ($base[$section] ?? []);
        }
        foreach(['store' => $menu['store'] ?? null, 'states.locked' => $menu['states']['locked'] ?? null,
            'states.unlocked' => $menu['states']['unlocked'] ?? null] as $key => $value){
            if(!is_string($value) || trim($value) === '' || strpbrk($value, "\r\n") !== false){
                throw new DomainException('prefixes.yml: menu.' . $key . ' debe ser texto de una linea.');
            }
        }
        foreach(['lore' => ['locked', 'permission-only', 'unlocked', 'equipped'], 'confirmation' => ['buy', 'equip']] as $section => $templates){
            foreach($templates as $template){
                $lines = $menu[$section][$template] ?? null; $path = 'prefixes.yml: menu.' . $section . '.' . $template;
                if(!is_array($lines) || !array_is_list($lines)){throw new DomainException($path . ' debe ser una lista de textos.');}
                foreach($lines as $line){
                    if(!is_string($line) || strpbrk($line, "\r\n") !== false){throw new DomainException($path . ' debe contener textos de una linea.');}
                }
            }
        }
        return $menu;
    }

    /** Receives the fully validated catalogue and presentation before applying either. */
    public function applyConfiguration(array $definitions, ?array $menu = null) : void{
        $this->definitions = $definitions;
        if($menu !== null){$this->menu = $menu;}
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
        if(!$this->isOperator($player) && !$player->hasPermission('hardcorefactions.prefix.use')){$this->message($player, 'command_no_permission'); return false;}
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
        return $definition !== null && ($this->isOperator($player) || $this->owns($player, $id) || $player->hasPermission($definition['permission']));
    }

    private function isOperator(Player $player) : bool{return $this->core->getServer()->isOp($player->getName());}

    /** Used only by public chat; never changes ranks, permission attachments or nametags. */
    public function chatText(Player $player) : string{
        if(!$this->core->isReady()){return '';}
        $id = $this->record($player)['selected'];
        if($id === null || !$this->canUse($player, $id)){return '';}
        return '§r' . str_replace('&', '§', $this->definitions[$id]['text']) . '§r ';
    }

    private function icon(array $definition) : Item{
        return StringToItemParser::getInstance()->parse($definition['icon'])->setCount(1)
            ->setCustomName('§r' . $this->core->getMessages()->get('prefix_item_name', ['prefix' => $definition['text']]));
    }

    private function itemLore(Player $player, string $id, ?string $confirmation = null) : array{
        $definition = $this->definitions[$id]; $accessible = $this->canUse($player, $id);
        $template = $confirmation ?? ($accessible ? ($this->record($player)['selected'] === $id ? 'equipped' : 'unlocked') :
            ($definition['price'] === null ? 'permission-only' : 'locked'));
        $fields = ['{prefix}' => $definition['text'], '{price}' => (string) ($definition['price'] ?? ''),
            '{status}' => $this->menu['states'][$accessible ? 'unlocked' : 'locked'], '{store}' => $this->menu['store']];
        return array_map(static fn(string $line) : string => '§r' . str_replace('&', '§', strtr($line, $fields)),
            $this->menu[$confirmation === null ? 'lore' : 'confirmation'][$template]);
    }

    private function frame() : array{
        $black = StringToItemParser::getInstance()->parse('black_stained_glass_pane')->setCustomName(' ');
        $purple = StringToItemParser::getInstance()->parse('magenta_stained_glass_pane')->setCustomName(' ');
        $icons = [];
        for($slot = 0; $slot < 54; ++$slot){
            if($slot < 9 || $slot > 44 || $slot % 9 === 0 || $slot % 9 === 8){
                $icons[$slot] = clone (in_array($slot, [0, 4, 8, 45, 53], true) ? $purple : $black);
            }
        }
        return $icons;
    }

    public function open(Player $player, int $page = 0) : void{
        if(!$this->available($player)){return;}
        $entries = array_filter($this->definitions, static fn(array $definition) : bool => $definition['enabled']);
        $ids = array_keys($entries); $size = count(self::PRODUCT_SLOTS); $pages = max(1, (int) ceil(count($ids) / $size));
        $page = max(0, min($page, $pages - 1)); $icons = $this->frame(); $revision = $this->revision;
        $icons[4] = VanillaItems::NAME_TAG()->setCustomName($this->core->getMessages()->get('prefix_menu_header'))
            ->setLore([$this->core->getMessages()->get('prefix_menu_hint')]);
        foreach(array_slice($ids, $page * $size, $size) as $index => $id){
            $icons[self::PRODUCT_SLOTS[$index]] = $this->icon($entries[$id])->setLore($this->itemLore($player, $id));
        }
        if($ids === []){$icons[22] = VanillaItems::PAPER()->setCustomName($this->core->getMessages()->get('prefix_empty'));}
        if($page > 0){$icons[45] = VanillaItems::ARROW()->setCustomName($this->core->getMessages()->get('prefix_previous'));}
        if($page + 1 < $pages){$icons[53] = VanillaItems::ARROW()->setCustomName($this->core->getMessages()->get('prefix_next'));}
        $icons[46] = VanillaItems::GOLD_INGOT()->setCustomName($this->core->getMessages()->get('prefix_balance', [
            'balance' => $this->core->getFactionManager()->state()->balance(FactionManager::uuid($player))]));
        $icons[48] = VanillaItems::PAPER()->setCustomName($this->core->getMessages()->get('prefix_remove'));
        $icons[49] = VanillaItems::PAPER()->setCustomName($this->core->getMessages()->get('prefix_close'));
        $this->core->getMenuManager()->catalogue($player, $this->core->getMessages()->get('prefix_title', ['page' => $page + 1, 'pages' => $pages]), $icons,
            function(Player $viewer, int $slot) use ($ids, $page, $pages, $size, $revision) : void{
                if(!$this->available($viewer)){return;}
                if($revision !== $this->revision){$this->message($viewer, 'prefix_catalogue_changed'); $this->open($viewer, $page); return;}
                if(($slot === 45 && $page > 0) || ($slot === 53 && $page + 1 < $pages)){$this->open($viewer, $page + ($slot === 45 ? -1 : 1)); return;}
                if($slot === 48){$this->equip($viewer, null, $revision, $page); return;}
                $index = array_search($slot, self::PRODUCT_SLOTS, true);
                if($index === false || !isset($ids[$page * $size + $index])){return;}
                $this->confirm($viewer, $ids[$page * $size + $index], $revision, $page);
            },scope:'prefix');
    }

    private function confirm(Player $player, string $id, int $revision, int $page) : void{
        if(!$this->available($player)){return;}
        $definition = $this->definition($id);
        $equip = $this->canUse($player, $id);
        if($definition === null || (!$equip && $definition['price'] === null)){$this->message($player, 'prefix_no_access'); return;}
        $icons = array_replace($this->frame(), [
            22 => $this->icon($definition)->setLore($this->itemLore($player, $id, $equip ? 'equip' : 'buy')),
            30 => StringToItemParser::getInstance()->parse('lime_dye')->setCustomName($this->core->getMessages()->get($equip ? 'prefix_confirm_equip' : 'prefix_confirm_buy', ['price' => $definition['price']])),
            32 => StringToItemParser::getInstance()->parse('red_dye')->setCustomName($this->core->getMessages()->get('prefix_confirm_cancel')),
            49 => VanillaItems::PAPER()->setCustomName($this->core->getMessages()->get('prefix_close'))
        ]);
        $this->core->getMenuManager()->catalogue($player, $this->core->getMessages()->get($equip ? 'prefix_confirm_equip_title' : 'prefix_confirm_title'), $icons,
            function(Player $buyer, int $slot) use ($id, $revision, $page, $equip) : void{
                if(!$this->available($buyer)){return;}
                if($revision !== $this->revision){$this->message($buyer, 'prefix_catalogue_changed'); $this->open($buyer, $page); return;}
                if($slot === 30){
                    // An old equip confirmation must never become a purchase, or vice versa.
                    if($this->canUse($buyer, $id) !== $equip){$this->confirm($buyer, $id, $revision, $page); return;}
                    if($equip){$this->equip($buyer, $id, $revision, $page);}
                    else{$this->buy($buyer, $id, $revision, $page);}
                }
                elseif($slot === 32){$this->open($buyer, $page);}
            },scope:'prefix');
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
