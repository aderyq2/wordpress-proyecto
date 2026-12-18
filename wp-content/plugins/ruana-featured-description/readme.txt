=== RUANA Featured Description ===
Contributors: ruana
Tags: woocommerce, productos destacados, descripción corta
Requires at least: 6.5
Requires PHP: 8.2
Stable tag: 1.0.0
License: GPLv2 or later

Muestra la descripción corta de WooCommerce debajo del título de las tarjetas destacadas de la portada de RUANA.

== Instalación ==

1. Suba ruana-featured-description-v1.0.0.zip desde Plugins > Añadir plugin > Subir plugin.
2. Active RUANA Featured Description.
3. Vacíe la caché de página si la portada estaba almacenada previamente.

== Funcionamiento ==

El script se carga únicamente en la portada. Identifica primero un ID de producto presente en la tarjeta y, cuando no existe, utiliza su permalink. Una sola solicitud REST obtiene las descripciones cortas públicas desde WooCommerce. Los textos se insertan con textContent para evitar HTML no confiable.

== Changelog ==

= 1.0.0 =
* Versión inicial.

