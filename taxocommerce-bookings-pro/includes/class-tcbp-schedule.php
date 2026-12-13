<?php
/**
 * Pure appointment arithmetic. Local civil dates, UTC interval comparisons.
 *
 * @package TaxoCommerceBookingsPro
 */
defined( 'ABSPATH' ) || exit;

final class TCBP_Schedule {
    const OPTION = 'tcbp_settings';

    public static function defaults() {
        return array(
            'week' => array( 1 => '09:00-14:00,16:00-19:00', 2 => '09:00-14:00,16:00-19:00', 3 => '09:00-14:00,16:00-19:00', 4 => '09:00-14:00,16:00-19:00', 5 => '09:00-14:00,16:00-19:00', 6 => '', 7 => '' ),
            'blackouts' => '',
            'step' => 15,
            'lead' => 60,
            'horizon' => 30,
            'testers' => '',
        );
    }

    public static function settings() {
        $saved = get_option( self::OPTION, array() );
        return array_replace( self::defaults(), is_array( $saved ) ? $saved : array() );
    }

    public static function number( $value, $min, $max, $multiple = 1 ) {
        if ( ! is_scalar( $value ) || ! preg_match( '/^\d{1,5}$/D', (string) $value ) ) {
            return null;
        }
        $number = (int) $value;
        return $number >= $min && $number <= $max && 0 === $number % $multiple ? $number : null;
    }

    public static function minutes( $value ) {
        if ( ! preg_match( '/^(?:[01]\d|2[0-3]):[0-5]\d$/D', $value ) && '24:00' !== $value ) {
            return null;
        }
        $parts = explode( ':', $value );
        $minutes = 60 * (int) $parts[0] + (int) $parts[1];
        return 0 === $minutes % 5 ? $minutes : null;
    }

    public static function ranges( $value ) {
        if ( '' === trim( $value ) ) {
            return array();
        }
        $ranges = array();
        foreach ( explode( ',', $value ) as $part ) {
            $ends = explode( '-', trim( $part ) );
            if ( 2 !== count( $ends ) ) {
                return null;
            }
            $start = self::minutes( trim( $ends[0] ) );
            $end = self::minutes( trim( $ends[1] ) );
            if ( null === $start || null === $end || $start >= $end ) {
                return null;
            }
            $ranges[] = array( $start, $end );
        }
        sort( $ranges );
        for ( $i = 1; $i < count( $ranges ); $i++ ) {
            if ( $ranges[$i][0] < $ranges[$i - 1][1] ) {
                return null;
            }
        }
        return $ranges;
    }

    public static function date( $value, DateTimeZone $zone ) {
        if ( ! is_string( $value ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/D', $value ) ) {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat( '!Y-m-d', $value, $zone );
        return $date && $date->format( 'Y-m-d' ) === $value ? $date : null;
    }

    public static function blackouts( $text, DateTimeZone $zone ) {
        if ( strlen( $text ) > 10000 ) {
            return null;
        }
        $result = array();
        foreach ( preg_split( '/\r?\n/', $text ) as $line ) {
            $line = trim( $line );
            if ( '' === $line ) {
                continue;
            }
            $parts = explode( ' ', $line, 2 );
            if ( ! self::date( $parts[0], $zone ) ) {
                return null;
            }
            $ranges = isset( $parts[1] ) ? self::ranges( $parts[1] ) : array( array( 0, 1440 ) );
            if ( ! $ranges ) {
                return null;
            }
            $result[$parts[0]] = array_merge( $result[$parts[0]] ?? array(), $ranges );
        }
        return $result;
    }

    public static function validate( $input, DateTimeZone $zone ) {
        if ( ! is_array( $input ) || ! isset( $input['week'] ) || ! is_array( $input['week'] ) || ( isset( $input['testers'] ) && ! is_string( $input['testers'] ) ) ) {
            return null;
        }
        $clean = self::defaults();
        foreach ( $clean['week'] as $day => $unused ) {
            if ( ! isset( $input['week'][$day] ) || ! is_string( $input['week'][$day] ) || strlen( $input['week'][$day] ) > 100 || null === self::ranges( $input['week'][$day] ) ) {
                return null;
            }
            $clean['week'][$day] = trim( $input['week'][$day] );
        }
        $clean['blackouts'] = $input['blackouts'] ?? '';
        if ( ! is_string( $clean['blackouts'] ) || null === self::blackouts( $clean['blackouts'], $zone ) ) {
            return null;
        }
        foreach ( array( 'step' => array( 5, 60, 5 ), 'lead' => array( 0, 10080, 1 ), 'horizon' => array( 1, 90, 1 ) ) as $key => $limit ) {
            $clean[$key] = self::number( $input[$key] ?? null, $limit[0], $limit[1], $limit[2] );
            if ( null === $clean[$key] ) {
                return null;
            }
        }
        $testers = trim( $input['testers'] ?? '' );
        if ( strlen( $testers ) > 500 || ( '' !== $testers && ! preg_match( '/^\d+(?:\s*,\s*\d+)*$/D', $testers ) ) ) {
            return null;
        }
        $clean['testers'] = $testers;
        return $clean;
    }

    private static function instant( DateTimeImmutable $day, $minutes ) {
        if ( 1440 === $minutes ) {
            return $day->modify( '+1 day' )->getTimestamp();
        }
        $time = $day->setTime( intdiv( $minutes, 60 ), $minutes % 60 );
        // Reject non-existent civil times during a daylight-saving transition.
        return (int) $time->format( 'G' ) * 60 + (int) $time->format( 'i' ) === $minutes ? $time->getTimestamp() : null;
    }

    public static function overlap( $a, $b, $c, $d ) {
        return $a < $d && $c < $b;
    }

    /**
     * Return available start timestamps and occupied UTC bounds.
     * Each result includes preparation before and travel/cleanup after the visit.
     * Days with a UTC-offset transition are deliberately closed in this pilot.
     */
    public static function slots( $date, $service, $settings, $busy, $now, DateTimeZone $zone ) {
        $day = self::date( $date, $zone );
        if ( ! $day ) {
            return array();
        }
        $today = ( new DateTimeImmutable( '@' . $now ) )->setTimezone( $zone )->setTime( 0, 0 );
        if ( $day < $today || $day > $today->modify( '+' . (int) $settings['horizon'] . ' days' ) || $day->getOffset() !== $day->modify( '+1 day' )->getOffset() ) {
            return array();
        }
        $duration = self::number( $service['duration'] ?? null, 5, 720, 5 );
        $pre = self::number( $service['pre'] ?? null, 0, 180, 5 );
        $post = self::number( $service['post'] ?? null, 0, 180, 5 );
        $step = self::number( $settings['step'], 5, 60, 5 );
        if ( null === $duration || null === $pre || null === $post || null === $step ) {
            return array();
        }
        $ranges = self::ranges( $settings['week'][(int) $day->format( 'N' )] ?? '' );
        $blackouts = self::blackouts( $settings['blackouts'], $zone );
        if ( null === $ranges || null === $blackouts ) {
            return array();
        }
        $result = array();
        foreach ( $ranges as $range ) {
            for ( $m = $range[0]; $m + $duration + $post <= $range[1]; $m += $step ) {
                if ( $m - $pre < $range[0] ) {
                    continue;
                }
                $start = self::instant( $day, $m );
                if ( null === $start || $start - $pre * 60 < $now + 60 * (int) $settings['lead'] || 0 !== $start % 300 ) {
                    continue;
                }
                $from = $start - $pre * 60;
                $end = $start + $duration * 60;
                $until = $end + $post * 60;
                $blocked = false;
                foreach ( $blackouts[$date] ?? array() as $block ) {
                    if ( self::overlap( $m - $pre, $m + $duration + $post, $block[0], $block[1] ) ) {
                        $blocked = true;
                        break;
                    }
                }
                foreach ( $busy as $block ) {
                    if ( self::overlap( $from, $until, (int) $block['occupied_from'], (int) $block['occupied_until'] ) ) {
                        $blocked = true;
                        break;
                    }
                }
                if ( ! $blocked ) {
                    $result[$start] = array( 'start' => $start, 'end' => $end, 'from' => $from, 'until' => $until );
                }
            }
        }
        return $result;
    }
}
