=== Ruana - Catalogo dinamico ===
Contributors: ruana
Requires at least: 6.5
Requires PHP: 7.4
Stable tag: 0.9.0
License: GPLv2 or later

Componentes dinamicos para las plantillas de productos de Ruana.

== Uso ==

1. Active el plugin junto con WooCommerce.
2. En la plantilla Products Archive de Elementor, inserte un widget Shortcode.
3. Use: [ruana_subcategory_tabs]

La primera opcion, TODO, conserva la categoria principal. Las demas opciones
se generan con las subcategorias directas que tengan productos.

Para mostrar colores, tallas y el formulario nativo de un producto variable
dentro de un Loop Item de Elementor, use: [ruana_product_variations]

Para mostrar la imagen destacada y la galeria nativa del producto como un
carrusel dinamico dentro del Loop Item, use: [ruana_product_gallery]

Para el contador del catalogo y el texto editorial dinamico del archivo use:
[ruana_catalog_progress per_page="30"]
[ruana_archive_intro]

Para mostrar el panel optimizado de filtros del catálogo use:
[ruana_catalog_filters]

Para mostrar el nombre de la categoria o subcategoria seleccionada use:
[ruana_selected_category_title]

El panel filtra por categorías directas, precio, color y material. Utiliza una
sola petición GET al confirmar, no ejecuta llamadas AJAX en segundo plano y
mantiene el estado en la URL para favorecer caché, navegación y enlaces
compartibles.
