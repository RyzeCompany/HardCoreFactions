# HardCoreFactions

Núcleo HCF para **RyzeMP**, construido desde cero en PHP y preparado para API 5.

> En desarrollo. **Esta rama no es una core HCF completa ni un release de producción.**

## Fuente única de API

Toda integración con el servidor debe contrastarse con [RyzeMCBE/RyzeMP](https://github.com/RyzeMCBE/RyzeMP). GreekHCF / AuraPvP sirven de referencia de mecánicas; PurePerms sirve de referencia funcional para rangos, **no se copia código de esos plugins**.

Versión de RyzeMP inspeccionada al iniciar el desarrollo: commit **7f97a0c8acd6ead2fd47bec19e62f0c203431628**.

## Primera fase implementada

- PluginBase y manifiesto verificados contra RyzeMP.
- Rangos globales (independientes de roles de facción).
- Rangos predeterminados: default, vip, admin, con herencia.
- Asignación de rangos y permisos individuales/grupales.
- Permisos efectivos mediante PermissionAttachment al conectar y al cambiar permisos.
- Persistencia YAML; perfil UUID para usuarios conectados e índice de nombre para comandos offline.

Comandos: /rank, /listranks, /setrank, /addrank, /delrank, /setgperm, /unsetgperm, /setuperm, /unsetuperm.

La configuración inicial está en resources/ranks.yml. Los datos de jugadores se guardan en plugin_data/HardCoreFactions/players.yml.

## Limitaciones actuales

- No hay todavía facciones, DTR, claims, combate ni eventos HCF.
- No hay integración de prefijos en el chat ni scoreboard.
- No hay API de migración/importación de PurePerms ni comandos de herencia dinámica.
- El modo multiversión de RyzeMP no se modifica.
- Hay CI sintáctica, pruebas aisladas del resolvedor y empaquetado PHAR, pero todavía faltan pruebas funcionales dentro de RyzeMP.
- La subida de PHAR a GitHub Actions queda desactivada por defecto: la organización alcanzó la cuota de almacenamiento de artefactos. Cuando se libere, definir la variable de repositorio HCF_UPLOAD_ARTIFACTS=true para activarla.
- Los permisos explícitos se asignan como nodos; no se expande el comodín '*' automáticamente.
- Los jugadores offline sin identidad registrada quedan pendientes por nombre hasta su primera conexión.

## Desarrollo local

El paquete Composer de referencia es **ryzemcbe/ryzemp**, no pocketmine/pocketmine-mp. El repositorio de RyzeMP es privado: Composer necesita acceso autorizado para resolver la dependencia de desarrollo.

No se deben incluir dependencias vendor, claves o bases de datos en Git.

## Próximas fases

1. Probar carga y comandos en RyzeMP y consolidar el almacenamiento de identidades.
2. Completar paridad funcional del sistema de rangos inspirado en PurePerms.
3. Factions + claims + DTR + raidable.
4. Combate, clases HCF, kits, eventos, crates y scoreboard.
5. Validaciones completas, perfiles de rendimiento y release.
