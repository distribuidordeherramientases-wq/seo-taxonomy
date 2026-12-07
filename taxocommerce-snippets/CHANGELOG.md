# TaxoCommerce Snippets — CHANGELOG

## [0.1.0] — 2026-12-07 — Plugin independiente de fragmentos HTML reutilizables (#3396)

- Plugin autónomo para altas, edición, guardado, borrado (papelera nativa), borradores, activación y consulta de fechas de creación y modificación.
- Cada fragmento dispone de un shortcode nativo `[taxocommerce_snippet id="123"]`, válido en páginas, entradas y cabeceras capaces de ejecutar shortcodes.
- Código HTML seguro: filtrado con `wp_kses_post()` al guardar y mostrar; no se ejecuta PHP arbitrario, JavaScript o CSS almacenado.
- Permisos de administración `manage_options`, nonces propios, CPT privado sin rutas públicas ni API REST.
- Manuales de usuario y técnico accesibles en WordPress, checklist funcional/código, pantalla Autocheck de solo lectura y pruebas de regresión.
- No hay dependencias de TaxoCommerce Core/Dependiente/Templates; no se importan datos de ninguna tienda.
- Los fragmentos se conservan al desactivar; la desinstalación retira exclusivamente los posts y metadatos de este plugin.
