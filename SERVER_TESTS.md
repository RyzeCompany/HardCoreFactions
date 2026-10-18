# Pruebas finales en RyzeMP

Matriz preparada; **no ejecutada todavía**. Usar un servidor de pruebas, una sola copia del PHAR, base respaldada y al menos tres cuentas. Registrar errores de consola y resultados antes de considerar una versión estable.

| Bloque | Comprobaciones |
| --- | --- |
| Comandos nativos | Instalar RyzeMP con CommandMetadata API 1 y HCF beta.15; comprobar los 44 comandos, aliases, argumentos, errores y sugerencias de nombres; crear/eliminar facción, crate, kit, rango y KOTH y comprobar actualización; nombres con espacios entre comillas; consola; subcomandos administrativos ocultos/denegados sin permiso; clientes antiguos y modernos sin afectar comandos tradicionales |
| Arranque | Carga de SQL antes de aceptar sesiones; sin plugins externos; actualización desde beta.6 y segundo reinicio |
| Ingreso | Primer login con chunks lentos: sin «Jugador no registrado» durante la carga; caminar al terminar; sidebar tras entrar; reconexión conserva saldo y facción |
| Facciones | Crear/invitar/aceptar/rechazar, límites de ocho miembros, roles y permisos, kick/leave/disband, list/top/focus y persistencia; `/f who` con HQ, co-líderes, kills, conectados/desconectados y regen DTR |
| Claims | OP sin facción: `/god`, `/opclaim`, dos esquinas, `/opclaim Spawn`; repetir con Nether_Spawn en Nether; no cobro ni facción artificial |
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
| Ítems especiales | Los 22 de `/items`: consumos/cargas/cooldowns; efectos negativos solo en impactos aceptados; casco, hotbar, TP, guardián, portable bard e invisibilidad con armadura |
| Mundo | Borde y regreso desde fuera; portales con transporte nativo RyzeMP; pisar marcos no teletransporta incluso con configuración anterior; Crowbar en portal/marco propio y ajeno; spawners nombrados, drops a inventario y sobrantes al suelo, tiendas y elevadores por mundo |
| Presentación/rangos | `Claim:` visible sin contadores; Warzone/Wilderness/Spawn/Nether_Spawn/facciones; avisos de entrada/salida sin spam ni DeathBan, también por teleport; chat y nametag con rangos, facción privada, sidebar sin parpadeos y límite de filas, focus, muertes ambientales/PvP con trueno, Join/Quit personalizables y avisos privados de miembros sin duplicados; overrides de messages.yml anterior; coordenadas a cargo de RyzeMP; permisos heredados/individuales tras reinicio |
| Fallos | En una copia de pruebas, simular error SQL y confirmar bloqueos, conservación de listeners y mensaje de consola; reparar antes de continuar |

Las duraciones pueden acortarse temporalmente en las configuraciones de la copia de pruebas. Verificar la hora de la encantada y los valores definitivos antes de restaurar ajustes. No afirmar garantías de caída de disco a partir de un reinicio normal.
