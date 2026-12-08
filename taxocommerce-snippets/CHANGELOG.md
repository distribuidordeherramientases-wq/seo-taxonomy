# TaxoCommerce Snippets — CHANGELOG

## [0.1.4] — 2026-12-08 — Registro técnico sin i18n innecesaria (#3433)

- El registro técnico opcional en Core utiliza metadatos estáticos, sin gettext ni callbacks de traducción diferidos a init. Se conservan las traducciones administrativas y los procesos existentes. Las etiquetas del editor privado solo se traducen en administración; los shortcodes y el CPT siguen disponibles.

## [0.1.3] — 2026-12-08 — Una entrada de menú e interfaces internas (#3423)

- Mostrar una sola opción «Snippets» dentro de TaxoCommerce Core, conservando el listado y la edición nativos de WordPress.
- Manual de usuario, manual técnico y Autocheck dejan de ocupar entradas independientes del menú y pasan a pestañas internas junto a «Fragmentos» y «Añadir».
- Mantener las rutas de administración anteriores para enlaces guardados, el comportamiento autónomo sin Core, los permisos y las funciones de crear/editar/borrar/shortcodes existentes.
- Añadir pruebas de menú y navegación para sitios con Core y sin él.


## [0.1.2] — 2026-12-08 — Administración integrada en el menú TaxoCommerce (#3413)

- El listado y editor nativos de fragmentos aparecen bajo «TaxoCommerce Core» cuando Core está activo; desaparece la entrada lateral independiente duplicada.
- Manual de usuario, manual técnico y Autocheck aparecen como opciones de ese mismo menú, y Snippets se registra opcionalmente como módulo en el panel familiar de Core.
- Sin Core, el plugin conserva su menú y todas sus funciones: sin dependencias obligatorias.
- Sin migraciones, cambios en shortcodes, contenidos, permisos o ejecución; nuevas pruebas de los dos escenarios de menú.


## [0.1.1] — 2026-12-08 — Shortcodes propios y fragmentos dinámicos (#3401)

- Cada fragmento admite identificador propio, por ejemplo `codigo_para_listar_cosas_`, invocable con `[codigo_para_listar_cosas_]` desde cualquier plantilla que procese shortcodes WordPress.
- Validación de nombre, detección de colisiones entre fragmentos y con shortcodes de WordPress/otros plugins, avisos de error y visualización del código de llamada.
- Permite componer HTML filtrado con shortcodes **ya registrados**; evita llamadas circulares entre fragmentos.
- Conserva sin cambios el shortcode original `[taxocommerce_snippet id="123"]` como vía de compatibilidad.
- La primera versión no ejecuta PHP ni JavaScript arbitrarios almacenados: requisito para mantener una distribución compatible con WordPress.org.
- Manuales, listas de control y pruebas de regresión actualizados.


## [0.1.0] — 2026-12-07 — Plugin independiente de fragmentos HTML reutilizables (#3396)

- Plugin autónomo para altas, edición, guardado, borrado (papelera nativa), borradores, activación y consulta de fechas de creación y modificación.
- Cada fragmento dispone de un shortcode nativo `[taxocommerce_snippet id="123"]`, válido en páginas, entradas y cabeceras capaces de ejecutar shortcodes.
- Código HTML seguro: filtrado con `wp_kses_post()` al guardar y mostrar; no se ejecuta PHP arbitrario, JavaScript o CSS almacenado.
- Permisos de administración `manage_options`, nonces propios, CPT privado sin rutas públicas ni API REST.
- Manuales de usuario y técnico accesibles en WordPress, checklist funcional/código, pantalla Autocheck de solo lectura y pruebas de regresión.
- No hay dependencias de TaxoCommerce Core/Dependiente/Templates; no se importan datos de ninguna tienda.
- Los fragmentos se conservan al desactivar; la desinstalación retira exclusivamente los posts y metadatos de este plugin.
