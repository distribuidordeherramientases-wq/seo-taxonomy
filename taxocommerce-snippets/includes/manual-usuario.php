<?php
/**
 * Administrator user guide.
 *
 * @package TaxoCommerceSnippets
 */
defined( 'ABSPATH' ) || exit;
?>
<p><?php esc_html_e( 'TaxoCommerce Snippets permite reutilizar fragmentos de HTML seguro en cualquier página, entrada o cabecera que procese shortcodes de WordPress.', 'taxocommerce-snippets' ); ?></p>
<h2><?php esc_html_e( 'Crear un fragmento', 'taxocommerce-snippets' ); ?></h2>
<ol>
    <li><?php esc_html_e( 'Abre TaxoCommerce Snippets → Añadir.', 'taxocommerce-snippets' ); ?></li>
    <li><?php esc_html_e( 'Escribe un nombre descriptivo para identificarlo.', 'taxocommerce-snippets' ); ?></li>
    <li><?php esc_html_e( 'Introduce HTML seguro en el editor de código. Ejemplo: <p>Horario de atención: 9:00–18:00</p>.', 'taxocommerce-snippets' ); ?></li>
    <li><?php esc_html_e( 'Marca Activo y pulsa Publicar. Para prepararlo sin mostrarlo, guarda como borrador.', 'taxocommerce-snippets' ); ?></li>
    <li><?php esc_html_e( 'Copia el shortcode del panel lateral o del listado de fragmentos.', 'taxocommerce-snippets' ); ?></li>
</ol>
<h2><?php esc_html_e( 'Insertar en páginas o cabeceras', 'taxocommerce-snippets' ); ?></h2>
<p><?php esc_html_e( 'Pega el shortcode en el bloque Shortcode de WordPress o en otro plugin que acepte shortcodes registrados. Ejemplo:', 'taxocommerce-snippets' ); ?></p>
<pre><code>[taxocommerce_snippet id="123"]</code></pre>
<p><?php esc_html_e( 'El número 123 es un ejemplo: utiliza el ID mostrado por tu propio fragmento. En Templates, cuando esté disponible el bloque «Shortcode externo», puedes pegarlo allí.', 'taxocommerce-snippets' ); ?></p>
<h2><?php esc_html_e( 'Editar, desactivar y borrar', 'taxocommerce-snippets' ); ?></h2>
<p><?php esc_html_e( 'Usa Editar para cambiar el HTML y Actualizar para guardarlo. Desmarca Activo para ocultarlo sin borrarlo. Utiliza Mover a la papelera para retirarlo; los fragmentos de la papelera no se muestran. WordPress registra las fechas de creación y última modificación.', 'taxocommerce-snippets' ); ?></p>
<h2><?php esc_html_e( 'Seguridad y límites de la primera versión', 'taxocommerce-snippets' ); ?></h2>
<p><?php esc_html_e( 'Esta versión permite únicamente HTML seguro. WordPress elimina etiquetas <script>, PHP, atributos peligrosos y código no permitido al guardar. No es un intérprete de PHP ni un gestor de JavaScript o CSS ejecutable; no ejecutes PHP dentro del fragmento.', 'taxocommerce-snippets' ); ?></p>
