# HardCoreFactions — beta 0.1.0-beta.3

Núcleo HCF para RyzeMCBE/RyzeMP API 5. RyzeMP es la única fuente de firmas, clases, eventos y comportamiento de integración. VitalHCF, GreekHCF, AuraPvP y PurePerms sirven como referencias funcionales.

## Incluido

- Rangos globales, herencia y permisos individuales/grupales.
- `/rank`, `/listranks`, `/setrank`, `/addrank`, `/delrank`, `/setgperm`, `/unsetgperm`, `/setuperm`, `/unsetuperm`.
- `/f create`, `invite`, `invites`, `accept`, `join`, `deny`, `info`, `list`, `leave`, `kick`, `promote`, `demote`, `disband`.
- Identidad por UUID; roles Leader, Co-Leader y Member. `/f promote` asigna Co-Leader y `/f demote` devuelve Member; ambos requieren al líder. No hay comandos `/f officer` ni `/f leader`.
- DTR progresivo, pérdida por muerte, recuperación persistente y raidable con DTR <= 0.
- Cancelación de daño aliado cuando el atacante del evento es Player, incluidos los proyectiles expuestos así por RyzeMP.

La comprobación invertida de líder presente en `/f demote` del ZIP Vital se corrige; no se reproduce ese defecto.

## Persistencia SQLite con libasynql

`plugin_data/HardCoreFactions/db/hcf.sqlite` contiene facciones, jugadores, invitaciones, rangos, perfiles y el índice de nombres. Los datos se cargan de forma asíncrona antes de habilitar los gestores y comandos.

- libasynql 4.2.3 está incluido y aislado dentro del PHAR; no requiere instalar un plugin/virion adicional ni DEVirion.
- Un trabajador SQL dedicado, límite 1, conserva el orden. Las consultas no utilizan el AsyncPool de RyzeMP.
- Una fila por entidad, con colección e identificador como clave y contenido JSON tipado. Se escriben y eliminan únicamente las filas modificadas; no se guarda todo el núcleo como un único documento.
- Los cambios relacionados se agrupan en transacciones. Solo se confirma el estado guardado tras COMMIT; los cambios recibidos mientras tanto quedan pendientes.
- Si falla una escritura, se ejecuta ROLLBACK y se deshabilita el núcleo con un error en consola. Los datos corruptos no se reemplazan por valores vacíos.
- `waitAll()` se usa al deshabilitar para drenar escrituras y después cerrar el trabajador. libasynql abre la conexión durante el arranque; no se esperan consultas en comandos, conexiones de jugadores ni muertes.

`hcf.yml` configura DTR. `ranks.yml` es una plantilla inicial para una base SQL nueva; después, los comandos de rangos guardan directamente en SQLite. No se escriben `players.yml` ni `db/factions.yml`.

Esta beta de desarrollo inicia persistencia SQL nueva: no importa automáticamente partidas YAML de beta.1/beta.2 ni borra esos archivos. Conserva esos datos si ya probaste las versiones anteriores.

Valores DTR actuales: recuperación 1800 segundos, muerte -1, mínimo -1, por miembro 1, máximo 5. La paridad completa con la configuración y mecánicas de los ZIP sigue pendiente.

## Probar en RyzeMP

1. Descarga el artefacto `HardCoreFactions-beta3` de la ejecución de Actions correspondiente al último commit de la rama `feature/ryzemp-foundation-ranks` y extrae `HardCoreFactions.phar`.
2. Instálalo en `plugins/` de un servidor RyzeMP de pruebas con la extensión PHP `sqlite3` habilitada. Arranca y comprueba `SQLite cargado con libasynql: rangos y facciones listos`.
3. Con dos cuentas: crea una facción, invita, acepta y prueba `/f promote` y `/f demote`. Un miembro no puede cambiar los roles ni disolverla.
4. Asigna un rango y permisos individuales/grupales. Reinicia y confirma roles, miembros, permisos, invitaciones pendientes y DTR con su plazo de recuperación.
5. Comprueba muertes y daño entre aliados/terceros. Revisa errores de consola antes de fusionar.

## Compilar

Requiere PHP 8.1+, Phar, tokenizer, mbstring, sqlite3 y yaml para ejecutar todas las comprobaciones.

```sh
git clone https://github.com/poggit/libasynql.git .build-deps/libasynql
git -C .build-deps/libasynql checkout 0cb1cb8451513d9fd2e903f7652083fe7b7d6717
php tests/RankPermissionResolverTest.php
php tests/FactionStateTest.php
php -dphar.readonly=0 scripts/build-phar.php
php tests/StateStoreTest.php
```

El empaquetador reubica los nombres PHP de libasynql bajo el namespace del núcleo, mantiene su detección de paquete y adjunta licencia y revisión. RyzeMP no se incluye en el PHAR.

## Pendiente

Claims/protección territorial, economía, Combat Logger, PvP Timer, DeathBan, clases, kits, crates, KOTH, scoreboard, chat con rangos y paridad completa con las referencias. Esta beta es parcial.

CI valida PHP 8.1, YAML/JSON, facciones/DTR, herencia de permisos, persistencia SQL, rollback, cambios concurrentes en cola y empaquetado. Las pruebas SQL utilizan SQLite real y callbacks diferidos controlados; el trabajador de libasynql y el arranque real deben comprobarse dentro de RyzeMP. El PR permanece en borrador.
