# Autocompletado de hard enums para Minecraft Bedrock 1.26

## Causa aislada por pruebas visuales

El cliente Bedrock 1.26.60 recibió correctamente los índices y las tablas del
paquete `AvailableCommandsPacket`, pero mostró `default default` para
varios hard enums con valores como `King`, `Zeus`, `NONE` y `HEART`.
En pruebas comparativas `elab1`–`elab5`, los mismos valores publicados
**en minúscula** aparecieron correctamente en el menú de comandos.

Esto identifica una **incompatibilidad visible asociada al uso de mayúsculas
en valores hard enum**. No demuestra la implementación interna exacta del cliente.
No se necesitan cambios especulativos en Commando, RyzeMP ni BedrockProtocol.

## Arreglo

- `HcfArgument::wireValues()` convierte únicamente los valores de **hard
  enums publicados a Minecraft** a minúscula, sin valores vacíos ni duplicados.
- Normaliza los tipos `enum`, `crate` y `crate_choice`, y genera el
  hash de cada enum a partir de los valores ya normalizados.
- `HcfCommand` aplica el mismo criterio a los nombres y alias de los
  subcomandos. Mantiene el orden y la correlación de las 16 variantes de
  `/crate`.
- **No toca** nombres de crates guardados, NBT, SQLite, listados visibles,
  texto libre, soft enums de jugadores, ni las listas de efectos persistidas.
- El parser conserva la aceptación sin distinción de mayúsculas. Por ejemplo,
  `/crate edit effect king rainbow_helix` se almacena internamente como
  `RAINBOW_HELIX`.
- Quitamos los probes `/crateprobe`, `/crateprobenative`, `/elab*` y las
  banderas de diagnóstico del PHAR, sin alterar la API nativa de RyzeMP.

## Pruebas

Las pruebas del repositorio verifican el paquete de comandos de HCF,
la normalización, la lista completa de 57 efectos y 16 variantes, el
`/crate remove`, el menú `hopper/chest/double_chest`, el modo
`player/console` y el uso real de `rainbow_helix` en las crates sin
cambiar el valor almacenado.

RyzeMP `main` conserva sus pruebas multiversión de codificación de comandos. La prueba diagnóstica adicional de hard enums minúsculos de RyzeMP PR #62 no se fusiona; la corrección y sus pruebas específicas quedan en este PR de HCF.
La CI y el arranque real no reemplazan las pruebas de interfaz en Minecraft.

## Validación del usuario

1. Haz una copia de seguridad. Descarga **RyzeMP.phar desde el workflow del repositorio RyzeMP** y **HardCoreFactions.phar desde el workflow de HardCoreFactions**, instala ambos archivos y reinicia completamente. No hay workflow ni ZIP que combine los dos PHAR.
2. Bedrock **1.26.60**: comprueba `/crate edit effect king` (57 efectos),
   `/crate place king`, `/crate remove king`, `/crate create` y
   `/crateitem setcommand player`.
3. Ejecuta `/crate edit effect king rainbow_helix` y comprueba que el
   efecto se guarda y funciona. Prueba también el alias `King`.
4. Repite el autocompletado y ejecución con Bedrock **1.26.40**.

Solo el PR #4 de HCF permanece abierto como borrador y **no debe fusionarse** hasta verificar la
interfaz real en ambos clientes. El PR #62 de RyzeMP está cerrado sin fusionar; su código experimental de runtime fue retirado y no es una dependencia de esta solución.

Cada repositorio publica su propio PHAR:
- RyzeMP: https://github.com/RyzeCompany/RyzeMP/actions/workflows/release.yml (o su workflow manual de PHAR).
- HardCoreFactions: https://github.com/RyzeCompany/HardCoreFactions/actions/workflows/ci.yml

La integración de HCF todavía puede compilar una copia **temporal de RyzeMP para sus pruebas**, pero **no la publica para descargar**. No son necesarios archivos `.flag`.
