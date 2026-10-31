# RyzeMP, InvMenu y Composer

El nucleo usa los paquetes publicados de RyzeCompany:

- `ryzemcbe/ryzemp: ^5.44.2-p1`, API del servidor para desarrollar y validar el plugin.
- `ryzecompany/invmenu: ^4.7.5`, biblioteca de inventarios virtuales.

`composer.lock` fija las revisiones instaladas. La estabilidad beta permite las
dependencias Bedrock publicadas que requiere RyzeMP. La resolucion conserva
PHP 8.1 como version minima, aunque se compile con el PHP 8.4 del servidor.

## Comandos

Los 59 comandos principales y todos sus subcomandos heredan de
`CortexPE\Commando\BaseCommand` y `BaseSubCommand`, suministrados por RyzeMP.
Se requiere `pocketmine\command\CommandMetadata::API_VERSION >= 1`.

El parser nativo conserva los tokens originales. HCF mantiene los nombres,
aliases, permisos, restricciones y mensajes de su catalogo; sus gestores siguen
ejecutando las mismas acciones. Las variantes de NPC y sugerencias dinamicas
se publican por `CommandMetadata`, que adapta los tipos a cada protocolo.
Los comandos se retiran al apagar y un plugin deshabilitado no los ejecuta ni anuncia.

El PHAR no empaqueta Commando ni SimplePacketHandler, ni registra interceptores
de paquetes. InvMenu se obtiene desde `vendor/ryzecompany/invmenu` y conserva
el namespace privado de HCF durante el empaquetado. Se incluyen su licencia,
version y revision instaladas. libasynql conserva su dependencia y empaquetado anteriores.

## Compilacion

Usar el PHP de RyzeMP con sus extensiones. No se necesita un repositorio
Composer VCS adicional ni credenciales para instalar los dos paquetes.

```sh
composer install --prefer-dist
git clone https://github.com/poggit/libasynql.git .build-deps/libasynql
git -C .build-deps/libasynql checkout 0cb1cb8451513d9fd2e903f7652083fe7b7d6717
php -dphar.readonly=0 scripts/build-phar.php
```

El resultado es `build/HardCoreFactions.phar`. El servidor RyzeMP se instala
por separado; no se incluye dentro del plugin. Las firmas de serializacion
del tile AirDrop y de restauracion de bloques usan el conversor de sesion de RyzeMP.

## Verificacion

Las pruebas recorren la gramatica de los 59 comandos, aliases, permisos,
restricciones OP, texto completo y metadatos por protocolo. El parser real
procede del paquete de RyzeMP instalado con Composer.

GitHub Actions instala las dependencias desde el lock, empaqueta HCF, ejecuta
los flujos portables y las pruebas nativas, y arranca el RyzeMP compilado con
HCF, SQLite y libasynql. Las variables de integracion siguen siendo
`POCKETMINE_API_ROOT` y `POCKETMINE_NATIVE_PHAR`, apuntando al paquete RyzeMP
y a su PHAR respectivamente.
