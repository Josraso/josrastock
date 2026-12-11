# Changelog

## 1.0.0 — 2026-12-11

- Primera versión.
- Listado de productos tipo catálogo, en Módulos > Stock rápido > Configurar (sin pestaña en el menú).
- Los productos con combinaciones se despliegan al pulsar la fila para meter el stock de cada combinación; el total del producto se actualiza solo.
- El stock se guarda solo al salir del campo o al pulsar Intro, en verde si va bien y en rojo con el motivo si falla. Botones − y + de uno en uno.
- Interruptor «Fija el stock» (recuento) o «Se suma» (recepción; en negativo resta).
- Búsqueda por referencia, EAN o nombre (también de las combinaciones), filtro por categoría, solo agotados e incluir desactivados. Si la búsqueda da con un solo producto o con una combinación, se abre y se pone el cursor en su campo (útil con lector de códigos de barras).
- Historial de cambios: quién, cuándo, antes y después. Cada cambio queda también como movimiento de stock nativo y lanza los hooks de stock de PrestaShop.
- En el móvil, cada fila pasa a ser una tarjeta con campos y botones grandes y teclado numérico.
- Multitienda: cambia el stock de la tienda elegida arriba, o del grupo si comparte stock. No sincroniza nada.
- Conectado al servidor de actualizaciones de josra.
