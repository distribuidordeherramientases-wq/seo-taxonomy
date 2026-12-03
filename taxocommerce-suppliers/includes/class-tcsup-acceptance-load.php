<?php
/**
 * Local adaptive workload controller for supplier acceptance.
 *
 * @package TaxoCommerceSuppliers
 */
defined( 'ABSPATH' ) || exit;

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedClassFound -- Established TCSUP_ plugin namespace.
final class TCSUP_Acceptance_Load {
	public static function profile( $level ) {
		$profiles = array(
			1 => array( 'initial' => 5, 'max' => 20, 'seconds' => 3, 'delay' => 6 ),
			2 => array( 'initial' => 10, 'max' => 40, 'seconds' => 5, 'delay' => 2 ),
			3 => array( 'initial' => 20, 'max' => 100, 'seconds' => 8, 'delay' => 0 ),
			4 => array( 'initial' => 40, 'max' => 200, 'seconds' => 10, 'delay' => 0 ),
			5 => array( 'initial' => 80, 'max' => 400, 'seconds' => 12, 'delay' => 0 ),
		);
		return $profiles[ max( 1, min( 5, (int) $level ) ) ];
	}

	private static function memory_percent() {
		$limit = wp_convert_hr_to_bytes( ini_get( 'memory_limit' ) );
		return $limit > 0 ? 100 * memory_get_usage( true ) / $limit : null;
	}

	private static function cpu() {
		if ( ! function_exists( 'getrusage' ) ) {
			return null;
		}
		$usage = getrusage();
		return is_array( $usage ) ? (float) ( $usage['ru_utime.tv_sec'] ?? 0 ) + (float) ( $usage['ru_utime.tv_usec'] ?? 0 ) / 1000000 + (float) ( $usage['ru_stime.tv_sec'] ?? 0 ) + (float) ( $usage['ru_stime.tv_usec'] ?? 0 ) / 1000000 : null;
	}

	public static function begin( $level, $previous ) {
		$profile = self::profile( $level );
		$limit = (int) ini_get( 'max_execution_time' );
		$budget = $limit > 0 ? max( 1, min( $profile['seconds'], $limit * 0.5 ) ) : $profile['seconds'];
		$size = (int) ( $previous['level'] ?? 0 ) === $level ? (int) ( $previous['next'] ?? $profile['initial'] ) : $profile['initial'];
		return array( 'start' => microtime( true ), 'cpu' => self::cpu(), 'budget' => $budget, 'size' => max( 1, min( $profile['max'], $size ) ), 'level' => $level );
	}

	public static function can_continue( $window, $rows ) {
		$memory = self::memory_percent();
		return $rows < $window['size'] && microtime( true ) - $window['start'] < $window['budget'] && ( null === $memory || $memory < 78 );
	}

	/** CPU is this PHP process's CPU time divided by wall time, not host-wide CPU utilisation. */
	public static function adjust( $level, $size, $rows, $elapsed, $budget, $memory, $cpu, $errors = 0 ) {
		$profile = self::profile( $level );
		$delay = $profile['delay'];
		$next = $size;
		if ( 0 === $rows ) {
			$next = max( 1, (int) floor( $size / 2 ) );
			$delay = max( 30, $delay );
		} elseif ( ( null !== $memory && $memory >= 75 ) || $elapsed >= $budget || ( null !== $cpu && $cpu >= 95 && $elapsed >= 0.8 * $budget ) || $errors >= max( 2, (int) ceil( $rows / 2 ) ) ) {
			$next = max( 1, (int) floor( $size / 2 ) );
			$delay = max( $delay, null !== $memory && $memory >= 75 ? 15 : 2 );
		} elseif ( $rows >= $size && $elapsed < $budget * 0.5 && ( null === $memory || $memory < 60 ) && 0 === $errors ) {
			$next = $size * 2;
		}
		return array( 'next' => max( 1, min( $profile['max'], $next ) ), 'delay' => $delay );
	}

	public static function finish( $window, $rows, $errors ) {
		$elapsed = max( 0.001, microtime( true ) - $window['start'] );
		$end = self::cpu();
		$cpu = null !== $end && null !== $window['cpu'] ? max( 0, min( 100, 100 * ( $end - $window['cpu'] ) / $elapsed ) ) : null;
		$memory = self::memory_percent();
		return array_merge(
			array( 'level' => $window['level'], 'size' => $window['size'], 'rows' => $rows, 'seconds' => round( $elapsed, 3 ), 'cpu' => null === $cpu ? null : round( $cpu, 1 ), 'memory' => null === $memory ? null : round( $memory, 1 ) ),
			self::adjust( $window['level'], $window['size'], $rows, $elapsed, $window['budget'], $memory, $cpu, $errors )
		);
	}
}
