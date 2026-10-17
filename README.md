# HardCoreFactions — primera beta (0.1.0-beta.2)

Núcleo HCF desarrollado desde cero para RyzeMCBE/RyzeMP (única fuente de API). No se ha copiado código de VitalHCF, AuraPvP ni PurePerms.

## Alcance de esta beta parcial

- Rangos globales con herencia, permisos individuales y grupales en YAML.
- /rank, /listranks, /setrank, /addrank, /delrank, /setgperm, /unsetgperm, /setuperm, /unsetuperm.
- /f create, /f invite, /f invites, /f accept, /f join, /f deny, /f info, /f list, /f leave, /f kick, /f promote, /f demote, /f disband.
- Facciones con miembros identificados por UUID, invitaciones por facción y roles Leader, Co-Leader y Member.
- DTR persistente con regeneración progresiva, raidable con DTR <= 0 y pérdida por muerte.
- Cancelación del daño directo y por proyectiles entre miembros de la misma facción, cuando el damager es Player.
- Datos de facciones almacenados en plugin_data/HardCoreFactions/db/factions.yml.

## Configuración

resources/ranks.yml: rangos de ejemplo. resources/hcf.yml: DTR experimental configurable.
Valores beta: recuperación 1800 segundos, muerte -1 DTR, mínimo -1, por miembro 1, máximo 5.
Estos valores todavía no están certificados como idénticos a los ZIP HCF de referencia.

## Pruebas recomendadas

1. Descarga en GitHub Actions el artefacto HardCoreFactions-beta1 y extrae HardCoreFactions.phar.
2. Instálalo en plugins/ de RyzeMP, reinicia y revisa el log.
3. Usa /setrank <jugador> vip y /rank; prueba herencia y permisos con dos cuentas.
4. /f create TestClan; con otra cuenta haz /f invite <jugador> y /f accept TestClan.
5. Prueba /f info, /f promote, /f demote, /f kick, /f deny y /f disband; vuelve a entrar.
6. Comprueba si el DTR baja tras una muerte y sigue recuperándose correctamente después de reiniciar.
7. Prueba pegar y lanzar proyectiles a miembros de la propia facción y a terceros.

## No disponible todavía

Claims, protección spawn/roads, economía, Combat Logger, PvP Timer, DeathBan, clases, crates, KOTH, scoreboard, chat con prefijos, migración PurePerms, wildcard de permisos y todas las funciones originales de VitalHCF.

CI verifica sintaxis PHP, YAML, herencia de rangos, lógica de facciones y empaqueta el PHAR para RyzeMP. La beta aún no está validada dentro de un servidor real.

Repositorio privado. RyzeMP es dependencia de desarrollo y no se incluye en el PHAR.
