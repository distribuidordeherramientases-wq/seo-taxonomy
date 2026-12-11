<?php
/** Embedded Lite user manual. */
namespace TaxoCommerce\ImportExportLite;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Manual {
	public static function user() {
		echo '<section class="tciel-panel"><h2>' . esc_html__( 'Manual de usuario', 'taxocommerce-import-export-lite' ) . '</h2>';
		echo '<h3>' . esc_html__( 'Importación por bloques', 'taxocommerce-import-export-lite' ) . '</h3><ol>';
		foreach ( array(
			__( 'Prepara un CSV con cabeceras (por ejemplo sku,name,regular_price,virtual,downloadable,download_1_name,download_1_url).', 'taxocommerce-import-export-lite' ),
			__( 'En Importar CSV, busca el bloque del contenido que necesitas: páginas, productos, categorías, entradas o etiquetas.', 'taxocommerce-import-export-lite' ),
			__( 'Adjunta el CSV UTF-8 y pulsa Cargar CSV en ese bloque.', 'taxocommerce-import-export-lite' ),
			__( 'Las columnas se reconocen automáticamente. Se muestran las cabeceras reconocidas y omitidas. Los IDs ajenos nunca se usan.', 'taxocommerce-import-export-lite' ),
			__( 'Pulsa Comprobar CSV. Si no hay errores, confirma la importación. Los registros nuevos se crean y los existentes se actualizan automáticamente.', 'taxocommerce-import-export-lite' ),
		) as $item ) echo '<li>' . esc_html( $item ) . '</li>';
		echo '</ol><h3>' . esc_html__( 'Exportación', 'taxocommerce-import-export-lite' ) . '</h3><p>' . esc_html__( 'En Exportar CSV pulsa Descargar CSV en el bloque correspondiente. Puedes elegir columnas en Campos opcionales de exportación. Si el CSV incluye relaciones de categorías o etiquetas, los términos deben existir previamente en el destino.', 'taxocommerce-import-export-lite' ) . '</p>';
		echo '<p>' . esc_html__( 'En la exportación de productos, elige el estado de publicación. Todos los estados conserva la exportación habitual de publicados, borradores, pendientes y privados.', 'taxocommerce-import-export-lite' ) . '</p>';
		echo '<p>' . esc_html( CSV::types()['page'] . ' — ' . __( 'Estado', 'taxocommerce-import-export-lite' ) . ': ' . implode( ', ', CSV::publication_export_status_labels() ) ) . '</p>';
		echo '<h3>' . esc_html__( 'Campos personalizados y atributos de WooCommerce', 'taxocommerce-import-export-lite' ) . '</h3><p>' . esc_html__( 'El reconocimiento automático admite los campos personalizados públicos y escalares guardados en las tablas estándar de WordPress, además de los atributos globales de WooCommerce y los locales detectados en productos existentes. Las cabeceras del CSV exportado tienen formato meta:clave o attr:pa_color. Los campos internos protegidos, los valores serializados y las tablas de otros plugins no se importan ni exportan. Los valores de atributos globales deben existir en WooCommerce antes de asignarlos.', 'taxocommerce-import-export-lite' ) . '</p>';
		echo '<p>' . esc_html__( 'La columna country_code permite importar y exportar el país de páginas, entradas, productos y categorías. Usa códigos de dos letras; si falta la columna o la celda está vacía, se conserva el país existente. Es la única excepción de metadatos protegidos.', 'taxocommerce-import-export-lite' ) . '</p>';
		echo '<h3>' . esc_html__( 'Productos virtuales y descargables', 'taxocommerce-import-export-lite' ) . '</h3><p>' . esc_html__( 'Usa virtual=yes, downloadable=yes, download_1_name y download_1_url. Los archivos han de estar accesibles por HTTP(S); el plugin no los copia ni los descarga. La protección de acceso a los archivos depende de la configuración de descargas de WooCommerce.', 'taxocommerce-import-export-lite' ) . '</p>';
		echo '<p>' . esc_html__( 'El tipo base de WooCommerce se exporta en type (simple, variable, external o grouped). Virtual y descargable son indicadores independientes (yes/no). El filtro por estado incluye productos afiliados: aparecen en Borradores o Publicados según su estado. Para productos external, importa external_url (HTTPS) y button_text; solo se permite la conversión explícita simple a external.', 'taxocommerce-import-export-lite' ) . '</p>';
		echo '<p>' . esc_html__( 'Las altas se crean como borradores salvo que el CSV indique publish y tengas permiso. Una importación repetida se identifica por SKU o slug. No son obligatorias las categorías ni las imágenes.', 'taxocommerce-import-export-lite' ) . '</p>';
		echo '</section>';
	}
}
