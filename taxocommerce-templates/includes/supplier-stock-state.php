<?php
/** Shared supplier stock-state query for all product alert forms. */
defined('ABSPATH') || exit;

if (!function_exists('dht_supplier_product_stock_state')) {
    /**
     * Devuelve el estado agregado de stock informado por proveedores aceptados.
     *
     * Regla:
     * - Si al menos un proveedor informa explicitamente "in_stock"/"instock",
     *   no se fuerza fuera de stock.
     * - Si no hay ningun "in stock" y al menos un estado empieza por "out",
     *   se considera fuera de stock.
     * - El resto se considera desconocido y no altera WooCommerce.
     */
    function dht_supplier_product_stock_state($product_id)
    {
        static $cache = array();

        $product_id = absint($product_id);
        if ($product_id < 1) {
            return array(
                'state' => 'unknown',
                'is_out_of_stock' => false,
                'raw_states' => array(),
            );
        }

        if (isset($cache[$product_id])) {
            return $cache[$product_id];
        }

        global $wpdb;

        $table = $wpdb->prefix . 'seo_proveedores_productos';
        $table_exists = TCT_DB::get_var(
            $wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))
        ) === $table;

        if (!$table_exists) {
            $cache[$product_id] = array(
                'state' => 'unknown',
                'is_out_of_stock' => false,
                'raw_states' => array(),
            );
            return $cache[$product_id];
        }

        $raw_states = TCT_DB::get_col(
            $wpdb->prepare(
                "SELECT stock_estado
                 FROM %i
                 WHERE object_id = %d
                   AND estado_seleccion = 'aceptado'
                   AND stock_estado IS NOT NULL
                   AND TRIM(stock_estado) <> ''", $table,
                $product_id
            )
        );

        $has_in_stock = false;
        $has_out_of_stock = false;
        $clean_states = array();

        foreach ((array) $raw_states as $raw_state) {
            $raw_state = trim((string) $raw_state);
            if ($raw_state === '') {
                continue;
            }

            $clean_states[] = $raw_state;

            $compact = strtolower(remove_accents($raw_state));
            $compact = preg_replace('/[^a-z0-9]+/', '', $compact);

            if ($compact === 'instock') {
                $has_in_stock = true;
                continue;
            }

            if (strpos($compact, 'out') === 0) {
                $has_out_of_stock = true;
            }
        }

        $is_out_of_stock = $has_out_of_stock && !$has_in_stock;

        $cache[$product_id] = array(
            'state' => $is_out_of_stock ? 'out_of_stock' : ($has_in_stock ? 'in_stock' : 'unknown'),
            'is_out_of_stock' => $is_out_of_stock,
            'raw_states' => array_values(array_unique($clean_states)),
        );

        return $cache[$product_id];
    }
}
