# RUANA Envíos 0.2.3

## Cambios

- Motor único para tarifas manuales y nacionales.
- Una coincidencia manual válida tiene prioridad; si no existe, se usa la tarifa nacional activa.
- Compatibilidad con tabla nacional histórica sin prefijo o con el prefijo de WordPress.
- Cálculo por peso real efectivo × cantidad, sin embalaje, dimensiones ni peso volumétrico.
- Invalidación de caché de envío al cambiar tarifas manuales o nacionales.
- Diagnóstico por fuente y motivo exacto de exclusión.
- El filtro final ya no recalcula el costo generado por `calculate_shipping()`.
- Cobertura y agencia verificadas se administran una sola vez por transportista/provincia y se reutilizan en todos sus rangos de peso.
- Una ruta nacional solo se activa al confirmar su agencia; al retirar la última agencia vuelve a pendiente.
- Shipping Manager conserva su función sobre tarifas manuales, que el mismo motor trata como excepciones prioritarias.

## Actualización segura del hosting

1. Respaldar archivos y base de datos.
2. No desactivar ni borrar `ruana-envios`; reemplazar su carpeta por el contenido del ZIP 0.2.3.
3. No importar el SQL si producción ya contiene las 1,764 filas. No modificar las tarifas manuales.
4. Confirmar en **WooCommerce → Tarifas nacionales RUANA**: total 1,764; las rutas sin agencia deben continuar pendientes.
5. En **Agencias y coberturas verificadas**, registrar transportista, provincia, distrito, código y nombre solo con información comprobada. Una confirmación activa los rangos existentes de esa ruta.
6. Vaciar caché de página/objeto y abrir un carrito de prueba con productos que tengan peso.
7. Probar pesos de ambos lados de cada límite, un destino cubierto y otro no cubierto. Verificar método, agencia, costo, total y diagnóstico administrador.
8. No realizar un cobro real; comprobar que Culqi muestre el mismo total de WooCommerce.

No se requiere script SQL para actualizar el código. Solo si una instalación carece de la tabla, importar `ruana_tarifas_nacionales_original.sql` después de un respaldo. El archivo deja las 1,764 filas pendientes y no crea agencias.

## Pruebas realizadas

- Lint de todos los PHP y sintaxis de JavaScript: aprobado.
- Pruebas de UBIGEO, persistencia, rangos, métodos e importador: aprobadas.
- Base local: dump original importado; 1,764 filas, 588 por transportista, 196 provincias, 0 activas y 1,764 pendientes.
- WordPress + WooCommerce reales: Shalom, Olva y Serpost ejecutaron `add_rate()` usando el tarifario original y una cobertura temporal revertida.
- Límites 1, 2, 2.5, 5 y 10 kg aprobados; 10.01 kg se rechazó al no existir rango.
- AJAX real de CartFlows de la fase previa: Shalom, Olva, Serpost y recojo se renderizaron para una ruta cubierta; el cambio de método actualizó envío y total.
- Destino sin cobertura: conservó únicamente recojo gratuito.
- Peso: comprobado peso efectivo × cantidad sin sumar embalaje.

La agencia de integración fue temporal y se eliminó. Las tarifas manuales quedaron idénticas al respaldo. No se efectuó ningún pago ni se activó ninguna ruta real.
