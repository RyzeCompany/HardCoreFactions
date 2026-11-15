# Dependencias y comandos de HCF sobre RyzeMP beta.6

RyzeMP v1.0.0-beta.6 entrega el runtime oficial y la API de plugins PocketMine 5.44.2. Los comandos de HCF describen sus argumentos mediante la interfaz nativa ParameterizedCommand y los enums de RyzeMP; no utilizan el antiguo CommandMetadata.

Composer consume ryzemcbe/ryzemp en la etiqueta 1.0.0-beta.6. La CI genera un lockfile reproducible y descarga el PHAR oficial de RyzeMP con verificacion SHA256.

InvMenu v4.7.6 de RyzeCompany sigue fijado por commit y empaquetado dentro de HCF. Su metadata Composer actual exige RyzeMP 5.x, por eso se obtiene su fuente directamente hasta que se publique una version compatible con RyzeMP 1.x. Commando de CortexPE tambien se empaqueta bajo namespace privado del plugin. libasynql mantiene las conexiones SQLite.

El PHAR de HardCoreFactions no debe incluir el software de servidor, RyzeRTC, RyzeVanillaGen, mundos, plugins de terceros ni configuraciones de despliegue. Estos corresponden al servidor RyzeMP y su Egg.

La migracion, las protecciones de tolvas y los criterios de prueba estan documentados en docs/RYZEMP_COMPATIBILITY.md.
