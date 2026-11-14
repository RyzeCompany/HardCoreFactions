# Diagnóstico A/B de autocompletado /crate (PR #4)

## Objetivo
Aislar si las cuatro variantes de `/crate edit` anunciadas al cliente Bedrock
hacen que este seleccione otra gramática o muestre `default default`.

**Esto NO es un arreglo permanente.** No fusionar como solución hasta completar
la prueba visual en clientes reales. El parser y la ejecución de comandos no
cambian y la configuración de mundos, crates e inventarios se conserva.

## Preparación
1. En un **servidor de pruebas** instala el PHAR construido por GitHub Actions
   desde la rama `fix/crate-bedrock-autocomplete` (PR #4).
2. Para establecer la situación de control, entra con Bedrock y prueba:
   `/crate edit effect `, `/crate place `, `/crate remove `.
   Anota si aparece `default default`.
3. En el gestor de archivos del servidor, dentro de
   `plugin_data/HardCoreFactions/`, crea un archivo vacío llamado exactamente:
   `crate-autocomplete-single-effect.flag`.
4. **Desconecta y vuelve a conectar** el cliente para recibir la lista nueva de
   comandos. También se puede reiniciar el servidor para garantizar la sincronización.
5. Repite las mismas pruebas, especialmente `/crate edit effect ` y
   `/crate edit effect King `.

Cuando el archivo existe, HCF **solo anuncia** una variante de la rama
`edit`: `/crate edit effect <namecrate> <effect>`. Mantiene sin cambios las
otras rutas de `/crate` (place, remove, info, etc.). Las demás variantes de
`edit` todavía se pueden ejecutar escribiéndolas manualmente, pero **no**
se anuncian en esta fase de diagnóstico.

## Interpretación
- Si `default default` desaparece solo cuando está activo el archivo,
  hay evidencia de un problema de ambigüedad / selección de overloads.
  No prueba todavía si el fallo está en HCF o en RyzeMP.
- Si persiste, los cuatro overloads `edit` no explican el fallo por sí solos;
  continuar con un `/crateprobe` aislado y comprobar el mapa de comandos,
  el último paquete de sincronización y la serialización Bedrock.
- Verificar también Bedrock 1.26.40 para evitar regresiones multiversión.

## Restaurar
**Borra el archivo .flag**, desconecta y vuelve a entrar. El PHAR volverá a
anunciar todas las variantes normales, sin necesidad de reconstruir nada.

Los tests de HCF validan ambas modalidades y comprueban que se sigue ejecutando
el manejador real de `/crate edit`.
