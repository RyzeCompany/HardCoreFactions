<?php

declare(strict_types=1);

spl_autoload_register(static function(string $class) : void{
    foreach(["pocketmine\\nbt\\" => ".build-deps/nbt/src/", "pocketmine\\utils\\" => ".build-deps/binaryutils/src/",
        "RyzeMCBE\\HardCoreFactions\\" => "src/RyzeMCBE/HardCoreFactions/"] as $namespace => $root){
        if(str_starts_with($class, $namespace)){
            $path = __DIR__ . "/../" . $root . str_replace("\\", "/", substr($class, strlen($namespace))) . ".php";
            if(is_file($path)){require_once $path;}
        }
    }
});
require_once __DIR__ . "/support/InventoryReceiptDoubles.php";
use pocketmine\item\Item;
use pocketmine\nbt\LittleEndianNbtSerializer;
use pocketmine\nbt\TreeRoot;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\tag\ListTag;
use RyzeMCBE\HardCoreFactions\item\ItemCodec;
use RyzeMCBE\HardCoreFactions\player\HcfPlayer;
function receiptCheck(bool $ok, string $label) : void{
    if(!$ok){throw new RuntimeException($label);} echo "OK: " . $label . PHP_EOL;
}
$data = CompoundTag::create()->setString("Name", "minecraft:diamond_sword")->setByte("Count", 1)->setShort("Damage", 37)
    ->setTag("tag", CompoundTag::create()->setString("CustomName", "§6Espada ⚔")->setByteArray("private-data", "\x00\xff\x01")
        ->setTag("ench", new ListTag([CompoundTag::create()->setShort("id", 9)->setShort("lvl", 3)])));
$item = new Item($data); $encoded = ItemCodec::encode($item); $decoded = ItemCodec::decode($encoded);
receiptCheck(ItemCodec::encode($decoded) === $encoded, "codec conserva NBT binario, tipos, nombre Unicode, dano y encantamientos con dependencias reales de RyzeMP");
receiptCheck(array_keys(ItemCodec::decodeAll(ItemCodec::encodeAll([5 => $item, 12 => $item]))) === [5, 12], "codec conserva posiciones de slots no consecutivos");
$player = new HcfPlayer(CompoundTag::create()->setString("inventory", "original-gear"));
receiptCheck($player->loggerDeathReceipt() === "" && $player->deliveryReceipt("a") === null, "personaje anterior sin recibos se carga sin inventar entregas");
$player->inventorySentinel("cleared-after-logger-death"); $player->acknowledgeLoggerDeath("dead-token");
$player->acknowledgeDelivery("reward-id", [$encoded]);
$serializer = new LittleEndianNbtSerializer();
$saved = $serializer->write(new TreeRoot($player->saveNBT()));
$reloaded = new HcfPlayer($serializer->read($saved)->mustGetCompoundTag());
receiptCheck($reloaded->loggerDeathReceipt() === "dead-token" && $reloaded->saveNBT()->getString("inventory") === "cleared-after-logger-death",
    "inventario consumido y recibo de muerte se guardan en el mismo NBT nativo");
receiptCheck($reloaded->deliveryReceipt("reward-id") === [$encoded], "reinicio conserva recibo y overflow para no repetir un premio aplicado");
$reloaded->inventorySentinel("fresh-gear-after-respawn");
$reloaded = new HcfPlayer($serializer->read($serializer->write(new TreeRoot($reloaded->saveNBT())))->mustGetCompoundTag());
receiptCheck($reloaded->loggerDeathReceipt() === "dead-token" && $reloaded->saveNBT()->getString("inventory") === "fresh-gear-after-respawn",
    "recibo sobrevive a nuevo equipo y permite distinguir una muerte ya aplicada");
$reloaded->forgetDelivery("reward-id");
$reloaded = new HcfPlayer($serializer->read($serializer->write(new TreeRoot($reloaded->saveNBT())))->mustGetCompoundTag());
receiptCheck($reloaded->deliveryReceipt("reward-id") === null && $reloaded->loggerDeathReceipt() === "dead-token",
    "limpiar entrega confirmada no borra el recibo independiente de muerte");
echo "Recibos y NBT verificados." . PHP_EOL;
