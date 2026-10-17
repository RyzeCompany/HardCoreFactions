# HardCoreFactions — beta 0.1.0-beta.4

Núcleo HCF para RyzeMCBE/RyzeMP API 5. RyzeMP es la única fuente de firmas, clases, eventos y comportamiento de integración. VitalHCF, GreekHCF, AuraPvP y PurePerms sirven como referencias funcionales.

## Incluido

- Rangos globales, herencia y permisos individuales/grupales.
- `/rank`, `/listranks`, `/setrank`, `/addrank`, `/delrank`, `/setgperm`, `/unsetgperm`, `/setuperm`, `/unsetuperm`.
- `/f create`, `invite`, `invites`, `accept`, `join`, `deny`, `info`, `list`, `leave`, `kick`, `promote`, `demote`, `disband`, `claim`, `unclaim`, `deposit`/`d`, `withdraw`/`w`.
- Identidad por UUID; roles Leader, Co-Leader y Member. `/f promote` asigna Co-Leader y `/f demote` devuelve Member; ambos requieren al líder. No hay comandos `/f officer` ni `/f leader`.
- DTR progresivo, pérdida por muerte, recuperación persistente y raidable con DTR <= 0.
- Cancelación de daño aliado cuando el atacante del evento es Player, incluidos los proyectiles expuestos así por RyzeMP.

La comprobación invertida de líder presente en `/f demote` del ZIP Vital se corrige; no se reproduce ese defecto.

## Claims y comando administrativo

`/f claim` requiere líder o co-líder y una facción sin claim. Entrega la azada de diamante **Claim Tool**: tocar un bloque marca la primera esquina e intentar romper otro marca la segunda. Las torres de cristal solo se envían al cliente; no cambian el mundo. `accept` en el chat compra el claim y `cancel` retira la selección y la herramienta.

La regla del ZIP es la diagonal tridimensional truncada multiplicada por 40. El límite comprobado por su código es 200 de distancia, aunque el mensaje original diga 250. Se conserva la fórmula, el redondeo y el mensaje configurable. El banco de una facción nueva comienza en 200; un jugador comienza en 0.

`/money`, `/pay`, `/f deposit <cantidad|all>`, `/f withdraw <cantidad|all>` y `/f setbalance <faccion> <cantidad>` permiten usar la economía base. Un miembro puede depositar; solo líder/co-líder pueden retirar. `setbalance` exige `faction.command.use`. Se rechazan cantidades negativas, decimales y desbordamientos.

El comando administrativo es **`/opclaim`**, separado de `/f` por petición del usuario:

1. Ejecutar `/opclaim` para recibir la herramienta. Exige `faction.command.use` (predeterminado OP); no exige facción ni saldo.
2. Marcar ambas esquinas igual que en la selección normal. Para marcar dentro de los 400 bloques del origen o superar el límite normal, activar `/god`, que exige OP como en Vital.
3. Confirmar con `/opclaim Spawn` para una zona segura sin daño, o `/opclaim <otroNombre>` para una zona protegida donde sigue permitido el combate. Por ejemplo, `/opclaim SouthRoad`.
4. `cancel` en el chat cancela; `accept` no confirma zonas administrativas. El comando vuelve a comprobar el permiso y ambas esquinas, sin acceder al banco ni a la facción del administrador.

Los nombres administrativos no generan facciones ficticias. `/f unclaim <nombre>` conserva el borrado OP de zonas del ZIP. No hay subcomando `/f opclaim`.

Los claims usan límites X/Z inclusivos para todo el alto del mundo, con identidad del mundo por carpeta. Se protegen ruptura, todos los bloques de una colocación, cofres/puertas y herramientas que modifican bloques; se revisan cubos, las dos mitades de cofres dobles y transacciones abiertas antes de un cambio territorial. También se filtran daños de explosiones/fuego a bloques protegidos y extracción por tolvas desde fuera. No se revierte una cancelación ajena. Los avisos de protección comparten un cooldown de 3 segundos por jugador.

Con DTR <= 0 se permite el acceso enemigo; el terreno sigue teniendo dueño y no se puede reclamar encima. Al recuperar DTR vuelve la protección. `/f unclaim` no devuelve el coste y está bloqueado estando raidable; disolver una facción libera su territorio. El permiso OP por sí solo no permite construir: el bypass territorial requiere `/god` activo.

Se conservan las distancias tridimensionales del wilderness usadas por el ZIP (origen 0 y warzone en Y=100) y su End protegido, configurado como `end-world: End`. `spread-water` conserva el interruptor de propagación del ZIP. No se inventa un sistema de roads automáticos.

Correcciones sobre el código original: exigir las dos esquinas, volver a validar rol/saldo/ocupación al aceptar, impedir superposición incluso en raidable o usando god, impedir extracción por límites de inventarios y limpiar solo la herramienta marcada. Las torres se retiran restaurando bloques reales, en lugar de enviar aire.

## Persistencia SQLite con libasynql

`plugin_data/HardCoreFactions/db/hcf.sqlite` contiene facciones con claims/bancos, jugadores con saldo, zonas administrativas, invitaciones, rangos, perfiles y el índice de nombres. Los datos se cargan de forma asíncrona antes de habilitar los gestores y comandos.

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

1. Descarga el artefacto `HardCoreFactions-beta4` de la ejecución de Actions correspondiente al último commit de la rama `feature/ryzemp-foundation-ranks` y extrae `HardCoreFactions.phar`.
2. Instálalo en `plugins/` de un servidor RyzeMP de pruebas con la extensión PHP `sqlite3` habilitada. Arranca y comprueba `SQLite cargado con libasynql: rangos y facciones listos`.
3. Con dos cuentas: crea una facción, invita, acepta y prueba `/f promote` y `/f demote`. Un miembro no puede cambiar los roles ni disolverla.
4. Asigna un rango y permisos individuales/grupales. Reinicia y confirma roles, miembros, permisos, invitaciones pendientes y DTR con su plazo de recuperación.
5. Comprueba muertes y daño entre aliados/terceros. Revisa errores de consola antes de fusionar.

## Pruebas territoriales en RyzeMP

1. Como OP sin facción: `/god`, `/opclaim`, marcar esquinas y `/opclaim Spawn`. Confirmar que una sola esquina se rechaza y que no se cobra nada.
2. Crear `SouthRoad` del mismo modo. Desactivar `/god`: en Spawn no debe recibirse ni infligirse daño; en SouthRoad debe mantenerse el PvP pero bloquearse edición/uso de contenedores.
3. Crear una facción, usar `/f setbalance <nombre> 10000`, `/f claim`, marcar y escribir `accept`. Revisar descuento exacto con `/f info`.
4. Con otra cuenta probar ruptura, puertas/cofres, cubos y colocaciones en el límite; repetir con miembros y después con DTR raidable. OP sin god también debe quedar bloqueado.
5. Probar `cancel`, desconexión, muerte y cambio de mundo durante selección. La herramienta normal del jugador debe conservarse y no deben quedar torres falsas.
6. Reiniciar: comprobar claims, zonas administrativas, bancos, saldos y recuperación DTR. Revisar la consola.

## Compilar

Requiere PHP 8.1+, Phar, tokenizer, mbstring, sqlite3 y yaml para ejecutar todas las comprobaciones.

```sh
git clone https://github.com/poggit/libasynql.git .build-deps/libasynql
git -C .build-deps/libasynql checkout 0cb1cb8451513d9fd2e903f7652083fe7b7d6717
php tests/RankPermissionResolverTest.php
php tests/FactionStateTest.php
php tests/TerritoryStateTest.php
php tests/AdministrativeClaimTest.php
php -dphar.readonly=0 scripts/build-phar.php
php tests/StateStoreTest.php
```

El empaquetador reubica los nombres PHP de libasynql bajo el namespace del núcleo, mantiene su detección de paquete y adjunta licencia y revisión. RyzeMP no se incluye en el PHAR.

## Pendiente

Combat Logger, PvP Timer, Combat Tag, DeathBan, clases, kits, crates, KOTH, scoreboard, chat con rangos, `/f map`, subclaims de carteles y paridad completa con las referencias. Esta beta es parcial.

CI valida PHP 8.1, YAML/JSON, facciones/DTR, herencia de permisos, reglas territoriales/económicas, el flujo de `/opclaim` con dobles de prueba, persistencia SQL, rollback, cambios concurrentes en cola y empaquetado. Las pruebas SQL utilizan SQLite real y callbacks diferidos controlados; el trabajador de libasynql y el arranque real deben comprobarse dentro de RyzeMP. El PR permanece en borrador.
