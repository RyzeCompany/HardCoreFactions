# Saldo personal

`/money` conserva la consulta del saldo personal del jugador. `/pay <jugador>
<cantidad>` transfiere dinero del saldo del emisor.

OP y consola pueden modificar el saldo personal de un jugador conectado:

```text
/money give Mykoss 1000
/money take Mykoss 250
/money give "Space Name" 1000
```

En consola se escribe el comando sin `/`. `give` suma dinero sin descontarlo al
administrador; `take` resta la cantidad indicada. Solo se aceptan enteros
positivos. Si el destino no tiene suficiente dinero para `take`, se rechaza la
operacion completa. No se permiten saldos negativos ni desbordamientos.

Ambos subcomandos usan Commando, con sugerencias de jugadores conectados, y se
ocultan a jugadores sin OP. Un permiso general de economia no concede acceso a
estos subcomandos. El guardado utiliza SQLite asincrono y la confirmacion de exito
se envia despues del COMMIT. Este es el mismo saldo que utilizan los prefijos,
las tiendas, `/pay` y el top de balance. `/f setbalance` sigue operando sobre el
banco de faccion.
