# Efectos de crates — beta.48

Se conservan los ocho efectos de `RyzeMCBE/HCF` (revision
`427fa0ce558b106c0096f23ed945c2cddd715511`) y su anillo original de ocho puntos:
`RED`, `ENCHANT`, `HEART`, `WATER`, `LAVA`, `FLAME`, `PORTAL`, `HAPPY_VILLAGER`.
La rotacion original completa un ciclo en 320 ticks; ahora sus posiciones se
actualizan cada cuatro ticks por defecto, en lugar de saltar una vez por segundo.

Hay **48 presets nuevos**, con distintos colores, figuras y movimientos:

| Familia | Efectos |
| --- | --- |
| Helices | `RAINBOW_HELIX`, `DOUBLE_HELIX`, `TRIPLE_HELIX`, `DNA`, `ENCHANT_PILLAR` |
| Espirales y remolinos | `VORTEX`, `TORNADO`, `REVERSE_TORNADO`, `SPIRAL`, `WATER_WHIRLPOOL` |
| Orbitas y esferas | `ORBIT`, `ATOM`, `SATURN`, `GALAXY`, `SPHERE`, `PULSE_SPHERE` |
| Figuras geometricas | `CUBE`, `ROTATING_CUBE`, `PYRAMID`, `DIAMOND`, `STAR`, `PENTAGRAM`, `MAGIC_CIRCLE`, `PORTAL_GATE` |
| Figuras decorativas | `HEART_SHAPE`, `INFINITY`, `BUTTERFLY`, `FLOWER`, `LOTUS`, `ROSE`, `CLOVER` |
| Anillos y coronas | `RAINBOW_RING`, `WAVE_RING`, `RIPPLE`, `CROWN`, `HALO` |
| Alas | `ANGEL_WINGS`, `DRAGON_WINGS` |
| Fuentes y trazos | `FOUNTAIN`, `FIREWORK`, `COMET`, `METEOR`, `AURORA`, `FIRE_CAGE`, `LAVA_GEYSER` |
| Ambiente | `RAIN`, `SNOW`, `SPARKLES` |

Son 56 efectos activos y `NONE` para desactivar. `FIREWORK` dibuja una expansion
con particulas; no crea un cohete, explosion, entidad o dano. Todas las figuras
usan particulas nativas y no requieren instalar un resource pack.

## Uso

```text
/crate effects
/crate edit effect King RAINBOW_HELIX
/crate edit effect Mythic ATOM
/crate edit effect Infernal TORNADO
/crate edit effect KOTH NONE
```

Los nombres se autocompletan y se aceptan sin distinguir mayusculas. Cada crate
conserva su seleccion en SQLite; cambiar el efecto no modifica premios, llaves,
ubicacion ni reglas de apertura. Las selecciones anteriores se conservan. Una
crate sin colocar o retirada con `/crate remove <namecrate>` no emite particulas.

## Rendimiento

`crates.yml` incorpora ajustes opcionales; las configuraciones anteriores los
reciben en ejecucion sin borrar sus valores existentes:

```yaml
effects:
  enabled: true
  interval-ticks: 4
  view-distance: 48
  max-points-per-crate: 24
  max-points-per-tick: 384
```

El ultimo limite cuenta posiciones emitidas por cada actualizacion de efectos,
compartidas por todas las crates. Los destinatarios cercanos reciben esas
posiciones mediante el filtro nativo de RyzeMP. Si se agota el presupuesto, la
siguiente actualizacion comienza por otras crates para evitar que siempre falten
las mismas. Reducir puntos toma muestras repartidas por toda la figura.

No se calculan figuras para chunks o mundos descargados, crates sin colocar,
efectos desactivados ni ubicaciones sin espectadores cercanos con el chunk
recibido. No se cargan chunks para mostrar efectos. La cache RGB esta limitada a
80 colores y las particulas fijas se reutilizan. El renderizado no escribe SQL,
no crea tareas por crate y usa la tarea existente del nucleo. Los hologramas
mantienen su cadencia separada de un segundo.

`/crate reload` y `/hcf reload` aplican la configuracion validada. Los intervalos
deben estar entre 2 y 1200 ticks, la distancia entre 8 y 128 bloques, los puntos
por crate entre 8 y 64, y el presupuesto entre 8 y 8192. Valores invalidos se
rechazan antes de sustituir la configuracion activa.

Las pruebas contrastan el catalogo Java, verifican los paquetes nativos de cada
paleta y cubren geometria, guardado, reinicio, visibilidad, limites y apagado.
La apariencia final requiere comprobacion dentro de un cliente Bedrock.
