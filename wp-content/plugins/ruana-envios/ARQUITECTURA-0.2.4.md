# Arquitectura 0.2.4

`Ruana_Envios_Alternative_Engine` es la única resolución del costo. Prioriza manual exacta y luego tarifario nacional asociado a cobertura confirmada. Las alternativas departamentales e interdepartamentales requieren configuración y agencias verificadas. Los respaldos sin cobertura son referencias no cobrables.

Las 1,764 filas siguen en `ruana_tarifas_nacionales_pendientes`; sus metadatos comerciales opcionales se guardan en `ruana_envios_national_commercial_meta`. Las agencias se almacenan en `ruana_envios_national_coverages`, separadas de cada rango de peso. Configuración, relaciones y respaldos usan opciones independientes.

Las solicitudes de coordinación se registran como entradas privadas `ruana_log_request`. No crean pedidos, guías ni cargos. Para habilitar el pago normal, el administrador debe verificar y registrar cobertura/agencia; el motor volverá a calcular por AJAX.

El peso usado es exclusivamente peso real del producto/variación multiplicado por cantidad. No utiliza embalaje, dimensiones ni peso volumétrico.

