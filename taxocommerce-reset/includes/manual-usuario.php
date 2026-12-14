<?php
/** User manual. @package TaxoCommerceReset */
defined( 'ABSPATH' ) || exit;
?>
<h2><?php esc_html_e( 'Manual de usuario', 'taxocommerce-reset' ); ?></h2>
<p><?php esc_html_e( 'Herramientas → TaxoCommerce Reset. El inventario es de solo lectura. Selecciona contenidos y tablas auxiliares conocidas, comprueba los datos protegidos y crea una copia externa de archivos y base de datos.', 'taxocommerce-reset' ); ?></p>
<p><?php esc_html_e( 'Detén las importaciones y sincronizaciones. Para vaciar Media, selecciona adjuntos y, si quieres quitar los archivos residuales, también uploads. Confirma la URL exacta y escribe RESET. El proceso guarda el avance y permite pausar, detener o reanudar. Reanudar también recupera una ejecución en curso que no avanza, sin modificar la selección. No se puede deshacer un borrado sin restaurar la copia.', 'taxocommerce-reset' ); ?></p>
<p><?php esc_html_e( 'Para un vaciado masivo selecciona el modo rápido. Si ya hay un reset, pausa, confirma el cambio de modo con RESET y reanuda. No se amplía la selección. Los hooks de borrado individuales de contenidos completos no se ejecutan: selecciona las tablas auxiliares correspondientes. Los pedidos y clientes usan las API nativas. Se conservan los términos por defecto.', 'taxocommerce-reset' ); ?></p>
<p><?php esc_html_e( 'No se vacía wp_options ni se borran administradores, estructuras de tablas, temas o plugins. Los términos por defecto y configuraciones nativas se conservan. Los tamaños de tablas son estimaciones: DELETE no garantiza recuperar espacio físico de InnoDB.', 'taxocommerce-reset' ); ?></p>
