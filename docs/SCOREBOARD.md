# Scoreboard de HCF

Beta.47 adapta el diseno de `RyzeMCBE/HCF` en la revision
`427fa0ce558b106c0096f23ed945c2cddd715511` a los paquetes nativos de RyzeMP.

El titulo, marco, pie, acento morado y prefijo `|` siguen los defaults Java.
Fuera de Spawn, Claim es la unica fila permanente. Balance, kills y muertes
aparecen solo en un claim administrativo de tipo Spawn del mundo actual.
La faccion propia no agrega filas permanentes; se conserva el focus existente.

Combate, perla, proteccion PvP y SOTW/EOTW tienen prioridad. Clases, KOTH,
Conquest, abilities, otros cooldowns y rally aparecen mientras sean relevantes.
Los relojes usan `MM:SS` o `H:MM:SS`. La seleccion respeta quince filas,
incluido el marco y pie: las clases y eventos se compactan completos, sin
mostrar un subconjunto de las cuatro zonas de Conquest. Los blancos y los
contadores ocultos no reservan filas. Los colores de territorios, DTR,
advertencias y zonas de Conquest conservan su significado.

## Configuracion

Todo permanece bajo `scoreboard` en `presentation.yml`:

- `update-period`: cinco ticks por defecto. Los nametags mantienen su intervalo
  anterior de veinte ticks.
- `title`, `accent`, `line-prefix`, `header`, `footer` y las plantillas de cada fila.
- `sections`: `enabled`, `priority` y `max-lines` por seccion; el menor numero
  de prioridad aparece primero.
- `base-lines`: contenido adicional del servidor.

Al actualizar, solo los valores exactos de los defaults antiguos se reemplazan.
Los titulos, pies, marcos y textos personalizados se conservan. La migracion
queda marcada con `design-version` y no vuelve a sobreescribir las ediciones.
Los prefijos antiguos `|` y `│` se normalizan para evitar barras duplicadas.

`/scoreboard` conserva el selector de color y `/settings` las preferencias.
`/scoreboard reload` usa la recarga validada del nucleo y el permiso existente
`hardcorefactions.reload`. Tambien funciona `/hcf reload`. Una configuracion
invalida conserva la presentacion activa; cambiar el intervalo no crea otra tarea.

Solo se retiran y publican las filas que cambian. Separadores identicos mantienen
IDs diferentes. Un fallo al presentar la scoreboard de un jugador se registra
sin detener las actualizaciones de los otros jugadores ni el nucleo.

Las pruebas cubren paquetes, configuracion, territorios, preferencias y estado
SQLite. No se ha conectado un cliente Bedrock a la validacion automatizada.
