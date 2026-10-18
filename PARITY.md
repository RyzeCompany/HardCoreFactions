# Auditoría funcional de beta.13

La integración usa únicamente las clases y firmas de RyzeMP. Los ZIP son referencias funcionales, no dependencias ejecutables ni servidores alternativos.

| Referencia | Traslado al núcleo |
| --- | --- |
| Vital: facciones y territorio | Roles, invitaciones, economía, DTR, claims, opclaim independiente, mapas, subclaims, home/stuck, list/top/focus y administración |
| Vital: combate | PvP Timer, Combat Tag, logout/logger, perlas, manzanas y estadísticas |
| Vital: clases | Bard, Archer, Rogue, Mage, Miner, sus armaduras, energías y habilidades |
| AuraPvP: Ninja | Armadura mixta, Katana por impactos y Super Katana |
| Vital: utilidades registradas | Kits/gkit, spawn/tpa, consultas, comida, reparación, rename, craft/enderchest, brewer, efectos, limpieza, recuperación y entrega de ítems |
| Vital: interacción | Tiendas, elevadores, borde, recogida de drops y encantamientos de armadura; transporte de portales delegado a RyzeMP |
| Vital: eventos | SOTW, EOTW, KeyAll y captura individual KOTH |
| Crates | Formularios administrativos, cofre de premios/edición, llaves NBT, reclaim y hologramas |
| GreekRanks/PurePerms | Formatos de chat/nametag y permisos globales; los rangos no se mezclan con roles de facción |

## Correcciones deliberadas

- `/opclaim` reemplaza exclusivamente `/f opclaim`, por instrucción del usuario. Nether_Spawn recibe la misma protección de PvP que Spawn.
- DeathBan, vidas y revivir quedan fuera por instrucción del usuario, incluido el comando de vidas que ejecutaba KeyAll.
- Combat Tag renueva ambos jugadores. El fuego de proyectiles respeta protección en su evento separado.
- `/logout` completo mantiene la marca de salida segura hasta desconectar. Vital podía quitarla antes y crear el NPC igualmente.
- Logger guarda token, plazo, salud y estado de muerte; volver o reiniciar no duplica DTR ni limpieza de inventario. NPCs no se guardan también en chunks.
- Mage apunta a enemigos según sus mensajes; el ZIP tiene una condición invertida. Bard no deja de emitir el aura al llegar al máximo de energía. Se comprueba mundo y distancia antes de aplicar efectos.
- Archer conserva **+2 de daño base**, la operación ejecutada por Vital. El texto original “+10%” sigue configurable y no describe exactamente ese cálculo.
- Los efectos propios se identifican por instancia y restauran la poción anterior al retirar clase/encantamiento. Los pasivos no borran las habilidades activas en el siguiente ciclo.
- Se añaden los avisos solicitados al activar/desactivar clases y los motivos de bloqueo de habilidades. Un clic en un bloque protegido puede lanzar la habilidad sin habilitar el acceso al bloque; no funciona en modo espectador ni durante confirmaciones de estado HCF. Se sincroniza el cambio de armadura antes de aplicar habilidades para evitar retirar su efecto en el siguiente ciclo. Rogue conserva los sectores cardinales de Vital, ocho puntos extra y seis segundos de cooldown; su aviso refleja la salud posterior al daño.
- Los contadores de home/stuck/logout se cancelan al moverse en cualquier eje, no solo en dos simultáneamente. Stuck resuelve un suelo seguro y sale también desde Y70.
- Una llave de crate produce tres sorteos. Se corrige la triple resta de llaves del bucle del ZIP. Los argumentos de `/key give` se validan antes de generar objetos.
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

## Sustituciones de infraestructura

SQLite sustituye los YAML mutables y los guardados/recargas manuales de facciones. `/f save` solicita guardar; la carga se hace una vez al arrancar, antes de permitir sesiones. No se expone `/f load` para sustituir estado activo con una copia antigua. Rangos y presentación se refrescan internamente sin depender de `/reloadranks` de otro plugin.

Se conservan las interfaces de usuario relevantes: gkit y configuración mediante formularios; crates mediante cofre nativo de 27 slots; craft y enderchest mediante inventarios nativos. No se requieren plugins externos de inventarios, cooldowns, permisos o crates.

No se copian archivos archivados, clases sin registrar, webhooks, credenciales o integraciones externas de los ZIP. GreekRanks sirve como referencia de presentación; no se incorpora su plugin completo de nicks, tags y comandos adicionales.

## Límites de la auditoría

Las pruebas automatizadas verifican estados y flujos controlados con las dependencias NBT y SQLite reales. No equivalen a un arranque de RyzeMP, tráfico real de Bedrock, IA de mobs ni pruebas con otros plugins. El comportamiento visual de menús, armadura invisible, loggers, portales y la persistencia nativa debe validarse con clientes reales según SERVER_TESTS.md.

Los recibos reducen duplicación entre SQLite y el personaje, pero SQLite no puede confirmar atómicamente archivos de mundo y jugador. La ventana de pérdida de loot/overflow en un cierre abrupto permanece documentada en README; no se presenta como resuelta.
