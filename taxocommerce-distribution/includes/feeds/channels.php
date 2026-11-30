<?php
/**
 * TaxoCommerce SEO - Canales de catalogos comerciales.
 *
 * Channels share the same canonical product record and only change
 * el formato de serializacion. El registro es extensible mediante el filtro
 * tcdist_commercial_feed_channels.
 *
 * @package SEOSystem
 * @subpackage ImportExport\CommercialFeeds
 * @since 2.3.7
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/openai.php';

/**
 * Canales conocidos.
 *
 * @return array<string,array<string,string>>
 */
function tcdist_feed_channels() {
    $channels = [
        'google' => [
            'label'       => 'Google Merchant Center',
            'filename'    => 'google-merchant.xml',
            'format'      => 'google_xml',
            'content_type'=> 'application/xml; charset=UTF-8',
            'description' => 'Feed XML RSS compatible con Google Merchant Center.',
        ],
        'microsoft' => [
            'label'       => 'Microsoft Merchant Center / Bing Shopping',
            'filename'    => 'microsoft-merchant.txt',
            'format'      => 'microsoft_tsv',
            'content_type'=> 'text/plain; charset=UTF-8',
            'description' => 'Feed de texto tabulado para Microsoft Merchant Center.',
        ],
        'pinterest' => [
            'label'       => 'Pinterest Catalogs',
            'filename'    => 'pinterest-catalog.csv',
            'format'      => 'pinterest_csv',
            'content_type'=> 'text/csv; charset=UTF-8',
            'description' => 'Feed CSV para catalogos de Pinterest.',
        ],
        'openai' => [
            'label'       => 'OpenAI / ChatGPT',
            'filename'    => 'openai-products.csv',
            'format'      => 'openai_csv',
            'content_type'=> 'text/csv; charset=UTF-8',
            'description' => 'OpenAI product feed (organic search; registration and market approval required).',
        ],
        'universal' => [
            'label'       => 'Catalogo universal CSV',
            'filename'    => 'catalogo-universal.csv',
            'format'      => 'universal_csv',
            'content_type'=> 'text/csv; charset=UTF-8',
            'description' => 'CSV neutro para revisiones, integraciones o nuevos receptores.',
        ],
        'json' => [
            'label'       => 'Catalogo universal JSON',
            'filename'    => 'catalogo-universal.json',
            'format'      => 'universal_json',
            'content_type'=> 'application/json; charset=UTF-8',
            'description' => 'JSON estructurado del inventario comercial para integraciones, APIs o analisis externo.',
        ],
    ];

    /**
     * Permite registrar nuevos receptores sin modificar el nucleo.
     *
     * Cada canal debe declarar label, filename, format y content_type.
     */
    return (array) apply_filters( 'tcdist_commercial_feed_channels', $channels );
}

/**
 * Columnas por canal. Evita enviar campos desconocidos a receptores estrictos.
 *
 * @return string[]
 */
function tcdist_feed_channel_columns( $channel ) {
    if ( 'openai' === $channel ) {
        return tcdist_feed_openai_columns();
    }
    if ( 'microsoft' === $channel ) {
        return [
            'id', 'title', 'description', 'link', 'image_link', 'additional_image_link',
            'price', 'sale_price', 'sale_price_effective_date', 'availability', 'condition', 'brand', 'gtin', 'mpn',
            'identifier_exists', 'google_product_category', 'product_type', 'item_group_id',
        ];
    }

    if ( 'pinterest' === $channel ) {
        return [
            'id', 'title', 'description', 'link', 'image_link', 'price', 'availability',
            'item_group_id', 'product_type', 'additional_image_link', 'sale_price',
            'sale_price_effective_date_attribute', 'brand', 'GTIN', 'mpn', 'condition',
            'google_product_category',
        ];
    }

    return [
        'id', 'title', 'description', 'link', 'image_link', 'additional_image_link',
        'price', 'sale_price', 'sale_price_effective_date', 'availability', 'condition', 'brand', 'gtin', 'mpn',
        'identifier_exists', 'google_product_category', 'product_type', 'item_group_id',
        'sku', 'supplier', 'shipping_weight',
    ];
}

/**
 * Mapea disponibilidad WooCommerce a cada receptor.
 */
function tcdist_feed_channel_availability( $record, $channel ) {
    $canonical = sanitize_key( (string) ( $record['availability'] ?? 'out_of_stock' ) );

    if ( in_array( $channel, [ 'microsoft', 'pinterest' ], true ) ) {
        if ( 'in_stock' === $canonical ) {
            return 'in stock';
        }
        if ( in_array( $canonical, [ 'preorder', 'backorder' ], true ) ) {
            return 'preorder';
        }
        return 'out of stock';
    }

    return $canonical;
}

/**
 * Convierte el registro canonico a una fila tabular.
 *
 * @return array<string,string>
 */
function tcdist_feed_record_for_channel( array $record, $channel ) {
    $row = $record;
    $row['availability'] = tcdist_feed_channel_availability( $record, $channel );
    if ( 'pinterest' === $channel ) {
        $row['GTIN'] = (string) ( $record['gtin'] ?? '' );
        // Pinterest denomina este campo con sufijo _attribute en su CSV.
        $row['sale_price_effective_date_attribute'] = (string) ( $record['sale_price_effective_date'] ?? '' );
    }

    $out = [];
    foreach ( tcdist_feed_channel_columns( $channel ) as $column ) {
        $out[ $column ] = isset( $row[ $column ] ) ? (string) $row[ $column ] : '';
    }

    return $out;
}

/**
 * Opens a local stream for incremental commercial feed generation.
 *
 * WP_Filesystem no expone recursos compatibles con fputcsv(), fseek(),
 * ftell() and fgetc(); therefore the PHP resource stays encapsulated here.
 *
 * @param string $path Ruta local.
 * @param string $mode Modo de apertura.
 * @return resource|false
 */
function tcdist_feed_stream_open( $path, $mode ) {
    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Incremental feed streaming requires a native PHP resource.
    return @fopen( $path, $mode );
}

/**
 * Escribe bytes en un stream comercial abierto.
 *
 * @param resource $stream Recurso abierto.
 * @param string   $data   Data to write.
 * @return int|false
 */
function tcdist_feed_stream_write( $stream, $data ) {
    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Required for incremental XML/JSON feed streaming.
    $written = fwrite( $stream, $data );
    return $written === strlen( $data ) ? $written : false;
}

/**
 * Cierra un stream comercial abierto.
 *
 * @param resource $stream Recurso abierto.
 * @return bool
 */
function tcdist_feed_stream_close( $stream ) {
    if ( ! is_resource( $stream ) ) {
        return false;
    }

    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Paired with tcdist_feed_stream_open() for resource-based streaming.
    return fclose( $stream );
}

/**
 * Escribe la cabecera inicial de un canal.
 */
function tcdist_feed_channel_write_header( $channel, $path ) {
    $channels = tcdist_feed_channels();
    if ( empty( $channels[ $channel ] ) ) {
        return new WP_Error( 'tcdist_feed_unknown_channel', 'Canal comercial no reconocido.' );
    }
    $format = (string) $channels[ $channel ]['format'];
    $handle = tcdist_feed_stream_open( $path, 'wb' );
    if ( ! $handle ) {
        return new WP_Error( 'tcdist_feed_open_failed', 'No se pudo crear el archivo temporal del feed.' );
    }
    if ( 'google_xml' === $format ) {
        $site_name = get_bloginfo( 'name' );
        $data = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<rss version=\"2.0\" xmlns:g=\"http://base.google.com/ns/1.0\">\n<channel>\n";
        $data .= '<title>' . tcdist_feed_xml( $site_name ) . "</title>\n";
        $data .= '<link>' . tcdist_feed_xml( home_url( '/' ) ) . "</link>\n";
        $data .= '<description>' . tcdist_feed_xml( 'Catalogo comercial de ' . $site_name ) . "</description>\n";
        $ok = false !== tcdist_feed_stream_write( $handle, $data );
    } elseif ( 'universal_json' === $format ) {
        $data = "{\n  \"schema_version\": \"1.0\",\n";
        $data .= '  "generated_at": ' . wp_json_encode( gmdate( 'c' ) ) . ",\n";
        $data .= '  "source": ' . wp_json_encode( home_url( '/' ), JSON_UNESCAPED_SLASHES ) . ",\n";
        $data .= "  \"products\": [\n";
        $ok = false !== tcdist_feed_stream_write( $handle, $data );
    } else {
        $delimiter = 'microsoft_tsv' === $format ? "\t" : ',';
        $row = 'openai_csv' === $format ? tcdist_feed_openai_columns() : tcdist_feed_channel_columns( $channel );
        $ok = tcdist_feed_stream_csv( $handle, $row, $delimiter, 'openai_csv' === $format ? '' : '\\' );
    }
    $closed = tcdist_feed_stream_close( $handle );
    return $ok && $closed ? true : new WP_Error( 'tcdist_feed_open_failed', 'Unable to write the complete feed header.' );
}

/** Serialize a CSV row in memory so short writes to disk are detectable. */
function tcdist_feed_stream_csv( $handle, array $row, $delimiter, $escape = '' ) {
    $memory = tcdist_feed_stream_open( 'php://memory', 'w+b' );
    if ( ! $memory ) {
        return false;
    }
    $length = fputcsv( $memory, $row, $delimiter, '"', $escape );
    rewind( $memory );
    $data = stream_get_contents( $memory );
    tcdist_feed_stream_close( $memory );
    return false !== $length && is_string( $data ) && strlen( $data ) === $length && false !== tcdist_feed_stream_write( $handle, $data );
}

/**
 * Adds one product to a channel file.
 */
function tcdist_feed_channel_append_record( $channel, $path, array $record, array $context = [] ) {
    $channels = tcdist_feed_channels();
    if ( empty( $channels[ $channel ] ) ) {
        return new WP_Error( 'tcdist_feed_unknown_channel', 'Canal comercial no reconocido.' );
    }
    $format = (string) $channels[ $channel ]['format'];
    if ( 'openai_csv' === $format ) {
        $row = tcdist_feed_openai_row( $record, $context );
        if ( is_wp_error( $row ) ) {
            return $row;
        }
    }
    $handle = tcdist_feed_stream_open( $path, 'ab' );
    if ( ! $handle ) {
        return new WP_Error( 'tcdist_feed_append_failed', 'No se pudo escribir en el feed temporal.' );
    }
    if ( 'google_xml' === $format ) {
        $fields = [
            'id', 'title', 'description', 'link', 'image_link', 'additional_image_link',
            'price', 'sale_price', 'sale_price_effective_date', 'availability', 'condition', 'brand', 'gtin', 'mpn',
            'identifier_exists', 'google_product_category', 'product_type', 'item_group_id', 'shipping_weight',
        ];
        $data = "<item>\n";
        foreach ( $fields as $field ) {
            if ( 'additional_image_link' === $field ) {
                foreach ( (array) ( $record['additional_images'] ?? [] ) as $additional_url ) {
                    if ( '' !== trim( (string) $additional_url ) ) {
                        $data .= '<g:additional_image_link>' . tcdist_feed_xml( $additional_url ) . "</g:additional_image_link>\n";
                    }
                }
                continue;
            }
            $value = isset( $record[ $field ] ) ? trim( (string) $record[ $field ] ) : '';
            if ( '' !== $value ) {
                $data .= '<g:' . $field . '>' . tcdist_feed_xml( $value ) . '</g:' . $field . ">\n";
            }
        }
        $ok = false !== tcdist_feed_stream_write( $handle, $data . "</item>\n" );
    } elseif ( 'universal_json' === $format ) {
        $has_records = tcdist_feed_json_has_records( $path );
        $json = wp_json_encode( $record, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE );
        $ok = null !== $has_records && false !== $json && false !== tcdist_feed_stream_write( $handle, ( $has_records ? ",\n" : '' ) . '    ' . $json );
    } elseif ( 'openai_csv' === $format ) {
        $ok = tcdist_feed_stream_csv( $handle, array_values( $row ), ',', '' );
    } else {
        $row = tcdist_feed_record_for_channel( $record, $channel );
        $delimiter = 'microsoft_tsv' === $format ? "\t" : ',';
        $ok = tcdist_feed_stream_csv( $handle, array_values( $row ), $delimiter, '\\' );
    }
    $closed = tcdist_feed_stream_close( $handle );
    return $ok && $closed ? true : new WP_Error( 'tcdist_feed_append_failed', 'Could not write a complete feed record.' );
}

/**
 * Indica si el array products del JSON ya contiene al menos un registro.
 *
 * Se inspecciona el ultimo caracter no blanco del archivo porque cada lote se
 * ejecuta en una peticion distinta y no puede depender de estado estatico PHP.
 */
function tcdist_feed_json_has_records( $path ) {
    $handle = tcdist_feed_stream_open( $path, 'rb' );
    if ( ! $handle ) {
        return null;
    }

    if ( 0 !== fseek( $handle, 0, SEEK_END ) ) {
        tcdist_feed_stream_close( $handle );
        return null;
    }

    $position = ftell( $handle );
    while ( $position > 0 ) {
        $position--;
        if ( 0 !== fseek( $handle, $position, SEEK_SET ) ) {
            break;
        }
        $char = fgetc( $handle );
        if ( false === $char || preg_match( '/\s/u', $char ) ) {
            continue;
        }
        tcdist_feed_stream_close( $handle );
        return '[' !== $char;
    }

    tcdist_feed_stream_close( $handle );
    return null;
}

/**
 * Cierra un canal al finalizar la generacion.
 */
function tcdist_feed_channel_finalize( $channel, $path ) {
    $channels = tcdist_feed_channels();
    if ( empty( $channels[ $channel ] ) ) {
        return new WP_Error( 'tcdist_feed_unknown_channel', 'Canal comercial no reconocido.' );
    }
    $format = (string) $channels[ $channel ]['format'];
    $footer = 'google_xml' === $format ? "</channel>\n</rss>\n" : ( 'universal_json' === $format ? "\n  ]\n}\n" : '' );
    if ( '' === $footer ) {
        return is_file( $path ) ? true : new WP_Error( 'tcdist_feed_finalize_failed', 'Missing temporary feed.' );
    }
    $handle = tcdist_feed_stream_open( $path, 'ab' );
    if ( ! $handle ) {
        return new WP_Error( 'tcdist_feed_finalize_failed', 'Could not finalize the feed.' );
    }
    $ok = false !== tcdist_feed_stream_write( $handle, $footer );
    $closed = tcdist_feed_stream_close( $handle );
    return $ok && $closed ? true : new WP_Error( 'tcdist_feed_finalize_failed', 'Could not write the complete feed footer.' );
}
