# API interna de NPC — version 1

`HardCoreFactions::getNpcService()` conserva una unica instancia de `NpcService`. Abilities y tops usan `NpcEntity`, basada en `Human` de RyzeMP, y el mismo catalogo y renderizador de efectos. El servicio administra entidades en ejecucion, temporizadores y sus hologramas; los managers mantienen sus definiciones y guardado SQLite/libasynql.

## Contrato

- `create(id, location, skin, interact, nameTag = '')` devuelve `NpcEntity`. Requiere HCF listo; rechaza ID vacio, ID repetido activo y servicio cerrado. La funcion `interact(Player)` determina el comportamiento al tocar/golpear. El manager comprueba distancia y condiciones de su funcion.
- `get(id)` devuelve la entidad activa o `null`.
- `setHologram(id, lines, height = 2.3, spacing = 0.22)` utiliza el `HologramService` existente y devuelve su objeto `Hologram`.
- `setEffects(id, record, resetKind = null)` utiliza las selecciones `emote` y `particle` del registro confirmado. Valores ausentes/invalidos se tratan como `none`. `resetKind` permite reproducir de inmediato el efecto editado, incluso si se selecciona el mismo valor.
- `configureEffects(settings)` valida y aplica los intervalos compartidos. El nucleo lo conecta a `special-items.yml:npc.effects` y `/hcf reload`.
- `remove(id)` elimina entidad, holograma y temporizadores. Es idempotente.
- `tickEffects()` se ejecuta desde la tarea existente del nucleo. No crea tareas por NPC, no guarda SQL y no carga chunks para mostrar efectos. Emplea `Human::emote()` y `World::addParticle()` de RyzeMP.
- `shutdown()` cierra todas las entidades administradas y bloquea creaciones posteriores. El nucleo lo ejecuta antes de cerrar el servicio de hologramas.

## Identidad y persistencia

Abilities conserva `abilities:npc` durante la ejecucion y `holograms/abilities-npc` en SQLite. Los nuevos tops usan `top-npcs/<tipo>` en SQLite e ID de ejecucion `tops:<tipo>`. El manager impide otra colocacion del mismo tipo en cualquier mundo, tambien durante una escritura pendiente. Cada top conserva sus selecciones cuando cambia su ganador o se recrea su entidad al recibir chunks.

Los IDs aleatorios de betas anteriores siguen siendo validos. Si existen varias colocaciones antiguas para un tipo, se prioriza el ID canonico del tipo; en su ausencia, el primer ID en orden lexicografico. Solo esa colocacion se representa o edita por tipo. Los registros sobrantes se conservan: esta actualizacion no los elimina ni mueve. El borrado administrativo existente sigue eliminando los registros del mundo actual.

Confirmar COMMIT antes de crear, retirar o cambiar efectos. Una confirmacion tardia despues del apagado no debe recrear entidades. Los nombres anteriores `AbilityNpc`, `TopNpc`, `ability\NpcEffectRegistry` y `ability\NpcParticleDesign` se conservan como adaptadores de compatibilidad; el codigo compartido reside en `npc/`.

Los espectadores de particulas deben estar conectados, en el mismo mundo y haber recibido el chunk; la entidad debe estar abierta y el mundo/chunk cargados. La aparicion y retirada por sesion y la codificacion multiversion permanecen a cargo de RyzeMP. Los hologramas reutilizan su API actual.
