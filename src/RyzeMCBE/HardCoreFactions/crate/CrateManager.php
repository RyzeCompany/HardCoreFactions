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
    private array $particles = [];
    private array $settings;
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
        $this->core->getDeliveryManager()->queue(FactionManager::uuid($player), $items);
        $player->sendMessage("§eYou received §6" . $amount . " §e" . $this->crates[strtolower($name)]["name"] . " keys.");
    }

    public function interact(Player $player, Position $p, Item $hand, bool $preview) : bool{
        $id = $this->at($p); if($id === null){return false;}
        if($this->core->getDeliveryManager()->pending($player) || $this->core->getLoggerManager()->isPending($player)){return true;}
        $r = $this->crates[$id];
        if($preview){$this->core->getMenuManager()->show($player, str_replace("&", "§", $r["format"]), ItemCodec::decodeAll($r["items"])); return true;}
        if($hand->getNamedTag()->getString("HCF_Crate", "") !== $id){
            $player->sendMessage("§cYou do not have a " . str_replace("&", "§", $r["format"]) . " Key!!"); return true;
        }
        $items = array_values(ItemCodec::decodeAll($r["items"]));
        $glass = LegacyStringToItemParser::getInstance()->parse("241:0")->getTypeId();
        $items = array_values(array_filter($items, static fn(Item $item) : bool => !$item->isNull() && $item->getTypeId() !== $glass));
        if($items === []){$player->sendMessage("§cEsta crate aun no tiene recompensas."); return true;}
        $reward = [];
        for($i = 0; $i < max(1, min(27, (int) ($this->settings["rewards-per-key"] ?? 3))); ++$i){$reward[] = clone $items[random_int(0, count($items) - 1)];}
        $this->core->getDeliveryManager()->queue(FactionManager::uuid($player), $reward, [], $id);
        return true;
    }

    private function editItems(Player $player, string $id) : void{
        $version = $this->crates[$id]["version"];
        $this->core->getMenuManager()->show($player, str_replace("&", "§", $this->crates[$id]["format"]),
            ItemCodec::decodeAll($this->crates[$id]["items"]), null,
            function(Player $p, array $items) use ($id, $version) : void{
                if(!$this->admin($p) || ($this->crates[$id]["version"] ?? null) !== $version){
                    $p->sendMessage("§cLa crate cambio mientras la editabas. Vuelve a abrirla."); return;
                }
                $this->crates[$id]["items"] = ItemCodec::encodeAll($items); $this->crates[$id]["version"] = bin2hex(random_bytes(8));
                $this->save(); $p->sendMessage("§aThe crate was created successfully!");
            });
    }

    public function breakBlock(Player $player, Position $p) : bool{
        $uuid = FactionManager::uuid($player); $id = $this->placing[$uuid] ?? null;
        if($id !== null){
            unset($this->placing[$uuid]);
            if(!$this->admin($player) || !isset($this->crates[$id])){return true;}
            if($this->at($p) !== null){$player->sendMessage("§cYa hay una crate en ese bloque."); return true;}
            $this->hide($id);
            $this->crates[$id]["position"] = ["world" => $p->getWorld()->getFolderName(), "x" => $p->getFloorX(), "y" => $p->getFloorY(), "z" => $p->getFloorZ()];
            $this->crates[$id]["version"] = bin2hex(random_bytes(8)); $this->save(); $this->refresh($id);
            $player->sendMessage("§eThe crate §6" . $this->crates[$id]["name"] . " §ehas been successfully placed!"); return true;
        }
        $id = $this->at($p);
        if($id === null){return false;}
        if($this->admin($player)){
            $this->hide($id); $this->crates[$id]["position"] = null; $this->crates[$id]["version"] = bin2hex(random_bytes(8)); $this->save();
            $player->sendMessage("§eYou have removed the crate §6" . $this->crates[$id]["name"]);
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
                            $this->save(); $this->editItems($p, $id);
                        }catch(DomainException $e){$p->sendMessage("§c" . $e->getMessage());}
                    }));
            }elseif($sub === "list"){$sender->sendMessage("§6Crate list:\n§6 - " . implode("\n§6 - ", array_column($this->crates, "name")));}
            else{
                if(!isset($this->crates[$id])){throw new DomainException("The crate does not exist!");}
                if($sub === "place"){$this->placing[FactionManager::uuid($sender)] = $id; $sender->sendMessage("§eBreak a block to place the crate.");}
                elseif($sub === "delete"){if(strtolower((string) ($this->core->getKothManager()->display()["name"] ?? "")) !== "" && $id === "koth"){throw new DomainException("Deten KOTH antes de eliminar su crate de premios.");} $this->hide($id); unset($this->crates[$id]); $this->save();}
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
                    }else{throw new DomainException("Usage: /crate edit <crateName> <items|keyId|keyFormat|format> [value]");}
                }else{$sender->sendMessage("§e/crate list, create, place, delete, edit, info, items");}
            }
        }catch(DomainException $e){$sender->sendMessage("§c" . $e->getMessage());}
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
        unset($this->particles[$id]);
        foreach($this->core->getServer()->getOnlinePlayers() as $player){$this->showHologram($player, $id);}
    }
    private function showHologram(Player $player, string $id) : void{
        $crate = $this->crates[$id] ?? null; $p = $crate["position"] ?? null;
        if($p === null || !$player->isConnected() || $player->getWorld()->getFolderName() !== $p["world"] ||
            !$player->hasReceivedChunk($p["x"] >> 4, $p["z"] >> 4)){return;}
        foreach($this->settings["hologram-lines"] ?? [] as $line => $text){
            $this->particles[$id][$line] ??= new FloatingTextParticle(strtr($text, ["&" => "§", "{format}" => str_replace("&", "§", $crate["format"])]));
            $particle = $this->particles[$id][$line]; $particle->setInvisible(false);
            $player->getWorld()->addParticle(new Position($p["x"] + 0.5, $p["y"] + 1.63 - $line * 0.22, $p["z"] + 0.5, $player->getWorld()), $particle, [$player]);
        }
    }
    private function hide(string $id) : void{
        $p = $this->crates[$id]["position"] ?? null;
        if($p === null){return;}
        foreach($this->particles[$id] ?? [] as $line => $particle){
            $particle->setInvisible(true);
            foreach($this->core->getServer()->getOnlinePlayers() as $player){
                if($player->getWorld()->getFolderName() === $p["world"]){$player->getWorld()->addParticle(new Position($p["x"] + 0.5,
                    $p["y"] + 1.63 - $line * 0.22, $p["z"] + 0.5, $player->getWorld()), $particle, [$player]);}
            }
        }
        unset($this->particles[$id]);
    }
    public function chunk(Player $player, int $x, int $z) : void{
        foreach($this->crates as $id => $r){$p = $r["position"] ?? null;
            if($p !== null && ($p["x"] >> 4) === $x && ($p["z"] >> 4) === $z){$this->showHologram($player, $id);}
        }
    }
    public function quit(Player $player) : void{unset($this->placing[FactionManager::uuid($player)]);}
    public function shutdown() : void{foreach(array_keys($this->crates) as $id){$this->hide($id);}}
}
