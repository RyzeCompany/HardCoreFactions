# Crates y kits predeterminados

Beta.46 adapta los sistemas de `RyzeMCBE/HCF` (revision `427fa0ce558b106c0096f23ed945c2cddd715511`) a RyzeMP, conservando Composer, la API de comandos nativa y el InvMenu empaquetado.

Beta.48 conserva los ocho efectos originales y suma 48 efectos de animacion.
Consulta [el catalogo y sus limites de emision](CRATE_EFFECTS.md); `/crate effects`
los lista y `/crate edit effect <namecrate> <efecto>` permite elegirlos.

## Catalogo inicial

| Categoria | Kits | Cooldown |
| --- | --- | --- |
| general | starter, miner, builder | 4 horas |
| clases | archer, bard, rogue, python; diamond | 2 horas; diamond 4 horas |
| clases_plus | archer_plus, bard_plus, rogue_plus, python_plus; diamond_plus | 2 horas; diamond_plus 4 horas |
| rangos | angel, darkiel, arcangel, legends | 4, 4, 5 y 6 horas |

Se conservan permisos, cantidades, posiciones del inventario, nombres, encantamientos vanilla/custom, pociones y colores del inventario original. Hay 619 objetos de inventario/armadura y 17 iconos. Las equivalencias de registro son `grass_block` a `grass` y `music_disc_blocks` a `record_blocks`. Los iconos no obtenibles `fire` y `portal` utilizan `fire_charge` y `end_portal_frame`.

| Crate | Espacios | Premios por apertura | Entradas |
| --- | --- | --- | --- |
| King | 54 | 1 | 13 |
| Mythic | 54 | 1 | 13 |
| Legends | 54 | 1 | 13 |
| Zeus | 54 | 1 | 12 |
| Infernal | 54 | 1 | 13 |
| KOTH | 54 | 1 | 20 |

Las 84 entradas incluyen llaves de otras crates, AirDrops nativos, Partner Packages y abilities reales. Los pesos se sortean sin reemplazo: una entrada no se repite en la misma apertura. Peso cero y decoracion nunca salen. Si faltan premios distintos, se conserva la llave.

**Cada tipo de crate admite una unica ubicacion activa en todo el servidor.** Dos administradores no pueden colocar la misma crate en bloques o mundos diferentes, tampoco mientras SQLite confirma el primer cambio. Para moverla, hay que retirarla con `/crate remove <namecrate>` y colocarla de nuevo. La retirada es inmediata, admite consola y conserva premios y configuracion; no requiere tocar el bloque. Romper el bloque no elimina la crate.

## Guardado y actualizaciones

El catalogo incluido en `resources/default-catalogue.json` se instala una sola vez en `plugin_data/HardCoreFactions/db/hcf.sqlite`. Las colecciones `kits`, `kit-categories`, `kit-menus`, `kit-cooldowns`, `crates` y `partner-packages` guardan el estado editable. `catalogue-state` guarda los marcadores de instalacion en la misma revision SQL que los contenidos.

La primera instalacion agrega solo los nombres que falten y conserva registros anteriores. Actualizar, reiniciar o volver a llamar al instalador no sobrescribe ediciones ni restaura defaults eliminados. No se deben borrar los marcadores para recargar la configuracion. Los objetos usan NBT nativo de RyzeMP serializado en las filas SQLite; no se intenta leer NBT binario de Allay/Engine.

Las entregas reutilizan el outbox y los recibos del inventario nativo. La llave o el package se debita una vez despues del COMMIT. Los kits verifican espacio antes de iniciar la entrega y otra vez al confirmarla; si el espacio cambia, se restaura el cooldown anterior. Las piezas ocupadas de armadura se entregan al inventario sin reemplazarlas.

## Comandos

- `/gkit`, `/kits` y `/kit`: menu combinado de 54 espacios con interfaz clasica; formularios de categorias/kits con interfaz Pocket.
- `/gkit <kit|categoria>`, `/gkit preview <kit>`, `/gkit cooldowns`.
- `/kitadmin create <kit> <categoria> <segundos> <permiso|none>` captura inventario y armadura.
- `/kitadmin save|edit|delete|seticon|enable|disable <kit>`.
- `/kitadmin setdisplay|setdescription|setpermission|setcooldown|setcategory <kit> <valor>`.
- `/kitadmin give|giveforce|resetcooldown <jugador> <kit>`. Ambas entregas administrativas ignoran permiso, estado y cooldown del kit, como en la referencia; necesitan espacio.
- `/kitadmin resetcooldowns <jugador>`, `/kitadmin resetglobal <kit>`.
- `/kitadmin category create <categoria> <nombre>`, `category edit|delete|seticon|enable|disable <categoria>`, `category list`.
- `/kitadmin layout <categoria>`, `/kitadmin category layout`: mover iconos y cerrar para guardar. No se permite extraerlos al inventario personal. Cada icono debe permanecer exactamente una vez.
- `/kitadmin setsize <categoria> <3|6>`, `settitle <categoria> <titulo>`, `category setsize <3|6>`, `category settitle <titulo>`. Los tamaños se aplican al editor y a los ajustes por categoria; la vista clasica combinada conserva sus 54 espacios, como en Java.
- `/crate create <nombre> <color> <premios> <HOPPER|CHEST|DOUBLE_CHEST>`, `/crate list`, `/crate preview <crate>`.
- `/crate place <crate>`, `/crate remove <namecrate>`, `/crate delete <crate>`.
- `/crate edit content|keyitem <crate>`, `/crate edit rewards|hologram|effect <crate> <valor>`.
- `/crate edit` autocompleta primero `content`, `rewards`, `keyitem`, `hologram` o `effect`, y despues el nombre de crate. Las rutas antiguas siguen ejecutandose manualmente sin mezclarse con estas sugerencias.
- `/crate probability <0..100>` y `/crate set_chance <0..100>` preparan el peso del objeto de la mano.
- `/crateitem setname <texto>`, `setlore <linea{n}linea>`, `setcommand <PLAYER|CONSOLE> <comando>`, `clearcommands`, `setdecorative`, `clearflags`. Aliases: `/citem`, `/crates` y `/cratekey`.
- `/key give <crate> <cantidad> <jugador>`, `/key giveall <crate> [cantidad]` (1..256). Se conserva la sintaxis anterior de entrega de llaves y los comandos administrativos antiguos de `/kit` y `/crate edit`.
- Clic izquierdo en crate: vista previa. Clic derecho con llave: apertura.

Kits y categorias se administran con `hardcorefactions.kit.admin`; crates, entradas y packages con `hardcorefactions.crate.admin` (OP). Formularios y editores revalidan autorizacion y revision al guardar.

## Premios especiales

Se incluyen las quince abilities referenciadas: `strength`, `tank_mode`, `focus_mode`, `anti_trapper`, `weird_luck`, `switch_stick`, `ball_of_rage`, `close_call`, `zap`, `ninja_star`, `portable_bard`, `pumpkin`, `rocket`, `aggressive_pearl`, `life_steal`. Sus objetos importados usan `HCF_RewardAbility`, version y cargas; los objetos especiales anteriores conservan `HCF_Special`. Comparten el cooldown global existente. Spawn, PvP Timer, SOTW, staff y entregas pendientes impiden su uso.

Pumpkin guarda el casco original dentro del objeto temporal, impide moverlo o soltarlo y lo restaura al expirar, morir, reconectar o apagar. Zap usa un actor visual sin daño ni fuego adicional. Las entidades de Portable Bard no se guardan con los chunks y se retiran al terminar, morir el propietario, desconectarse o apagar.

`/ppackage` (`/pp`, `/partnerpackage`) administra Partner Packages: `give <jugador> [cantidad]`, `giveall [cantidad]`, `preview`, `edit`, `probability <peso>`. Cada package entrega tres premios distintos. La referencia trae un pool inicialmente vacio: esta adaptacion lo inicia con las quince abilities importadas para que los packages de Zeus e Infernal funcionen desde la primera instalacion. Puede editarse y no vuelve a rellenarse tras reiniciar.

Los comandos de premio sustituyen `{player}` y `{crate}`. Se ejecutan despues de reclamar su registro persistente, evitando repeticion al reiniciar. Un apagado abrupto justo entre esa confirmacion y un comando externo puede omitir dicho comando: no existe una transaccion comun con comandos arbitrarios de otros plugins.

## Validacion

`NativeCatalogueTest.php` compara 636 objetos/iconos de kits y 84 premios con los TSV de Java y verifica su ida/vuelta NBT real. `CatalogueStateFlowTest.php` cubre instalacion unica, conservacion de datos, cooldowns, ubicacion unica y reinicio SQLite. Los flujos de menus usan InvMenu empaquetado y red simulada; los de abilities cubren efectos, cargas, protecciones, restauracion y packages. El smoke test inicia y apaga RyzeMP con HCF y valida el catalogo instalado.

No se ha conectado un cliente Bedrock a estas pruebas; la apariencia final y los gestos de inventario deben probarse en el servidor.
