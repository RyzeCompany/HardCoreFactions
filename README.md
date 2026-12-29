# HardCoreFactions — 0.1.0-beta.48

Beta.48 incluye [56 efectos animados de crates](docs/CRATE_EFFECTS.md), los 21 emotes
y las 26 particulas de NPC de HCF Java, con renderizado nativo y limites de emision.

Beta.47 corrige el autocompletado de `/crate edit`, cambia la retirada a
`/crate remove <namecrate>` y adapta el [diseno de scoreboard de HCF Java](docs/SCOREBOARD.md).

**Base actual: RyzeMP v1.0.0-beta.6 (API de plugins 5.44.2).** Los 64 comandos usan ParameterizedCommand del servidor. InvMenu v4.7.6 y Commando se empaquetan con namespaces exclusivos en el PHAR, sin depender del servidor antiguo. [Dependencias, migracion y compilacion](docs/RYZEMP_COMPATIBILITY.md).

Beta.46 incorpora como defaults los 17 kits, 4 categorias y 6 crates de HCF, con 84 premios, 15 abilities y Partner Packages. Cada crate tiene una sola ubicacion activa; el catalogo se instala una vez en SQLite y conserva las ediciones posteriores. [Catalogo, comandos y guardado](docs/CRATES_KITS.md).

Los apartados beta.41 y anteriores documentan el historial de desarrollo previo a esta migracion.

Beta.45 mejora la GUI de prefijos con bordes negros y morados, catalogo centrado y una confirmacion compartida para compra o equipamiento. OP puede equipar cualquier prefijo habilitado sin dinero ni permisos; el acceso OP no se convierte en compra. Cada confirmacion valida de nuevo el acceso. Añade `/money give|take <jugador> <cantidad>` para OP y consola, sobre el saldo personal de jugadores conectados, con confirmacion despues del COMMIT. Guias: [prefijos](docs/PREFIXES.md) y [economia](docs/ECONOMY.md).

Beta.44 añade el NPC opcional de prefijos mediante el `NpcService` existente. `/prefix npc spawn` lo coloca con tu skin; al interactuar abre la misma tienda InvMenu de `/prefix`. Posicion y efectos persisten en SQLite; administracion con `hardcorefactions.prefix.npc.admin` (OP). Comandos y configuracion: [docs/PREFIXES.md](docs/PREFIXES.md).

Beta.41 incorpora `/ceshop`, tienda en cofre de los 14 custom enchants existentes con el balance del nucleo. Todos los libros se compran en nivel I; los precios se configuran en `enchants.yml:shop.prices` y se recargan con `/hcf reload`. Los valores iniciales son `null` (sin venta hasta configurar un precio). Un unico NPC persistente abre la tienda y comparte las particulas, emotes, skins y ciclo de vida de `NpcService`. Los libros se aplican sobre piezas compatibles en el inventario normal, o se combinan con otro libro del mismo enchant y nivel: I+I=II, II+II=III, hasta su maximo. Speed y Jump Boost escalan I/II, Rage concede fuerza I/II durante 10 s y Gears velocidad I/II/III durante 30 s al matar; Fire Resistance, Invisibility y Night Vision tienen maximo I. Guia de configuracion, comandos y pruebas: [docs/ENCHANT_SHOP.md](docs/ENCHANT_SHOP.md).

Beta.40 amplia el catalogo compartido a 26 efectos de particulas para abilities y tops. Añade `smoke`, `redstone`, `dust`, `spell`, `instant_spell`, `snowball`, `water_drip`, `lava_drip`, `lava`, `angry_villager`, `spore`, `ink`, `entity_flame`, `block_break`, `item_break`, `portal_native`, `dust_purple`, `dust_blue`, `dust_red` y `rainbow`. Las listas y el autocompletado usan el mismo registro. `special-items.yml:npc.effects.particle` permite configurar RGB para dust/spell/instant_spell, el bloque de `block-break` y el objeto de `item-break`; `/hcf reload` valida y aplica esos valores tambien a NPC existentes. Configuraciones anteriores reciben los valores predeterminados. Los materiales solo producen fragmentos visuales. Los seis efectos anteriores conservan su particula y geometria; `portal_native` es independiente del antiguo `portal`. Se reutilizan particulas y materiales resueltos, salvo el color animado de rainbow, manteniendo los filtros de espectadores y el guardado SQLite existente.

Beta.39 comparte una API interna de NPC entre abilities y tops. Cada categoria (`kills`, `kdr`, `ftop`, `balance`) permite una unica colocacion global, incluso entre mundos. Abilities conserva su unico NPC y todos sus comandos actuales. `/tops setemote <tipo> [emote]`, `/tops setparticle <tipo> [particula]` y `/tops list [emotes|particles]` utilizan el catalogo comun de 18 emotes y seis disenos, con autocompletado, `none`, permisos OP y guardado previo en SQLite. Cambiar de ganador conserva efectos, entidad y posicion; reiniciar o recargar chunks restaura la seleccion de cada top. Los intervalos existentes de `special-items.yml` se comparten entre ambos sistemas. `/tops kill` y sus aliases conservan el borrado por mundo. Los registros anteriores sin efectos heredan `none`; si una beta anterior dejo duplicados, solo se representa una colocacion estable por categoria, sin borrar sus datos. API y ciclo de vida: [NPC_API.md](NPC_API.md).


Beta.38 integra staff mode, preferencias por UUID, color personal del scoreboard, rally de faccion, orden personal de `/f list`, progresion Miner, tiendas en cofre y barreras visuales. Comparte SQLite, entregas confirmadas, menus y efectos de clase con el nucleo existente.

- `/staff`, `/staffbuild`, `/freeze <jugador>`, `/sc [mensaje]` (`staffchat`). La copia del inventario, armadura, mano secundaria, cursor, crafting, efectos, vida/absorcion, modo, vuelo y ubicacion se confirma en SQLite antes de instalar las herramientas. La entrada requiere cerrar ventanas y vaciar cursor/crafting, que RyzeMP no guarda con el personaje; evita derrames o copias no duraderas. Los recibos nativos permiten recuperar una desconexion/reinicio y distinguen una restauracion ya aplicada. El staff no crea Combat Logger ni recoge/suelta herramientas. Freeze usa eventos. Inspeccion es de solo lectura; vanish se aplica tambien a nuevos ingresos. `staff.yml`: auto-staff desactivado por defecto, vanish al activar habilitado. Staff build permite construir sin abrir inventarios fisicos.
- `/settings`: chat publico, avisos de diamantes, sidebar, fila Claim, detalles de faccion en nametags y las seis filas de abilities actualmente disponibles. Ocultar una fila no modifica su cooldown real. Los nametags se filtran por observador, incluyendo posteriores actualizaciones nativas.
- `/scoreboard`: color de acentos del titulo y etiquetas amarillas/doradas. Respeta DTR, territorios y avisos rojos; `Original` conserva los colores del servidor.
- `/f rally` y `/f unrally`: punto con mundo y coordenadas, aviso a miembros y fila de scoreboard. Cualquier miembro puede establecerlo. Se guarda con la faccion y desaparece al disolverla. No teletransporta.
- `/f sort` (`/f filter`): conectados ascendente/descendente o DTR ascendente/descendente. La seleccion es personal; empates por nombre/ID, cache acotada y diez facciones por pagina. `/f top` conserva su puntuacion.
- Miner conserva **Night Vision II, Haste III, Fire Resistance II** e invisibilidad bajo Y40. Añade los hitos del nucleo de referencia: 50 Haste III, 100 Speed I, 125 Haste IV, 250 Fire Resistance I, 400 Speed II, 600 Regeneration I, 1000 Resistance II. Siempre gana el efecto de mayor nivel; 50 y 250 no rebajan los actuales. `classes.yml` permite configurar `progression` con amplificadores NBT (0=nivel I). Cuenta un mineral de diamante por rotura aceptada, tambien pizarra profunda; no multiplica por Fortune, no cuenta cancelaciones/creativo/staff. Se registra sin llevar la clase y sus bonus solo se aplican con Miner.
- `/shop`, `/sell`: catalogos de cofre con paginas. `/shop edit`, `/sell edit`: sostener producto, pulsar espacio libre, ajustar precio/cantidad con botones y guardar. Requiere `hardcorefactions.shop.admin` (OP por defecto), se comprueba de nuevo en cada edicion y se rechazan revisiones antiguas. Migracion unica de productos/precios de carteles guardados, unificando duplicados identicos y conservando ofertas de distinto precio. No borra bloques ni carteles existentes. Los carteles dejan de comprar/vender; elevadores permanecen. Item, cantidad y precio se guardan separados; compras y ventas usan el saldo actual y recibos de DeliveryManager. Las ventas comparan NBT exacto.
- Barreras de cristal virtual: rojo para entrada a spawn con CombatTag, amarillo para entrada restringida por PvP timer y azul para el limite del mundo. Comparten las reglas del servidor y capas de ClientMarkers. Se traducen por sesion, se restauran al terminar la restriccion/cambiar de mundo/salir y se reenvian con chunks. Solo se dibujan sobre aire; no modifican el mapa. No añade restricciones ni lockclaim.

Permisos nuevos: `hardcorefactions.preferences` y `hardcorefactions.shop` para todos; `hardcorefactions.staff`, `.staff.build`, `.staff.freeze`, `.staff.freeze.bypass`, `.staff.chat`, `.staff.see` y `.shop.admin` para OP por defecto. No requiere plugins adicionales. La revision fijada de RyzeMP y las dependencias no cambian.

Beta.37 integra clasificaciones por kills, KDR, puntos de faccion y balance personal. `/leaderboard [kills|kdr|balance]` muestra diez jugadores, incluidos desconectados; `kd` equivale a `kdr`. Los valores se ordenan antes de formatearlos y cero muertes conserva KDR `0.00`. Balance utiliza exactamente los saldos de `/money`; `/f top` conserva sus reglas y puntuacion actuales.

Solo OP puede colocar un NPC con `/tops spawn <kills|kdr|ftop|balance>`; `/top` es alias de `/tops`. Golpearlo abre su clasificacion por chat y el NPC de facciones usa la skin del lider. `/tops kill`, `/tops delete` y `/tops remove` eliminan los NPC de tops del mundo actual. Ubicacion, orientacion y skins completas se guardan en SQLite mediante libasynql. Los rankings comparten cache, se revisan cada diez segundos y los comandos consultan el estado actual. Textos y colores estan en `messages.yml`.

Los NPC usan `Human`, `Skin` y el envio nativo de RyzeMP; los textos se vinculan a `HologramService`. Se retiran cuando no hay espectadores con el chunk recibido, se reconstruyen al regresar y no se guardan en chunks. Se conservan textura, capa y geometria de las skins al conectar o cambiarlas. Si el ganador aun no tiene una skin registrada, el NPC utiliza temporalmente la skin con la que fue colocado. La actualizacion de skins no recrea la entidad. No requiere instalar GreekTops.

Beta.36 asigna 100% por defecto a los objetos sin chance al guardar `/airdrops loot`. Los porcentajes explícitos, incluido 0%, se conservan. El editor mantiene cantidades, datos del objeto y comandos; al reabrir muestra el porcentaje guardado. Se conserva el sorteo existente y su máximo de nueve premios.

Beta.35 corrige el crash `Air::isAir()` al activar AirDrops. Las tres comprobaciones de espacio (activación, aterrizaje y reconstrucción) usan `Block::getTypeId()` y `VanillaBlocks::AIR()` de RyzeMP. Se elimina el método inexistente del doble de pruebas. La regresión nativa reproduce el fallo en beta.34 y comprueba aire, piedra, agua y tiles ajenos con las clases reales; las pruebas de flujo verifican la columna libre, consumo del token, aterrizaje, reembolso y reinicios. La API de referencia y CI quedan fijadas al RyzeMP del crash, `6003a436749f4f2a532789e34b1d250656d1799e`; los 1.749 archivos de código del PHAR usado para las pruebas coinciden por hash con esa revisión.

Corrección de beta.34: abrir un menú virtual ya no pasa por la consulta de tiles de AirDrops. El manejador acepta únicamente inventarios nativos de dispensador, comprueba `Position::isValid()` antes de acceder al mundo y descarta sincronizaciones diferidas cuyo mundo se descargó. La regresión nativa usa InvMenu y las clases reales de RyzeMP para comprobar ventanas de 9/27/54 espacios, identidad del dispensador, posiciones sin mundo y protección de tolvas. Validación local: 168 archivos PHP sin errores de sintaxis y 65 scripts con 1.562 comprobaciones, sin fallos ni SKIP. El PHAR difiere de beta.33 únicamente en el manifiesto y `AirDropManager.php`; la comprobación dentro del juego está en `SERVER_TESTS.md`.

Beta.32 corrige los cruces de inventario pendiente encontrados en la revisión completa. Finalizar un consumo o soltar un proyectil se bloquea hasta confirmar la entrega o el Combat Logger, aunque el uso empezara antes. Las habilidades ofensivas comprueban también conexión, vida y confirmaciones pendientes de ambos jugadores antes de aplicar daño diferido. Los carteles de tienda requieren OP para editar cualquiera de sus caras; los formularios personalizados rechazan claves arbitrarias e inputs que no sean texto antes del callback.

Validación de beta.32: 59 scripts, 1.455 comprobaciones y cero SKIP, incluyendo siete scripts sobre clases nativas de RyzeMP. Tres regresiones nuevas reproducen el fallo en beta.31 y verifican recuperación tras autosave/reinicio, autorización de tiendas y validación de formularios. La inspección y los límites de la validación están en [docs/AUDIT_2026-10-21.md](docs/AUDIT_2026-10-21.md). La revisión visual y de carga con clientes Bedrock sigue en `SERVER_TESTS.md`.

Beta.31 incorpora 18 emotes y seis diseños de partículas al NPC de abilities. Las selecciones se guardan en SQLite junto con su ubicación y skin, y los cambios visuales se aplican tras confirmar COMMIT. Los NPC anteriores heredan `none` sin migración. Los emotes usan `Human::emote()` de RyzeMP y las partículas `World::addParticle()` con espectadores del NPC; se suspenden sin visitantes y siguen la posición actual al moverlo. El holograma continúa vinculado a la API común.

Los comandos `npc setemote [emote]`, `npc setparticle [particle]` y `npc list [emotes|particles]` usan la API nativa de RyzeMP, con sugerencias distintas para cada acción y el permiso `hardcorefactions.abilities.admin`. Sin valor, los setters muestran las opciones y la selección actual; `none` detiene las siguientes emisiones. El emote en curso termina naturalmente. `list` funciona aunque no exista NPC. Se mantienen `spawn`, `despawn`, `tp` y `teleport`; cambiar un efecto conserva posición, skin y entidad.

Emotes: `wave`, `simple_clap`, `over_there`, `diamonds_to_you`, `the_pickaxe`, `over_here`, `breakdance`, `chatting`, `the_hammer`, `golf_clap`, `disappointed`, `victory_cheer`, `foot_stomp`, `the_woodpunch`, `sad_sigh`, `the_elytra`, `giddy`, `hooray`. Diseños: `flame` (doble hélice), `heart` (corona), `portal` (anillo ondulado con el efecto de Enderman), `enchant` (espiral ascendente), `critical` (recorridos horizontal y vertical), `villager` (corona verde).

En `special-items.yml`, `npc.effects.emote.interval-ticks` es 160 por defecto (8 s, rango 20–72000) y `npc.effects.particle.interval-ticks` es 4 (0,2 s, rango 2–1200), a 20 TPS. `/hcf reload` valida y aplica los intervalos conservando las selecciones SQL, el NPC y su holograma. Un YML anterior hereda esos valores sin reescribirlo. Las actualizaciones usan el ciclo existente del núcleo; no se programan tareas por efecto. `despawn` elimina las selecciones y detiene emisiones; un nuevo NPC empieza en `none`.

Validación local de beta.31: 152 archivos PHP sin errores de sintaxis; 56 scripts y 1.421 comprobaciones, sin fallos ni SKIP. Incluye los 18 emotes mediante `Human::emote()`, broadcaster y paquetes reales de RyzeMP, los seis diseños, COMMIT/rollback, reinicio de SQLite, visibilidad, traslado entre mundos, limpieza y comandos/autocompletado nativos. CI exige además `HCF_NPC_EFFECTS_OK emotes=18 particles=6` al construir y mover el NPC sobre un servidor real. El aspecto y los recursos de animación de cada cliente Bedrock se revisan con `SERVER_TESTS.md`.

Núcleo HCF para **RyzeMP API 5**, con la API de comandos suministrada por el servidor. Las dependencias de desarrollo y de InvMenu se instalan con Composer y se fijan en `composer.lock`. Incluye facciones, territorio, combate, clases, eventos, recompensas y presentación configurables.

Beta.30 introduce una API común de hologramas (`HologramService::API_VERSION = 1`) para welcome, crates, abilities y futuras entidades. Un servicio administra las líneas por sesión, chunks, movimiento, reenvíos, variables, salida y apagado. Los managers conservan sus datos SQLite y los textos siguen en sus YML actuales. Se mantiene el anclaje inferior de welcome/NPC y el superior de crates, junto con sus alturas y espaciados. `/hcf reload` conserva el servicio y los hologramas registrados por otros consumidores.

La API permite `createAt()`, `attachTo()`, `setLines()`, `setRenderer()`, `setSpacing()`, `setHeight()`, `moveTo()` y `remove()`. Soporta registro antes de que finalice el arranque asíncrono; muestra el texto cuando HCF está listo. Los hologramas vinculados siguen a la entidad y se eliminan al cerrarla. Un ID duplicado se rechaza sin sobrescribir el existente. Uso y ciclo de vida: [HOLOGRAM_API.md](HOLOGRAM_API.md).

Validación local de beta.30: 148 archivos PHP sin errores de sintaxis; 54 scripts y 1.306 comprobaciones sin fallos ni SKIP. La regresión compartida cubre edición/reducción de filas, variables por jugador, coexistencia de welcome/crate/NPC, entidades arbitrarias, recarga, movimiento y limpieza. La CI exige además `HCF_HOLOGRAM_API_OK fixed=1 attached=1 cleanup=1` con una entidad nativa real. La revisión visual con Bedrock sigue en `SERVER_TESTS.md`.

Beta.29 corrige el holograma ausente sobre el NPC de abilities. RyzeMP indexa `Entity::getViewers()` por `spl_object_id($player)`, mientras HCF consultaba el ID de entidad; ahora la consulta y el registro de líneas usan la identidad del objeto. Se conserva el NPC existente, su ubicación/skin y el texto de `special-items.yml`: basta sustituir el PHAR y reiniciar. La regresión reproduce el fallo con IDs distintos y contrasta `Human::spawnTo()`, `getViewers()` y `despawnFrom()` reales, además de movimiento, cambio de mundo, reconexión de chunks y limpieza por sesión.

Validación local de beta.29: 146 archivos PHP sin errores de sintaxis; 53 scripts y 1.275 comprobaciones sin fallos ni SKIP. La comprobación visual de esta corrección requiere repetir el caso del video con clientes Bedrock; consultar el resultado de compilación y arranque automático del último commit en Actions.

Beta.28 sustituye `/items` por `/abilities`: catálogo público de cofre doble con 54 espacios, borde configurable, las 22 abilities en el centro, información y cierre. El menú usa InvMenu incluido, es de muestra y descarta las transacciones. El nombre y lore de cada ability proceden de `special-items.yml`. La API nativa de RyzeMP registra los comandos, subcomandos, permisos y sugerencias; no hay un comando `/items` ni alias heredado.

| Comando | Acceso y resultado |
| --- | --- |
| `/abilities` | Catálogo, permiso `hardcorefactions.abilities.use` predeterminado true. |
| `/abilities giveall [jugador\|all] [cantidad]` | Administración; una cantidad de cada ability, al emisor si no se indica destino. `all` incluye a los conectados. |
| `/abilities give <ability> <jugador> [cantidad]` | Administración; IDs del autocompletado, cantidad predeterminada 1. |
| `/abilities npc spawn` | Crea un único NPC global en la posición/orientación del administrador, con su skin. |
| `/abilities npc tp` o `/abilities npc teleport` | Mueve el mismo NPC y su holograma; no crea uno si falta. |
| `/abilities npc despawn` | Elimina el NPC, sus líneas y su ubicación persistida. |
| `/abilities npc setemote [emote]` | Selecciona y reproduce un emote; sin valor muestra opciones. `none` detiene las repeticiones. |
| `/abilities npc setparticle [particle]` | Selecciona un diseño; sin valor muestra opciones. `none` detiene emisiones. |
| `/abilities npc list [emotes\|particles]` | Muestra las opciones y selección; sin categoría lista ambas. Funciona sin NPC. |
| `/hcf reload` | Permiso `hardcorefactions.reload` predeterminado OP; valida y recarga los diez YML. |

Las entregas y el NPC requieren `hardcorefactions.abilities.admin`, predeterminado OP. La cantidad es número de objetos (1–2304), sin cambiar sus cargas; se respetan tamaños de pila nativos y se entrega por el outbox SQL. Un destino con espacios se escribe entre comillas. Las entregas admiten consola; las acciones NPC requieren jugador.

El NPC es un Human inmóvil y protegido, excluido del guardado de chunks. SQLite conserva una sola ubicación y skin. Se reconstruye al estar cargado su mundo y visible su chunk; no fuerza mundos sin visitantes. Tocar o golpear abre el catálogo, con comprobación de permiso, alcance y estado pendiente. El holograma usa líneas independientes con FloatingTextParticle, como `/holo` y crates: `npc.hologram.height`, `line-spacing` y `lines` en `special-items.yml`. La altura ancla la fila inferior respecto a los pies del NPC; las filas vacías conservan espacio. Cada sesión tiene sus propios actores, retirados directamente al perder el chunk, cambiar de mundo, mover/eliminar NPC, recargar o salir. No se reenvía texto sin cambios.

`/hcf reload` lee y valida `hcf.yml`, `messages.yml`, `classes.yml`, `special-items.yml`, `presentation.yml`, `gameplay.yml`, `crates.yml`, `enchants.yml`, `conquest.yml` y `ranks.yml` antes de aplicar cambios. Un error de YAML, tipo, material, clase, DTR, reglas de Conquest o herencia de rangos rechaza toda la recarga. Conserva los managers, sesiones, facciones, saldos, inventarios, Combat Loggers, entregas, cooldowns y eventos activos. Las duraciones nuevas afectan a futuras activaciones; Conquest activo conserva las reglas con las que empezó. Se cierran catálogos abiertos o pendientes, se renuevan hologramas y metadatos de comandos. Las definiciones de `ranks.yml` actualizan esos rangos conservando asignaciones y permisos individuales; los rangos adicionales creados por comandos se mantienen. Las definiciones y datos de kits, crates, eventos y jugadores en SQLite siguen siendo autoridad: no se reabre ni sobrescribe la base desde archivos externos. No recarga código PHP ni reejecuta `onEnable`.

Validación local de beta.28: 146 archivos PHP sin errores de sintaxis; 53 scripts y 1.269 comprobaciones sin fallos ni SKIP. Incluye el parser de comandos real, el contrato nativo de NPC no guardado en chunks, el InvMenu empaquetado y regresiones de entregas, visibilidad por sesión, movimiento/reinicio del NPC y recarga completa o rechazada. Los servidores, sesiones y red de los flujos se simulan; la revisión visual con Bedrock sigue pendiente.

La revisión de arranque corrige `Class "self" does not exist` al registrar `SpecialItemManager`: `applyConfiguration()` declara `@notHandler`, como permite RyzeMP para los métodos públicos auxiliares de un Listener. La regresión usa `PluginManager::registerEvents()` real sobre los 19 listeners del núcleo y comprueba que el evento de uso de abilities permanece registrado. El job nativo de CI verifica además el arranque con SQL y el proveedor real; consultar el resultado del último commit en Actions.

Beta.27 permite editar el lore de los 22 partner items en `special-items.yml`, dentro de `items.<id>.lore`. Cada entrada es una lista de textos: admite colores `&`, líneas vacías y `lore: []` para ocultar la descripción. Los campos `{name}`, `{uses}`, `{cooldown}` y `{global_cooldown}` muestran el nombre configurado, las cargas reales del objeto y los cooldowns configurados en segundos. Los temporizadores y las mecánicas conservan sus valores actuales.

El lore se aplica antes de entregar `/abilities giveall` y al gastar una unidad o carga. Una herramienta actualiza las cargas sin perder el resto de la descripción; separar una pila conserva las cargas y el texto de las unidades sin usar. Los YML anteriores heredan únicamente los lores predeterminados ausentes, sin reescribir el archivo ni restablecer ajustes de juego o ítems retirados. Para personalizar un archivo anterior, añadir `lore` al ítem deseado. Usar `/hcf reload` para cargar los cambios; los objetos almacenados conservan su lore hasta regenerarse o actualizarse al usarse. `uses: 0` conserva el consumo por unidad, no significa uso ilimitado. Un lore inválido indica la ruta exacta de configuración al cargar.

Validación local de beta.27: 136 archivos PHP sin errores de sintaxis; 48 scripts y 1.144 comprobaciones sin fallos ni SKIP. Las 68 comprobaciones nuevas cubren el flujo de entrega/uso y los lores sobre Item/NBT reales de RyzeMP. El arranque con clientes Bedrock sigue en la matriz final.

Ejemplo editable (dentro de la entrada existente de StormBreaker):

```yaml
items:
  stormbreaker:
    item: stone_axe
    name: '&r&6StormBreaker'
    uses: 5
    cooldown: 120
    lore:
      - '&a&lRARE ITEM&r'
      - ''
      - '&7Golpea a un enemigo para retirar'
      - '&7su casco después de 2 segundos.'
      - ''
      - '&eUsos restantes: &6{uses}'
      - '&eCooldown: &6{cooldown}s'
```

Beta.26 reorganiza `/f who` (también `/f info`, `/f show` y `/f i`) en una ficha compacta: nombre y conectados/miembros totales junto al Home; líder, co-líderes y miembros sin duplicar jugadores; kills, KOTHs y puntos agrupados; balance con separador de miles; DTR actual/máximo, barra de diez segmentos y estado raidable. Los marcadores `[+]`/`[-]` indican conexión y cada nombre conserva sus kills. La línea Regen aparece únicamente durante una recuperación activa. Las listas largas continúan por jugador en otra línea, sin cortar nombres ni contar códigos de color como columnas. Se conservan los colores del núcleo.

Los textos y colores se configuran en `messages.yml` mediante `faction_information` y las claves `faction_information_*`. El formato predeterminado de beta.25 se actualiza en memoria al iniciar, sin borrar ni reescribir el archivo; las plantillas personalizadas se conservan y reciben los campos anteriores y nuevos. `{onlinePlayers}` mantiene todos los integrantes para plantillas anteriores; `{memberRows}` excluye al líder y co-líderes. `{kills}` suma las kills de los miembros actuales, no un historial de facción. No se añaden estadísticas ficticias de Elo, raids o valor.

Validación local de beta.26: 134 archivos PHP sin errores de sintaxis y 46 scripts con 1.076 comprobaciones, sin fallos ni SKIP. Las 41 comprobaciones nuevas cubren la ficha y su compatibilidad con archivos de mensajes anteriores.

Beta.25 cierra los bloqueos de raids, entregas y eventos encontrados en la auditoría. `/f leave` y `/f disband` rechazan facciones raidables, incluidos DTR cero y negativo; los comandos administrativos forzados conservan su función. KOTH solo acepta supervivencia/aventura sin god, Spawn, SOTW, PvP Timer ni confirmaciones pendientes, y revalida antes de premiar. EOTW guarda con el personaje el modo anterior y la identidad del evento: al terminar restaura únicamente sus propios espectadores, también después de desconectar o reiniciar. Los temporizadores muestran días sin volver a cero cada 24 horas.

Las entregas y muertes de logger ya no toman `Player::save()` como confirmación suficiente. Una lectura por la API pública del proveedor de RyzeMP verifica un nonce nuevo y los datos críticos del personaje antes de avanzar SQL. Las nuevas entregas conservan evidencia del inventario en el recibo para detectar un guardado inconsistente después de reiniciar. Solo una transición nativa por propietario queda en vuelo; se bloquea daño y uso de inventario durante la confirmación. Si el proveedor cancela, falla o altera datos críticos, se conserva el outbox/tombstone y HCF permanece protegido. Reparar un proveedor que escribió NBT incorrecto puede requerir restaurar el último personaje válido; reiniciar por sí solo no autoriza un recibo inconsistente. Los recibos anteriores siguen siendo compatibles, pero no permiten reconstruir pérdidas históricas que nunca se registraron.

`php scripts/test.php portable` ejecuta las pruebas de flujo; `php scripts/test.php native` usa `POCKETMINE_API_ROOT` y `POCKETMINE_NATIVE_PHAR` para comprobar RyzeMP real y su API de comandos. Un fallo o SKIP falla la ejecucion. GitHub Actions instala RyzeMP e InvMenu desde `composer.lock`, construye el servidor y exige un arranque real con HCF, SQLite y libasynql.

Validación de beta.25 (20 de octubre de 2026): 133 archivos PHP sin errores de sintaxis y 45 scripts con 1.035 comprobaciones locales, sin fallos ni SKIP. La CI pasó las 41 pruebas portables (820 comprobaciones), manifiestos y PHAR. En esa revisión el nuevo arranque real quedó bloqueado porque `SUBMODULE_TOKEN` no estaba disponible en HCF. El resultado de CI del último commit y la matriz de `SERVER_TESTS.md` determinan la validación actual antes de declarar una versión estable.

Beta.24 retira por sesión los hologramas de crates al perder el chunk, cambiar de mundo, teletransportarse o salir; al regresar reutiliza los IDs mientras dure la sesión y actualiza el texto sin duplicarlo. Los anuncios de captura y penalización de Conquest se envían solo después de confirmar la transacción SQL, junto con el estado del Combat Logger cuando corresponde. El guardado examina únicamente las colecciones modificadas. Se conservan los textos, la configuración y las reglas HCF; no hay migración de datos.

Beta.23 corrige la acumulacion de copias del holograma MAP INFO al descargar y volver a recibir su chunk. La retirada se envia directamente a la sesion, incluso despues de perder el chunk o cambiar de mundo, y las lineas conservan sus IDs durante la sesion. La visibilidad se comprueba cada tick; los contadores siguen actualizandose una vez por segundo. No fuerza la carga de chunks ni cambia los textos, la ubicacion o la configuracion.

Beta.22 corrige el cierre al activar Portable Bard: la entidad declara el contrato `NeverSavedWithChunkEntity` de RyzeMP antes de entrar al mundo. Conserva su duracion y efectos; no se guarda en chunks. La prueba nativa de entidades comprueba tanto Combat Logger como Portable Bard contra `World::addEntity` real.

Esta versión integra los bloques de juego que faltaban en beta.6. **DeathBan está excluido**: no hay bans por muerte, vidas ni comandos para revivir. Las comprobaciones automáticas usan SQLite/NBT reales y dobles de servidor; la validación dentro de RyzeMP corresponde a la fase final de pruebas. El PR sigue en borrador.

## Sistemas incluidos

- Facciones por UUID: Leader, Co-Leader, Member, invitaciones, banco, puntos, top, DTR y raidable.
- Claims, `/opclaim` independiente, Spawn/Nether_Spawn seguros, roads con PvP, mapas y subclaims.
- PvP Timer, Combat Tag, `/logout` y Combat Logger persistente.
- Bard, Archer, Rogue, Mage, Miner y Ninja. Activación por armadura.
- Kits, crates con GUI de cofre, llaves, reclaim, hologramas y KOTH.
- SOTW, EOTW, KeyAll, home/stuck, perlas y manzanas con cooldown.
- Conquest de cuatro zonas, puntuaciones por faccion, penalizaciones y premios configurables.
- Chat global con rangos, chat de facción, nametags, estadísticas y sidebar de territorio y contadores.
- Tiendas en cofre (migradas de carteles), elevadores, herramientas de administración, ítems especiales y encantamientos de armadura.

## Comandos

| Grupo | Comandos |
| --- | --- |
| Facción | `/f create`, `disband`, `leave`, `invite`, `invites`, `accept`/`join`, `deny`, `kick`, `promote`, `demote` |
| Territorio | `/f claim`, `unclaim`, `map`, `sethome`, `home`, `stuck`; `/opclaim [nombre]` |
| Información | `/f info`/`who`/`i`/`show`, `list [pagina]`, `top [pagina]`, `focus`, `unfocus`, `chat`/`c` |
| Economía | `/money`, `/pay <jugador> <cantidad>`, `/f deposit`/`d`, `/f withdraw`/`w` |
| Administración de facciones | `/f setbalance`, `setdtr`, `setpoints`, `dtrall`, `freezeall`, `forcedisband`, `disbandall`, `forceleave`, `save` |
| Combate | `/pvp enable`, `/logout`, `/god` |
| Kits y recompensas | `/kit create|delete|edit`, `/gkit`, `/crate create|list|place|delete|edit|info|items`, `/key give`, `/reclaim [create|delete|list|get|info]`, `/holo tphere` |
| Eventos | `/koth create|delete|start|stop|list`, `/sotw on <duracion>|off`, `/eotw on <duracion>|off`, `/keyall on <duracion>|off` |
| Conquest | `/conquest create <arena>`, `setzone <arena> <red|blue|green|yellow>`, `start <arena>`, `stop`, `delete <arena>`, `list`, `status` |
| Utilidades | `/spawn [jugador]`, `/tpa all`, `/players`, `/endplayers`, `/netherplayers`, `/near`, `/tl`, `/feed`, `/autofeed`, `/fix [all [jugador]]`, `/rename`, `/craft`, `/enderchest`/`ec`, `/brewer`, `/geffects`, `/clearentitys`, `/rb <jugador>`, `/abilities giveall` |
| Rangos | `/rank`, `/listranks`, `/setrank`, `/addrank`, `/delrank`, `/setgperm`, `/unsetgperm`, `/setuperm`, `/unsetuperm` |

Los permisos están declarados en `plugin.yml` y se revalidan al ejecutar las acciones y responder formularios. La administración de kits, crates, eventos e ítems exige OP. Roles de facción y rangos globales son sistemas distintos; no existen `/f officer` ni `/f leader`.

`/f promote` asigna Co-Leader y `/f demote` devuelve Member; requieren al líder. El máximo de miembros es ocho por defecto. `/f list` ordena por conectados y `/f top` por puntos.

## Claims y zonas seguras

`/f claim` entrega una azada de diamante marcada: tocar un bloque selecciona la primera esquina e intentar romper otro, la segunda. Las torres de cristal son visuales del cliente. `accept` compra el claim; `cancel` cancela. El coste conserva la diagonal tridimensional truncada × 40 y el límite de distancia 200 para claims de facciones. El banco de una facción nueva empieza en 200.

`/opclaim` inicia una selección administrativa sin exigir facción ni cobrar. No tiene el límite de tamaño de `/f claim`: permite proteger KOTH y otras zonas grandes sin activar `/god`. `/opclaim Spawn` o `/opclaim Nether_Spawn` confirma una zona segura. Las selecciones administrativas se confirman con ese comando; `accept` indica cómo completarlas. **No existe `/f opclaim`.** Para reclamar cerca del origen, el administrador debe activar `/god`, que además exige OP. OP sin god conserva las comprobaciones de distancia al spawn y warzone; los solapamientos y el mundo se validan siempre.

Spawn y Nether_Spawn bloquean daño ambiental, ataques entrantes y ataques desde dentro; pausan PvP Timer. Sus nombres se reconocen sin distinguir mayúsculas. Una zona administrativa con otro nombre protege construcción/contenedores y conserva el PvP. Los Nether_Spawn creados como zonas genéricas por betas antiguas se convierten a zonas seguras al cargar.

`/f map` muestra/oculta columnas visuales del claim. Un cartel `[Subclaim]` junto a un cofre lo reserva al propietario, líder y co-líder; solo el propietario edita el cartel. El sistema distingue mundos, cofres dobles y la cara frontal. Raidable desactiva esa reserva. No se importan carteles de otros núcleos.

## Conquest

Conquest es un evento nuevo: AuraPvP no contiene una implementacion funcional que portar. Sus defaults son cuatro zonas (red, blue, green, yellow), un punto cada 30 segundos por zona, victoria a 250 y perdida de 20 puntos por muerte, sin bajar de cero. Todos esos numeros se editan en `conquest.yml`; son puntos del evento, separados de `/f top`.

1. Como OP, ejecutar `/conquest create Arena`.
2. Ejecutar `/conquest setzone Arena red`, seleccionar dos bloques con la azada (tocar y romper), y repetir `/conquest setzone Arena red` para confirmar. `cancel` cancela la seleccion.
3. Repetir con `blue`, `green` y `yellow`. Las cuatro zonas deben estar en el mismo mundo y no solaparse. Se incluyen las superficies de los bloques seleccionados y su volumen vertical.
4. Proteger la construccion del recinto por separado con `/opclaim`; configurar las zonas de captura no crea claims ni cobra.
5. Usar `/conquest start Arena`. `/conquest status` muestra ranking y contadores; `/conquest list` muestra las arenas; `/conquest stop` detiene sin premio. No se puede editar o eliminar la arena activa.

Cada zona mantiene al primer jugador elegible hasta que sale, muere, se desconecta, cambia de faccion o deja de ser elegible. Un rival dentro no pausa su captura: debe sacarlo, como en el KOTH actual. Un relevo, incluso de la misma faccion, empieza el intervalo de nuevo. Varios miembros pueden sumar desde zonas distintas; un tick retrasado otorga como maximo un intervalo por zona, sin recuperar capturas no observadas. Si varias zonas alcanzan el objetivo en un mismo tick, se resuelven en orden red, blue, green, yellow.

Capturan jugadores de faccion en supervivencia/aventura, sin PvP Timer, god, confirmaciones de inventario o estado pendientes, ni proteccion de Spawn. SOTW impide iniciar y suspende capturas si se activa durante el evento. Las muertes normales y de Combat Logger, en cualquier mundo mientras corre el evento, penalizan a la faccion participante actual una sola vez desde el registro comun de muertes. Desconectarse por si solo no resta puntos: solo una muerte confirmada.

SQL conserva arenas, reglas del evento en curso y puntos al reiniciar. Los contadores se reinician: el tiempo offline no captura. Una identidad persistente impide que disolver/recrear una faccion con el mismo nombre herede sus puntos. KOTH y Conquest guardan sus propios registros y pueden ejecutarse simultaneamente.

No hay recompensas inventadas: `winner-faction-points` empieza en `0`, y `winner-crate: ''` / `winner-keys: 0` desactivan llaves. Para activarlas, configurar una crate existente y entre 1 y 64 llaves. La llave se toma como plantilla al iniciar; se entrega al lider mediante el outbox SQL, tambien offline. Victoria, puntos de ranking y reserva del premio se confirman en la misma transaccion, sin aumentar capturas KOTH ni repetir la recompensa tras reiniciar. El estado y los textos de Conquest aparecen en la sidebar; los formatos nuevos tienen valores de respaldo para `presentation.yml` de betas anteriores.

## Combate y desconexiones

PvP Timer: **3600 s** al primer ingreso y al respawn. Solo descuenta tiempo conectado fuera de Spawn/Nether_Spawn. Bloquea ataques, daño, recogida de objetos fuera de zonas seguras y entrada a claims protegidos; `/pvp enable` lo elimina. Actualizar desde una beta anterior no concede una hora nueva a cuentas ya existentes sin registro de timer.

Combat Tag: **25 s** desde el último impacto válido, renovado para ambos jugadores. Impide entrar a zonas seguras por movimiento o teleport. Aliados, ataques cancelados y daño ambiental no lo activan. La ignición de flechas se comprueba por separado.

`/logout`: **30 s** sin moverse, teletransportarse ni recibir daño aceptado. Completarlo permite salir sin NPC. Salir fuera de zona segura por otros medios deja un aldeano de **60 HP durante 550 ticks / 27,5 s**, incluso sin Combat Tag. Su tiempo y salud se conservan; reiniciar no reinicia la cuenta.

Si el logger muere, la muerte se resuelve al reconectar: limpia equipo y XP, reaparece y recibe PvP Timer. Un recibo guardado junto al inventario nativo evita repetir esa limpieza sobre equipo nuevo. Si sobrevive, se retira sin curar ni reemplazar inventario. `/clearentitys` no elimina loggers.

El aldeano implementa `NeverSavedWithChunkEntity` de RyzeMP: puede entrar al mundo sin un save ID de `EntityFactory` y permanece excluido del guardado por chunks. SQL conserva su duración, salud y resolución; no se crean copias persistidas en el mundo.

## Clases, consumibles y habilidades

Las clases se activan con armadura completa según `classes.yml`. Bard/Mage acumulan hasta 120 de energía; Archer hasta 60. Los rangos son por mundo y se comprueban aliados, zonas seguras, PvP Timer y SOTW antes de aplicar efectos negativos. Cambiar armadura retira los efectos propios sin borrar pociones ajenas.

Archer marca diez segundos con **+2 de daño base**. Su mensaje es configurable; el texto “+10%” no describe ese cálculo. Rogue conserva ocho puntos extra, espada dorada y seis segundos de cooldown. Ninja conserva quince impactos con espada de piedra, fuerza y la probabilidad de Super Katana de Aura.

Perla: **15 s**. Manzana normal: **30 s**. Encantada: **3600 s**. Los efectos y la comida se aplican mediante el consumo nativo; el evento, animación y descuento de inventario siguen a cargo de RyzeMP.

`/abilities giveall` entrega las habilidades marcadas por NBT: StormBreaker, AntiTrapper, NinjaShear, EggPorts, Strength, SecondChance, RageMode, PocketBard, Melonite, Resistance, Cocaina, PotionCounter, Firework, PrePearl, TimeWarp, CrowBar, invisibilidad con armadura, Portable Bard, Guardian Angel, Hotbar Scrambler, Hunger Stealer y Debuff. Se aplican cooldown global/individual, cargas y protecciones. Consulta [PARITY.md](PARITY.md) para las correcciones sobre el ZIP.

Los encantamientos `speed`, `fire_resistance`, `invisibility`, `jump_boost` y `night_vision` se registran para `/enchant` nativo. Usan IDs 10001–10005 para evitar colisiones con encantamientos modernos de RyzeMP; requieren armadura equipada. No se importan IDs antiguos 37–41.

Beta.16 añade nueve nombres con IDs estables 10006–10014. **Solo encantamientos: no hay tienda, compras ni moneda Oil.** Se aplican con `/enchant <jugador> <nombre> <nivel>` sosteniendo el objeto apropiado; se conservan en kits, crates e inventarios mediante el NBT nativo. Los cinco anteriores mantienen sus nombres, IDs y funcionamiento (14 tipos en total).

| Nombre para `/enchant` | Nivel máximo | Objeto | Efecto |
| --- | --- | --- | --- |
| `glowing` | I | Casco equipado | Visión nocturna I; comparte efecto con Night Vision sin acumularlo. |
| `implants` | I | Casco equipado | Recupera comida lentamente mientras camina por el suelo. |
| `gappler` | I | Casco equipado | Reduce el cooldown de la manzana dorada normal a 20 s; conserva la hora de la encantada. |
| `nutrition` | I | Casco equipado | Probabilidad de recuperar comida en golpes PvP cuerpo a cuerpo válidos. |
| `water_breathing` | I | Casco equipado | Respiración acuática I. |
| `smelting_touch` | I | Pico utilizado | Cocina drops minerales con las recetas de horno de RyzeMP, incluidos minerales de pizarra y escombros ancestrales. Conserva cantidades de Fortune, XP y drops ajenos; Silk Touch también se cocina cuando hay receta. |
| `recover` | I | Espada del golpe mortal | Regeneración y absorción al matar a un jugador. |
| `rage` | II | Espada del golpe mortal | Fuerza II durante 10 s al matar a un jugador. |
| `gears` | III | Espada del golpe mortal | Velocidad III durante 30 s al matar a un jugador. |

Las capturas no especifican la frecuencia/cantidad de Implants, la probabilidad/cantidad de Nutrition ni los niveles/duraciones de Recover. `enchants.yml` identifica como balance inicial configurable: Implants 1 punto de comida cada 5 s caminando; Nutrition 20 % de recuperar 1 punto; Recover regeneración II 5 s y absorción I 120 s. No son valores atribuidos al servidor de las capturas. Un punto de comida equivale a medio icono de hambre. No se añade saturación. Los niveles menores de Rage/Gears conservan el efecto fijo descrito en las capturas; el nivel máximo reproduce sus etiquetas II/III.

Los bonus por muerte usan la espada capturada antes de aplicar el daño, aunque una habilidad la consuma. No se activan por flechas, muertes ambientales, aliados, daño cero, eventos cancelados, zonas seguras, SOTW, god o PvP Timer. Los cascos y herramientas se validan también al ejecutar el efecto: poner el enchant por NBT en otro objeto no lo activa. Quitar un casco retira sus efectos en el siguiente ciclo (hasta un segundo), conservando pociones ajenas; los bonus temporales de muerte siguen su duración normal.

`CustomEnchantmentFlowTest.php` prueba las mecánicas con SQLite real y dobles de servidor/eventos. `NativeEnchantmentTest.php` comprueba los nueve registros, las piezas reales y la conservación del enchant al serializar su tag con el NBT del PHAR real de RyzeMP indicado en `RYZEMP_NATIVE_PHAR`; sin él informa SKIP. Esta integración se ejecutó localmente con el paquete coordinado de beta.2, además de `CommandFlowTest.php` con el framework real. La activación visual y el juego siguen pendientes de clientes Bedrock.

## Kits, crates, reclaim y eventos

`/kit create <nombre> <permiso> <formato>` captura inventario y armadura actuales. `/gkit` conserva el formulario selector y un cooldown de cuatro horas por kit/jugador. No se guardan herramientas de selección en kits. La armadura se equipa en huecos libres; el resto se entrega como objetos.

`/crate create` abre un formulario y después un cofre de 27 huecos editable. `/crate place <nombre>` espera que el OP intente romper el bloque elegido. Clic derecho abre una vista de premios; clic izquierdo canjea una llave. **Una llave entrega tres premios aleatorios** por defecto. El vidrio decorativo no es premio. Se conservan nombres, encantamientos y NBT completo.

`/key give <crate> <cantidad>` entrega al administrador; `/key give <jugador|all> <crate> <cantidad>` entrega a otros. `/crate items` añade copias al administrador sin reemplazar su equipo. No se crean kits, crates o reclaims ficticios al arrancar sin datos.

Reclaim captura el inventario mediante su formulario y concede el primer perfil permitido, con cooldown compartido por UUID. `/reclaim get` es una entrega administrativa sin cooldown. `/holo tphere` mueve el holograma de bienvenida en el mundo actual.

KOTH conserva captura **individual**: otro jugador dentro no pausa al capturador. Salir o morir reinicia la captura. El ganador recibe 1–3 llaves KOTH y, si tiene facción, cinco puntos y una captura. Debe existir una crate `KOTH`. Reiniciar conserva el evento y reinicia la captura, sin dar crédito por tiempo offline.

SOTW bloquea daño y oculta enemigos cuando uno está en Spawn/Nether_Spawn. EOTW convierte en espectador al jugador que muere durante el evento; no añade DeathBan ni fuerza todos los claims a raidable. KeyAll entrega al terminar las llaves configuradas en `gameplay.yml`; las crates deben existir antes de iniciarlo. No ejecuta comandos externos de vidas.

## Utilidades y presentación

Home espera 25 s fuera de Spawn y es inmediato dentro; exige home vigente, sin tag ni PvP Timer. Stuck espera 35 s y busca suelo seguro hacia +20/+20. Movimiento en un solo eje también cancela; se revalidan facción, home y combate antes del teleport.

`/brewer` crea seis cofres de pociones cada cuatro horas dentro del claim. Valida que los seis espacios estén vacíos y pertenezcan a la facción. `/rb` consume una copia de muerte y la entrega al administrador; no reemplaza equipo existente. Tiendas: OP escribe `buy` o `sell`, identificador de objeto, cantidad y precio en las cuatro líneas de un cartel. Elevadores: `[elevator]` y `up`/`down`, respetando el mundo y sus límites de altura.

La sidebar muestra siempre `Claim:` con el territorio actual, admite quince filas y actualiza solo cambios. Usa los claims reales y, fuera de ellos, distingue Warzone/Wilderness con la misma zona de protección del núcleo. Spawn y Nether_Spawn se muestran seguros; la facción propia aparece en verde y las ajenas en rojo. Los avisos `Now Leaving`/`Now Entering` se emiten al cambiar de territorio, por movimiento aceptado o teleport, sin referencias a DeathBan ni repeticiones al seguir dentro. `presentation.yml` configura chat, nametags, títulos, líneas y holograma; `messages.yml` permite ajustar ambos avisos. Conserva tokens de GreekRanks como `{{prefix}}`, `{{suffix}}`, `{{player}}`, `{{faction}}`, `{{kills}}` y `{{msg}}`. El chat de facción usa destinatarios del evento nativo.

## Holograma MAP INFO

El holograma de beta.17 usa una partícula por fila, como las crates, con líneas centradas sobre el mismo punto y separación predeterminada de 0.22 bloques. **/holo tphere** coloca la fila inferior a la altura de los ojos; el resto crece hacia arriba. Conserva la ubicación guardada y retira las filas anteriores al moverlo.

En presentation.yml, **welcome-hologram** configura texto, colores y separadores en blanco; **welcome-hologram-line-spacing** configura separación. Reiniciar carga los cambios. El saludo genérico antiguo de dos filas se actualiza automáticamente a MAP INFO, conservando el resto de la configuración. Las listas de texto ya personalizadas se conservan.

| Token del holograma | Valor |
| --- | --- |
| {{player}} | Nombre de cada espectador, con partículas independientes por sesión. |
| {{online}} | Jugadores conectados al servidor. |
| {{max-members}} | Límite real configurado en hcf.yml. |
| {{sotw}}, {{eotw}} | Tiempo restante real, con días cuando corresponda, o Inactivo. |

No son fechas programadas de apertura o fin del mapa. Los tamaños, rosters, alianzas y tienda del servidor de las capturas no se añaden como valores ficticios; el propietario puede escribir esas líneas manualmente en la lista. Solo se reenvían las filas cuyo texto cambia. El holograma espera al chunk enviado a cada jugador; una comprobacion por tick retira las filas al perderlo o cambiar de mundo. La retirada usa la sesion directamente, porque World::addParticle filtra al jugador que ya no tiene el chunk. Ocultar conserva los IDs por fila para recuperarlos al regresar, incluso despues de un teleport o /holo tphere. Desconexion y apagado liberan esas referencias. No registra cargadores de chunks. HologramFlowTest.php y HologramVisibilityTest.php comprueban personalizacion, filtros, retiradas y cincuenta ciclos de carga/descarga con SQLite real y servidor simulado. NativeHologramParticleTest.php contrasta el filtro y los paquetes con el PHAR real de RyzeMP cuando RYZEMP_NATIVE_PHAR esta disponible. Su apariencia visual requiere confirmacion en Bedrock.

## Persistencia y límites

SQLite con **libasynql 4.2.3 incluido y aislado** en el PHAR. `/ec` usa **InvMenu de RyzeCompany instalado con Composer e incluido y aislado**, vinculado al inventario Ender nativo mediante su sincronizador de cambios. No hace falta instalar DEVirion ni un plugin adicional. Facciones, usuarios, rangos, combate, loggers, entregas, kits, crates, eventos, estadísticas y carteles se guardan por entidad en transacciones ordenadas. El trabajador SQL es dedicado; no usa el AsyncPool de RyzeMP. `waitAll()` solo se usa al apagar.

Las entregas se confirman en SQL antes de tocar inventarios y guardan recibos junto al NBT nativo del personaje. Una lectura de confirmación verifica el guardado nativo antes de acreditar o finalizar la entrega. El guardado/lectura del personaje usan las operaciones síncronas públicas de RyzeMP, únicamente durante transiciones críticas; SQL permanece en el trabajador dedicado, sin `waitAll()` durante el juego. Un fallo de persistencia conserva los listeners protectores, bloquea operaciones y nuevas conexiones HCF, y registra el error; no retira la protección de un servidor vivo.

**SQLite, archivos de jugadores y guardado del mundo son almacenes separados.** No existe una transacción única entre ellos. Los drops de loot/overflow se reclaman una sola vez: un cierre abrupto entre esa confirmación y crear/guardar el drop puede perderlo. También deben revisarse errores del proveedor nativo de jugadores. No se promete inmunidad a toda caída de proceso o disco.

La base SQL es compatible con beta.6. No importa automáticamente partidas YAML, inventarios, IDs antiguos o mundos de otros núcleos. Los valores DTR vigentes se conservan: recuperación progresiva de 1800 s, pérdida 1, mínimo −1, por miembro 1, máximo 5. Se ajustan en `hcf.yml`.

## Verificación y compilación

La revisión de beta.25 se contrastó con RyzeMP `9b7ce9192939149cba00b5059f021e625c041238` y su BedrockProtocol fijado. Las dependencias NBT/BinaryUtils de pruebas usan los commits indicados en CI. Los dobles de objetos rechazan factories ausentes de una instantánea de los nombres del registro real, con revisión y hashes en `tests/fixtures/ryzemp-item-registry.json`. Si se prepara el archivo nativo en `.build-deps/ryzemp/generated/item/VanillaItems.php`, la prueba contrasta también su hash y sus métodos mediante reflexión; esta comparación se ejecutó localmente. El job portable usa la instantánea; el job nativo exige acceso al RyzeMP privado. El PHAR incluye el núcleo, libasynql e InvMenu, no el servidor ni las dependencias usadas para simular pruebas. InvMenu se fija a `1035fd9eca0b1ebdd38fc166deb7955406d299e5`; el empaquetador adapta `BlockInvMenuGraphic` al conversor por sesión y a la firma `createBlockUpdatePackets(TypeConverter, array)` de RyzeMP. Se incluyen las licencias y avisos de ambas bibliotecas.

Beta.8 corrige el fallo de arranque de beta.7 al resolver armaduras de cuero: conserva `leather_helmet`, `leather_chestplate` y `leather_leggings` de `classes.yml`, usando las factories nativas `LEATHER_CAP`, `LEATHER_TUNIC` y `LEATHER_PANTS`. No requiere borrar configuración ni datos. La regresión reproduce el fallo anterior con un doble restringido por el registro real y verifica las seis clases.

Beta.9 corrige el bloqueo al primer ingreso: RyzeMP añade el login aceptado a los jugadores online antes de terminar chunks y emitir `PlayerJoinEvent`. El núcleo registra ahora su identidad en `PlayerLoginEvent` y espera a Join para enviar nametag/sidebar. Esto evita consultar el saldo de un usuario todavía sin registrar y detener el núcleo con «Jugador no registrado». `LoginFlowTest.php` reproduce el orden login/online/cinco ticks/Join, verifica movimiento, reconexión y login cancelado con SQLite real y servidor simulado. Conserva configuración y datos existentes.

Beta.10 corrigió la referencia inexistente `BlockTypeIds::END_PORTAL`: el portal real de RyzeMP es `world\dimension\portal\block\EndPortal`, con ID dinámico. Crowbar reconoce esa clase y `EndPortalFrame`, conservando territorio y cargas. `RyzeWorldApiTest.php` comprueba las constantes de bloques/items y factories de bloques usadas en `src` con una instantánea del RyzeMP del reporte (`94fbae770c2c7d417f70ca40ec7b40fb3811d8f1`), contrastada localmente con sus clases nativas por hash y reflexión.

Beta.11 elimina todo el transporte HCF por portales o marcos: RyzeMP gestiona los traslados. Se retiran la detección de marcos, las tareas de transferencia, el retorno propio y las opciones `portal-frames-transfer`, `end-world` y `end-exit` de `gameplay.yml`. Si esas claves quedan en una configuración anterior, se ignoran; no hace falta borrar archivos ni datos. `end-world` de `hcf.yml` sigue identificando el mundo para reglas de claims y `/endplayers`, sin realizar transportes. Las pruebas recorren el movimiento completo con configuraciones antiguas y verifican que portales/marcos no programen teletransportes HCF.

Beta.12 añade la línea permanente `Claim:` y los avisos territoriales que faltaban, también al cargar configuraciones anteriores. El log de `/craft` y `/ec` mostraba rechazo de apertura por el cliente. `/craft` y los menús propios esperan el recibo de entrega de RyzeMP y cinco ticks antes de abrir el inventario nativo; un recibo RakLib confirma transporte, no renderizado. `/ec` usa ahora el envío y confirmación de apertura de InvMenu, sincronizando cada cambio con el Ender nativo, sin depender de guardar al cerrar. Se cancelan solicitudes antiguas y se retiran sus listeners al reemplazar, cambiar de mundo, salir o apagar. Los flujos usan SQLite real, InvMenu y sus sincronizadores reales empaquetados; el registro del handler, el dispatch y la red se simulan. **La apertura visual de ambas ventanas aún debe confirmarse con Bedrock en RyzeMP.**

Beta.13 añade avisos configurables al activar/desactivar cualquiera de las seis clases, una sola vez por cambio, y al morir; salir/apagar conserva una limpieza silenciosa. Las habilidades sincronizan primero la nueva armadura para evitar que el siguiente ciclo retire un efecto recién aplicado. Los clics de Archer/Mage/Bard sobre bloques protegidos también llegan al manejador de clase, manteniendo cancelado el acceso al bloque y revalidando espectador, cooldown nativo y estado pendiente HCF. Se mantienen los costes y el alcance de las habilidades. Hay avisos limitados a uno cada tres segundos para Spawn/Nether_Spawn, god, SOTW, ausencia de enemigos válidos, Archer contra Archer y orientación/cooldown de Rogue. El backstab anuncia la salud real después de aplicar el daño diferido y no lo aplica si el golpe termina cancelado. Los escenarios de flecha y backstab pasan por los listeners en pruebas simuladas; **el reporte original de habilidades requiere confirmación en juego fuera de zonas seguras, sin god y con `/pvp enable` en ambas cuentas**.

Beta.14 completa `/f who`/`info` con home, co-líderes, miembros conectados/desconectados, kills y recuperación de DTR. Conecta los mensajes de facciones, utilidades, crates, reclaim y eventos a `messages.yml`, conservando overrides y añadiendo defaults en memoria a archivos anteriores. Añade avisos de conexión/salida, avisos privados a miembros y muertes ambientales con sonido de trueno; las muertes por mobs conservan su descripción nativa. Las coordenadas siguen gestionadas por RyzeMP.

La revisión final corrige `/near` al área de 200 bloques por eje y admite `Armor` moderno en `/rename`. SecondChance sin cooldown de perla informa sin consumir. Los ítems especiales usados sobre bloques protegidos mantienen cancelado el acceso al bloque; Crowbar respeta además cancelaciones ajenas antes de modificarlo. Los avisos de premios se guardan junto a la entrega y se envían tras su confirmación SQL. Los mensajes de StormBreaker/NinjaShear anuncian sus plazos reales: 2/1 segundos. Se verifican SOTW, EOTW, KeyAll y la entrega de puntos/llaves KOTH mediante eventos simulados; falta la fase de clientes reales descrita en `SERVER_TESTS.md`.

Beta.15 migra los 44 comandos principales, sus subcomandos y aliases a Commando suministrado por RyzeMP. Requiere `CommandMetadata::API_VERSION >= 1`; al cargar en un servidor anterior muestra un error explícito. El PHAR HCF no incluye Commando ni SimplePacketHandler. Se conservan los manejadores de juego, los tokens originales, permisos, formularios e inventarios. La API valida argumentos y anuncia las opciones del cliente, con sugerencias de jugadores conocidos, facciones, zonas, crates, kits, rangos, KOTH y reclaim. Los nombres se refrescan cuando cambia su lista; no consulta SQL sincrónicamente. Los subcomandos administrativos se filtran por permisos y se revalidan al ejecutar.

`CommandFlowTest.php` usa las clases reales del framework y `Command` desde la copia de RyzeMP indicada por `RYZEMP_COMMAND_API_ROOT`, con dobles de servidor/protocolo y SQLite real. Sin esa copia, la prueba informa SKIP; el workflow coordinado de RyzeMP la ejecuta contra su fuente y además comprueba arranque con el PHAR HCF. Las pruebas de paquete/metadata nativos pertenecen al PHPUnit de RyzeMP. Ninguna de ellas confirma la interfaz visual de un cliente Bedrock.

```sh
php -dphar.readonly=0 scripts/build-phar.php
for test in tests/*Test.php; do php "$test" || exit 1; done
```

Requiere PHP 8.1+, `yaml`, `sqlite3`, `mbstring`, `Phar` y las dependencias de prueba preparadas como en `.github/workflows/ci.yml`. CI valida sintaxis, manifiestos, reglas y flujos, NBT, SQLite, fallos de escritura y empaquetado.

Para la fase en servidor instala **un solo** `HardCoreFactions.phar` en el fork PocketMine-MP de RyzeMCBE de pruebas. La matriz final está en [SERVER_TESTS.md](SERVER_TESTS.md). No se ha afirmado que esas pruebas ya se hayan ejecutado.


## Prefijos decorativos (beta.42)

`/prefix` abre la GUI de compra y seleccion con InvMenu. Usa el balance personal
del nucleo o acceso por permiso y muestra un solo prefijo junto al rango,
unicamente en el chat. Configuracion y ejemplos: [docs/PREFIXES.md](docs/PREFIXES.md).

## RyzeMP, InvMenu y Composer

Las dependencias son [`ryzemcbe/ryzemp`](https://github.com/RyzeCompany/RyzeMP) y
[`ryzecompany/invmenu`](https://github.com/RyzeCompany/InvMenu).
Los 62 comandos usan la API nativa de RyzeMP, conservando sus subcomandos,
aliases, permisos y mensajes. [Integracion y compilacion](docs/POCKETMINE_COMMANDO.md).
