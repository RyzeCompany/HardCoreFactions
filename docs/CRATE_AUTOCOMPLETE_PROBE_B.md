# Prueba B: distinguir Commando integrado de RyzeMP nativo

## Preparación
Esta prueba está en la misma rama experimental del PR #4, **solo en HardCoreFactions**.
No cambia los comandos normales ni almacena ni modifica crates. Solo aparece si
está presente un archivo de activación y únicamente es visible a operadores.

1. Actualiza el PHAR al generado por la última ejecución verde de la rama
   `fix/crate-bedrock-autocomplete`.
2. En `plugin_data/HardCoreFactions/` crea el archivo vacío
   `crate-autocomplete-probe.flag`. Elimina el antiguo archivo
   `crate-autocomplete-single-effect.flag` para tener el modo normal de /crate.
3. Reinicia **completamente** el servidor: los comandos de prueba se registran
   únicamente cuando se inicia HardCoreFactions. Un simple reconnect sin reinicio
   no registra comandos nuevos.
4. Con una cuenta OP en Bedrock 1.26.60, escribe (sin ejecutar) estos comandos:
   - `/crateprobe `
   - `/crateprobe King `
   - `/crateprobenative `
   - `/crateprobenative King `
   - `/crate edit effect `
5. Registra con captura las sugerencias o si alguno de ellos muestra
   `default`. Ejecutar `/crateprobe King HEART` y
   `/crateprobenative Zeus NONE` debe mostrar mensajes de éxito sin modificar
   inventarios ni crates.
6. Repetir con Minecraft Bedrock 1.26.40 cuando sea posible.

## Interpretación
| Resultado | Conclusión investigable |
|---|---|
| Ambos probes bien, /crate mal | Problema en la gramática /crate, en la selección de overloads o en colisión de registro de /crate |
| Commando mal, nativo bien | Investigar NetworkCommandBuilder / argumentos Commando integrados de RyzeMP |
| Ambos mal | Investigar CommandMetadata, construcción del paquete global, índices y serialización, o diferencias entre sesiones |
| Ambos bien y /crate bien | Comparar estado de sincronización y efectos de los marcadores y del reinicio |

Los dos probes usan un único overload, sin subcomandos, y anuncian:
- `namecrate`: `King`, `Zeus`.
- `effect`: `NONE`, `HEART`.

El primero usa `CortexPE\\Commando\\BaseCommand` y su
`NetworkCommandBuilder` nativo; el segundo implementa
`pocketmine\\command\\CommandOverloadProvider` sin Commando.
Ambos usan finalmente el paquete `AvailableCommandsPacket` de RyzeMP.

## Desactivar
Elimina `plugin_data/HardCoreFactions/crate-autocomplete-probe.flag` y
reinicia el servidor. Los dos comandos dejarán de registrarse.

**No fusionar este diagnóstico como solución definitiva:** primero comparar
los resultados visuales y registrar la causa comprobada. La CI demuestra
registro, permisos, metadatos y ejecución, **no** valida la interfaz real de
Minecraft.
