# Legends HCF — preparación para beta cerrada (RyzeMP beta.6)

**Rama:** `feature/hcf-abilities-shop-touch-controls` — PR #8 (DRAFT). No fusionar ni declarar listo para producción sin las pruebas de juego del final.

## Defaults corregidos en el repositorio

| Sistema | Configuración nueva | Persistencia / alcance |
| --- | --- | --- |
| KeyAll | King x2, Mythic x1, Legends x1, Zeus x1, Infernal x1, KOTH x1 | `gameplay.yml` solo en nuevas instalaciones o tras editar el archivo del servidor |
| CE Shop | Los 14 libros tienen precios iniciales de 5.000 a 50.000 | `enchants.yml`; `null` sigue deshabilitando compras |
| Prizes | 8 llaves en total desde 30 min hasta 4 h de conexión, IDs sin modificar | `prizes.yml`; reclamaciones por UUID siguen siendo únicas |
| Reclaims | Menos llaves y recompensas diferenciadas por rango; staff sin premios económicos extra | Se instala solo si el catálogo `reclaims` SQL está vacío |
| Prefix | 8 prefijos iniciales; tienda `store.legendsmc.site` | `prefixes.yml`, compras anteriores por UUID se conservan |
| AirDrop | 8 premios Vanilla iniciales con chances | Se instala solo si **no existe** `airdrop-loot/default` en SQLite; una tabla existente, incluso vacía, no se sobrescribe |
| Kits | 17 kits, GUI de administración, cooldown especial durante SOTW y entrega de excedentes al suelo | Los kits y cooldowns existentes se mantienen; fechas nuevas en `kit-claim-times` |

### /kitadmin

Un único comando **sin subcomandos** para administradores OP. El cofre de 54 huecos tiene navegación dinámica sin cerrar/reabrir al cambiar entre listas, kits, detalles y categorías. Se pueden crear kits/categorías, editar nombre/lore/permiso/cooldown mediante Form, guardar inventario y armadura, cambiar icono, alternar habilitación, entregar a jugadores, reiniciar cooldowns globales o individuales, eliminar con confirmación, organizar iconos y cambiar títulos y tamaños de menús. Los Forms pueden cerrar el cofre, porque Bedrock no mantiene ambas ventanas simultáneamente. Los comandos antiguos `/kit create|edit|delete` siguen siendo heredados y sujetos a OP; **`/kitadmin` no publica subcomandos**.

### Cooldowns de SOTW

Durante SOTW, el cooldown efectivo para reclamar **cualquier** kit es una hora. Para reclamaciones nuevas se guarda la marca temporal; fuera de SOTW se calcula el cooldown que tiene configurado ese kit desde el instante del reclamo. El registro antiguo que solo conserva una fecha de expiración se respeta sin interpretarlo como un reclamo nuevo. Las entregas fallidas restauran el plazo y la marca temporal anteriores.

### Inventario lleno

El kit puede reclamarse si el inventario está ocupado. `DeliveryManager` persiste la entrega en SQL, aplica un recibo al inventario nativo de RyzeMP, guarda al jugador y confirma el cambio antes de soltar los objetos que no caben. El excedente se entrega en el suelo junto al jugador; los premios de `/prizes` y `/reclaim` mantienen sus políticas de espacio independientes. El recibo protege la reentrada ante reinicios, sin afirmar atomicidad perfecta entre SQLite y entidades del mundo.

## Importante al actualizar un servidor ya instalado

`saveResource()` no sobrescribe archivos YML ya existentes. Revisa manualmente los archivos en `plugin_data/HardCoreFactions/`, especialmente `gameplay.yml`, `enchants.yml`, `prizes.yml`, `prefixes.yml` y `airdrops.yml`. **No borres la base de datos SQLite para forzar defaults.** Los reclaims y kits editados y el loot del AirDrop registrado en SQL son la fuente de verdad; los nuevos defaults no reemplazan su contenido. Para un AirDrop existente sin premios, utiliza `/airdrops loot`.

## Criterios pendientes antes de abrir al público

- Probar clientes Bedrock reales 1.26.40, 1.26.60 y conexiones mixtas; comprobar inventarios, GUI y sincronización de comandos.
- Probar SOTW, EOTW, KOTH, Conquest y KeyAll con jugadores reales, reentradas y reinicios.
- Probar entrega de kits con inventario lleno, en desconexión y reinicio, sin pérdida ni duplicados; validar PvP, perlas y pociones de un toque.
- Validar tolvas en claims, subclaims y AirDrops, con transferencias permitidas/denegadas.
- Preparar mapa Spawn/Warzone, áreas de eventos, NPC y posición única de cada crate.
- Probar respaldos/restauración de mundos y SQLite y rendimiento del Egg RyzeMP con RyzeRTC nativo.

**Estado:** cambios de código candidatos a beta cerrada. Una CI verde no sustituye estas pruebas reales.
