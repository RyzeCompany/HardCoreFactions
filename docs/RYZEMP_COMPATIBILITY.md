# Compatibilidad HardCoreFactions con RyzeMP beta.6

## Motor oficial
HardCoreFactions utiliza RyzeMP v1.0.0-beta.6 (API de plugins 5.44.2) como unico servidor. Los paquetes de protocol, data, mundos y red pertenecen a RyzeMP. No se distribuye otra implementacion de servidor desde HCF.

## Dependencias
- Composer: ryzemcbe/ryzemp 1.0.0-beta.6, fijado a la etiqueta oficial.
- InvMenu de RyzeCompany v4.7.6: fuente fijada por commit y empaquetada en namespace HCF. Su dependencia Composer antigua de RyzeMP 5.x impide consumir el paquete mediante require hasta que se publique una version compatible.
- Commando de CortexPE: fuente fijada por commit y empaquetada bajo namespace HCF.
- libasynql / SQLite: persistencia original, sin cambios de estructura y sin borrar catalogos existentes.
- RyzeRTC / RyzeVanillaGen: runtime externo gestionado por el Egg RyzeMP, nunca dentro del PHAR del plugin.

## Comandos
Se utiliza pocketmine\command\parameter\ParameterizedCommand. HcfCommand convierte las definiciones del catalogo en overloads nativos; HcfArgument prepara los enums/soft enums y CommandRegistry sincroniza los cambios. La clase antigua CommandMetadata ya no debe requerirse para iniciar HCF.

## Tolvas y seguridad
RyzeMP beta.6 incluye HopperTransferItemEvent, cancelable antes de la transferencia entre inventarios. TerritoryListener::onHopper bloquea transferencias entre claims/subclaims que vulneren acceso. AirDropManager::onHopper impide movimientos automaticos a o desde el inventario SQL de AirDrops. HCF debe fallar al cargar si el evento no existe, en lugar de continuar con la proteccion desactivada.

## Catalogos y controles
El nuevo /shop conserva el catalogo de ocho categorias y las preferencias persistentes de usuarios. Los 184 productos de plantilla se validan frente a objetos y bloques obtenibles de RyzeMP: los no compatibles provocan errores en pruebas nativas, no objetos falsos. Las perlas y pociones de un toque se disparan por el uso normal del jugador, respetando eventos y cooldowns. Los menus continuan navegando dentro del mismo InvMenu.

## Validacion
La CI compila el PHAR HCF, valida Composer, arranca el PHAR oficial RyzeMP beta.6 con SHA256 y ejecuta pruebas portables y nativas, incluidas el registro de los listeners. Ademas son necesarias pruebas con clientes reales 1.26.40 y 1.26.60, sesiones mixtas, rollback y reinicio de mundos, inventarios y transferencias reales de tolvas antes de fusionar el PR.

Este cambio no certifica por si solo que el servidor HCF ya este listo para produccion.
