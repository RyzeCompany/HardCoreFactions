# Auditoría funcional de beta.15

La integración usa únicamente las clases y firmas de RyzeMP. Los ZIP son referencias funcionales, no dependencias ejecutables ni servidores alternativos.

| Sistema | Funciones del núcleo |
| --- | --- |
| Facciones y territorio | Roles, invitaciones, economía, DTR, claims, opclaim independiente, mapas, subclaims, home/stuck, list/top/focus y administración |
| Combate | PvP Timer, Combat Tag, logout/logger, perlas, manzanas y estadísticas |
| Clases | Bard, Archer, Rogue, Mage, Miner, sus armaduras, energías y habilidades |
| AuraPvP: Ninja | Armadura mixta, Katana por impactos y Super Katana |
| Utilidades registradas | Kits/gkit, spawn/tpa, consultas, comida, reparación, rename, craft/enderchest, brewer, efectos, limpieza, recuperación y entrega de ítems |
| Interacción | Tiendas, elevadores, borde, recogida de drops y encantamientos de armadura; transporte de portales delegado a RyzeMP |
| Eventos | SOTW, EOTW, KeyAll y captura individual KOTH |
| Crates | Formularios administrativos, cofre de premios/edición, llaves NBT, reclaim y hologramas |
| GreekRanks/PurePerms | Formatos de chat/nametag y permisos globales; los rangos no se mezclan con roles de facción |

## Correcciones deliberadas

- `/opclaim` reemplaza exclusivamente `/f opclaim`, por instrucción del usuario. Nether_Spawn recibe la misma protección de PvP que Spawn.
- DeathBan, vidas y revivir quedan fuera por instrucción del usuario, incluido el comando de vidas que ejecutaba KeyAll.
- Combat Tag renueva ambos jugadores. El fuego de proyectiles respeta protección en su evento separado.
- `/logout` completo mantiene la marca de salida segura hasta desconectar. Así se evita crear un NPC después de completar la salida segura.
- Logger guarda token, plazo, salud y estado de muerte; volver o reiniciar no duplica DTR ni limpieza de inventario. NPCs no se guardan también en chunks.
- Mage apunta a enemigos según sus mensajes; el ZIP tiene una condición invertida. Bard no deja de emitir el aura al llegar al máximo de energía. Se comprueba mundo y distancia antes de aplicar efectos.
- Archer aplica **+2 de daño base**. El texto original “+10%” sigue configurable y no describe exactamente ese cálculo.
- Los efectos propios se identifican por instancia y restauran la poción anterior al retirar clase/encantamiento. Los pasivos no borran las habilidades activas en el siguiente ciclo.
- Se añaden los avisos solicitados al activar/desactivar clases y los motivos de bloqueo de habilidades. Un clic en un bloque protegido puede lanzar la habilidad sin habilitar el acceso al bloque; no funciona en modo espectador ni durante confirmaciones de estado HCF. Se sincroniza el cambio de armadura antes de aplicar habilidades para evitar retirar su efecto en el siguiente ciclo. Rogue conserva los sectores cardinales para el backstab, ocho puntos extra y seis segundos de cooldown; su aviso refleja la salud posterior al daño.
- Los contadores de home/stuck/logout se cancelan al moverse en cualquier eje, no solo en dos simultáneamente. Stuck resuelve un suelo seguro y sale también desde Y70.
- Las crates anteriores conservan la cantidad configurada; las seis crates nuevas entregan un premio predeterminado. Los sorteos ponderados no repiten entradas en una apertura y consumen una sola llave. Cada crate admite una unica ubicacion activa.
- Ediciones de crates revalidan OP y versión; una respuesta antigua no sobrescribe cambios nuevos. Las vistas de premios son de solo lectura.
- Las entregas con inventario lleno conservan overflow; no se descartan silenciosamente los objetos que no entran. `/crate items` y `/rb` añaden copias en vez de borrar el inventario del administrador.
- Hotbar Scrambler, Hunger Stealer y Debuff requieren tres golpes sobre el mismo objetivo. El contador del ZIP anunciaba tres pero activaba en el quinto y mezclaba objetivos.
- Guardian Angel usa el umbral anunciado de 1,5 corazones y salud máxima; el código antiguo confundía corazones con HP y fijaba salud 30.
- StormBreaker mueve el casco al inventario de su propietario; no coloca un objeto arbitrario de la mano en el slot de casco. Una pila de herramientas conserva las cargas de las unidades no usadas.
- EggPorts identifica el proyectil lanzado; cambiar de mano después no altera su identidad. Se comprueban protecciones al impacto aceptado. NinjaShear conserva mundo y una ventana de golpe de treinta segundos.
- Hologramas, tiendas, elevadores y marcadores distinguen mundos. Las coordenadas Y usan los límites de RyzeMP, no una altura fija 0–256.
- Brewer verifica sus seis destinos antes de colocar cofres. Las cantidades y precios de tiendas son enteros positivos, sin exponentes, overflow ni ventas que regalen saldo sin objetos.
- Encantamientos personalizados usan IDs nuevos sin pisar registros de RyzeMP. Netherite, mobs y spawners usan las implementaciones modernas del servidor; los spawners nombrados nuevos reciben el intervalo configurado.
- El borde permite regresar hacia dentro si se carga una posición antigua fuera de sus límites. Las operaciones normales no permiten salir.
- Fallar SQL deja el núcleo en estado protegido. Deshabilitar automáticamente el plugin retiraría sus listeners y dejaría claims expuestos.

## Revisión final de ítems y eventos

Se compararon los 22 ítems registrados y los cuatro eventos con los listeners, tareas y configuraciones de las referencias. Esta revisión cierra el traslado de mecánicas dentro del alcance acordado; la ejecución con Bedrock permanece en la matriz final.

| Ítems | Activación y comportamiento conservados |
| --- | --- |
| StormBreaker / NinjaShear | Golpe y uso; casco tras 40 ticks / retorno al último atacante tras 20 ticks, con ventana de 30 s y mundo registrado. Los mensajes usan 2/1 segundos reales |
| AntiTrapper / PotionCounter | Golpe; bloqueo de construcción/interacción durante 20 s con aviso / conteo de curaciones en inventario y Ender Chest |
| EggPorts | Proyectil marcado al lanzamiento; intercambia posiciones al impacto aceptado aunque cambie la mano |
| Strength / Resistance / Cocaina | Uso; efectos propios y ayuda a aliados cercanos del mismo mundo |
| RageMode / PocketBard / Melonite | Uso; combinación y duración de efectos del ZIP |
| SecondChance | Uso; elimina cooldown HCF y nativo de perla. Sin cooldown activo no consume ni inicia temporizador global |
| Firework / PrePearl / TimeWarp | Impulso / retorno en 15 s al uso / retorno en 5 s al origen de perla reciente; callbacks comprueban sesión y estado HCF |
| Crowbar | Rompe portal/marco solo en claim propio autorizado del mundo principal; respeta eventos cancelados. No transporta jugadores |
| Invisible / Portable Bard / Guardian | Invisibilidad 180 s con restauración de armadura al revelar / entidad durante 20 s y pulso cada 6 s / protección de un solo uso al umbral de 3 HP |
| Scrambler / Hunger Stealer / Debuff | Tres impactos consecutivos al mismo objetivo; cambiar de objetivo reinicia el contador |

| Evento | Revisión |
| --- | --- |
| SOTW | Daño e ignición bloqueados; visibilidad en zonas Spawn; retirada al detener/expirar |
| EOTW | Fallecido pasa al modo espectador nativo solo mientras el evento está activo |
| KeyAll | Valida crates; aviso único; Silver 15, Hades 8, Hermes 5, Zeus 4, Swox 2 y Summer 2. Retirada y entregas en una revisión SQL, sin vidas |
| KOTH | Captura individual, reinicio al perder elegibilidad, 1–3 llaves, cinco puntos y una captura; no repite premio tras resolver |

La información completa de facción, los avisos de miembros y los resultados de comandos usan mensajes configurables. Las muertes ambientales tienen formato configurable y trueno mediante `LevelSoundEvent::THUNDER` del BedrockProtocol de RyzeMP; se conserva el mensaje nativo para mobs. Los avisos de premios se persisten con la entrega y se emiten tras confirmarla. Las coordenadas pertenecen a RyzeMP y no se añade una activación HCF.

## Sustituciones de infraestructura

SQLite sustituye los YAML mutables y los guardados/recargas manuales de facciones. `/f save` solicita guardar; la carga se hace una vez al arrancar, antes de permitir sesiones. No se expone `/f load` para sustituir estado activo con una copia antigua. Rangos y presentación se refrescan internamente sin depender de `/reloadranks` de otro plugin.

Beta.46 adapta gkit a menu combinado de 54 slots para interfaz clasica y formularios Pocket. Crates admiten 5, 27 y 54 slots. InvMenu se obtiene con Composer y se empaqueta aislado. Kits, categorias, premios, cooldowns y ubicaciones se guardan en SQLite; [catalogo y comandos](docs/CRATES_KITS.md).

No se copian archivos archivados, clases sin registrar, webhooks, credenciales o integraciones externas de los ZIP. GreekRanks sirve como referencia de presentación; no se incorpora su plugin completo de nicks, tags y comandos adicionales.

## API de comandos nativa

Beta.15 utiliza las clases públicas de Commando integradas en RyzeMP. Hay esquema para los 44 comandos del manifiesto; la sustitución de rutas solo retira comandos pertenecientes al propio HCF. Se conservan aliases, tokens y manejadores. Los argumentos numéricos, opciones y duraciones se validan antes del manejador; los permisos y estados pendientes HCF siguen comprobándose al ejecutar. Se añaden sugerencias dinámicas para nombres y se retiran los comandos al deshabilitar el núcleo. Esta actualización requiere el servidor RyzeMP que suministra la API; el PHAR del plugin no incluye una copia del framework.

## Límites de la auditoría

Las pruebas automatizadas verifican estados y flujos controlados con las dependencias NBT y SQLite reales. No equivalen a un arranque de RyzeMP, tráfico real de Bedrock, IA de mobs ni pruebas con otros plugins. El comportamiento visual de menús, armadura invisible, loggers, portales y la persistencia nativa debe validarse con clientes reales según SERVER_TESTS.md.

Los recibos reducen duplicación entre SQLite y el personaje, pero SQLite no puede confirmar atómicamente archivos de mundo y jugador. La ventana de pérdida de loot/overflow en un cierre abrupto permanece documentada en README; no se presenta como resuelta.
