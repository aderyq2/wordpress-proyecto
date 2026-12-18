# Auditoría técnica integral — Sistema logístico RUANA

**Fecha:** 15 de diciembre de 2026  
**Entorno auditado:** `C:\laragon\www\ruana`  
**Alcance:** diagnóstico de solo lectura de WordPress, WooCommerce y plugins logísticos.

> **Alcance de la evidencia.** MySQL no estaba disponible durante la auditoría (sin servicio escuchando y WordPress no pudo establecer conexión). Los datos persistidos se obtuvieron, sin modificarlo, del respaldo automático de base de datos creado por UpdraftPlus el 15/12/2026 a las 12:29. Las pruebas que requieren WordPress, sesión, carrito o navegador quedan pendientes. Los datos de producción se presentan como información proporcionada y no como hechos comprobados localmente.

## 1. Resumen ejecutivo

El entorno local utiliza `ruana-envios` 0.1.0 como motor logístico y guarda todas sus tarifas en la opción `ruana_envios_manual_tariffs`. La versión local **no contiene código que consulte** `ruana_tarifas_nacionales_pendientes`; tampoco existe esa tabla en el snapshot local. Por ello, el código local no puede validar la integración de las 1,764 tarifas declaradas para producción 0.2.2.

El flujo local registra tres métodos WooCommerce propios (Shalom, Olva y Serpost), calcula peso real por cantidad, agrega 0.25 kg de embalaje y busca una tarifa manual por transportista, provincia, agencia y rango de peso. Si falla cualquier condición, el método no llama a `add_rate()`. Después, otro filtro elimina métodos fijos cuyos títulos reconoce como transportistas. El resultado observable puede ser exactamente “solo recojo en tienda”.

Hallazgos de mayor prioridad:

1. **Confirmado:** la fuente local de tarifas es únicamente la opción manual; no hay repositorio nacional.
2. **Confirmado:** el catálogo oficial de agencias está vacío; las agencias “verificadas” se derivan circularmente de las propias tarifas manuales.
3. **Confirmado en el snapshot:** las tres agencias se llaman literalmente `si`; cumplen la validación técnica de “no vacío”, pero no constituyen nombres verificables.
4. **Confirmado:** el cálculo añade embalaje, contrario a la regla comercial definitiva.
5. **Confirmado:** 47 de 48 productos y 15 de 17 variaciones no tienen peso efectivo en el snapshot; un artículo sin peso bloquea los transportistas.
6. **Confirmado:** no hay instancias de los métodos RUANA en zonas; un filtro las inyecta dinámicamente. Esto duplica responsabilidades y dificulta diagnosticar zona, caché y disponibilidad.
7. **Pendiente de producción:** determinar si 0.2.2 consulta realmente la tabla nacional, cómo valida su estado/agencia y en qué punto desaparecen sus tarifas.

## 2. Versiones instaladas

| Componente | Versión local | Estado/observación |
|---|---:|---|
| PHP CLI | 8.3.30 | `ruana-envios` declara PHP 8.3 |
| WordPress | 7.2 | Detectado en `wp-includes/version.php` |
| WooCommerce | 11.2.1 | PHP mínimo declarado: 7.4 |
| CartFlows | 3.3.0 | Checkout personalizado activo |
| Culqi Checkout | 3.1.4 | Activo; recibe el total del pedido |
| Modern Cart Starter | 1.1.1 | Activo; escucha actualizaciones del checkout |
| RUANA Envíos | 0.1.0 | Activo en snapshot; PHP mínimo 8.3 |
| RUANA Shipping Manager | 1.0.1 | Instalado, **inactivo** en snapshot; PHP mínimo 8.2 |

La versión de producción indicada, `ruana-envios` 0.2.2, no está disponible en el proyecto local. No es posible atribuirle exactamente los comportamientos del código 0.1.0.

## 3. Arquitectura actual

```text
Checkout CartFlows
  ├─ campos WooCommerce + UBIGEO RUANA
  ├─ JS conserva datos y dispara update_checkout
  └─ selección shipping_method/agencia
             │
             ▼
WooCommerce shipping packages/session/cache
  ├─ métodos propios: Shalom / Olva / Serpost
  ├─ filtro ensure_rates (inyección dinámica)
  └─ filtro apply_rates (revalida y sustituye costos)
             │
             ▼
Ruana_Envios_Tariffs
  └─ wp_options: ruana_envios_manual_tariffs
             │
             ├─ UBIGEO JSON
             ├─ agencias JSON vacío + agencias derivadas de tarifas
             └─ peso carrito + embalaje

Pedido WooCommerce (CRUD/HPOS) ──► total del pedido ──► Culqi
```

El diseño es funcional para un catálogo manual pequeño, pero no tiene una capa de repositorio que combine tarifas nacionales y excepciones. `calculate_shipping()` y `woocommerce_package_rates` vuelven a resolver la misma tarifa, generando dos puntos de exclusión.

## 4. Estructura de archivos

### `ruana-envios`

| Archivo | Responsabilidad |
|---|---|
| `ruana-envios.php` | Carga clases, declara compatibilidad HPOS e inicia el plugin |
| `includes/class-ruana-envios-plugin.php` | Orquestación de módulos |
| `class-ruana-envios-logistics.php` | Peso, dimensiones, embalaje y payload logístico |
| `class-ruana-envios-ubigeo.php` | Catálogo y validación UBIGEO |
| `class-ruana-envios-agencies.php` | Catálogo/consulta de agencias |
| `class-ruana-envios-tariffs.php` | Almacenamiento, coincidencia y ajuste de tarifas |
| `class-ruana-envios-shipping-method.php` | Métodos WooCommerce y `add_rate()` |
| `class-ruana-envios-checkout.php` | Campos, validación, AJAX y metadatos de pedido |
| `class-ruana-envios-settings.php` | Ajustes, tarifas manuales y saneamiento |
| `class-ruana-envios-diagnostics.php` | Diagnóstico administrador antes/después de filtros |
| `assets/js/checkout-steps.js` | Acordeón CartFlows, UBIGEO, agencia y AJAX |
| `assets/js/admin-tariffs.js` | CRUD visual y payload JSON de tarifas |
| `assets/css/checkout-steps.css` | Diseño del checkout por pasos |
| `data/ubigeos.json` | 25 departamentos, 196 provincias y 1,891 distritos |
| `data/agencies.json` | Catálogo vacío; pendiente de documentación oficial |
| `tests/*.php` | Pruebas unitarias/estructurales parciales |

`assets/js/checkout.js` y `assets/css/checkout.css` permanecen en el plugin, pero no son encolados por la implementación actual. Son código legado y aumentan el riesgo de mantenimiento, aunque no intervienen mientras sigan inactivos.

### `ruana-shipping-manager`

| Archivo | Responsabilidad |
|---|---|
| `ruana-shipping-manager.php` | Bootstrap y dependencia con RUANA Envíos |
| `class-ruana-shipping-manager.php` | UI, exportación, preview, confirmación y respaldo |
| `class-ruana-shipping-manager-importer.php` | Lectura, validación, combinación y solapamientos |
| `class-ruana-shipping-manager-xlsx.php` | Lectura/escritura XLSX |
| `assets/js/admin.js` | Flujo de preview/confirmación |
| `tests/run.php` | Pruebas del importador |

## 5. Dependencias entre plugins

- `ruana-envios` depende de WooCommerce y utiliza sus productos, carrito, sesión, paquetes de envío, checkout, pedidos y CRUD.
- CartFlows no es dependencia declarada, pero `checkout-steps.js` y su CSS dependen de selectores `.wcf-*`; hay acoplamiento de presentación con su estructura HTML.
- Culqi no es llamado por RUANA Envíos. Culqi obtiene `WC_Order::get_total()`, por lo que recibe productos + envío si WooCommerce calculó y persistió bien el pedido.
- `ruana-shipping-manager` exige las clases de `ruana-envios`, lee y sustituye la misma opción de tarifas. No calcula envíos ni modifica checkout o embalaje.
- Modern Cart escucha `updated_checkout`/`cartflows_update_checkout`; no se encontró un filtro suyo que elimine tarifas.
- No se encontró código en CartFlows o Culqi que filtre directamente `woocommerce_package_rates`.

Plugins RUANA instalados adicionales no participan en este flujo salvo que se activen y añadan filtros propios. En el snapshot estaban activos `ruana-catalogo`, `ruana-product-video` y el conjunto listado por WordPress; `ruana-shipping-manager`, `ruana-price-manager`, `ruana-featured-description` y `ruana-variation-selector` no figuraban activos.

## 6. Estructura de la base de datos

Datos obtenidos del snapshot de solo lectura:

- Base configurada: `bd_ruana`; prefijo: `wp_`.
- 70 tablas en total.
- Tablas WooCommerce de zonas: `wp_woocommerce_shipping_zones`, `wp_woocommerce_shipping_zone_locations`, `wp_woocommerce_shipping_zone_methods`.
- No existe ninguna tabla cuyo nombre contenga `ruana`.
- No existen `ruana_respaldo_tarifas` ni `ruana_tarifas_nacionales_pendientes`, con o sin el prefijo local.
- Opciones RUANA detectadas: `ruana_envios_manual_tariffs`, `ruana_envios_packaging_weight_kg`, `ruana_collection_cache_version`, `ruana_collection_routes_version`.
- No se detectaron opciones de respaldo generadas por Shipping Manager en ese snapshot.

`ruana_envios_manual_tariffs` contiene nueve filas: tres transportistas y tres rangos por transportista, todos para Junín/Huancayo (`120101`). Estructura efectiva de diez campos:

1. transportista;
2. departamento;
3. provincia;
4. distrito;
5. UBIGEO;
6. peso mínimo;
7. peso máximo;
8. precio;
9. tarifa mínima de ruta;
10. código y nombre de agencia como datos asociados de la fila.

En la implementación, código y nombre de agencia son campos separados, por lo que el registro serializado tiene más claves internas que los diez encabezados funcionales del importador.

## 7. Configuración logística

- Moneda: PEN.
- Unidad de peso: kg.
- Unidad de dimensiones: cm.
- Peso de embalaje: 0.25 kg.
- Países de envío: específicos.
- Zona 1, “Lima Metropolitana y Callao”: tarifa fija Olva S/10 y recojo RUANA.
- Zona 3, “Resto del Perú”: tarifa fija Olva S/15, recojo RUANA y tarifa fija SHALOM S/10.
- No hay instancias persistidas `ruana_envios_shalom`, `ruana_envios_olva` o `ruana_envios_serpost` en las zonas del snapshot.

Tarifas manuales del snapshot:

| Transportista | 0–2 kg | >2–5 kg | >5–10 kg | Agencia registrada |
|---|---:|---:|---:|---|
| Shalom | S/10 | S/15 | S/25 | código `GRF6GH`, nombre `si` |
| Olva | S/15 | S/20 | S/30 | código `DDF4`, nombre `si` |
| Serpost | S/20 | S/25 | S/35 | código `SDF3E`, nombre `si` |

La tarifa mínima coincide con el precio de cada fila. No se validó que los códigos correspondan a agencias reales; el plugin solo exige que código y nombre no estén vacíos y que el UBIGEO sea válido.

## 8. Flujo del checkout

1. `woocommerce_checkout_fields` agrega/reordena comprobante, datos fiscales y ubicación RUANA.
2. Departamento, provincia y distrito se resuelven contra `ubigeos.json`; el distrito aporta el código UBIGEO.
3. `checkout-steps.js` mantiene selectores dependientes y dispara `update_checkout` al cambiar distrito, agencia o método.
4. PHP recupera valores desde POST o `post_data`; conserva valores durante actualizaciones AJAX mediante `woocommerce_checkout_get_value`.
5. `woocommerce_cart_shipping_packages` añade al paquete `ruana_envios_context` con UBIGEO y agencia. Ese contexto participa en el hash del paquete de WooCommerce, por lo que en la versión local un cambio de ubicación/agencia debe invalidar la caché del paquete.
6. WooCommerce calcula métodos; cada método RUANA busca una tarifa y llama a `add_rate()` solo si todas las condiciones coinciden.
7. `woocommerce_package_rates` vuelve a comprobar y normalizar etiqueta, costo, impuestos y metadatos; también elimina tarifas fijas antiguas reconocidas como Shalom/Olva/Serpost.
8. `updated_checkout` reconstruye fragmentos y el JS actualiza el paso, cobertura y selección.
9. La validación de servidor impide el pedido si hay producto sin peso, UBIGEO inválido, agencia inválida o tarifa inexistente; recojo local evita estos requisitos.
10. `woocommerce_checkout_create_order` guarda datos mediante `WC_Order::update_meta_data()` (compatible con HPOS).
11. WooCommerce incorpora el envío al total del pedido y Culqi convierte `WC_Order::get_total()` al monto que procesa.

Metadatos principales: `_ruana_envios_ubigeo`, departamento, provincia, distrito, transportista, modalidad, código/nombre/ubicación de agencia, identificador de tarifa, peso total y costo de envío.

## 9. Flujo del cálculo de peso

La implementación actual:

```text
peso de línea = wc_get_weight(peso efectivo del producto/variación, kg) × cantidad
peso de productos = suma de líneas
peso total = peso de productos + peso de embalaje configurado
```

- Se usa el objeto de la variación cuando corresponde.
- WooCommerce hereda peso y dimensiones del producto padre cuando el valor de la variación está vacío.
- Se convierten las unidades configuradas mediante `wc_get_weight()`.
- Se redondea a seis decimales.
- Se registran por separado artículos sin peso y sin dimensiones.
- Las dimensiones y el campo de peso volumétrico están preparados, pero el peso volumétrico permanece `null` y no interviene en la tarifa.
- La falta de dimensiones no bloquea la tarifa; la falta de peso sí.
- Se añade embalaje una vez por carrito, no por unidad.

Snapshot de productos, incluyendo todos los estados:

| Tipo | Total | Con peso efectivo | Sin peso efectivo | Dimensiones completas |
|---|---:|---:|---:|---:|
| Productos | 48 | 1 | 47 | 0 |
| Variaciones | 17 | 2 | 15 | 0 |

Para cumplir la regla definitiva, se debe eliminar el embalaje de `total_weight_kg` y de la coincidencia de rangos, conservar la suma peso real × cantidad y mantener el bloqueo por peso faltante. Dimensiones y peso volumétrico deben permanecer fuera del precio. No se implementó ningún cambio.

## 10. Flujo del cálculo de tarifas

`Ruana_Envios_Tariffs::match()` aplica estas condiciones:

1. transportista exacto;
2. cobertura de provincia (primeros cuatro dígitos de UBIGEO);
3. código y nombre de agencia no vacíos;
4. agencia seleccionada, si se proporcionó;
5. peso dentro del rango;
6. selección del menor costo entre coincidencias.

Los límites son `[0, 2]`, `(2, 5]` y `(5, 10]`: el mínimo cero es inclusivo y los siguientes mínimos son exclusivos; todos los máximos son inclusivos. El costo aplicado es `max(precio, tarifa mínima de ruta)`.

Existen dos caminos de cálculo:

- `WC_Shipping_Method::calculate_shipping()` resuelve la tarifa y crea la tasa.
- `Ruana_Envios_Tariffs::apply_rates()` vuelve a resolverla y altera o elimina tasas existentes.

Esta duplicación permite resultados divergentes y complica la observabilidad. Además, `ensure_rates()` instancia métodos con `instance_id = 0` cuando no están presentes en el paquete, independientemente de las instancias de zona. Es preferible una sola resolución central y métodos realmente configurados por zona.

## 11. Validación de agencias

`data/agencies.json` no contiene agencias. `Ruana_Envios_Agencies::all()` combina ese archivo con agencias derivadas de las tarifas manuales. Por tanto:

- una fila manual puede crear su propia “agencia verificada”;
- no existe una fuente oficial independiente que confirme nombre, código o cobertura;
- la cobertura se amplía a toda la provincia mediante los primeros cuatro dígitos del UBIGEO;
- con varias agencias, el cliente debe escoger una; con una sola, JS la selecciona automáticamente;
- Shipping Manager solo acepta agencias ya presentes en el catálogo combinado. Con el JSON vacío, no puede incorporar de forma limpia una agencia totalmente nueva salvo que ya exista en las tarifas.

El nombre `si` de las tres agencias del snapshot demuestra que la validación comprueba presencia, no calidad ni autenticidad del dato.

## 12. Hallazgos técnicos

### Confirmados

| Prioridad | Hallazgo | Impacto |
|---|---|---|
| Crítica | La versión local solo lee `ruana_envios_manual_tariffs` | Las tarifas nacionales no pueden aparecer localmente |
| Crítica | Catálogo de agencias oficial vacío y verificación circular | Opciones nacionales pueden quedar sin agencia verificable |
| Crítica | Casi todos los productos/variaciones carecen de peso | Los métodos externos se excluyen |
| Alta | Se suma 0.25 kg de embalaje | Puede mover pedidos a otro rango o fuera de 10 kg |
| Alta | Métodos RUANA no están como instancias de zona; se inyectan | Disponibilidad difícil de controlar y diagnosticar |
| Alta | Cálculo duplicado entre método y filtro | Dos puntos distintos pueden eliminar una tarifa |
| Alta | Tarifas fijas antiguas de transportistas se eliminan si no hay match RUANA | Si el método propio falla, queda solo recojo |
| Media | Agencias llamadas `si` | Etiqueta incorrecta y falsa sensación de verificación |
| Media | JS/CSS dependen de estructura interna CartFlows | Riesgo al actualizar CartFlows |
| Baja | Archivos checkout legado no usados | Deuda técnica, no fallo activo |

No se confirmó conflicto directo de Culqi, CartFlows o Modern Cart con las tasas. Tampoco se confirmó un problema de caché local: `ruana_envios_context` entra en el hash del paquete y Shipping Manager incrementa la versión de transitorios después de importar.

### Compatibilidad

`ruana-envios` exige PHP 8.3, mientras que el hosting mencionado en trabajos anteriores utiliza PHP 8.2.35. Si producción 0.2.2 conserva esa exigencia o sintaxis exclusiva, existe riesgo de activación/fallo fatal. Se requiere auditar el paquete exacto 0.2.2; no puede inferirse desde 0.1.0.

## 13. Evidencias de código

| Evidencia | Archivo y líneas |
|---|---|
| Bootstrap y HPOS | `ruana-envios.php:19-37` |
| Arranque de módulos | `includes/class-ruana-envios-plugin.php:11-18` |
| Producto/variación, cantidad y faltantes | `class-ruana-envios-logistics.php:36-70` |
| Embalaje y payload | `class-ruana-envios-logistics.php:84-114` |
| Conversión kg/cm y redondeo | `class-ruana-envios-logistics.php:117-134` |
| Única opción de tarifas | `class-ruana-envios-tariffs.php:6,41-44` |
| Coincidencia, rangos y costo | `class-ruana-envios-tariffs.php:92-127` |
| Sustitución/eliminación de tasas | `class-ruana-envios-tariffs.php:133-168` |
| Contexto POST/paquete | `class-ruana-envios-tariffs.php:191-227` |
| Catálogo derivado de agencias | `class-ruana-envios-agencies.php:7-60` |
| `calculate_shipping()`/`add_rate()` | `class-ruana-envios-shipping-method.php:35-72` |
| Registro e inyección de métodos | `class-ruana-envios-shipping-method.php:91-129` |
| UBIGEO y Lima/Callao | `class-ruana-envios-ubigeo.php:10-132` |
| Campos y validación checkout | `class-ruana-envios-checkout.php:16-218` |
| Guardado CRUD/HPOS | `class-ruana-envios-checkout.php:221-275` |
| Assets y estado de método | `class-ruana-envios-checkout.php:312-444` |
| Pasos, agencia y AJAX | `assets/js/checkout-steps.js:14-213,344-499` |
| Saneamiento/solapamientos admin | `class-ruana-envios-settings.php:212-289` |
| Payload dentro de `mainform` | `class-ruana-envios-settings.php:93-120`; `assets/js/admin-tariffs.js:8-83` |
| Diagnóstico antes/después | `class-ruana-envios-diagnostics.php:10-67` |
| Importación y respaldo | `ruana-shipping-manager/includes/class-ruana-shipping-manager.php:139-173` |
| Clave natural/merge/solapamiento | `class-ruana-shipping-manager-importer.php:174-201,392-414` |

Las líneas corresponden a los archivos locales auditados y pueden cambiar en 0.2.2.

## 14. Posibles causas de transportistas deshabilitados

### Causas demostradas por el diseño local

1. `match()` no encuentra tarifa manual para el UBIGEO/provincia.
2. El carrito contiene al menos un producto sin peso.
3. El peso total, incluido embalaje, queda fuera de los rangos.
4. La agencia no tiene código/nombre, no coincide con la selección o no pertenece a la provincia.
5. El método propio no produce `add_rate()` y el filtro elimina la tarifa fija antigua del mismo transportista.
6. El método no existe como instancia de zona y depende de la inyección de `ensure_rates()`.

### Hipótesis específicas de producción que requieren 0.2.2 y DB

1. La tabla nacional existe pero el repositorio activo sigue leyendo solo la opción manual.
2. Las filas están en estado “pendiente” o carecen de una bandera activa exigida por la consulta.
3. La consulta construye mal `wprw_ruana_tarifas_nacionales_pendientes` o usa un prefijo/nombre diferente.
4. Los códigos de agencia nacionales no coinciden con el catálogo de agencias validado.
5. La lógica nacional exige distrito exacto mientras la UI/negocio espera cobertura provincial.
6. El UBIGEO no llega al paquete durante AJAX o se pierde en sesión.
7. La caché de producción no incorpora los campos nacionales relevantes al hash.
8. Los métodos están registrados, pero deshabilitados/no instanciados en la zona aplicada.
9. `woocommerce_package_rates` recibe tasas y otro filtro de 0.2.2 las descarta.
10. CartFlows recibe fragmentos antiguos o el JS sustituye/oculta el control tras `updated_checkout`.

No debe aplicarse otra corrección hasta localizar la etapa exacta: repositorio → match → `add_rate()` → filtro → sesión → fragmento CartFlows → DOM.

## 15. Diferencias conocidas entre local y producción

| Aspecto | Local comprobado | Producción informada |
|---|---|---|
| RUANA Envíos | 0.1.0 | 0.2.2 |
| Base/prefijo | `bd_ruana` / `wp_` | `ruanwbwg_wp152` / `wprw_` |
| Tarifas manuales | 9 | 10 |
| Tarifas nacionales | 0 / sin tabla | 1,764 |
| Distribución nacional | No implementada | 588 por transportista |
| Tabla nacional | Ausente | `ruana_tarifas_nacionales_pendientes` |
| Provincias | Catálogo UBIGEO: 196 | 196 cubiertas declaradas |
| Agencias | Derivadas de 3 filas manuales | No comprobado |

La tabla de producción podría ser prefijada físicamente como `wprw_ruana_tarifas_nacionales_pendientes`; debe verificarse con `SHOW TABLES`, no asumirse.

## 16. Información necesaria para confirmar producción

Sin credenciales ni datos personales, se necesita:

1. ZIP o copia de solo lectura de `ruana-envios` 0.2.2.
2. `SHOW CREATE TABLE` de la tabla nacional y conteos agrupados por estado, transportista y rango.
3. Cinco filas anonimizadas por transportista, incluyendo UBIGEO, agencia, pesos, precio y estado.
4. Valores/configuración de zona y sus instancias de métodos RUANA.
5. Resultado del diagnóstico administrador para un carrito conocido: UBIGEO, peso, zona, métodos, tasas antes/después y razón de exclusión.
6. Peso efectivo y cantidad de los productos usados en esa prueba.
7. POST de checkout anonimizado y contenido no sensible de `shipping_for_package_0`.
8. Confirmación de la fuente/catálogo de agencias en 0.2.2.
9. Lista de filtros sobre `woocommerce_package_rates` y sus prioridades en producción.

## 17. Propuesta de arquitectura definitiva

Crear un motor único y testeable, sin lógica paralela en filtros:

```text
CheckoutContext (UBIGEO, agencia, transportista)
        +
WeightCalculator (solo peso real × cantidad)
        │
        ▼
RateResolver
  1. ManualTariffRepository (excepción válida y activa)
  2. NationalTariffRepository (tarifa nacional activa)
        +
AgencyRepository (catálogo independiente/verificado)
        +
CoverageService (regla explícita distrito/provincia)
        │
        ▼
WC Shipping Method Adapter ── add_rate() una sola vez
```

Reglas propuestas:

- contrato común de tarifa, independientemente de la fuente;
- una tarifa manual prevalece solo si transportista, destino, agencia, rango, precio y estado son válidos;
- si no hay excepción manual válida, buscar la nacional;
- rango determinista `[0,2]`, `(2,5]`, `(5,10]`;
- agencia validada por repositorio independiente, no por la propia tarifa;
- peso = suma de peso real efectivo × cantidad, sin embalaje ni volumen;
- recojo RUANA siempre independiente y gratuito;
- métodos configurados por zona o una política explícita global, no inyección implícita;
- una única función resuelve la tarifa; los filtros solo adaptan el resultado;
- metadatos de origen de tarifa, versión y razón de exclusión para auditoría;
- caché con versión y contexto completo: destino, agencia, transportista, peso y versión de datos.

## 18. Plan de implementación por etapas

1. **Congelar evidencia:** respaldar código 0.2.2, esquema y opciones; reproducir un caso en staging.
2. **Pruebas de caracterización:** cubrir límites, UBIGEO, agencia, pesos faltantes y filtro actual antes de refactorizar.
3. **Repositorios:** implementar interfaces de solo lectura manual/nacional y normalización común.
4. **Agencias:** crear catálogo verificable separado y migrar/validar códigos sin inventar datos.
5. **Peso:** retirar embalaje del cálculo tarifario y conservar validación obligatoria.
6. **Resolver único:** centralizar prioridad manual/nacional, cobertura y rangos.
7. **WooCommerce:** dejar un solo punto de `add_rate()`, configurar zonas y retirar eliminación/inyección redundante.
8. **AJAX/sesión:** estabilizar contexto, selección y hash; conservar compatibilidad CartFlows.
9. **Observabilidad:** razones de exclusión visibles solo a administradores y registro sin datos sensibles.
10. **Despliegue gradual:** staging, copia de seguridad, pruebas de aceptación, producción y monitorización.

## 19. Riesgos de la actualización

| Riesgo | Severidad | Mitigación |
|---|---|---|
| Cobro incorrecto al cambiar fuente/prioridad | Crítica | Comparación paralela y pruebas con casos reales |
| Agencia o UBIGEO no normalizado | Alta | Migración validada, índices y reporte de rechazados |
| Cambiar peso mueve pedidos entre rangos | Alta | Informe previo de diferencias y aprobación comercial |
| Caché conserva tarifas antiguas | Alta | Versionado e invalidación al importar/editar |
| Duplicar métodos o tasas | Alta | Identificador único y un solo adaptador WooCommerce |
| CartFlows pierde selección en AJAX | Alta | Pruebas E2E con fragmentos y sesión |
| Culqi recibe total distinto | Crítica | Comparar checkout, pedido y monto enviado sin pago real |
| PHP 8.2/8.3 incompatible | Alta | Lint y ejecución en la versión real del hosting |
| Importación reemplaza datos válidos | Alta | transacción/respaldo, preview y rollback |
| Tabla nacional grande degrada checkout | Media/Alta | índices por estado, transportista, UBIGEO, agencia y rango |

## 20. Plan de pruebas

### Automatizadas

- Peso simple, variación propia, herencia del padre, cantidades y peso faltante.
- Confirmar que embalaje/dimensiones no alteren el peso tarifario definitivo.
- Límites 0, 2, 2.000001, 5, 5.000001, 10 y >10 kg.
- Excepción manual válida, inválida y fallback nacional.
- Cobertura por distrito/provincia según política acordada.
- Agencia válida, inexistente, inactiva y código inconsistente.
- Tres transportistas, recojo gratuito y ausencia de duplicados.
- Caché: cambio de UBIGEO, agencia, cantidad, carrito y versión de tarifas.
- Sanitización/importación, concurrencia, respaldo y rollback.
- PHP 8.2 y 8.3; lint PHP y sintaxis JS.

### Integración/E2E

- Producto simple y variable con pesos reales.
- Boleta y factura en CartFlows.
- Cada transportista con tarifa manual y nacional.
- Destino sin cobertura, agencia múltiple y pedido fuera de rango.
- `update_checkout`/`updated_checkout` conserva campos y actualiza tasa/total.
- Coincidencia entre subtotal + envío + impuestos/descuentos, total del pedido y monto recibido por Culqi, sin efectuar pago real.
- Móvil y escritorio; retorno desde pago y creación de pedido HPOS.

### Pruebas ejecutadas localmente

- `validate-data.php`: aprobado (25 departamentos, 1,891 distritos).
- `validate-settings-persistence.php`: aprobado en doble de pruebas, no contra MySQL real.
- `validate-shipping-methods.php`: aprobado.
- `validate-tariffs.php`: aprobado.
- `ruana-shipping-manager/tests/run.php`: aprobado.
- Lint de PHP de ambos plugins: sin errores con PHP 8.3.30.
- Comprobación de sintaxis JavaScript relevante: sin errores.
- `validate-logistics.php`: **no ejecutado efectivamente**, porque requiere bootstrap de WordPress y la conexión DB falló.
- Checkout, sesión, zonas, CartFlows, Culqi y persistencia real: **pendientes** por indisponibilidad de MySQL/navegador funcional.

---

## Declaración de integridad

La auditoría no modificó código del sistema, plugins, tema, configuración ni registros de base de datos. El único archivo creado deliberadamente es `AUDITORIA_TECNICA_RUANA_ENVIOS.md`. El respaldo UpdraftPlus citado fue generado automáticamente por el sistema durante la revisión y se utilizó únicamente como fuente de lectura.
