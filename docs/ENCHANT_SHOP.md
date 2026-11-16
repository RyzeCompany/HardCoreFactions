# Tienda de custom enchants — beta.41

La tienda usa el balance personal del nucleo y los 14 encantamientos ya registrados. Las compras comparten el debito SQL y la entrega confirmada de `DeliveryManager`.

## Configurar precios

En `plugin_data/HardCoreFactions/enchants.yml`, configura `shop.prices` con el coste entero positivo de cada libro. `null` significa que ese libro no tiene precio y no permite comprarlo. Los precios de lanzamiento ahora están configurados en `resources/enchants.yml` (entre $5.000 y $50.000), pero cada propietario puede equilibrarlos. `null` sigue desactivando compras individualmente. Al actualizar una configuracion anterior se añade el bloque `shop` sin cambiar los valores de los efectos.

Claves: `speed`, `fire_resistance`, `invisibility`, `jump_boost`, `night_vision`, `glowing`, `implants`, `gappler`, `nutrition`, `water_breathing`, `smelting_touch`, `recover`, `rage`, `gears`.

Ejecuta `/hcf reload` despues de editar. Un precio invalido impide aplicar la recarga completa. Los menus abiertos con precios anteriores dejan de aceptar compras; abre de nuevo la tienda para usar los valores nuevos.

## Comandos y NPC

| Comando | Funcion |
| --- | --- |
| `/ceshop` | Abrir la GUI de cofre. |
| `/ceshop npc spawn` | Crear el unico NPC con tu posicion y skin. |
| `/ceshop npc despawn` | Eliminar el NPC. |
| `/ceshop npc tp` | Moverlo a tu posicion. |
| `/ceshop npc setemote <emote>` | Seleccionar emote; `none` lo desactiva. |
| `/ceshop npc setparticle <particle>` | Seleccionar particula; `none` la desactiva. |
| `/ceshop npc list [emotes\|particles]` | Ver las opciones disponibles. |

Permiso de acceso: `hardcorefactions.ceshop` (todos). Administracion: `hardcorefactions.ceshop.admin` (OP). La tienda conserva los filtros del nucleo para inventarios y estados pendientes. Los efectos del NPC comparten los intervalos existentes en `special-items.yml:npc.effects`; las selecciones son propias de este NPC y se guardan en SQLite.

## Usar los libros

1. Compra un libro de nivel I. Cada libro ocupa un espacio individual.
2. Coloca la pieza compatible en un hueco del inventario normal.
3. Toma el libro y colocalo encima de la pieza. Se consume un libro y la pieza recibe su nivel, conservando nombre, lore, daño y otros enchants.
4. Para subir un libro, colocalo sobre otro del mismo enchant y nivel. Se consumen los dos y se entrega uno del nivel siguiente: I+I=II, II+II=III. El resultado permanece en el inventario guardado del personaje.

Libros diferentes, niveles diferentes, nivel maximo, piezas incompatibles y un enchant ya igual o superior se rechazan sin consumo. Un libro normal renombrado no sirve. Mover libros a cofres u otros menus es un movimiento normal, sin aplicacion ni combinacion.

## Compatibilidad y progresion

| Encantamientos | Equipo | Maximo y efecto |
| --- | --- | --- |
| Speed | Armaduras | Velocidad I / II al equipar. |
| Jump Boost | Armaduras | Salto I / II al equipar. |
| Fire Resistance, Invisibility, Night Vision | Armaduras | I; sus efectos no ganan potencia util en II. |
| Glowing, Implants, Gappler, Nutrition, Water Breathing | Cascos | I; conservan sus efectos actuales. |
| Smelting Touch | Picos | I; conserva la fundicion de minerales. |
| Recover | Espadas | I; conserva regeneracion y absorcion configuradas. |
| Rage | Espadas | Fuerza I / II al matar; 10 segundos. |
| Gears | Espadas | Velocidad I / II / III al matar; 30 segundos. |

Se conservan los IDs existentes de los enchants. Al equipar armadura sigue ganando el efecto de mayor potencia entre clase y encantamientos; quitarla libera su efecto mediante el sistema de clases.

## Verificacion

- `EnchantmentShopFlowTest.php`: precios, GUI, saldo, compras repetidas pendientes, entregas, permisos, revisiones y ciclo del NPC con SQLite real y dobles de UI.
- `NativeEnchantmentBooksTest.php`: libros, NBT, combinaciones, compatibilidad, maxima, preservacion de piezas y transacciones de slots con clases reales de RyzeMP.
- `CustomEnchantmentFlowTest.php`: potencias por nivel de armadura y recompensas de muerte.
- Arranque real: registro de `/ceshop`, activacion del manager, libros, aplicacion y `/hcf reload`.

En cliente Bedrock, comprobar la apertura mediante NPC, los gestos de tomar/colocar libros, la sincronizacion del cursor y la conservacion de los resultados al reconectar. La prueba automatizada de objetos y slots no sustituye esa comprobacion de la interfaz del cliente.
