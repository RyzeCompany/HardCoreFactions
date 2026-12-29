<?php
declare(strict_types=1);
require_once __DIR__.'/support/FlowBootstrap.php';

function javaShopCheck(bool $result,string $message):void{
    if(!$result){throw new RuntimeException($message);}
    echo 'OK: '.$message.PHP_EOL;
}
$shop=yaml_parse_file(__DIR__.'/../resources/shops.yml');
$categories=$shop['categories']??[];
javaShopCheck(count($categories)===8
    && array_column($categories,'id')===['blocks','glass','decoration','traps','redstone','base','pvp','farming'],
    'Las ocho categorias iniciales son las de HCF Java');
$products=0;$ids=[];
foreach($categories as $category){
    foreach($category['products'] as $row){
        $key=$category['id'].':'.$row['id'];
        javaShopCheck(!isset($ids[$key]) && is_int($row['amount']) && $row['amount']>0
            && is_int($row['buy']) && $row['buy']>0, 'Precio y cantidad validos: '.$key);
        $ids[$key]=true;++$products;
    }
}
javaShopCheck($products===184 && count($shop['sell-prices']??[])===7,'184 productos y siete precios de venta Java');
$potion=array_values(array_filter($categories[6]['products'],static fn(array $row)=>isset($row['potion-type'])));
javaShopCheck(count($potion)===3,'Tres pociones conservan su variante definida en Java');
$settings=yaml_parse_file(__DIR__.'/../resources/settings.yml');
javaShopCheck(isset($settings['options']['one-tap-pearl'],$settings['options']['one-tap-potion']),
    'Ambos interruptores tactiles aparecen en settings.yml');
$db=tempnam(sys_get_temp_dir(),'hcf-shop-touch-');
$folder=sys_get_temp_dir().'/hcf-shop-touch-'.bin2hex(random_bytes(5));mkdir($folder);
[$core,$sql,$store,$server,$world]=flowCore($db,$folder);
$p=new \pocketmine\player\Player('Alice',$world);
$core->getFactionManager()->observe($p);$sql->drain();
$preferences=$core->getPreferenceManager();
javaShopCheck($preferences->get($p,'one-tap-pearl')===true
    && $preferences->get($p,'one-tap-potion')===true,'Controles tactiles activados de forma predeterminada');
$preferences->set($p,'one-tap-pearl',false);$sql->drain();
javaShopCheck($preferences->get($p,'one-tap-pearl')===false
    && $preferences->get($p,'one-tap-potion')===true,'Controles independientes por jugador');
$store->close();unlink($db);
foreach(glob($folder.'/*') as $f){unlink($f);}rmdir($folder);
