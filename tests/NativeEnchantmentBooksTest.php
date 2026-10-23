<?php
declare(strict_types=1);

$native = getenv('POCKETMINE_NATIVE_PHAR');
if(!$native || !is_file($native)){echo "SKIP: set POCKETMINE_NATIVE_PHAR for native enchantment books.\n"; exit(0);}
require 'phar://'.$native.'/vendor/autoload.php';
spl_autoload_register(static function(string $class) : void{
    $file = __DIR__.'/../src/'.str_replace('\\', '/', $class).'.php';
    if(is_file($file)){require_once $file;}
});

use pocketmine\inventory\SimpleInventory;
use pocketmine\inventory\transaction\action\SlotChangeAction;
use pocketmine\item\VanillaItems;
use pocketmine\item\enchantment\EnchantmentInstance;
use pocketmine\item\enchantment\VanillaEnchantments;
use RyzeMCBE\HardCoreFactions\item\ArmorEnchantment;
use RyzeMCBE\HardCoreFactions\item\CustomEnchantment;
use RyzeMCBE\HardCoreFactions\item\EnchantmentBook as Book;
use RyzeMCBE\HardCoreFactions\item\EnchantmentBookTransaction as BookTransaction;
use RyzeMCBE\HardCoreFactions\item\ItemCodec;

function bookCheck(bool $ok, string $label) : void{if(!$ok){throw new RuntimeException($label);} echo 'OK: '.$label.PHP_EOL;}
function bookReject(callable $action, string $error) : void{
    try{$action();}catch(DomainException $e){bookCheck($e->getMessage() === $error, 'rechazo sin consumo: '.$error); return;}
    throw new RuntimeException('Expected '.$error);
}
ArmorEnchantment::register(); CustomEnchantment::register();
foreach(Book::keys() as $key){
    $book = Book::create($key);
    bookCheck(Book::read($book) === ['key' => $key, 'level' => 1], 'libro nivel I valido: '.$key);
    bookCheck(Book::read(ItemCodec::decode(ItemCodec::encode($book))) === Book::read($book), 'NBT nativo persiste el libro: '.$key);
}
bookCheck(count(Book::keys()) === 14, 'catalogo incluye los catorce enchants actuales');
$one = Book::create('gears'); $two = Book::create('gears');
bookCheck(!$one->equals($two), 'serial unico impide apilar dos libros y oculta ninguna combinacion');
$level2 = Book::result($one, $two); $level3 = Book::result($level2, Book::create('gears', 2));
bookCheck(Book::read($level2)['level'] === 2 && Book::read($level3)['level'] === 3, 'I + I da II y II + II da III');
bookCheck(Book::read($one)['level'] === 1 && Book::read($two)['level'] === 1, 'calcular resultado conserva los originales hasta confirmar');
bookReject(fn() => Book::result($level2, $one), 'ce_book_mismatch');
bookReject(fn() => Book::result($one, Book::create('rage')), 'ce_book_mismatch');
bookReject(fn() => Book::result($level3, Book::create('gears', 3)), 'ce_book_maximum');
bookReject(fn() => Book::result(Book::create('glowing'), Book::create('glowing')), 'ce_book_maximum');
$fake = VanillaItems::ENCHANTED_BOOK()->setCustomName($one->getCustomName())->setLore($one->getLore());
bookCheck(Book::read($fake) === null, 'copiar nombre y lore no crea un libro autentico');
$invalid = clone $one; $invalid->getNamedTag()->getCompoundTag(Book::TAG)->setInt('level', 99);
bookCheck(Book::read($invalid) === null, 'nivel fuera de maximo no es valido');
$stack = (clone $one)->setCount(2); bookCheck(Book::read($stack) === null, 'rechaza libros apilados');
$helmet = VanillaItems::DIAMOND_HELMET()->setCustomName('Mi casco')->setLore(['Lore original'])->setDamage(17);
$helmet->addEnchantment(new EnchantmentInstance(VanillaEnchantments::PROTECTION(), 2));
$result = Book::result(Book::create('speed'), $helmet);
bookCheck($result->getEnchantmentLevel(Book::type('speed')) === 1 && $result->getDamage() === 17 &&
    $result->getCustomName() === 'Mi casco' && $result->getLore() === ['Lore original'] &&
    $result->getEnchantmentLevel(VanillaEnchantments::PROTECTION()) === 2, 'aplicar conserva nombre, lore, durabilidad y encantamientos vanilla');
bookCheck($helmet->getEnchantmentLevel(Book::type('speed')) === 0, 'aplicar calcula una copia de la pieza');
$upgraded = Book::result(Book::create('speed', 2), $result);
bookCheck($upgraded->getEnchantmentLevel(Book::type('speed')) === 2, 'libro superior mejora una pieza que ya tiene el enchant');
bookReject(fn() => Book::result(Book::create('speed'), $upgraded), 'ce_book_not_upgrade');
bookReject(fn() => Book::result(Book::create('speed', 2), $upgraded), 'ce_book_not_upgrade');
bookReject(fn() => Book::result(Book::create('implants'), VanillaItems::DIAMOND_CHESTPLATE()), 'ce_book_incompatible');
bookReject(fn() => Book::result(Book::create('gears'), $helmet), 'ce_book_incompatible');
bookCheck(CustomEnchantment::level(Book::result(Book::create('gears', 3), VanillaItems::DIAMOND_SWORD()), 'gears') === 3, 'Gears III acepta espada');
bookCheck(CustomEnchantment::level(Book::result(Book::create('smelting_touch'), VanillaItems::DIAMOND_PICKAXE()), 'smelting_touch') === 1, 'Smelting Touch acepta pico');
foreach(['fire_resistance', 'invisibility', 'night_vision'] as $key){bookCheck(Book::type($key)->getMaxLevel() === 1, $key.' tiene maximo I');}
bookCheck(Book::type('speed')->getMaxLevel() === 2 && Book::type('jump_boost')->getMaxLevel() === 2, 'Speed y Jump Boost conservan maximo II');

$main = new SimpleInventory(36); $cursor = new SimpleInventory(1); $chest = new SimpleInventory(27);
$main->setItem(5, $helmet); $cursor->setItem(0, Book::create('speed'));
$swap = static fn($a, int $sa, $b, int $sb) => [new SlotChangeAction($a, $sa, $a->getItem($sa), $b->getItem($sb)), new SlotChangeAction($b, $sb, $b->getItem($sb), $a->getItem($sa))];
$actions = $swap($cursor, 0, $main, 5); $plan = BookTransaction::plan($actions, $main, $cursor);
bookCheck(count($plan) === 2 && $main->getItem(5)->equalsExact($helmet), 'plan valida swap nativo sin modificar inventario');
foreach($plan as [$inventory, $slot, $item]){$inventory->setItem($slot, $item);}
bookCheck($cursor->getItem(0)->isNull() && $main->getItem(5)->getEnchantmentLevel(Book::type('speed')) === 1, 'consume un libro del cursor y deja la pieza en slot persistente');
bookCheck(BookTransaction::plan($actions, $main, $cursor) === null, 'repetir transaccion anterior no duplica ni consume');
$main->setItem(7, Book::create('gears')); $cursor->setItem(0, Book::create('gears'));
$plan = BookTransaction::plan($swap($main, 7, $cursor, 0), $main, $cursor);
foreach($plan as [$inventory, $slot, $item]){$inventory->setItem($slot, $item);}
bookCheck($cursor->getItem(0)->isNull() && Book::read($main->getItem(7))['level'] === 2, 'combinar en direccion inversa deja el resultado fuera del cursor');
$main->setItem(9, Book::create('gears')); $chest->setItem(0, Book::create('gears'));
bookCheck(BookTransaction::plan($swap($main, 9, $chest, 0), $main, $cursor) === null, 'cofres y menus externos no activan combinacion');
$main->setItem(10, Book::create('gears', 2));
$before = $main->getItem(9); bookReject(fn() => BookTransaction::plan($swap($main, 9, $main, 10), $main, $cursor), 'ce_book_mismatch');
bookCheck($main->getItem(9)->equalsExact($before), 'combinacion invalida conserva ambos slots');
bookCheck(BookTransaction::plan(array_merge($swap($main, 9, $main, 10), [new SlotChangeAction($cursor, 0, VanillaItems::AIR(), $before)]), $main, $cursor) === null, 'acciones adicionales no ejecutan transformacion parcial');
