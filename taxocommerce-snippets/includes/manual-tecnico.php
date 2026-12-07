<?php
/**
 * Administrator technical guide.
 *
 * @package TaxoCommerceSnippets
 */
defined( 'ABSPATH' ) || exit;
?>
<p><?php esc_html_e( 'Versión 0.1.0; fecha de publicación 2026-12-07; WordPress 6.5 o superior; PHP 7.4 o superior. Plugin independiente, sin tablas propias ni dependencias TaxoCommerce.', 'taxocommerce-snippets' ); ?></p>
<h2><?php esc_html_e( 'Arquitectura de datos', 'taxocommerce-snippets' ); ?></h2>
<p><code>tcs_snippet</code> — <?php esc_html_e( 'tipo de contenido privado, sin REST, rutas públicas ni búsquedas; solamente administradores con manage_options.', 'taxocommerce-snippets' ); ?></p>
<p><code>_tcs_html</code> — <?php esc_html_e( 'HTML filtrado mediante wp_kses_post al guardar y al mostrar.', 'taxocommerce-snippets' ); ?></p>
<p><code>_tcs_enabled</code> — <?php esc_html_e( 'estado booleano del fragmento. Se muestra únicamente si el post está publicado y el valor es 1.', 'taxocommerce-snippets' ); ?></p>
<h2><?php esc_html_e( 'API de integración', 'taxocommerce-snippets' ); ?></h2>
<p><?php esc_html_e( 'Se registra con add_shortcode el identificador taxocommerce_snippet. El callback valida el ID, el tipo, la publicación y la activación; recupera el HTML del propio WordPress y lo vuelve a filtrar.', 'taxocommerce-snippets' ); ?></p>
<pre><code>[taxocommerce_snippet id="123"]</code></pre>
<h2><?php esc_html_e( 'Seguridad y control de cambios', 'taxocommerce-snippets' ); ?></h2>
<p><?php esc_html_e( 'La edición usa los metaboxes y el guardado estándar de WordPress, con nonce específico, manage_options, wp_unslash y filtrado de HTML. Borrar utiliza la papelera nativa. El plugin no ejecuta PHP almacenado, no incluye scripts insertados y no genera peticiones externas.', 'taxocommerce-snippets' ); ?></p>
<h2><?php esc_html_e( 'Calidad y pruebas', 'taxocommerce-snippets' ); ?></h2>
<p><?php esc_html_e( 'Se incluyen pruebas de registro, guardado seguro, publicación, desactivación, validación de ID y permisos. Revisa Autocheck para un diagnóstico en el administrador. Antes de publicar en WordPress.org deben completarse validación PHP, WordPress Plugin Check, pruebas de regresión, CHANGELOG.md, changelog.txt y readme.txt.', 'taxocommerce-snippets' ); ?></p>
<h2><?php esc_html_e( 'Desinstalación', 'taxocommerce-snippets' ); ?></h2>
<p><?php esc_html_e( 'Al desinstalar se eliminan únicamente los fragmentos del propio plugin y sus metadatos. Desactivar el plugin conserva la información.', 'taxocommerce-snippets' ); ?></p>
