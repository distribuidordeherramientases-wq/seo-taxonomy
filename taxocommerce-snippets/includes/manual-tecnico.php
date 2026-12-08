<?php
/**
 * Administrator technical guide.
 *
 * @package TaxoCommerceSnippets
 */
defined( 'ABSPATH' ) || exit;
?>
<p><?php esc_html_e( 'Versión 0.1.2; fecha de publicación 2026-12-08; WordPress 6.5 o superior; PHP 7.4 o superior. Plugin independiente, sin tablas propias ni dependencias TaxoCommerce.', 'taxocommerce-snippets' ); ?></p>
<h2><?php esc_html_e( 'Arquitectura de datos', 'taxocommerce-snippets' ); ?></h2>
<p><?php esc_html_e( 'Navegación: con Core activo, Snippets y sus manuales se integran bajo el menú TaxoCommerce Core; sin Core, se conserva el menú independiente. El registro informativo en Core es opcional, sin dependencias obligatorias.', 'taxocommerce-snippets' ); ?></p>
<p><code>tcs_snippet</code> — <?php esc_html_e( 'tipo de contenido privado, sin REST, rutas públicas ni búsquedas; solamente administradores con manage_options.', 'taxocommerce-snippets' ); ?></p>
<p><code>_tcs_html</code> — <?php esc_html_e( 'HTML filtrado mediante wp_kses_post al guardar y al mostrar.', 'taxocommerce-snippets' ); ?></p>
<p><code>_tcs_shortcode_name</code> — <?php esc_html_e( 'identificador opcional único para registrar un shortcode propio cuando está publicado y activo; se bloquean colisiones con otros plugins y fragmentos.', 'taxocommerce-snippets' ); ?></p>
<p><code>_tcs_enabled</code> — <?php esc_html_e( 'estado booleano del fragmento. Se muestra únicamente si el post está publicado y el valor es 1.', 'taxocommerce-snippets' ); ?></p>
<h2><?php esc_html_e( 'API de integración', 'taxocommerce-snippets' ); ?></h2>
<p><?php esc_html_e( 'Se registra con add_shortcode el identificador taxocommerce_snippet y cada alias activo durante wp_loaded. Se verifican nombre y colisiones. El callback valida el ID, el tipo, publicación y activación; filtra HTML y puede procesar otros shortcodes registrados, con prevención de recursión.', 'taxocommerce-snippets' ); ?></p>
<pre><code>[codigo_para_listar_cosas_]</code></pre><pre><code>[taxocommerce_snippet id="123"]</code></pre>
<h2><?php esc_html_e( 'Seguridad y control de cambios', 'taxocommerce-snippets' ); ?></h2>
<p><?php esc_html_e( 'La edición usa los metaboxes y el guardado estándar de WordPress, con nonce específico, manage_options, wp_unslash y filtrado de HTML. Borrar utiliza la papelera nativa. El plugin no ejecuta PHP almacenado, no incluye scripts insertados y no genera peticiones externas.', 'taxocommerce-snippets' ); ?></p>
<h2><?php esc_html_e( 'Calidad y pruebas', 'taxocommerce-snippets' ); ?></h2>
<p><?php esc_html_e( 'Se incluyen pruebas de registro, guardado seguro, publicación, desactivación, nombres propios, colisiones, composición, recursión, validación de ID y permisos. Revisa Autocheck para un diagnóstico en el administrador. Antes de publicar en WordPress.org deben completarse validación PHP, WordPress Plugin Check, pruebas de regresión, CHANGELOG.md, changelog.txt y readme.txt.', 'taxocommerce-snippets' ); ?></p>
<h2><?php esc_html_e( 'Desinstalación', 'taxocommerce-snippets' ); ?></h2>
<p><?php esc_html_e( 'Al desinstalar se eliminan únicamente los fragmentos del propio plugin y sus metadatos. Desactivar el plugin conserva la información.', 'taxocommerce-snippets' ); ?></p>
