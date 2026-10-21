<?php

declare(strict_types=1);

namespace RyzeMCBE\HardCoreFactions\crate;

use DomainException;
use pocketmine\command\CommandSender;
use pocketmine\item\Item;
use pocketmine\item\LegacyStringToItemParser;
use pocketmine\item\StringToItemParser;
use pocketmine\item\enchantment\EnchantmentInstance;
use pocketmine\item\enchantment\VanillaEnchantments;
use pocketmine\player\Player;
use pocketmine\utils\Config;
use pocketmine\world\particle\FloatingTextParticle;
use pocketmine\world\Position;
use RyzeMCBE\HardCoreFactions\faction\FactionManager;
use RyzeMCBE\HardCoreFactions\HardCoreFactions;
use RyzeMCBE\HardCoreFactions\item\ItemCodec;
use RyzeMCBE\HardCoreFactions\storage\StateStore;
use RyzeMCBE\HardCoreFactions\ui\FormDialog;

final class CrateManager{
    private array $crates;
    private array $placing = [];
    /** Particles keep their IDs for each crate and player session until quit. */
    private array $views = [];
    private array $settings;
    public function applyConfiguration(array $settings) : void{$this->shutdown(); $this->settings=$settings;}
    public function __construct(private HardCoreFactions $core, private StateStore $storage){
        $this->crates = $storage->collection("crates");
        $core->saveResource("crates.yml");
        $this->settings = (new Config($core->getDataFolder() . "crates.yml", Config::YAML))->getAll();
    }
    public function exists(string $name) : bool{return isset($this->crates[strtolower($name)]);}
    private function admin(Player $p) : bool{return $this->core->getServer()->isOp($p->getName());}
    private function save() : void{$this->storage->replace("crates", $this->crates); $this->storage->flush();}
    public function at(Position $p) : ?string{
        foreach($this->crates as $id => $crate){
            $r = $crate["position"] ?? null;
            if($r !== null && $r["world"] === $p->getWorld()->getFolderName() && $r["x"] === $p->getFloorX() &&
                $r["y"] === $p->getFloorY() && $r["z"] === $p->getFloorZ()){return $id;}
        }
        return null;
    }
    private function parseItem(string $input) : Item{
        try{$item = StringToItemParser::getInstance()->parse($input) ?? LegacyStringToItemParser::getInstance()->parse($input);}
        catch(\Throwable){throw new DomainException("Key Id invalido.");}
        if($item->isNull()){throw new DomainException("Key Id invalido.");}
        return $item;
    }

    public function key(string $name, int $amount = 1, string $spawned = "Console") : Item{
        $id = strtolower($name); $r = $this->crates[$id] ?? null;
        if($r === null){throw new DomainException("The crate does not exist!");}
        $item = ItemCodec::decode($r["key"])->setCount($amount)->setCustomName(str_replace("&", "§", $r["keyFormat"]));
        $item->setNamedTag($item->getNamedTag()->setString("HCF_Crate", $id));
        $item->setLore([strtr((string) ($this->settings["key-lore"] ?? ""), ["&" => "§", "{spawned}" => $spawned, "{line}" => "\n"])]);
        $item->addEnchantment(new EnchantmentInstance(VanillaEnchantments::PROTECTION(), 1));
        return $item;
    }
    public function giveKey(Player $player, string $name, int $amount, string $spawned = "Console") : void{
        if($amount < 1 || $amount > 2304){throw new DomainException("La cantidad de llaves debe estar entre 1 y 2304.");}
        $items = [];
        for($left = $amount; $left > 0; $left -= 64){$items[] = $this->key($name, min(64, $left), $spawned);}
        $this->core->getDeliveryManager()->queue(FactionManager::uuid($player), $items, messages: [
            $this->core->getMessages()->get("crate_keys_received", ["amount" => $amount, "crateName" => $this->crates[strtolower($name)]["name"]])]);
    }

    public function interact(Player $player, Position $p, Item $hand, bool $preview) : bool{
        $id = $this->at($p); if($id === null){return false;}
        if($this->core->getDeliveryManager()->pending($player) || $this->core->getLoggerManager()->isPending($player)){return true;}
        $r = $this->crates[$id];
        if($preview){$this->core->getMenuManager()->show($player, str_replace("&", "§", $r["format"]), ItemCodec::decodeAll($r["items"])); return true;}
        if($hand->getNamedTag()->getString("HCF_Crate", "") !== $id){
            $player->sendMessage($this->core->getMessages()->get("crate_no_key", ["crateName" => str_replace("&", "§", $r["format"])])); return true;
        }
        $items = array_values(ItemCodec::decodeAll($r["items"]));
        $glass = LegacyStringToItemParser::getInstance()->parse("241:0")->getTypeId();
        $items = array_values(array_filter($items, static fn(Item $item) : bool => !$item->isNull() && $item->getTypeId() !== $glass));
        if($items === []){$player->sendMessage($this->core->getMessages()->get("crate_rewards_empty")); return true;}
        $reward = [];
        for($i = 0; $i < max(1, min(27, (int) ($this->settings["rewards-per-key"] ?? 3))); ++$i){$reward[] = clone $items[random_int(0, count($items) - 1)];}
        $messages = array_map(fn(Item $item) : string => $this->core->getMessages()->get("crate_give_reward_correctly", ["itemName" => $item->getName()]), $reward);
        $this->core->getDeliveryManager()->queue(FactionManager::uuid($player), $reward, [], $id, messages: $messages);
        return true;
    }

    private function editItems(Player $player, string $id, bool $creating = false) : void{
        $version = $this->crates[$id]["version"];
        $this->core->getMenuManager()->show($player, str_replace("&", "§", $this->crates[$id]["format"]),
            ItemCodec::decodeAll($this->crates[$id]["items"]), null,
            function(Player $p, array $items) use ($id, $version, $creating) : void{
                if(!$this->admin($p) || ($this->crates[$id]["version"] ?? null) !== $version){
                    $p->sendMessage($this->core->getMessages()->get("crate_changed")); return;
                }
                $this->crates[$id]["items"] = ItemCodec::encodeAll($items); $this->crates[$id]["version"] = bin2hex(random_bytes(8));
                $this->save(); $p->sendMessage($this->core->getMessages()->get($creating ? "crate_create_correctly" : "crate_edit_items_correctly", ["crateName" => $this->crates[$id]["name"]]));
            });
    }

    public function breakBlock(Player $player, Position $p) : bool{
        $uuid = FactionManager::uuid($player); $id = $this->placing[$uuid] ?? null;
        if($id !== null){
            unset($this->placing[$uuid]);
            if(!$this->admin($player) || !isset($this->crates[$id])){return true;}
            if($this->at($p) !== null){$player->sendMessage($this->core->getMessages()->get("crate_already_placed")); return true;}
            $this->hide($id);
            $this->crates[$id]["position"] = ["world" => $p->getWorld()->getFolderName(), "x" => $p->getFloorX(), "y" => $p->getFloorY(), "z" => $p->getFloorZ()];
            $this->crates[$id]["version"] = bin2hex(random_bytes(8)); $this->save(); $this->refresh($id);
            $player->sendMessage($this->core->getMessages()->get("place_crate_correctly", ["crateName" => $this->crates[$id]["name"]])); return true;
        }
        $id = $this->at($p);
        if($id === null){return false;}
        if($this->admin($player)){
            $this->hide($id); $this->crates[$id]["position"] = null; $this->crates[$id]["version"] = bin2hex(random_bytes(8)); $this->save();
            $player->sendMessage($this->core->getMessages()->get("remove_crate_correctly", ["crateName" => $this->crates[$id]["name"]]));
        }
        return true;
    }

    public function execute(CommandSender $sender, string $command, array $args) : bool{
        try{
            if($command === "key"){return $this->keyCommand($sender, $args);}
            if(!$sender instanceof Player){throw new DomainException("Este comando requiere un jugador.");}
            if(!$this->admin($sender)){throw new DomainException("You have not permissions to use this command");}
            $sub = strtolower($args[0] ?? ""); $id = strtolower($args[1] ?? "");
            if($sub === ""){$sender->sendMessage("§6/crate list §7- See the list of crates"); return true;}
            if($sub === "create"){
                $fields = [];
                foreach([["Crate Name", ""], ["Crate Format", "&r"], ["Key Format", "&r"], ["Key Id", "0:0"]] as [$label, $hint]){
                    $fields[] = ["type" => "input", "text" => $label, "placeholder" => $hint, "default" => $hint === "&r" ? "&r" : ""];
                }
                $sender->sendForm(new FormDialog(["type" => "custom_form", "title" => "§6Crate Create", "content" => $fields],
                    function(Player $p, array $data) : void{
                        if(!$this->core->isReady() || !$this->admin($p)){return;}
                        try{
                            foreach($data as $field){if(!is_string($field) || trim($field) === ""){throw new DomainException("Completa todos los campos.");}}
                            $id = strtolower(trim($data[0]));
                            if(isset($this->crates[$id])){throw new DomainException("The crate already exists!");}
                            $key = $this->parseItem($data[3]);
                            $this->crates[$id] = ["name" => $data[0], "format" => $data[1], "keyFormat" => $data[2], "keyId" => $data[3],
                                "key" => ItemCodec::encode($key), "items" => [], "position" => null, "version" => bin2hex(random_bytes(8))];
                            $this->save(); $this->editItems($p, $id, true);
                        }catch(DomainException $e){$p->sendMessage($this->core->getMessages()->get($e->getMessage(), ["crateName" => (string) ($data[0] ?? "")]));}
                    }));
            }elseif($sub === "list"){$sender->sendMessage($this->core->getMessages()->get("crate_list", ["crates" => implode("\n§6 - ", array_column($this->crates, "name"))]));}
            else{
                if(!isset($this->crates[$id])){throw new DomainException("The crate does not exist!");}
                if($sub === "place"){$this->placing[FactionManager::uuid($sender)] = $id; $sender->sendMessage($this->core->getMessages()->get("crate_place_prompt"));}
                elseif($sub === "delete"){if(strtolower((string) ($this->core->getKothManager()->display()["name"] ?? "")) !== "" && $id === "koth"){throw new DomainException("Deten KOTH antes de eliminar su crate de premios.");} $name = $this->crates[$id]["name"]; $this->hide($id, true); unset($this->crates[$id]); $this->save(); $sender->sendMessage($this->core->getMessages()->get("crate_delete_correctly", ["crateName" => $name]));}
                elseif($sub === "items"){$this->core->getDeliveryManager()->queue(FactionManager::uuid($sender), array_values(ItemCodec::decodeAll($this->crates[$id]["items"])));}
                elseif($sub === "info"){
                    $r = $this->crates[$id];
                    $sender->sendForm(new FormDialog(["type" => "form", "title" => "§6Crate Info", "content" =>
                        "§6Crate Name: §7" . $r["name"] . "\n§6Crate Format: §7" . str_replace("&", "§", $r["format"]) .
                        "\n§6Key Format: §7" . str_replace("&", "§", $r["keyFormat"]) . "\n§6Key Id: " . $r["keyId"], "buttons" => [["text" => "§cExit"]]], static function() : void{}));
                }elseif($sub === "edit"){
                    $field = $args[2] ?? "";
                    if($field === "items"){$this->editItems($sender, $id);}
                    elseif(in_array($field, ["keyId", "keyFormat", "format"], true) && isset($args[3])){
                        $value = implode(" ", array_slice($args, 3));
                        if($field === "keyId"){$this->crates[$id]["key"] = ItemCodec::encode($this->parseItem($value));}
                        $this->hide($id); $this->crates[$id][$field] = $value; $this->crates[$id]["version"] = bin2hex(random_bytes(8));
                        $this->save(); $this->refresh($id);
                        $message = match($field){"keyId" => "crate_edit_block_correctly", "keyFormat" => "crate_edit_key_format_correctly", default => "crate_edit_format_correctly"};
                        $sender->sendMessage($this->core->getMessages()->get($message, ["crateName" => $this->crates[$id]["name"]]));
                    }else{throw new DomainException("Usage: /crate edit <crateName> <items|keyId|keyFormat|format> [value]");}
                }else{$sender->sendMessage("§e/crate list, create, place, delete, edit, info, items");}
            }
        }catch(DomainException $e){$sender->sendMessage($this->core->getMessages()->get($e->getMessage(), ["crateName" => (string) ($args[1] ?? "")]));}
        return true;
    }

    private function keyCommand(CommandSender $sender, array $args) : bool{
        if(!$sender->hasPermission("hardcorefactions.crate.admin") || ($sender instanceof Player && !$this->admin($sender))){throw new DomainException("You have not permissions to use this command");}
        if(strtolower($args[0] ?? "") !== "give"){throw new DomainException("Usage: /key give <keyName> <amount> | /key give <player|all> <keyName> <amount>");}
        if(count($args) === 3 && $sender instanceof Player){$targets = [$sender]; $name = $args[1]; $input = $args[2];}
        elseif(count($args) === 4){
            $targets = strtolower($args[1]) === "all" ? $this->core->getServer()->getOnlinePlayers() : [$this->core->getServer()->getPlayerExact($args[1])];
            $name = $args[2]; $input = $args[3];
        }else{throw new DomainException("Usage: /key give <player|all> <keyName> <amount>");}
        if(!ctype_digit($input) || strlen($input) > 4 || (int) $input < 1 || (int) $input > 2304){throw new DomainException("Cantidad de llaves invalida (1-2304).");}
        foreach($targets as $target){if($target instanceof Player){$this->giveKey($target, $name, (int) $input, $sender->getName());}}
        return true;
    }

    private function refresh(string $id) : void{
        $this->hide($id);
        foreach($this->core->getServer()->getOnlinePlayers() as $player){$this->showHologram($player, $id);}
    }
    private function canView(Player $player, string $id) : bool{
        $p = $this->crates[$id]["position"] ?? null;
        return $p !== null && $player->isConnected() && $player->getWorld()->getFolderName() === $p["world"] &&
            $player->hasReceivedChunk($p["x"] >> 4, $p["z"] >> 4);
    }
    private function showHologram(Player $player, string $id, bool $force = false) : void{
        if(!$this->canView($player, $id)){$this->hideView($player, $id); return;}
        $crate = $this->crates[$id]; $p = $crate["position"];
        $session = $player->getId();
        $this->views[$session] ??= ["player" => $player, "crates" => []];
        $this->views[$session]["crates"][$id] ??= ["particles" => [], "positions" => [], "text" => [], "visible" => false];
        $view = &$this->views[$session]["crates"][$id];
        foreach(array_values($this->settings["hologram-lines"] ?? []) as $line => $template){
            $text = strtr((string) $template, ["&" => "§", "{format}" => str_replace("&", "§", $crate["format"])]);
            if(!$force && $view["visible"] && ($view["text"][$line] ?? null) === $text){continue;}
            $particle = $view["particles"][$line] ??= new FloatingTextParticle($text);
            $particle->setText($text); $particle->setInvisible(false);
            $position = new Position($p["x"] + 0.5, $p["y"] + 1.63 - $line * 0.22, $p["z"] + 0.5, $player->getWorld());
            $player->getWorld()->addParticle($position, $particle, [$player]);
            $view["positions"][$line] = $position; $view["text"][$line] = $text;
        }
        $view["visible"] = true;
    }
    private function hideView(Player $player, string $id) : void{
        $session = $player->getId(); $view = $this->views[$session]["crates"][$id] ?? null;
        if($view === null || !$view["visible"]){return;}
        if($player->isConnected()){
            foreach($view["particles"] as $line => $particle){
                $particle->setInvisible(true);
                // The world filters recipients after chunk unload. Send only native removal packets directly.
                foreach($particle->encode($view["positions"][$line]) as $packet){$player->getNetworkSession()->sendDataPacket($packet);}
            }
        }
        $this->views[$session]["crates"][$id]["visible"] = false;
    }
    private function hide(string $id, bool $forget = false) : void{
        foreach($this->views as $session => $view){
            $this->hideView($view["player"], $id);
            if($forget){unset($this->views[$session]["crates"][$id]);}
        }
    }
    public function teleport(Player $player) : void{
        foreach(array_keys($this->views[$player->getId()]["crates"] ?? []) as $id){$this->hideView($player, $id);}
    }
    public function syncVisibility() : void{
        if(!$this->core->isReady()){return;}
        foreach($this->views as $view){
            $player = $view["player"];
            if(!$player->isConnected()){$this->quit($player); continue;}
            foreach($view["crates"] as $id => $crate){
                if($crate["visible"] && !$this->canView($player, $id)){$this->hideView($player, $id);}
            }
        }
    }
    public function tick() : void{
        if(!$this->core->isReady()){return;}
        foreach($this->core->getServer()->getOnlinePlayers() as $player){
            foreach(array_keys($this->crates) as $id){$this->showHologram($player, $id);}
        }
    }
    public function chunk(Player $player, int $x, int $z) : void{
        foreach($this->crates as $id => $r){$p = $r["position"] ?? null;
            if($p !== null && ($p["x"] >> 4) === $x && ($p["z"] >> 4) === $z){$this->showHologram($player, $id, true);}
        }
    }
    public function quit(Player $player) : void{
        $this->teleport($player); unset($this->placing[FactionManager::uuid($player)], $this->views[$player->getId()]);
    }
    public function shutdown() : void{
        foreach($this->views as $view){$this->teleport($view["player"]);}
        $this->views = []; $this->placing = [];
    }
}
