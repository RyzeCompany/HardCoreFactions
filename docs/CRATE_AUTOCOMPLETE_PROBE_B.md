# Prueba B: comparar Commando integrado con la API nativa de RyzeMP

**Importante:** este es un PHAR experimental del PR #4. Las pruebas B
`/crateprobe` y `/crateprobenative` están registradas **automáticamente**
al iniciar HardCoreFactions. **No crees ningún archivo .flag** para esta prueba.

## Preparación
1. Descarga e instala el PHAR del último workflow verde del PR #4, rama
   `fix/crate-bedrock-autocomplete`. Reemplaza el PHAR anterior en
   `plugins/` y evita tener dos copias de HardCoreFactions.
2. Borra `plugin_data/HardCoreFactions/crate-autocomplete-single-effect.flag`
   si existe, para comparar el comando `/crate` normal.
   El antiguo `crate-autocomplete-probe.flag` ya no sirve y se puede borrar.
3. **Apaga y arranca completamente el servidor** para cargar el PHAR actualizado.
4. Con una cuenta realmente **OP** entra a Bedrock y prueba:
   - `/crateprobe ` (debe sugerir King / Zeus)
   - `/crateprobe King ` (debe sugerir NONE / HEART)
   - `/crateprobenative ` (debe sugerir King / Zeus)
   - `/crateprobenative King ` (debe sugerir NONE / HEART)
   - `/crate edit effect ` (control del error original)
5. Ejecuta `/crateprobe King HEART` y `/crateprobenative Zeus NONE`.
   Deberían responder con mensajes de éxito, sin cambiar ninguna crate.
6. Idealmente repite en Bedrock 1.26.40 y 1.26.60.

Si un comando todavía aparece como **desconocido**, comprueba que sea el
nuevo PHAR y que el jugador tenga OP. Los dos probes no se anuncian a
jugadores sin OP. El arranque real del workflow ahora verifica su registro
y la publicación de los enums. No depende de archivos de configuración.

## Interpretación
| Resultado | Qué investigar |
|---|---|
| Ambos probes bien, /crate mal | Gramática personalizada de /crate, selección de overloads o registro de ese nombre |
| Commando mal y nativo bien | NetworkCommandBuilder/Commando dentro de RyzeMP |
| Ambos mal | CommandMetadata/AvailableCommandsPacket, datos globales o sesión |
| Ninguno existe incluso con OP y PHAR nuevo | Registro del plugin en el servidor: comprobar log de arranque y PHAR cargado |

Ambos probes usan **un solo overload, sin subcomandos** y dos enums:
`namecrate: King, Zeus`; `effect: NONE, HEART`.

`/crateprobe` hereda de `CortexPE\\Commando\\BaseCommand`.
`/crateprobenative` implementa `pocketmine\\command\\CommandOverloadProvider`
sin Commando. En ambos casos el paquete se emite desde RyzeMP.

## Retirar el diagnóstico
Este PHAR es solo para pruebas. Para retirar los dos comandos basta instalar
una compilación de HardCoreFactions sin los probes. **No fusionar el PR como
solución definitiva**; la CI no reemplaza la validación visual en Minecraft.
