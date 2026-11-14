# Defaults Legends en HardCoreFactions (PHP)

Alcance limitado a pouches, premios por tiempo, rangos/permisos, reclaims y los menús de preferencias.

## Primer arranque

- `resources/ranks.yml` contiene 17 rangos de GitLab: `default` es el ID interno que se presenta como Guest. Las asignaciones posteriores se almacenan en SQLite.
- `resources/pouches.yml` define los cinco niveles: I 100-300, II 300-500, III 500-800, IV 800-1200, V 1200-2000. Se carga al iniciar.
- `resources/prizes.yml` define 6 recompensas de tiempo y sus IDs. Cambiar el ID equivaldría a una recompensa nueva para el jugador; no debe hacerse para editar el texto o la posición.
- `resources/reclaims.yml` se aplica **solo al catálogo inicial vacío**, después de instalar las crates/packages oficiales. Si hay reclaims SQL previos, se conservan sin reemplazar. Si el servidor tiene rangos antiguos sin los 17 IDs necesarios, se omite la instalación inicial de reclaims en lugar de provocar un error de arranque.
- `resources/settings.yml` define nombres, iconos y descripciones de preferencias. Se reutiliza el mismo cofre por la API dinámica ya presente en PHP.

No hay ninguna migración SQL, conversión Java->PHP ni sustitución automática de rangos o recompensas existentes. Los sistemas conservan su configuración y SQLite previos. Los rangos de nuevas instalaciones proceden del YAML únicamente cuando la colección SQL todavía está vacía.

## Uso

```text
/pouch give <jugador> <I|II|III|IV|V> <cantidad>
/prizes
/settings
/scoreboard
/reclaim
```

Pouches usan el balance personal existente de HCF y un recibo de inventario nativo duradero, debitan exactamente una unidad al reclamar. Prizes guardan el tiempo y los premios consumidos por UUID en la colección interna `prizes-playtime` de SQLite, no en los eventos compartidos. Se acumula la sesión actual, incluyendo AFK; se guarda periódicamente y al salir. Los premios independientes se reclaman solo una vez; si no hay espacio no se inicia la entrega.

El acceso al comando `/pouch` es administrativo (`hardcorefactions.pouch.admin`), y `/prizes` es público (`hardcorefactions.prizes.use`). El esquema SQL existente no cambia. Los permisos del Java que no disponen de un comando PHP equivalente no se han inventado; comandos administrativos que requieren OP continúan requiriendo OP.

Los menús `/settings` y `/scoreboard` comparten la sesión `settings` de InvMenu. Como en Bedrock no se cambia de forma fiable el título de una ventana abierta, cambia su encabezado interno mientras el contenedor sigue abierto. No se agregan funciones one-tap ni cambios en RyzeMP, InvMenu o la jugabilidad.

## Verificaciones

`tests/LegendsDefaultsFlowTest.php` cubre catálogos iniciales, cantidad por rango, NBT de pouch, pago y prevención de reclamaciones dobles, y la reserva única por UUID/ID de prizes. Las pruebas de flujo existentes verifican rangos, recargas y navegación. También deben realizarse pruebas con clientes Bedrock reales 1.26.40 y 1.26.60 antes de fusionar.
