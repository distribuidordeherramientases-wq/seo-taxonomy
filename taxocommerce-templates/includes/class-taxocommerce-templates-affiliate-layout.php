<?php
/**
 * Optional published composition of the existing affiliate product body.
 * The product hero, navigation, document shell and legal footer stay intact.
 *
 * @package TaxoCommerceTemplates
 */
defined('ABSPATH') || exit;

final class TaxoCommerce_Templates_Affiliate_Layout {
    const DRAFT = 'affiliate_layouts_v1';
    const LIVE = 'affiliate_publications_v1';
    const PREVIOUS = 'affiliate_previous_v1';
    const KEYS = array('assistant', 'description', 'specifications', 'classification', 'complementary', 'reviews', 'related', 'amazon', 'supplier');
    const TITLES = array('description', 'specifications', 'complementary', 'reviews', 'related');

    private $layout;
    private $blocks = array();
    private $current = '';
    private $level = 0;

    public static function catalog() {
        return array(
            'assistant' => __('Asistente de compra', 'taxocommerce-templates'),
            'description' => __('Descripción del producto', 'taxocommerce-templates'),
            'specifications' => __('Especificaciones técnicas', 'taxocommerce-templates'),
            'classification' => __('Categorías, etiquetas y navegación relacionada', 'taxocommerce-templates'),
            'complementary' => __('Información complementaria y preguntas frecuentes', 'taxocommerce-templates'),
            'reviews' => __('Opiniones de clientes', 'taxocommerce-templates'),
            'related' => __('Productos relacionados', 'taxocommerce-templates'),
            'amazon' => __('Amazon', 'taxocommerce-templates'),
            'supplier' => __('Ofertas relacionadas del proveedor', 'taxocommerce-templates'),
        );
    }

    public static function defaults() {
        $rows = array();
        foreach (self::KEYS as $key) {
            $rows[] = array('id' => $key, 'enabled' => true, 'title' => '');
        }
        return $rows;
    }

    public static function normalize($input) {
        $rows = array();
        $seen = array();
        foreach (array_slice((array) $input, 0, count(self::KEYS)) as $row) {
            if (!is_array($row) || !isset($row['id']) || !is_string($row['id'])
                || !in_array($row['id'], self::KEYS, true) || isset($seen[$row['id']])) {
                continue;
            }
            $id = $row['id'];
            $seen[$id] = true;
            $rows[] = array(
                'id' => $id,
                'enabled' => isset($row['enabled']) && in_array($row['enabled'], array(true, 1, '1'), true),
                'title' => in_array($id, self::TITLES, true) && isset($row['title']) && is_string($row['title'])
                    ? substr(sanitize_text_field($row['title']), 0, 100) : '',
            );
        }
        return $rows;
    }

    public static function config($design, $market) {
        $stored = $design[self::DRAFT][$market] ?? array();
        $result = array('name' => (string) $design['name']);
        foreach (array('desktop', 'mobile') as $device) {
            $result[$device] = isset($stored[$device]) && is_array($stored[$device])
                ? self::normalize($stored[$device]) : self::defaults();
        }
        return $result;
    }

    public static function with_draft($design, $market, $layouts) {
        $design[self::DRAFT][$market] = array(
            'desktop' => self::normalize($layouts['desktop']),
            'mobile' => self::normalize($layouts['mobile']),
        );
        return $design;
    }

    public static function publish($design, $market) {
        if (isset($design[self::LIVE][$market])) {
            $design[self::PREVIOUS][$market] = $design[self::LIVE][$market];
        }
        $design[self::LIVE][$market] = $design[self::DRAFT][$market];
        return $design;
    }

    public static function unpublish($design, $market) {
        if (isset($design[self::LIVE][$market])) {
            $design[self::PREVIOUS][$market] = $design[self::LIVE][$market];
            unset($design[self::LIVE][$market]);
        }
        return $design;
    }

    public static function restore($design, $market) {
        if (isset($design[self::PREVIOUS][$market])) {
            $previous = $design[self::PREVIOUS][$market];
            if (isset($design[self::LIVE][$market])) {
                $design[self::PREVIOUS][$market] = $design[self::LIVE][$market];
            } else {
                unset($design[self::PREVIOUS][$market]);
            }
            $design[self::LIVE][$market] = $previous;
        }
        return $design;
    }

    public static function selected($design, $market, $device) {
        if (empty($design['active']) || 'affiliate' !== ($design['route'] ?? '')
            || 'template-affiliate.php' !== ($design['file'] ?? '')
            || !in_array($market, (array) ($design['countries'] ?? array()), true)
            || !in_array($device, array('desktop', 'mobile'), true)) {
            return null;
        }
        $rows = $design[self::LIVE][$market][$device] ?? null;
        return is_array($rows) ? self::normalize($rows) : null;
    }

    public static function for_request() {
        // Only a positively resolved affiliate design can alter the product body.
        // The global route mapping and all other request types retain original output.
        $id = $GLOBALS['tct_template_design_id'] ?? '';
        if ('affiliate' !== ($GLOBALS['tct_template_route'] ?? '') || !is_string($id) || '' === $id
            || !TaxoCommerce_Templates::policies_enabled()
            || !TCT_Request_Registry::is_affiliate_request()) {
            return new self(null);
        }
        $design = TCT_Designs::get($id);
        $market = $GLOBALS['tct_template_country'] ?? '';
        if (!$design || !is_string($market)) {
            return new self(null);
        }
        return new self(self::selected($design, $market, wp_is_mobile() ? 'mobile' : 'desktop'));
    }

    public function __construct($layout) {
        $this->layout = is_array($layout) ? self::normalize($layout) : null;
    }

    public function begin($id) {
        if (null === $this->layout) {
            return true;
        }
        foreach ($this->layout as $row) {
            if ($row['id'] === $id && $row['enabled']) {
                $this->current = $id;
                $this->level = ob_get_level();
                ob_start();
                return true;
            }
        }
        return false;
    }

    public function end() {
        if ('' === $this->current) {
            return;
        }
        // Flush only nested buffers opened within this block into its capture.
        while (ob_get_level() > $this->level + 1) {
            if (!ob_end_flush()) {
                break;
            }
        }
        if (ob_get_level() === $this->level + 1) {
            $this->blocks[$this->current] = ob_get_clean();
        }
        $this->current = '';
    }

    public function heading($id, $fallback) {
        foreach ((array) $this->layout as $row) {
            if ($id === $row['id'] && '' !== $row['title']) {
                return $row['title'];
            }
        }
        return $fallback;
    }

    public function output() {
        foreach ((array) $this->layout as $row) {
            if ($row['enabled'] && isset($this->blocks[$row['id']])) {
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Captured HTML is produced by the existing trusted template, with its own context-specific escaping, not supplied by the saved configuration.
                echo $this->blocks[$row['id']];
            }
        }
        $this->blocks = array();
    }
}
