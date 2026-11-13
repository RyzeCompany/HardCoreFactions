# API interna de menus dinamicos de HardCoreFactions

Implementacion HCF sobre el InvMenu existente. No hay un paquete Composer adicional ni cambios en RyzeMP o en el repositorio de InvMenu.

## Como funciona

Una ventana del mismo tipo y 'scope' (identificador estable por modulo) se reutiliza para cambiar items, acciones y pantalla sin otro cierre/apertura. El titulo nativo no se puede cambiar con fiabilidad en Bedrock mientras el contenedor sigue abierto: el campo title en DynamicMenuPage representa el titulo logico; para mostrar titulos distintos se recomienda un item de informacion.

Por seguridad, catalogos sin scope siguen con su comportamiento anterior de cierre y apertura. /ec y editores que aceptan movimientos de items no se migran; la navegacion dinamica descarta clicks que intentan extraer items.

El gestor se encuentra en src/RyzeMCBE/HardCoreFactions/ui/MenuManager.php y las clases del API en ui/dynamic.

## Ejemplo

~~~php
use RyzeMCBE\HardCoreFactions\ui\dynamic\DynamicMenuPage;

$menus = $core->getMenuManager();

// Integracion sencilla en los catalogos existentes:
$menus->catalogue($player, 'Kits', $items, $onClick, scope: 'kits');

// API nueva con historial:
$menus->openDynamic($player, 'mi-modulo', new DynamicMenuPage('Inicio', $items, $onClick));
$menus->navigateDynamic($player, new DynamicMenuPage('Detalles', $details, $detailsClick));
$menus->backDynamic($player);
$menus->refreshDynamic($player);
$active = $menus->dynamic($player);
~~~

Las acciones de seleccion reciben (Player $player, int $slot), se ejecutan tras la confirmacion de InvMenu, en el tick siguiente, y comprueban jugador, ventana, mundo y revision. Cambiar la pagina invalida las acciones pendientes de la anterior. Los clics se descartan del inventario, sin mover items.

Se han migrado los flujos de kits, prefijos, preferencias y tienda de cofres para que utilicen un scope de navegacion.

## Pruebas

- tests/DynamicMenuFlowTest.php: identidad del inventario, navegacion, back, refresh, revision y slots invalidos.
- tests/PrefixNetworkFlowTest.php: sincronizacion InvMenu/PlayerNetwork, confirmacion/cancelacion, doble clic, cierre antes de transicion y reutilizacion de ventana.

Las pruebas con dobles de red no equivalen a comprobar la interfaz en un cliente Bedrock real. Probar 1.26.40 y 1.26.60 y sesiones multiversion antes de fusionar.
