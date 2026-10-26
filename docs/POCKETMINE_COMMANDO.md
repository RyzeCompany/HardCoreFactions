# PocketMine RyzeMCBE y Commando (beta.43)

El nucleo utiliza RyzeMCBE/PocketMine-MP, rama update/bedrock-1.26.52.
La integracion y el arranque se verifican contra 5811e51546a1001bb28576067c0d72135449e9b0.
No requiere el sistema de comandos de RyzeMP ni otro plugin Commando instalado.

Los 59 comandos principales y sus subcomandos, aliases, permisos y mensajes
conservan el catalogo existente. Commando valida los argumentos y ejecuta las
restricciones; los gestores del nucleo siguen siendo la autoridad de cada accion.
Los textos finales y los nombres entre comillas llegan completos a sus gestores.
Los prefijos decorativos de beta.42 y sus datos SQLite se conservan.

## Virions incluidos

- CortexPE/Commando 3.3.0, revision 62db2be0ef4b5d509ee2832de876fdb4da401b6e.
- Muqsit/SimplePacketHandler 0.1.6, revision 4e7b399c61f2def3c088ecde96e15d1f9858914f.
- InvMenu 4.7.4 y libasynql 4.2.3 mantienen sus revisiones anteriores.

Se empaquetan bajo el namespace privado del nucleo para evitar conflictos con
otros plugins. Las licencias y los avisos de las adaptaciones estan en el PHAR.
El empaquetado corrige la condicion invertida del mensaje de permiso de Commando
y conecta su generador de metadatos al catalogo HCF para mantener las sugerencias
por accion de NPC y los aliases existentes. El parser original del virion se conserva.

## Compatibilidad con el fork

Se elimina la comprobacion de pocketmine\command\CommandMetadata y se registra
el PacketHooker del virion. Las sugerencias se actualizan mediante la API publica
NetworkSession::syncAvailableCommands del fork. Los reenvios de bloques de menus
y barreras utilizan World::createBlockUpdatePackets(array), y el InvMenu incluido
conserva su API original de PocketMine.

Composer referencia el fork y sus dependencias Bedrock publicas; la version de
la rama se declara como 5.44.4 para satisfacer la compatibilidad de Commando.
Los virions estan incluidos en el PHAR de produccion: no hace falta instalarlos
como plugins separados ni borrar plugin_data.

## Verificacion

Las pruebas de comandos cargan el Commando real del PHAR y la clase Command del
fork. Se recorre la gramatica de todos los comandos/subcomandos y se comprueban
permisos, restricciones OP, aliases, texto completo y autocompletado.
Las pruebas nativas usan POCKETMINE_NATIVE_PHAR y POCKETMINE_API_ROOT.
GitHub Actions compila el fork publico y realiza un arranque con HCF, SQLite,
libasynql y el hook de Commando, sin depender de SUBMODULE_TOKEN.
