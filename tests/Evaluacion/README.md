# Set de evaluación del agente cotizador (etapa 2)

`agente_cotizador_casos.json`: 17 casos tomados de cotizaciones reales del cotizador propio (sin datos de clientes).
5 son ventas reales (`vendida`: cot. 305, 291, 277, 218, 215) y 12 son cotizaciones en Evaluación (`evaluacion`), elegidas para cubrir
Corredera AL25, Sliding 80, Monorriel, Andes, Proyectante S60/AL42, Fija AL42 y Compuesta AL (31 ventanas en total).

Cada caso trae:
- `pedido`: el mensaje como lo escribiría un cliente (alterna mm, metros y cm).
- `esperado.ventanas`: lo que el agente debe entender (tipo, medidas en mm, cantidad, color, vidrio, hojas).
- `referencia`: precio y costo guardados de cada línea (precio_linea = total de la línea, NETO) y total neto de la cotización.
- `notas`: por qué la referencia puede no ser exacta.

## Qué mide
1. **Extracción (lo principal):** tipo, medidas, cantidad, color, vidrio. Cualquier diferencia es un error.
2. **Precio:** distancia entre el precio del agente y `referencia`. Tolerancia sugerida ±1 %; los casos con nota no cuentan como error del agente.
3. **Errores no alertados:** el agente entrega una cotización mal sin avisar (peor que preguntar). Es lo que más importa medir.

## Pendiente
- El ejecutor (pasa cada `pedido` por el agente y compara) hace llamadas a la API de Claude (tiene costo) y consulta precios de producción: no se ha escrito ni corrido.
- Casos con entradas incompletas (falta un dato, medida fuera de rango, tipo no soportado) para medir si pregunta o inventa.
- El set crece en cada etapa (meta 30-50).
