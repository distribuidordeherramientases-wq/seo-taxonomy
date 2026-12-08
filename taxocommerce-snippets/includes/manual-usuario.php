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
    <li><?php esc_html_e( 'Si Core está activo, abre TaxoCommerce Core → Snippets y selecciona la pestaña Añadir. Sin Core, abre el menú independiente TaxoCommerce Snippets y selecciona Añadir.', 'taxocommerce-snippets' ); ?></li>
    <li><?php esc_html_e( 'Escribe un nombre descriptivo para identificarlo.', 'taxocommerce-snippets' ); ?></li>
    <li><?php esc_html_e( 'Asigna un nombre de shortcode único (por ejemplo codigo_para_listar_cosas_), y después introduce HTML seguro en el editor. También puedes combinar shortcodes registrados de otros plugins.', 'taxocommerce-snippets' ); ?></li>
    <li><?php esc_html_e( 'Marca Activo y pulsa Publicar. Para prepararlo sin mostrarlo, guarda como borrador.', 'taxocommerce-snippets' ); ?></li>
    <li><?php esc_html_e( 'Copia el shortcode del panel lateral o del listado de fragmentos.', 'taxocommerce-snippets' ); ?></li>
</ol>
<h2><?php esc_html_e( 'Insertar en páginas o cabeceras', 'taxocommerce-snippets' ); ?></h2>
<p><?php esc_html_e( 'Pega el shortcode en el bloque Shortcode de WordPress o en otro plugin que acepte shortcodes registrados. Ejemplo:', 'taxocommerce-snippets' ); ?></p>
<pre><code>[codigo_para_listar_cosas_]</code></pre>
<p><?php esc_html_e( 'También puedes seguir usando los shortcodes con ID creados en versiones anteriores:', 'taxocommerce-snippets' ); ?></p>
<pre><code>[taxocommerce_snippet id="123"]</code></pre>
<p><?php esc_html_e( 'El número 123 es solo un ejemplo. Usa el shortcode mostrado en tu fragmento; funciona en cualquier página o plantilla que procese shortcodes WordPress, incluidos los bloques de Templates cuando estén disponibles.', 'taxocommerce-snippets' ); ?></p>
<h2><?php esc_html_e( 'Editar, desactivar y borrar', 'taxocommerce-snippets' ); ?></h2>
<p><?php esc_html_e( 'Usa Editar para cambiar el HTML y Actualizar para guardarlo. Desmarca Activo para ocultarlo sin borrarlo. Utiliza Mover a la papelera para retirarlo; los fragmentos de la papelera no se muestran. WordPress registra las fechas de creación y última modificación.', 'taxocommerce-snippets' ); ?></p>
<h2><?php esc_html_e( 'Seguridad y límites de la primera versión', 'taxocommerce-snippets' ); ?></h2>
<p><?php esc_html_e( 'Esta versión admite HTML filtrado y la composición de shortcodes de plugins registrados. Se evita la ejecución recursiva. WordPress elimina etiquetas script, PHP y atributos peligrosos; no es un editor de PHP, JavaScript o CSS ejecutable.', 'taxocommerce-snippets' ); ?></p>
