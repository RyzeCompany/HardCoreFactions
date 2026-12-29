# AirDrops integrados en HCF

Beta.33 adapta Greek AirDrops a la API de RyzeMP y los servicios del núcleo. No requiere Vital, otro AirDrops ni otra copia de InvMenu. El dispensador compartido conserva nueve espacios; el editor administrativo conserva el cofre doble de 54 espacios. El catálogo inicial ahora contiene ocho premios Vanilla moderados (obsidiana, oro, diamantes, perlas, manzanas, esmeraldas, varas de blaze y mesa de encantamientos). **Solo se instala cuando no existe un registro `airdrop-loot/default` en SQLite**; si un administrador lo dejó vacío o lo modificó, no se repone automáticamente.

| Comando | Resultado |
| --- | --- |
| `/airdrops give <jugador> <cantidad>` | Entrega tokens al jugador conectado. Cantidad 1–2304, dividida en pilas nativas. Admite consola. |
| `/airdrops giveall <cantidad>` | Entrega esa cantidad a cada conectado. Admite consola. |
| `/airdrops item chance <0-100>` | Asigna la chance al objeto de la mano. |
| `/airdrops item command <comando>` | Añade un comando literal al objeto de la mano. Máximo 32 por entrada; no sustituye variables. |
| `/airdrops loot` | Edita y guarda el loot al cerrar el cofre doble. Los objetos sin chance reciben 100% por defecto. |
| `/hcf reload` | Valida los once YML y aplica `airdrops.yml` a futuras activaciones. |

Todos los comandos AirDrop requieren `airdrops.command`, predeterminado OP; `/airdrop` es alias. El uso del token no necesita permiso administrativo.

Para configurar: colocar el premio con su cantidad en `/airdrops loot` y cerrar para guardarlo. Si no tiene chance, recibe 100% automáticamente y conserva ese valor al reabrir. Para otro porcentaje, sostenerlo y usar `/airdrops item chance <0-100>` antes de colocarlo; un valor explícito, incluido 0%, se conserva. Los comandos se añaden si corresponde. Los metadatos de edición no se entregan en el premio. Un editor abierto antes del guardado de otro administrador se rechaza al cerrar; debe reabrirse. Cerrar por cambio de mundo, reemplazo de menú o apagado descarta esa edición incompleta.

## Despliegue y sorteo

Click derecho sobre un bloque con el token. Por defecto se exige una distancia tridimensional de 392 bloques al spawn seguro del mundo y una columna libre de 20 bloques. Se respetan claims, subclaims, altura, destinos reservados y estados pendientes del jugador. El token se consume mediante el outbox confirmado, luego aparecen un cohete naranja de estrella sin daño y el holograma de la API común. Tras 40 ticks comienza una caída visual de 12 bloques durante 12 ticks. El dispensador aterriza un bloque encima del clic; el holograma dura 320 ticks desde la activación, sin eliminar el contenedor al terminar.

Se conserva el **umbral compartido** del original, con un algoritmo finito: se elige un umbral entero entre 1 y la chance positiva máxima, se filtran las entradas cuya chance alcanza el umbral y se seleccionan hasta nueve sin repetir una entrada. Estas chances no son tiradas independientes. Una entrada de 0 queda excluida; una tabla vacía o toda a 0 rechaza la activación sin consumir el token. Una única entrada elegible funciona. Si existen más de nueve elegibles, cada entrada puede quedar fuera por el límite del dispensador.

El sorteo se fija antes de consumir el token y no cambia al reiniciar. Si el destino se ocupa o cambia a un claim que impide construir antes del aterrizaje, se cancela y reembolsa un token al dueño a través del outbox, incluso si está desconectado. La animación no mueve bloques reales por la columna ni sobrescribe el obstáculo. El tiempo transcurrido continúa durante la desconexión; la materialización espera a que el mundo y chunk estén cargados.

## Persistencia y límites

`airdrop-loot` y `airdrops` son colecciones SQLite del mismo StateStore/libasynql. Los despliegues conservan dueño, posición, fase, premios sorteados, comandos y configuración de origen. La recarga no reemplaza ese estado operativo ni el loot SQL.

El tile nativo `HCFAirDrop` se presenta al cliente como `Dispenser`. Su inventario visible es una copia del contenido SQL; **el NBT del chunk guarda el identificador y una lista Items vacía**. Así, un snapshot antiguo del mundo no puede revivir premios retirados. Al cargar se reconstruye desde SQL; los tiles huérfanos se eliminan sin soltar contenido. Se conservan los dispensadores vanilla ajenos.

Retirar, depositar y romper se serializa por contenedor. La transacción nativa se cancela y se aplica mediante outbox con recibo en el personaje; el cambio de contenido y el reconocimiento del recibo comparten una revisión SQL. Los depósitos agregan las cantidades de pilas idénticas antes del débito. Al romper se entregan el contenido y un dispensador normal. Tolvas y explosiones no extraen el inventario SQL. Las operaciones no bloquean el juego esperando al trabajador SQL.

Los comandos asociados se reclaman en SQL al aterrizar y se despachan una vez desde consola antes de exponer el contenedor. Nunca se ejecutan al arrancar, abrir el editor o sortear. Como SQLite y un comando arbitrario de otro plugin no comparten transacción, una caída del proceso entre reclamar y despachar puede omitir ese comando; se prioriza no repetirlo. Un comando rechazado se registra y no se reintenta. El overflow del inventario usa la política existente del outbox: reclamación SQL antes de soltar al mundo, con la misma posible pérdida si el proceso cae en esa ventana.

## Validación

Las pruebas cubren tabla vacía/0, premio único, máximo nueve, metadatos, editor concurrente, permisos, comandos nativos, retiros simultáneos, depósitos, rotura, rollback, bloqueo tardío, recuperación antes/después del recibo nativo y antes/después del reconocimiento SQL. La integración nativa comprueba inventario de nueve espacios, NBT y tipo cliente con clases reales de RyzeMP. CI construye las entidades y el tile en el servidor real y exige `HCF_AIRDROP_OK slots=9 sql-loot=1 cosmetic=1`.

La matriz Bedrock de `SERVER_TESTS.md` verifica aspecto, interacción y latencia con clientes reales. Las pruebas automáticas no sustituyen esa fase.
