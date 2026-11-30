<?php
/** Standalone administrative header for Tasks Lite. */

namespace TaxoCommerce\TasksLite;

defined( 'ABSPATH' ) || exit;

final class Header {
    /** Render only inside the permission-checked Lite administration screen. */
    public static function render() {
        $root = dirname( __DIR__ );
        $metadata = get_file_data(
            $root . '/taxocommerce-tasks-lite.php',
            array( 'uri' => 'Plugin URI', 'date' => 'Release Date' )
        );
        $history_file = $root . '/CHANGELOG.md';
        // Read a fixed, bundled documentation file. No request path or network I/O.
        $history = is_readable( $history_file ) ? file_get_contents( $history_file, false, null, 0, 65536 ) : '';
        ?>
        <header class="tctl-hero">
            <div class="tctl-hero-copy">
                <span class="tctl-hero-emblem" aria-hidden="true"><span class="dashicons dashicons-clipboard"></span></span>
                <div class="tctl-hero-text">
                    <p class="tctl-hero-brand">TaxoCommerce</p>
                    <h1><?php echo esc_html__( 'TaxoCommerce Tasks Lite', 'taxocommerce-tasks-lite' ); ?></h1>
                    <p class="tctl-hero-description"><?php echo esc_html__( 'A simple private task manager for WordPress. Unlimited tasks, no account or external service required.', 'taxocommerce-tasks-lite' ); ?></p>
                    <?php if ( ! empty( $metadata['uri'] ) ) : ?>
                        <a class="tctl-hero-link" href="<?php echo esc_url( $metadata['uri'] ); ?>"><?php echo esc_html__( 'View official page', 'taxocommerce-tasks-lite' ); ?></a>
                    <?php endif; ?>
                </div>
            </div>
            <div class="tctl-hero-history-zone">
                <?php if ( is_string( $history ) && '' !== trim( $history ) ) : ?>
                    <details class="tctl-hero-history">
                        <summary><?php echo esc_html__( 'Version history and improvements', 'taxocommerce-tasks-lite' ); ?></summary>
                        <div class="tctl-hero-history-content"><?php echo esc_html( $history ); ?></div>
                    </details>
                <?php endif; ?>
            </div>
            <div class="tctl-hero-meta">
                <span class="tctl-hero-version"><?php echo esc_html( __( 'Version', 'taxocommerce-tasks-lite' ) . ' ' . VERSION ); ?></span>
                <?php if ( ! empty( $metadata['date'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/D', $metadata['date'] ) ) : ?>
                    <span class="tctl-hero-updated"><?php echo esc_html( __( 'Last updated', 'taxocommerce-tasks-lite' ) . ': ' . $metadata['date'] ); ?></span>
                <?php endif; ?>
            </div>
        </header>
        <?php
    }
}
