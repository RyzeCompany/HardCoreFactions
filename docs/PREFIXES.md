# Prefijos decorativos del chat

`/prefix` abre un cofre doble de InvMenu, con bordes negros y morados, un catalogo
centrado de hasta 28 prefijos por pagina y controles inferiores para saldo,
paginas, quitar y cerrar. El jugador puede comprar un prefijo, equipar uno
disponible, cambiarlo o retirarlo.

La misma GUI de confirmacion sirve para comprar o equipar. Si no tiene acceso y
el producto esta a la venta, pregunta si quiere comprarlo e indica su precio.
Si ya lo compro, tiene el permiso o es OP, pregunta si quiere equiparlo y no cobra.
El boton verde confirma y el rojo cancela, volviendo a la pagina del catalogo.
La compra utiliza el balance personal del nucleo y solo desbloquea el prefijo;
para usarlo se confirma su equipamiento.

OP permite usar cualquier prefijo habilitado sin saldo ni permisos, incluso si
`hardcorefactions.prefix.use` esta denegado. Este acceso no registra una compra
permanente: si pierde OP, necesita su permiso o una compra previa. Los productos
deshabilitados siguen ocultos y no se pueden equipar.

Cada confirmacion vuelve a validar acceso y revision. Si cambian sus permisos o
su estado OP, se muestra la confirmacion correspondiente al nuevo acceso sin
convertir automaticamente una confirmacion de equipamiento en un cobro.

## NPC de la tienda

El NPC es opcional; no se coloca automaticamente. Comparte `NpcService` con los
demas NPC del nucleo y abre exactamente la misma GUI de `/prefix` al tocarlo o
golpearlo desde cerca. Respeta el permiso `hardcorefactions.prefix.use`.

| Comando | Accion |
| --- | --- |
| `/prefix npc spawn` | Coloca el unico NPC de prefijos en tu posicion, con tu skin. |
| `/prefix npc tp` | Mueve el NPC a tu posicion actual; `teleport` es equivalente. |
| `/prefix npc despawn` | Elimina el NPC y su colocacion guardada. |
| `/prefix npc setemote [emote]` | Configura un emote o muestra los disponibles. |
| `/prefix npc setparticle [particula]` | Configura una particula o muestra las disponibles. |
| `/prefix npc list [emotes\|particles]` | Lista los efectos del registro compartido. |

La administracion requiere `hardcorefactions.prefix.npc.admin` (OP por defecto).
`none` desactiva el efecto correspondiente. Posicion, mundo, orientacion, skin,
capa, geometria y efectos se guardan en SQLite y se restauran tras reiniciar.
Crear, mover o eliminar el NPC espera el COMMIT antes de modificar la entidad.
Solo existe una colocacion global de este NPC; no se guarda en los chunks.
El holograma usa `messages.yml:prefix_npc_title`, recargable con `/hcf reload`.

Los prefijos solo se muestran en el chat publico, junto al rango. No cambian el
rango, sus permisos, el nametag ni el scoreboard, y no otorgan ventajas.

## Catalogo

Edita `plugin_data/HardCoreFactions/prefixes.yml`. El catalogo predeterminado incluye
los ocho prefijos del servidor, con sus colores, permisos y precio de 1000.
Puedes editarlo o quitar productos; una recarga no restaura los que hayas retirado.

```yaml
prefixes:
  dragon:
    enabled: true
    text: '&c[Dragon]'
    icon: paper
    price: 5000
    permission: hardcorefactions.prefix.dragon
  exclusivo:
    text: '&d[Exclusivo]'
    price: null
    permission: hardcorefactions.prefix.exclusivo
```

Los textos y precios anteriores son ejemplos. Un precio debe ser un entero
positivo; `null` desactiva la compra y deja el acceso por permiso. El icono por
defecto es `paper`. El permiso por defecto es `hardcorefactions.prefix.<id>`.
Los ids usan minusculas, numeros, guiones y guiones bajos. No cambies el id de un
producto comprado: la propiedad esta asociada al id, no al texto visible.

La compra es permanente y se conserva por UUID en `db/hcf.sqlite`. El permiso
ofrece acceso sin compra ni cobro. Se puede asignar con los comandos existentes:

```text
/setgperm booster hardcorefactions.prefix.dragon true
/setuperm Mykoss hardcorefactions.prefix.exclusivo true
```

Si pierde el permiso, el prefijo seleccionado deja de mostrarse mientras no tenga
acceso. Si lo compro, puede seguir usandolo aunque no tenga ese permiso. Comprar
un prefijo no concede ningun nodo de permiso.

## Presentacion y recarga

`{{prefix}}` conserva el prefijo del rango. `{{custom_prefix}}` inserta el prefijo
decorativo seleccionado, solamente dentro de `chat-format` en `presentation.yml`:

```yaml
chat-format: '{{faction}}{{separator}}{{prefix}}{{custom_prefix}}{{player}}{{suffix}}&r&7: &f{{msg}}'
```

El formato anterior del chat, si contiene `{{prefix}}`, recibe el token nuevo a su
costado en memoria. No hace falta borrar los datos existentes ni sobrescribir una
configuracion personalizada. El color del nombre establecido por el rango se
conserva y no se altera el formato del chat de faccion ni del staff.

El lore se configura en `prefixes.yml`, dentro de `menu`:

| Opcion | Uso |
| --- | --- |
| `store` | Direccion de la tienda; por defecto `store.legendsmc.site`. |
| `states.locked` / `states.unlocked` | Textos y colores de LOCK y UNLOCK. |
| `lore.locked` | Prefijo bloqueado que se puede comprar; muestra su precio. |
| `lore.permission-only` | Prefijo bloqueado con `price: null`. |
| `lore.unlocked` | Prefijo comprado, por permiso u OP; sin precio ni referencia a OP. |
| `lore.equipped` | Prefijo seleccionado; indica que ya esta equipado. |
| `confirmation.buy` / `confirmation.equip` | Lore del producto en cada confirmacion. |

Cada lore es una lista de lineas, con colores `&` o `§` y variables `{prefix}`,
`{price}`, `{status}` y `{store}`. Una lista personalizada sustituye toda su
plantilla, incluso si esta vacia. Cada linea restablece el formato para evitar
la cursiva predeterminada. Los titulos, botones y respuestas siguen en
`messages.yml`, con las claves `prefix_*`.

`/hcf reload` valida y aplica catalogo, lore, tienda, estados y mensajes juntos.
Si una opcion es invalida, conserva la configuracion anterior. Los menus
anteriores no pueden confirmar compras con precios obsoletos. Deshabilitar o
retirar un producto del catalogo lo oculta sin borrar las compras registradas.

Una instalacion con un `prefixes.yml` anterior recibe el lore nuevo sin que se
sobrescriba su catalogo. Para personalizarlo, copia el bloque `menu` del archivo
predeterminado. No hace falta borrar compras, base de datos ni plugin_data.

Las selecciones del menu se ejecutan en el tick siguiente al callback de red de
InvMenu. El cambio entre catalogo y confirmacion conserva su cola de ACKs; cerrar,
desconectarse o cambiar de mundo invalida una seleccion pendiente.

El cobro y la propiedad se guardan en la misma transaccion asincrona. El jugador
recibe la confirmacion cuando SQLite confirma el COMMIT. Despues puede pulsar el
prefijo para equiparlo; no se equipa automaticamente al comprarlo.
