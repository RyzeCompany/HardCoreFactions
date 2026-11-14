# Shop y controles táctiles de Legends en PHP

Implementado en una rama dependiente del PR #7, sin tocar RyzeMP ni InvMenu y sin migraciones.

## Abilities
El GUI reutiliza las 22 abilities existentes. Tiene paginación dinámica cuando el catálogo supera 28 iconos; no modifica los efectos, usos ni objetos.

## Shop
La plantilla resources/shops.yml contiene las 8 categorías, 184 productos y 7 precios de venta de Java. Solo se instala si el catálogo SQL está vacío y no existen tiendas heredadas. Las tiendas y precios existentes se conservan.

RyzeMP no tiene ítems registrables para piston, sticky_piston, observer y dropper. Estos cuatro productos se mantienen en el YAML como referencia pero se omiten al crear el catálogo y se informa por consola. El ítem glistering_melon_slice se adapta al identificador glistering_melon existente. Hay 180 productos actualmente disponibles.

/shop muestra categorías, precios, cantidades y balance, navega en el mismo inventario; /shop edit y /sell conservan su editor y venta actuales. Vender todo usa la entrega duradera SQL para acreditar saldo sin duplicaciones.

## Perlas y pociones de un toque
Los dos toggles de /settings, slots 37 y 39, están activos por defecto y son independientes por jugador. Solo se aplican al móvil táctil y a perlas o pociones arrojadizas vanilla sin nombre personalizado. Las interacciones con cofres, puertas y máquinas quedan reservadas al juego.

El lanzamiento llama al método nativo Player::useHeldItem, respetando cooldown, ProjectileLaunchEvent y el consumo normal. Existe deduplicación entre los distintos eventos de la misma pulsación.

## Pruebas
Requiere pruebas en clientes Bedrock 1.26.40 y 1.26.60 para confirmar la sensación táctil, bloqueo de interacción con objetos y la curación real. No fusionar antes de esto.