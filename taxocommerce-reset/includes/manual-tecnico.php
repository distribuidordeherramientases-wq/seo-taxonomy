<?php
/** Technical manual. @package TaxoCommerceReset */
defined( 'ABSPATH' ) || exit;
?>
<h2><?php esc_html_e( 'Manual técnico', 'taxocommerce-reset' ); ?></h2>
<p><?php esc_html_e( 'Plugin autónomo, sin dependencia obligatoria de WooCommerce ni Core. Solo permite borrados en instalaciones no multisite con WP_ENVIRONMENT_TYPE local, development o staging. Si el hosting no configura el entorno, autoriza explícitamente la URL de pruebas en wp-config.php:', 'taxocommerce-reset' ); ?></p>
<pre>define( 'TAXOCOMMERCE_RESET_SITE', 'https://your-staging.example' );</pre>
<p><?php esc_html_e( 'La URL debe coincidir con home_url() (sin barra final). No configures esta constante en producción. La autorización del entorno no inicia un reset.', 'taxocommerce-reset' ); ?></p>
<p><?php esc_html_e( 'La cola persistente usa un mutex MySQL de conexión, nonces para controles administrativos, HMAC de ejecución por lote, comprobación del administrador y del entorno, y eventos únicos de recuperación de WordPress. Las peticiones internas pueden continuar sin la pantalla abierta; si el hosting las bloquea, WP-Cron o el sondeo autenticado recupera el proceso. Se conservan las restricciones de claves externas.', 'taxocommerce-reset' ); ?></p>
<p><?php esc_html_e( 'Los contenidos se eliminan mediante APIs nativas. Las tablas auxiliares seleccionadas se vacían con DELETE LIMIT y un identificador validado y preparado. No se usa DROP ni se alteran esquemas. Los archivos residuales se restringen a uploads local y directorios año/mes, sin enlaces simbólicos. Multisite y rutas de subidas personalizadas quedan fuera del borrado de archivos.', 'taxocommerce-reset' ); ?></p>

<p><?php esc_html_e( 'Modo rápido: grupos completos de contenidos mediante transacciones InnoDB y lotes preparados, limpieza de metadatos, relaciones, comentarios, menús asociados e índices de producto. Las tablas auxiliares se vacían por bloques, sin DROP ni TRUNCATE; no se deshabilitan claves externas. No se ejecutan hooks individuales de borrado SQL. Las taxonomías seleccionadas se vacían por bloques conservando el término por defecto y los términos compartidos con otras taxonomías. El modo nativo sigue disponible.', 'taxocommerce-reset' ); ?></p>
