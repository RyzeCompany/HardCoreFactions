# Pruebas finales en RyzeMP

## Regresión de inventarios de beta.34

1. Ejecutar `/airdrops loot`, abrir el catálogo de abilities y una crate; comprobar que ninguna ventana cierra el servidor.
2. Cerrar y reabrir el editor de loot; verificar que conserva los objetos configurados.
3. Desplegar un AirDrop y retirar/depositar objetos con dos jugadores; verificar que no se duplican ni desaparecen premios.
4. Comprobar que una tolva no puede extraer ni introducir objetos en un AirDrop.
5. Descargar y volver a cargar el chunk del AirDrop; comprobar recuperación del dispensador y su contenido.


## Regresiones de integridad de beta.32

- Con dos jugadores, iniciar una comida o tensar un arco antes de que consola entregue una ability/kit/llave. Con una cola SQL demorada en un entorno de prueba, confirmar que finalizar el consumo o disparar se rechaza hasta cerrar la entrega; después debe funcionar normalmente.
- Programar un backstab Rogue o daño extra Ninja y provocar una entrega al atacante o víctima antes del siguiente tick. No debe aplicarse daño directo mientras se confirma su inventario.
- Repetir autosave y cierre controlado entre el recibo nativo y el acuse SQL. Reconectar debe conservar comida y premio exactamente una vez, sin detener HCF por evidencia de inventario incoherente.
- En Wilderness, intentar editar frente y reverso de una tienda con un jugador sin OP. Ambas ediciones deben rechazarse y la tienda debe seguir operativa. OP conserva su edición normal.
- Abrir formularios de crates/reclaim y selector de kits: comprobar crear, cancelar y seleccionar. Los inputs vacíos deben dar la validación normal; una respuesta de estructura inválida debe rechazarse antes del callback.

La batería automática incluye estas regresiones con SQLite/NBT reales y servidor simulado. Las pruebas nativas verifican el descubrimiento de los dos eventos finales en RyzeMP. No sustituyen esta comprobación de red/juego.


## Efectos del NPC de beta.31

- Probar `/abilities npc list`, `list emotes` y `list particles` con y sin NPC; 18 emotes y seis diseños, `none`, selección actual o aviso de NPC ausente. Verificar sugerencias propias para setemote, setparticle y list; un jugador sin permiso administrativo no debe verlas ni ejecutarlas.
- Conservar SQLite y los YML al actualizar. Un NPC anterior debe mantener ubicación, skin y holograma, con efectos apagados. Activar cada emote y diseño; el cambio se aplica después de confirmar SQL. Comprobar el aspecto de los seis patrones y que los emotes se ven en clientes Bedrock de distintas versiones; la codificación correcta no garantiza que cada cliente incluya todos los recursos de animación.
- Combinar `setemote wave` y `setparticle flame`; a 20 TPS, el saludo se repite cada 8 s y el patrón se emite cada 0,2 s. Probar nombres inválidos, setter sin valor y `none`: no deben mover al NPC ni cambiar su skin. `none` deja terminar la animación y las partículas ya emitidas.
- Mover el NPC con `tp`/`teleport`, también entre mundos; efectos y holograma siguen su posición, sin emisiones nuevas en el mundo anterior. Dos cuentas deben ver una entidad; descargar y recibir chunks, reconectar y retirar todos los espectadores detiene/restaura las emisiones apropiadas.
- Editar ambos `npc.effects.*.interval-ticks`, ejecutar `/hcf reload` y comprobar que se aplican sin perder selecciones. Un intervalo inválido rechaza toda la recarga. Reiniciar, visitar el NPC, eliminarlo y crear otro: restaura las selecciones al reiniciar y comienza en `none` tras recrearlo.
- CI exige `HCF_NPC_EFFECTS_OK emotes=18 particles=6` al construir/mover/cerrar un NPC real. Las pruebas de flujo comprueban COMMIT, rollback, reinicio, recarga y limpieza; las nativas verifican los 18 emotes y las partículas reales, sin sustituir sus métodos por dobles.

Validación visual completa pendiente. Beta.31 pasó 56 scripts y 1.421 comprobaciones locales sin SKIP, incluido el registro real de los 19 listeners, el contrato de espectadores de Human y los emotes/partículas nativos de RyzeMP. La integración automática requiere `SUBMODULE_TOKEN` con lectura a RyzeMP, BedrockProtocol y BedrockData; el resultado del último commit en Actions incluye arranque y ciclo de vida de los hologramas y del NPC nativo. Usar un servidor de pruebas, una sola copia del PHAR, base respaldada y al menos tres cuentas. Registrar errores de consola y resultados antes de considerar una versión estable.

## API común de hologramas de beta.30

- Actualizar conservando todos los YML y SQLite. Ver juntos `/holo`, una crate y el NPC: deben mantener textos, orden de filas, altura y separación. Mirarlos desde dos cuentas y comprobar personalización sin nombres mezclados.
- Desde una cuenta, descargar/recibir chunks, cambiar de mundo, teletransportarse y reconectar. La segunda conserva sus textos sin parpadeos; la primera recupera una copia por fila. Repetir en clientes Bedrock antiguos y modernos.
- Editar cada configuración y ejecutar `/hcf reload`. Quitar filas y dejarlas vacías; no deben quedar textos anteriores. Eliminar una crate o el NPC conserva los otros hologramas; moverlos retira el texto de la ubicación previa.
- Para futuros consumidores, usar `HOLOGRAM_API.md`: probar `createAt()` y `attachTo()` con otra entidad, actualización de líneas y cierre. Un duplicado debe rechazarse conservando el registro anterior. Verificar limpieza al apagar y reconstrucción desde los datos del consumidor tras reiniciar.

## Holograma del NPC de beta.29

- Sustituir el PHAR y reiniciar conservando SQLite y `special-items.yml`. El NPC ya creado debe recuperar sus líneas sobre la cabeza sin ejecutar despawn/spawn. Comprobar textos, altura, espacios en blanco y separación configurados.
- Repetir con dos cuentas: ambas deben ver una sola copia del holograma. Una descarga el chunk, vuelve, cambia de mundo y reconecta; la otra mantiene sus líneas sin parpadeos ni duplicados.
- Usar `/abilities npc tp` o `teleport`, también hacia otro mundo: retirar las líneas anteriores y mostrarlas junto al NPC. Ejecutar `/hcf reload` tras editar el texto y comprobar que el siguiente ciclo muestra el nuevo holograma sin duplicarlo. `despawn` debe retirar entidad y líneas para ambas cuentas.

## Abilities, NPC y recarga de beta.28

- Confirmar retirada de `/items`. Probar catálogo público `/abilities` en Bedrock con clientes antiguos y modernos; 54 huecos, título/borde, las 22 abilities, lores y cierre. Intentar retirar, arrastrar, apilar y mover objetos; no debe conceder ninguno. Reabrir, cerrar, cambiar de mundo y salir durante la apertura.
- Probar `/abilities give`, `giveall <jugador> <cantidad>` y `giveall all <cantidad>` desde jugador y consola, nombres entre comillas, valores 0/negativos/decimales/fuera de límite y destino ausente. Comprobar cantidades, cargas, overflow y reconexión. Verificar sugerencias y subcomandos ocultos a jugadores sin permiso.
- Crear NPC, intentar otro spawn y repetir antes del COMMIT. Debe existir uno global. Tocar y golpear abren catálogo; daño ambiental/PvP no lo mata. `/clearentitys` lo conserva. Reiniciar y visitar el chunk: restaura una única entidad y skin.
- Editar holograma NPC con varias filas, espacios vacíos, altura y separación. Descargar/cargar chunk 50 veces, probar dos jugadores, viajar entre mundos y ejecutar tp/teleport/despawn. No deben quedar líneas antiguas; tp conserva el mismo NPC. Probar cancelación de EntityTeleportEvent.
- Editar los diez YML y ejecutar `/hcf reload` durante cooldowns, combate, logger pendiente, un evento y una entrega. Verificar cambios de configuración y preservación del estado activo. Cambiar título, borde y lores con catálogo abierto: se cierra y la siguiente apertura usa la configuración nueva. No duplica tareas ni listeners.
- Introducir un error YAML o una herencia circular en el último archivo: toda la configuración anterior debe mantenerse. Revisar error con archivo/campo, permisos y respuesta de consola. Las definiciones de rangos del YML se actualizan; asignaciones de jugadores y rangos adicionales SQL se conservan.

## Lore de partner items en beta.27

- Personalizar `items.stormbreaker.lore` en `special-items.yml` con colores, líneas vacías y los cuatro campos. Recargar con `/hcf reload` y ejecutar `/abilities giveall`; revisar las 22 habilidades y su descripción en Bedrock.
- Gastar cargas de herramientas y comprobar que solo cambian los campos dinámicos. Repetir con una pila de herramientas: la unidad usada y las demás conservan sus cargas reales. La última carga consume el objeto; los consumibles de `uses: 0` siguen gastando una unidad.
- Probar `lore: []`, YML sin ninguna clave lore y archivos parcialmente actualizados. Deben respetarse los textos personalizados, nombres, cooldowns e ítems retirados. La carga no reescribe el archivo. Un lore de tipo incorrecto debe señalar `items.<id>.lore`.
- Guardar objetos en kits, crates y cofres; reiniciar y obtenerlos de nuevo. Conservan el lore guardado; al usar una herramienta se aplica la plantilla cargada sin perder identidad ni recargar usos. Revisar inventario lleno, overflow y desconexión durante entrega.

## Presentación de beta.26

- Comprobar `/f who` propio, por nombre de facción y por jugador; repetir `/f info`, `/f show` y `/f i` desde consola y jugador. Validar cabecera, Home definido/ausente y conectados/miembros totales.
- Probar líder, varios co-líderes y miembros con nombres largos, conectados y desconectados. Cada jugador debe figurar una vez, con su marcador y kills. Las listas continúan sin cortar nombres; confirmar lectura en el chat de Bedrock con escalas de interfaz distintas.
- Probar DTR completo, parcial, cero y negativo: barra limitada a diez segmentos, máximo real y Raidable correcto. Regen solo aparece con recuperación activa y desaparece al completarla o congelarla. Confirmar kills de miembros actuales, balance, puntos y capturas KOTH reales.
- Actualizar con el `messages.yml` predeterminado de beta.25: recibe la ficha nueva sin borrar el archivo. Repetir con una plantilla personalizada, que debe conservarse; verificar traducciones de filas y marcadores personalizados.

## Regresiones de beta.25

- Con una facción raidable (DTR −1 y cero), intentar `/f disband`, `/f leave` y `/f unclaim`: deben conservar facción, miembros y claim. Los comandos administrativos `forcedisband` y `forceleave` mantienen su excepción. Tras recuperar DTR positivo, comprobar abandono y disolución normales.
- En una copia de pruebas, cancelar `PlayerDataSaveEvent` o provocar un fallo del proveedor durante una venta y un premio. No debe confirmarse dinero ni eliminarse el outbox; HCF conserva sus protecciones y registra el error. Reparar el guardado y reiniciar: completar una sola operación. Si otro plugin alteró el inventario guardado, restaurar el personaje válido antes de continuar; un recibo incoherente debe mantener el bloqueo tras reiniciar. No modificar ni truncar la base activa.
- En KOTH probar espectador, creativo, god, Spawn, SOTW, PvP Timer y confirmaciones pendientes. Ninguno inicia ni conserva captura. Cambiar de estado al vencer el contador no entrega llaves/puntos; volver a ser elegible inicia un contador nuevo.
- En EOTW morir desde supervivencia/aventura; detener y expirar el evento; repetir desconectado y tras reinicio. Restaurar el modo original únicamente para los espectadores marcados por ese evento. Un espectador previo o un cambio administrativo posterior no debe ser sobrescrito. Los espectadores creados por beta.24 sin recibo no pueden identificarse automáticamente: corregir su modo de forma administrativa si corresponde.
- Configurar temporalmente eventos/reclaim de uno y varios días: scoreboard y mensajes deben mostrar la duración sin volver a `00:00:00` a las 24 horas.
- La integración automática nativa requiere `SUBMODULE_TOKEN`. Su arranque usa datos temporales y verifica 46 comandos, SQL listo y lectura de confirmación por el proveedor real. Esa prueba no sustituye esta matriz visual con clientes Bedrock.

| Bloque | Comprobaciones |
| --- | --- |
| Comandos nativos | Instalar RyzeMP con CommandMetadata API 1 y HCF beta.28; comprobar los 46 comandos, aliases, argumentos, errores y sugerencias de nombres; crear/eliminar facción, crate, kit, rango, KOTH y Conquest y comprobar actualización; nombres con espacios entre comillas; consola; subcomandos administrativos ocultos/denegados sin permiso; clientes antiguos y modernos sin afectar comandos tradicionales |
| Arranque | Carga de SQL antes de aceptar sesiones; sin plugins externos; actualización desde beta.6 y segundo reinicio |
| Ingreso | Primer login con chunks lentos: sin «Jugador no registrado» durante la carga; caminar al terminar; sidebar tras entrar; reconexión conserva saldo y facción |
| Facciones | Crear/invitar/aceptar/rechazar, límites de ocho miembros, roles y permisos, kick/leave/disband, list/top/focus y persistencia; `/f who` con HQ, co-líderes, kills, conectados/desconectados y regen DTR |
| Claims | OP sin facción: `/god`, `/opclaim`, dos esquinas, `/opclaim Spawn`; repetir con Nether_Spawn en Nether; no cobro ni facción artificial. Desactivar god y proteger un KOTH grande con `/opclaim`: seleccionar (575, 90, 425) y (425, 90, 575), confirmar `/opclaim Fungus`; repetir con diagonal mayor de 250 en una zona libre. Debe admitir ambos, proteger construcción y conservar PvP; comprobar solapamientos y persistencia tras reinicio |
| Protección | Spawn y Nether_Spawn: daño ambiental, cuerpo a cuerpo, flechas y fuego, atacar desde dentro, puertas/cofres/cubos, OP sin god; roads con PvP |
| Claims normales | Coste, banco insuficiente, solapamientos, límite, cancelación/muerte/desconexión/cambio de mundo y conservación de azada normal |
| Mapas/subclaims | Encender/apagar mapa, reenvío de chunks, cambio de mundo, cofre doble, propietario/miembro/líder, soporte y raidable |
| DTR | Muerte, raidable, recuperación, cambios administrativos y reinicio con plazo vigente |
| PvP Timer | Primera entrada y respawn, pausa segura, pickup, entrada a claim por movimiento/perla y `/pvp enable` persistente |
| Combat Tag | Renovación de ambos por melee/flecha, terceros, aliados, ataques cancelados, entrada a zona segura por movimiento/teleport, muerte y reconexión |
| Logout/logger | Salida completa sin NPC; salida normal fuera de Spawn con NPC; 60 HP/27,5 s; aliados/protección, reconexión sobreviviente, muerte NPC y reinicio |
| Muerte logger | DTR/estadística/loot una vez; borrar todas las ranuras/XP al volver; volver de nuevo con equipo nuevo; muerte por ambiente y proyectil |
| Clases | Seis armaduras: aviso único de activación/desactivación, cambio directo y muerte; pieza faltante, energías, efectos pasivos/activos, mundo/distancia, aliados/enemigos, PvP Timer/SOTW, cambio de armadura y poción externa; azúcar/pluma Archer y hechizos Mage tanto al aire como sobre puerta/cofre protegido sin abrir el bloque; habilidad inmediatamente al reequipar; mensajes de motivos sin spam |
| Archer/Rogue/Ninja | Marca y bonus, backstab/orientación/cooldown/atribución de muerte, quince impactos de Katana y expiración |
| Consumibles | Perla 15 s, normal 30 s, encantada 1 h, efectos/comida, uso cancelado, SecondChance con/sin cooldown sin consumo incorrecto y persistencia |
| Kits | Crear/editar/eliminar, formulario, permiso cambiado mientras está abierto, cooldown, armadura ocupada, inventario lleno y reinicio |
| Crates | Formulario y cofre editable; preview sin retirar premios; colocación en varios mundos, llaves por NBT, tres sorteos por llave, vacío, duplicar clic y editor antiguo; mensajes de premios tras confirmación y después de reconectar |
| Entregas | Inventario lleno/overflow, desconexión entre confirmaciones, reinicio después del guardado nativo, ventas sin objetos y saldo una vez |
| Reclaim/hologramas | Captura de inventario, primer perfil permitido, cooldown global persistente, entrega admin, movimiento de holograma y recarga de chunks |
| KOTH | Crear área, iniciar/detener, expulsión/muerte del capturador, otro jugador dentro sin pausa, llaves y puntos, reinicio sin captura offline |
| Eventos | SOTW daño/visibilidad y fin; EOTW muerte a espectador; KeyAll requisitos, cancelación, entrega conjunta y reinicio |
| Utilidades | Permisos y consola; `/craft` 3×3 y `/ec` con InvMenu: depositar/retirar, cambios visibles al abrir un Ender real, autosave, reconectar y reiniciar; separación entre jugadores; confirmar apertura de ambas ventanas, cerrar/repetir rápido/cambiar de mundo durante apertura y sin ventanas tardías; fix/rename/feed/autofeed, brewer sin sobrescribir bloques, rollback una vez y limpieza sin borrar loggers |
| Ítems especiales | Los 22 de `/abilities giveall`: consumos/cargas/cooldowns; efectos negativos solo en impactos aceptados; casco, hotbar, TP, guardián, portable bard e invisibilidad con armadura |
| Mundo | Borde y regreso desde fuera; portales con transporte nativo RyzeMP; pisar marcos no teletransporta incluso con configuración anterior; Crowbar en portal/marco propio y ajeno; spawners nombrados, drops a inventario y sobrantes al suelo, tiendas y elevadores por mundo |
| Presentación/rangos | `Claim:` visible sin contadores; Warzone/Wilderness/Spawn/Nether_Spawn/facciones; avisos de entrada/salida sin spam ni DeathBan, también por teleport; chat y nametag con rangos, facción privada, sidebar sin parpadeos y límite de filas, focus, muertes ambientales/PvP con trueno, Join/Quit personalizables y avisos privados de miembros sin duplicados; overrides de messages.yml anterior; coordenadas a cargo de RyzeMP; permisos heredados/individuales tras reinicio |
| Fallos | En una copia de pruebas, simular error SQL y confirmar bloqueos, conservación de listeners y mensaje de consola; reparar antes de continuar |

Las duraciones pueden acortarse temporalmente en las configuraciones de la copia de pruebas. Verificar la hora de la encantada y los valores definitivos antes de restaurar ajustes. No afirmar garantías de caída de disco a partir de un reinicio normal.
# Custom enchants de beta.16

Aplicar con `/enchant <jugador> <nombre> <nivel>`, sosteniendo casco/pico/espada, y después equipar el casco o usar la herramienta. No hay compra ni tienda.

- `glowing 1` y `water_breathing 1`: comprobar visión nocturna y respiración bajo agua. Quitar casco y comprobar retirada; repetir con una poción previa.
- `implants 1`: bajar hambre y caminar por el suelo; con defaults recupera medio icono cada 5 s. Inmóvil, volando y sin el casco no debe alimentar.
- `nutrition 1`: con hambre, golpear enemigos sin protecciones; con defaults tiene 20 % de recuperar medio icono por golpe. Ataques cancelados, aliados y flechas no alimentan.
- `gappler 1`: consumir manzana dorada normal con el casco equipado; cooldown 20 s. Sin casco, 30 s. Encantada, 3600 s en ambos casos.
- `smelting_touch 1`: picar hierro/oro/cobre normal y de pizarra con Fortune y Silk Touch. Debe entregar mineral cocinado conservando cantidades y sin duplicar drops; probar escombros ancestrales, protección de claims y pico sin enchant.
- `recover 1`, `rage 2`, `gears 3`: aplicarlos a una espada y matar a un enemigo sin protecciones. Con defaults, regeneración II 5 s, absorción I 120 s, fuerza II 10 s y velocidad III 30 s. Una flecha con espada en mano o una muerte ambiental no activa bonus.
- Guardar una pieza encantada en kit/crate, reconectar y reiniciar; comprobar persistencia y funcionamiento. Verificar también el nombre/tooltip que muestra cada versión del cliente Bedrock.
# Holograma MAP INFO de beta.17

- Actualizar el plugin y reiniciar conservando datos. El saludo genérico anterior debe pasar a MAP INFO; un texto ya personalizado debe conservarse.
- Usar /holo tphere como OP. La fila inferior queda a la altura de tus ojos; comprobar líneas centradas, colores y separadores en blanco, con la separación de las crates.
- Mirarlo desde dos cuentas: cada una debe ver su nombre. Revisar miembros/conectados y SOTW/EOTW; los eventos inactivos no deben mostrar fechas ficticias.
- Mover el holograma, salir del rango del chunk y volver, cambiar de mundo y regresar, reconectar y reiniciar. No deben quedar textos duplicados ni filas en el mundo equivocado.
- Editar welcome-hologram y welcome-hologram-line-spacing en presentation.yml y reiniciar. Comprobar el texto propio sin perder sidebar/chat ni la ubicación.

# Combat Logger de beta.19

- Desconectarse fuera de Spawn con otra cuenta mirando: debe aparecer el aldeano con 60 HP, sin error de EntityFactory ni detener el núcleo. Ejecutar un comando HCF desde la cuenta que sigue conectada.
- Reconectar mientras vive: retirar el aldeano y conservar inventario, armadura y salud. Repetir dejando que un enemigo mate al logger; comprobar drops y resolución de muerte una sola vez.
- Reiniciar antes de los 27,5 s con un logger vivo y herido: conservar su salud y vencimiento original mediante SQL, sin aldeanos duplicados por chunks. Comprobar también autosave y retirada al vencer.

# Holograma MAP INFO de beta.23

- Reemplazar el PHAR y reiniciar el servidor para que las sesiones anteriores se cierren. Conservar presentation.yml y la base de datos; no hace falta repetir /holo tphere.
- Con dos cuentas viendo el holograma, alejar solo una hasta descargar el chunk y regresar al menos diez veces. Debe desaparecer al salir y recuperar una sola copia por linea al volver; la otra cuenta mantiene su holograma personalizado.
- Repetir con SOTW/EOTW activos y cuando terminen: las filas deben mostrar el valor actual sin texto anterior superpuesto. Cada cuenta debe ver su propio nombre.
- Teletransportarse lejos y cambiar de mundo; volver al spawn y comprobar que las filas reaparecen una sola vez. Repetir desconectando y reconectando.
- Usar /holo tphere en otro chunk y mundo: retirar las filas antiguas para todos, mostrar en la nueva ubicacion solo a quienes recibieron el chunk y conservar esa ubicacion despues de reiniciar.

# Portable Bard de beta.22

- Obtener el item con `/abilities giveall` y activarlo tocando un bloque y usando el aire, respetando su cooldown: debe aparecer el zombie con armadura dorada sin error de EntityFactory ni cierre del servidor.
- Comprobar consumo del item, efectos y retirada al terminar los veinte segundos. Repetir tras autosave y reinicio; no deben quedar bards guardados ni duplicados en los chunks.

# Conquest de beta.20

- Crear `/conquest create Arena`. Para cada color, usar `/conquest setzone Arena red|blue|green|yellow`, seleccionar dos bloques y repetir el mismo comando para confirmar. Revisar autocompletado de arenas/colores, cancel, seleccion KOTH/opclaim incompatible, mundo distinto y solapamientos. Proteger el recinto por separado con `/opclaim`.
- `/conquest start Arena` requiere OP y las cuatro zonas. Sin OP solo deben verse y ejecutarse list/status. Probar consola, SOTW, arena inexistente, segundo inicio y bloqueo de edicion mientras corre.
- Con dos facciones y varios jugadores: cuatro zonas simultaneas; +1 cada 30 s; dos miembros de la misma faccion en zonas distintas suman dos puntos. Un rival dentro no pausa el contador: debe sacar al capturador. Relevarlo, salir, teleport, morir o desconectarse reinicia esa captura.
- Probar jugadores sin faccion, PvP Timer, god, creativo/espectador y Spawn. No deben puntuar. Verificar bloques de esquina y superficie, altura y mundo correcto.
- Con puntos acumulados, comprobar -20 por muerte normal y por muerte confirmada del Combat Logger, en cualquier mundo, sin bajar de cero. Desconectarse sin morir no resta. Cambiar/disolver/recrear faccion no debe transferir capturas o puntuaciones.
- Reiniciar con puntos y capturas a medias: conservar puntos, zonas y reglas originales; comenzar todos los contadores desde cero, sin sumar tiempo offline. Ejecutar KOTH simultaneo y comprobar que ninguno sobrescribe al otro.
- Conquest debe mostrar objetivo, puntos propios, lider y cuatro zonas en la sidebar con presentation.yml existente, sin superar quince filas. Comprobar cambios de lider y finalizacion.
- Configurar temporalmente un objetivo pequeno y premios en conquest.yml: al ganar, sumar winner-faction-points una vez y entregar winner-keys de winner-crate al lider. Probar lider offline, inventario lleno y reinicio antes/despues de reclamar; no duplicar premios ni contar captura KOTH. Defaults: sin premios de ranking ni llaves.
- `/conquest stop` no premia y deja de puntuar. En una copia de pruebas, simular fallo SQL durante la victoria: rollback, sin anuncio de victoria ni premios, manteniendo protecciones del nucleo. Verificar recuperacion del evento al reparar y reiniciar.

# Comprobaciones de beta.24

- Con dos cuentas frente a una crate, descargar su chunk y volver repetidas veces desde una sola cuenta: sus lineas deben retirarse al salir y reaparecer una sola vez al volver; la segunda cuenta conserva sus lineas e IDs. Repetir con otra crate, reconexion, teleport, cambio de mundo, edicion de texto, traslado y eliminacion de la crate.
- Comprobar que la crate mantiene la posicion, las lineas y la separacion configuradas. Los contadores solo cambian cuando corresponde y no debe forzarse la carga del chunk.
- En Conquest, capturar una zona y morir con puntos acumulados; los mensajes de captura y penalizacion solo deben aparecer tras confirmar el guardado. Repetir con la muerte de un Combat Logger y confirmar que sus estadisticas y los puntos se guardan juntos.
- En una copia de pruebas, provocar un error SQL durante una captura y una penalizacion. No debe anunciarse un cambio revertido; las protecciones del nucleo deben seguir activas hasta reparar el almacenamiento. La comprobacion automatica usa SQLite y la API nativa de RyzeMP; la visual de Bedrock se valida en este servidor de pruebas.


# Comprobaciones de beta.35

- Configurar un premio en `/airdrops loot` y activar un token sobre una columna libre fuera de las zonas protegidas: debe consumirse uno, caer y mostrar el dispensador con su premio sin errores `isAir()`.
- Repetir con un bloque en el destino y con un techo al final de la altura libre requerida: debe rechazarse sin consumir el token. Colocar un obstáculo durante la caída debe conservarlo y reembolsar un token.
- Reiniciar con un AirDrop listo y comprobar su reconstrucción sobre aire. Un bloque o tile ajeno en el destino debe conservarse.


# Comprobaciones de beta.36

- Colocar en `/airdrops loot` un objeto sin chance, otro al 25% y otro al 0%; cerrar y reabrir. Deben conservar sus espacios y cantidades con chances 100%, 25% y 0%, respectivamente. Repetir tras reiniciar y comprobar nombres, lore, encantamientos y comandos asociados.
# Comprobaciones de beta.37: clasificaciones y NPC

1. Consultar `/leaderboard`, `/leaderboard kills`, `/leaderboard kdr`, `/leaderboard kd` y `/leaderboard balance` con un jugador sin OP. Comparar el balance mostrado con `/money`; comprobar que aparecen jugadores desconectados.
2. Con OP, colocar `/tops spawn kills`, `/tops spawn kdr`, `/tops spawn ftop` y `/tops spawn balance`. Verificar posicion, orientacion, skin del ganador y textos. La faccion usa la skin de su lider. El balance incluye el saldo.
3. Golpear cada NPC: abre su ranking por chat; facciones abre `/f top`. Un jugador sin OP no puede crear ni eliminar tops.
4. Cambiar saldos con `/pay` y generar kills/puntos mediante las mecanicas existentes. Tras un maximo de diez segundos, comprobar el nuevo primer puesto. Cambiar la skin del ganador sin cambiar de puesto y comprobar textura, capa y geometria en los clientes admitidos por RyzeMP.
5. Alejarse, descargar el chunk, cambiar de mundo y regresar con dos jugadores. Verificar una sola entidad y un solo conjunto de lineas por NPC, sin actores persistentes en el mundo anterior.
6. Reiniciar: verificar los cuatro tipos, sus coordenadas y orientacion. Probar `/tops remove` en otro mundo: solo elimina los tops de ese mundo. Probar tambien `/tops delete` y `/tops kill` y reiniciar para comprobar que no reaparecen los eliminados.
7. Comprobar autocompletado de `kills`, `kdr`, `ftop` y `balance` en `/tops spawn` y las categorias publicas en `/leaderboard`. `/top` conserva el alias administrativo.

La bateria automatizada cubre SQLite real con confirmaciones diferidas, reinicio, pagos, cambio de ganador, cache, skins completas, visibilidad por sesion/chunk y comandos nativos. La apariencia final y la entrega de skins entre versiones requieren los clientes Bedrock reales.


# Comprobaciones de beta.38

1. Llevar items con nombre, lore, enchants, armadura y mano secundaria; tomar pocion. `/staff`: comprobar herramientas, vuelo, bloqueo de drops/recogidas/interaccion con cofres, inspeccion de solo lectura y TP aleatorio. Un jugador nuevo no debe ver al staff en vanish. `/staffbuild` permite construir y vuelve a bloquear al desactivarlo.
2. `/freeze <jugador>`: bloquear movimiento, teleports, daño, uso/consumo y liberacion de proyectiles, sin cambiar hambre/efectos; repetir libera. Probar desconexion congelado y permisos de bypass.
3. Salir de staff y comparar estado completo. Repetir entrada y desconectar/reiniciar antes de salir; recuperar estado original. Simular caida despues del guardado nativo de restauracion y antes de borrar SQLite; el recibo `restored` debe evitar sobrescribir equipo posterior. Revocar permiso mientras esta activo debe restaurarlo.
4. `/settings`: probar cada opcion, reconectar y reiniciar; otra cuenta conserva su seleccion independiente. Chat publico oculto no elimina chat de faccion ni staff. Nametags deben mantener las preferencias incluso tras daño/archer, teleport, respawn y reenvios de metadata.
5. `/scoreboard`: cambiar color; DTR raidable y avisos rojos conservan su color. Ocultar cooldown no permite usar antes la ability. Ocultar sidebar elimina objetivo y volver a habilitarlo lo reconstruye.
6. Dos miembros: `/f rally`, cambiarlo en otro mundo, reiniciar, `/f unrally`, disolver. Solo miembros ven el punto; no hay teleport. `/f sort` y `/f filter` deben ordenar las cuatro opciones con empates estables y diez filas por pagina; `/f top` mantiene puntos.
7. Miner: comprobar efectos base a cero y ambos lados de 50/100/125/250/400/600/1000; nunca rebajar Haste ni Fire Resistance. Fortune y Silk Touch cuentan bloques, una cancelacion no cuenta. Quitar armadura retira bonus propios y respeta pociones mas fuertes. Probar variante de pizarra profunda y reinicio.
8. Migrar datos de carteles: comparar productos/cantidades/precios de ambos catalogos; ofertas identicas se unifican, precios distintos permanecen. Los bloques originales siguen en su sitio y ya no comercian. Probar elevadores.
9. `/shop edit` y `/sell edit`: añadir con item en mano, ajustar precio/cantidad, guardar, eliminar y paginar. Dos administradores con el mismo catalogo: la segunda version antigua debe rechazarse. Revocar permiso con editor abierto impide guardar. No se pueden extraer iconos.
10. Compras/ventas: spam de clics, inventario lleno, saldo insuficiente, NBT distinto, reconexion y fallo de guardado. Sin duplicados ni cobros dobles; exito solo tras confirmacion. Un item con nombre especial no se consume como material ordinario.
11. Barreras: CombatTag en spawn, PvP timer en claim no raidable, expiracion/desactivacion, claim creado alrededor, limite del mundo, mapa/seleccion activos, cambio de mundo y chunks reenviados. Comparar cliente y mapa con otro jugador; los bloques del servidor no cambian. Probar protocolos Bedrock soportados por RyzeMP y limpieza al descargar mundos/salir/apagar.



# Comprobaciones de beta.39: NPC compartidos y tops unicos

1. Conservar SQLite y configuracion. Crear los cuatro tipos con `/tops spawn <tipo>`. Repetir cada spawn despues del COMMIT, durante la escritura y desde otro mundo: debe rechazar duplicados globales. Abilities mantiene un unico NPC.
2. Consultar `/tops list`, `/tops list emotes` y `/tops list particles`; sin NPC deben funcionar e indicar Sin crear. Sin OP, los nuevos subcomandos no deben ejecutarse ni ofrecer sugerencias administrativas. Verificar sugerencias de tipo y los efectos en sus posiciones correctas.
3. Elegir emotes y particulas diferentes en kills y balance, con `/tops setemote kills wave` y `/tops setparticle balance flame`. Verificar los 18 emotes y seis disenos en las versiones Bedrock usadas. El efecto cambia tras COMMIT; valores invalidos y argumentos de mas no escriben datos. Consultar un setter sin valor y desactivar con `none`.
4. Cambiar el lider de un ranking, su skin y geometria: conservar ubicacion y efectos. Reiniciar conservando SQLite; visitar los NPC y comprobar una entidad por categoria, seleccion y patrones correctos. Descargar/recibir chunks, reconectar y entrar en otro mundo desde dos cuentas: sin emisiones a espectadores anteriores ni hologramas duplicados.
5. Editar `special-items.yml:npc.effects`, ejecutar `/hcf reload` y comprobar la nueva cadencia tanto en abilities como en tops, conservando selecciones. A 20 TPS, los valores originales siguen siendo 160 ticks para emotes y 4 para particulas.
6. Probar `/tops kill` y sus aliases por mundo; solo deben cerrar las entidades/hologramas eliminados y detener sus efectos. Apagar con una edicion pendiente no debe recrear entidades. Un fallo SQL conserva el ultimo estado confirmado.
7. La CI debe incluir `HCF_SHARED_NPC_API_OK duplicate=1 effects=1 cleanup=1` durante el arranque real de RyzeMP. Las pruebas automaticas no sustituyen la revision visual de las animaciones en los clientes.
