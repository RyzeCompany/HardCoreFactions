# Prefijos decorativos del chat

`/prefix` abre un cofre doble de InvMenu. El jugador puede comprar un prefijo,
equipar uno disponible, cambiarlo o retirarlo. La compra tiene una segunda GUI de
confirmacion y utiliza su balance personal del nucleo.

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

Edita `plugin_data/HardCoreFactions/prefixes.yml`. El catalogo inicial esta vacio;
los ejemplos del archivo estan comentados para que definas los textos y precios.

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
/setgperm vip hardcorefactions.prefix.dragon true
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

Los textos de la GUI y las respuestas se configuran en `messages.yml` con las
claves `prefix_*`. `/hcf reload` recarga el catalogo y los mensajes. Los menus
anteriores no pueden confirmar compras con precios obsoletos. Deshabilitar o
retirar un producto del catalogo lo oculta sin borrar las compras registradas.

El cobro y la propiedad se guardan en la misma transaccion asincrona. El jugador
recibe la confirmacion cuando SQLite confirma el COMMIT. Despues puede pulsar el
prefijo para equiparlo; no se equipa automaticamente al comprarlo.
