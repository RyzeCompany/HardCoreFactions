# API de hologramas de HardCoreFactions

API propia del núcleo sobre las partículas, entidades y sesiones nativas de RyzeMP API 5. `HologramService::API_VERSION` es `1`. Se obtiene mediante `$core->getHologramService()`; el núcleo registra un solo listener y controla la visibilidad/movimiento cada tick y los textos dinámicos cada segundo. Los consumidores no deben registrar listeners ni programar tareas para renderizar sus líneas.

## Crear y actualizar

```php
use pocketmine\world\Position;

$holograms = $core->getHologramService();

$fixed = $holograms->createAt(
    'myfeature:information',
    new Position(100.5, 70.0, 100.5, $world),
    ['&6Information', '', '&fWelcome {player}']
);
$fixed->setSpacing(0.22);
$fixed->setRenderer(static fn($player, string $line): string =>
    str_replace('{player}', $player->getName(), $line)
);

$attached = $holograms->attachTo(
    'myfeature:entity', $entity, ['&eAbilities', '&7Tap to view'], height: 2.3
);
$attached->setSpacing(0.22);

$fixed->setLines(['&aNew title', '&7New description']);
$fixed->moveTo(new Position(120.5, 72.0, 100.5, $world));
$attached->setHeight(2.5);

// Los cambios aparecen en el siguiente tick. refresh() permite aplicarlos
// inmediatamente; las filas sin cambios no se reenvian.
$fixed->refresh();

$attached->remove(); // Se puede llamar varias veces.
```

Cada consumidor debe usar un ID único. `welcome`, `crate:<id>` y `abilities:npc` pertenecen a los sistemas del núcleo; otros consumidores deben usar su propio prefijo. Un ID duplicado lanza `InvalidArgumentException` y conserva el holograma existente. `get($id)` devuelve el objeto administrado o `null`.

## Líneas y posiciones

- `setLines(array)` acepta una lista de textos, divide saltos de línea, admite colores `&` y conserva el espacio de las filas vacías. `[]` oculta todas las líneas. Eliminar una fila, vaciarla o reducir la lista retira su actor anterior.
- `setRenderer(?Closure)` recibe `(Player $player, string $template): string`. Cada jugador tiene su resultado independiente. Sirve para nombres, temporizadores y variables de cada función. Los datos dinámicos se resuelven cada segundo, al recuperar una vista o al cambiar la definición.
- `setSpacing(float)` requiere un número positivo y finito. `setHeight(float)` define el desplazamiento vertical respecto al punto fijo o a la posición de la entidad.
- `setAlignment('bottom')` ancla la última fila; es el valor predeterminado para welcome y NPC. `setAlignment('top')` ancla la primera y coloca las siguientes hacia abajo; las crates lo usan para conservar su diseño actual.
- `moveTo(Position)` mueve un holograma fijo. Con `attachTo()`, se mueve la propia entidad; el holograma sigue automáticamente su posición y mundo, incluido un teletransporte. Al cerrar la entidad se elimina y desregistra su holograma.
- El punto fijo se copia al registrarlo. Para ubicaciones cuyo mundo puede no estar cargado, `createAt()` también acepta `Closure(): ?Position`; se devuelve `null` mientras la posición no esté disponible. `resolvePosition($worldName, $x, $y, $z)` resuelve un mundo cargado sin cargarlo por su cuenta.

## Visibilidad y limpieza

Solo lo ven los jugadores conectados que están en su mundo y recibieron el chunk correspondiente. Los hologramas vinculados también exigen que el jugador figure en `getViewers()` de la entidad nativa. Tanto ese mapa como las sesiones de la API usan `spl_object_id($player)`, independientemente del ID de entidad del jugador.

Cada fila con texto tiene un FloatingTextParticle nativo por sesión. Reutiliza sus IDs al descargar o reenviar chunks, moverse u ocultarse temporalmente. Un cambio de posición o texto retira y recrea esa partícula con el mismo ID. Los paquetes de retirada llegan directamente a la sesión incluso después de perder la visibilidad del chunk. Desconectarse descarta la sesión; una conexión nueva recibe IDs nuevos.

`hide(?Player $only = null, bool $forget = false)` retira las filas temporalmente. `refresh()` o el siguiente tick pueden mostrarlas de nuevo si corresponde; `remove()` las elimina de forma permanente. `getViewers()` devuelve los jugadores con filas visibles, indexados por identidad de objeto. Un objeto ya eliminado no puede modificar ni borrar un reemplazo con el mismo ID.

Los consumidores deben llamar a `remove()` al eliminar su función o desactivar su plugin. Los vínculos con entidades se limpian automáticamente cuando estas se cierran. Al desactivarse, el núcleo retira todos los hologramas restantes. `/hcf reload` conserva el servicio: cada sistema del núcleo reemplaza sus propias definiciones y mantiene los registros de otros consumidores. Se admite registrar antes de que termine el arranque asíncrono de HCF; el texto se muestra cuando el núcleo está listo.

## Configuración y almacenamiento

La API administra la presentación y visibilidad durante la ejecución. Los textos de welcome permanecen en `presentation.yml`, los de crates en `crates.yml` y los del NPC de abilities en `special-items.yml`. Cada manager conserva sus registros SQLite. Si otra función crea hologramas, debe reconstruirlos después de reiniciar a partir de sus propios datos.

Las regresiones cubren textos personalizados, filas vacías/eliminadas/restauradas, vistas sin cambios, chunks negativos, movimiento y cambio de mundo, cierre de entidades, consumidores simultáneos, salida/reconexión, recarga y apagado. La CI también crea, mueve y elimina un holograma vinculado a una entidad real durante el arranque. Las comprobaciones visuales y de versiones Bedrock permanecen en `SERVER_TESTS.md`.
