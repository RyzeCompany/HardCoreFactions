# /f settings — permisos y fuego amigo para Legends

Este sistema se agrega únicamente a HardCoreFactions PHP, sobre la API dinámica del PR #7. No cambia la API de RyzeMP ni InvMenu.

## Tres rangos de facción
Los datos existentes se interpretan sin migración:
- **Leader** = `leader`, propietario, control total no editable.
- **Captain** = `coLeaders`, co-líder, permisos configurables.
- **Guest** = todos los demás miembros de la facción, permisos configurables.

No existe el rango Ally. No se altera ningún rango global del servidor.

## Uso
`/f settings` muestra la pantalla principal:
- **Permisos de facción**: elige Leader, Captain o Guest. El Leader puede cambiar los permisos de Guest y Captain; cualquier miembro puede consultarlos.
- **Mi fuego amigo**: control personal del jugador, inicialmente desactivado. Solo puede habilitarlo si el permiso `friendly-fire` de su rango está permitido.

La navegación mantiene el mismo inventario InvMenu (scope `faction-settings`) y conserva el botón Volver y Cerrar.

## Permisos de facción
Se usan los permisos `block-place`, `block-break`, `containers`, `doors`, `deposit`, `withdraw`, `invite`, `kick`, `claim`, `promote`, `demote`, `focus`, y `friendly-fire`.

El permiso de rangos no omite validaciones existentes de territorio ajeno, subclaims, PvP Timer, protección de Spawn, OP o seguridad del motor. Leader no puede perder el control de su propia facción. Captain no puede promover, degradar o editar permisos por defecto, pero el Leader puede conceder esas acciones explícitamente. Nadie puede cambiar su propio rango ni el rango del Leader mediante `/f promote` o `/f demote`.

Los permisos predeterminados compatibles con las reglas anteriores se pueden editar en `resources/faction-settings.yml` al iniciar el servidor. Los permisos cambiados en el GUI tienen preferencia para esa facción.

## Fuego amigo consensuado
Se requiere simultáneamente:
1. Dos jugadores diferentes de la **misma** facción.
2. Que el permiso `friendly-fire` esté habilitado para el rango de **ambos**.
3. Que los **dos jugadores** hayan activado personalmente «Mi fuego amigo».

Si falta cualquiera de las condiciones, se cancela el daño. Se comprueban los ataques directos, proyectiles y el fuego provocado por un jugador. El PvP Timer y las zonas protegidas conservan su precedencia; el control no se puede modificar mientras el jugador esté en combate.

La elección personal se desactiva al abandonar, ser expulsado, disolverse una facción o entrar a una facción nueva. No se comparte entre facciones.

## Persistencia
Los permisos editados se guardan en `factions[<id>].settings.permissions` y la elección personal como `users[<uuid>].friendlyFire` dentro del **mismo SQLite** del núcleo. No hay tablas ni migraciones nuevas. Se conserva el comportamiento de las facciones existentes gracias a defaults en ausencia de datos nuevos.

## Validación
`tests/FactionSettingsStateTest.php` comprueba rangos, autorizaciones, consentimiento mutuo, cambio de rol, claims y recuperación tras reinicio. `tests/FactionSettingsMenuFlowTest.php` comprueba el GUI y navegación en la misma ventana, autorizaciones por rol y persistencia. CI realiza compilación PHAR, pruebas portátiles y nativas, arranque real RyzeMP/SQLite.

Quedan por hacer las pruebas manuales de PvP con dos clientes Bedrock reales, incluidas versiones 1.26.40 y 1.26.60. Este PR permanece en borrador y no debe fusionarse sin autorización.
