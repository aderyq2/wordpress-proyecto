# Actualización RUANA Envíos 0.2.4

## Instalación en hosting

1. Crear respaldo de archivos y base de datos.
2. Verificar que las opciones `ruana_envios_manual_tariffs` y `ruana_envios_national_coverages`, y la tabla nacional, estén respaldadas.
3. Desactivar RUANA Envíos sin eliminarlo.
4. Reemplazar únicamente la carpeta del plugin con el ZIP 0.2.4 y activarlo.
5. Abrir WooCommerce → Motor de tarifas alternativas y guardar la configuración deseada por transportista.
6. Importar coberturas solo con datos verificados. Revisar la vista previa antes de confirmar.
7. Vaciar caché de página/objeto y recalcular el checkout.
8. Probar recojo, una ruta manual confirmada y una ruta nacional sin cobertura. No efectuar pagos reales.

No se requiere script SQL: la versión usa la tabla nacional existente y opciones de WordPress. No elimina ni transforma tarifas.

## Restauración

1. Desactivar 0.2.4.
2. Restaurar la carpeta del plugin desde `plugins-pre-v0.2.4.zip`.
3. Solo si se modificaron datos administrativos y se requiere reversión, restaurar la base `bd_ruana-pre-v0.2.4.sql` después de comprobar y respaldar el estado actual.
4. Limpiar caché y validar checkout/admin.

## Decisiones pendientes de información comercial

- Las siete tarifas manuales ausentes no se reconstruyeron: el respaldo local también contiene únicamente tres.
- El fallback departamental e interdepartamental permanece desactivado por defecto.
- No se declararon agencias, coordenadas ni relaciones territoriales ficticias.
- Una referencia nacional sin cobertura solo permite solicitar coordinación; no se suma al total ni se envía a Culqi.

