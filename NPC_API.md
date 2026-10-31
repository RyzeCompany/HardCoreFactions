# API interna de NPC — version 1

`HardCoreFactions::getNpcService()` conserva una unica instancia de `NpcService`. Abilities y tops usan `NpcEntity`, basada en `Human` de RyzeMP, y el mismo catalogo y renderizador de efectos. El servicio administra entidades en ejecucion, temporizadores y sus hologramas; los managers mantienen sus definiciones y guardado SQLite/libasynql.

## Contrato

- `create(id, location, skin, interact, nameTag = '')` devuelve `NpcEntity`. Requiere HCF listo; rechaza ID vacio, ID repetido activo y servicio cerrado. La funcion `interact(Player)` determina el comportamiento al tocar/golpear. El manager comprueba distancia y condiciones de su funcion.
- `get(id)` devuelve la entidad activa o `null`.
- `setHologram(id, lines, height = 2.3, spacing = 0.22)` utiliza el `HologramService` existente y devuelve su objeto `Hologram`.
- `setEffects(id, record, resetKind = null)` utiliza las selecciones `emote` y `particle` del registro confirmado. Valores ausentes/invalidos se tratan como `none`. `resetKind` permite reproducir de inmediato el efecto editado, incluso si se selecciona el mismo valor.
- `configureEffects(settings)` valida y aplica los intervalos compartidos, colores RGB y materiales de fragmentos. Invalida la cache de particulas solo despues de validar toda la configuracion. El nucleo lo conecta a `special-items.yml:npc.effects` y `/hcf reload`.
- `remove(id)` elimina entidad, holograma y temporizadores. Es idempotente.
- `tickEffects()` se ejecuta desde la tarea existente del nucleo. No crea tareas por NPC, no guarda SQL y no carga chunks para mostrar efectos. Emplea `Human::emote()` y `World::addParticle()` de RyzeMP.
- `shutdown()` cierra todas las entidades administradas y bloquea creaciones posteriores. El nucleo lo ejecuta antes de cerrar el servicio de hologramas.

## Identidad y persistencia

Abilities conserva `abilities:npc` durante la ejecucion y `holograms/abilities-npc` en SQLite. Los nuevos tops usan `top-npcs/<tipo>` en SQLite e ID de ejecucion `tops:<tipo>`. El manager impide otra colocacion del mismo tipo en cualquier mundo, tambien durante una escritura pendiente. Cada top conserva sus selecciones cuando cambia su ganador o se recrea su entidad al recibir chunks.

Los IDs aleatorios de betas anteriores siguen siendo validos. Si existen varias colocaciones antiguas para un tipo, se prioriza el ID canonico del tipo; en su ausencia, el primer ID en orden lexicografico. Solo esa colocacion se representa o edita por tipo. Los registros sobrantes se conservan: esta actualizacion no los elimina ni mueve. El borrado administrativo existente sigue eliminando los registros del mundo actual.

Confirmar COMMIT antes de crear, retirar o cambiar efectos. Una confirmacion tardia despues del apagado no debe recrear entidades. Los nombres anteriores `AbilityNpc`, `TopNpc`, `ability\NpcEffectRegistry` y `ability\NpcParticleDesign` se conservan como adaptadores de compatibilidad; el codigo compartido reside en `npc/`.

Los espectadores de particulas deben estar conectados, en el mismo mundo y haber recibido el chunk; la entidad debe estar abierta y el mundo/chunk cargados. La aparicion y retirada por sesion y la codificacion multiversion permanecen a cargo de RyzeMP. Los hologramas reutilizan su API actual.

## Particulas (beta.40)

Beta.48 contrasta este catalogo y sus UUIDs contra `RyzeMCBE/HCF` en la revision
`427fa0ce558b106c0096f23ed945c2cddd715511`. Conserva sus 26 particulas y completa
los **21 emotes** con `excitedly_dancing`, `salsa_dancing` y `doing_aerobics`.
`redstone` usa polvo de RGB rojo puro, como Java. Los NPC de abilities, tops,
prefijos y CE shop comparten el catalogo, la geometria, colores y cache nativa.

Tambien se pueden seleccionar con `/prefix npc setparticle <nombre>` y
`/ceshop npc setparticle <nombre>`. Los cuatro tipos de NPC admiten
`setemote <nombre>`, `list particles`, `list emotes` y `none` para desactivar.
Las selecciones se confirman en SQLite antes de aplicarse a la entidad y se
restauran al reiniciar. No se activa un efecto diferente sobre selecciones previas.

`NpcEffectRegistry::particles()` devuelve `none` y 26 efectos: `flame`, `heart`, `portal`, `enchant`, `critical`, `villager`, `smoke`, `redstone`, `dust`, `spell`, `instant_spell`, `snowball`, `water_drip`, `lava_drip`, `lava`, `angry_villager`, `spore`, `ink`, `entity_flame`, `block_break`, `item_break`, `portal_native`, `dust_purple`, `dust_blue`, `dust_red`, `rainbow`.

`/abilities npc setparticle <nombre>` y `/tops setparticle <kills|kdr|ftop|balance> <nombre>` conservan el guardado por NPC. `/abilities npc list particles` y `/tops list particles` muestran el catalogo completo, incluido `none` para desactivar. Las tres variantes `dust_*` tienen colores fijos; `rainbow` recorre RGB en 80 ticks. `dust`, `spell` e `instant_spell` utilizan los RGB configurados. El antiguo `enchant` conserva las letras de mesa de encantamientos y `portal` conserva el teletransporte de Enderman.

```yaml
npc:
  effects:
    particle:
      interval-ticks: 4
      colors:
        dust: [170, 0, 255]
        spell: [85, 170, 255]
        instant_spell: [255, 85, 170]
      block-break: gold_block
      item-break: diamond
```

Cada RGB requiere tres enteros entre 0 y 255. `block-break` debe resolver un `ItemBlock` de RyzeMP; `item-break`, un objeto no vacio. Valores invalidos abortan la recarga antes de cambiar los efectos activos. Las configuraciones anteriores sin estas claves conservan su intervalo y reciben estos valores predeterminados.

El servicio conserva una particula nativa por nombre hasta la siguiente recarga; los materiales no se vuelven a analizar por punto ni por tick. Solo `rainbow` crea su color segun el tick actual. Cada emision usa entre cuatro y ocho posiciones alrededor del NPC, y `World::addParticle()` realiza la traduccion por sesion para `ProtocolParticle`, `BlockParticle` e `ItemParticle`.
