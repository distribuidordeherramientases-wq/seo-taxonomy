<?php
/**
 * CLI-only standalone bootstrap and deterministic availability regression.
 * No WordPress database or network required.
 */
if ( 'cli' !== PHP_SAPI ) {
    exit;
}
define( 'ABSPATH', __DIR__ . '/' );
$hooks = array();
function add_action( $hook, $callback, $priority = 10, $args = 1 ) {
    global $hooks;
    $hooks[$hook][] = $callback;
}
function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {
    add_action( $hook, $callback, $priority, $args );
}
function plugin_dir_path( $file ) { return dirname( $file ) . '/'; }
function register_activation_hook( $file, $callback ) {}
function check( $condition, $message ) {
    if ( ! $condition ) {
        fwrite( STDERR, $message . PHP_EOL );
        exit( 1 );
    }
}
require dirname( __DIR__ ) . '/taxocommerce-bookings-pro.php';
check( '0.1.1' === TAXOCOMMERCE_BOOKINGS_PRO_VERSION, 'Version mismatch.' );
TCBP_App::boot();
check( isset( $hooks['admin_notices'] ) && ! isset( $hooks['admin_post_tcbp_reserve'] ), 'Missing-WooCommerce bootstrap is not isolated.' );
$tz = new DateTimeZone( 'Europe/Madrid' );
$settings = TCBP_Schedule::defaults();
$settings['lead'] = 0;
$now = ( new DateTimeImmutable( '2026-12-14 08:00:00', $tz ) )->getTimestamp();
$stamp = static function ( $time ) use ( $tz ) { return ( new DateTimeImmutable( '2026-12-14 ' . $time, $tz ) )->getTimestamp(); };
$service = array( 'duration' => 60, 'pre' => 15, 'post' => 30 );
$slots = TCBP_Schedule::slots( '2026-12-14', $service, $settings, array(), $now, $tz );
check( ! isset( $slots[$stamp( '09:00' )] ) && isset( $slots[$stamp( '09:15' )] ), 'Preparation before start.' );
check( $slots[$stamp( '09:15' )]['from'] === $stamp( '09:00' ) && $slots[$stamp( '09:15' )]['until'] === $stamp( '10:45' ), 'Occupied bounds.' );
check( isset( $slots[$stamp( '12:30' )] ) && ! isset( $slots[$stamp( '12:45' )] ) && ! isset( $slots[$stamp( '14:00' )] ), 'Shift boundaries and lunch.' );
$busy = array( array( 'occupied_from' => $stamp( '10:45' ), 'occupied_until' => $stamp( '11:45' ) ) );
$slots = TCBP_Schedule::slots( '2026-12-14', $service, $settings, $busy, $now, $tz );
check( isset( $slots[$stamp( '09:15' )] ) && ! isset( $slots[$stamp( '09:30' )] ) && isset( $slots[$stamp( '12:00' )] ), 'Overlap and adjacent intervals.' );
$settings['blackouts'] = "2026-12-14 12:00-13:00\n2026-12-15";
$slots = TCBP_Schedule::slots( '2026-12-14', $service, $settings, array(), $now, $tz );
check( ! isset( $slots[$stamp( '11:00' )] ) && isset( $slots[$stamp( '16:15' )] ), 'Partial blackout.' );
check( array() === TCBP_Schedule::slots( '2026-12-15', $service, $settings, array(), $now, $tz ), 'Whole-day blackout.' );
check( array() === TCBP_Schedule::slots( '2026-12-19', $service, $settings, array(), $now, $tz ), 'Closed weekend.' );
check( array() === TCBP_Schedule::slots( '2027-02-14', $service, $settings, array(), $now, $tz ), 'Horizon.' );
check( array() === TCBP_Schedule::slots( '2026-02-30', $service, $settings, array(), $now, $tz ), 'Invalid calendar date.' );
check( null === TCBP_Schedule::ranges( '09:00-11:00,10:00-12:00' ), 'Overlapping shifts rejected.' );
check( null === TCBP_Schedule::number( 0, 5, 720, 5 ) && null === TCBP_Schedule::number( 61, 5, 720, 5 ), 'Duration validation.' );
check( null === TCBP_Schedule::validate( array( 'week' => array(), 'testers' => array() ), $tz ), 'Reject non-scalar settings.' );
$settings['lead'] = 150;
$slots = TCBP_Schedule::slots( '2026-12-14', $service, $settings, array(), $now, $tz );
check( ! isset( $slots[$stamp( '10:30' )] ), 'Lead time includes preparation.' );
$settings = TCBP_Schedule::defaults();
$settings['week'][7] = '00:00-24:00';
$dst_now = ( new DateTimeImmutable( '2027-03-27 08:00:00', $tz ) )->getTimestamp();
check( array() === TCBP_Schedule::slots( '2027-03-28', $service, $settings, array(), $dst_now, $tz ), 'DST transition closed.' );
echo "Bookings Pro bootstrap and availability smoke: OK\n";
