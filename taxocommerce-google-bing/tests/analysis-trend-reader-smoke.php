<?php
/** Offline regression of the actual stored Trends reader. */
define('ABSPATH', __DIR__);
/* Exercise the actual local reader without installing or refreshing the source. */
function add_action($hook,$callback,$priority=10) {}
function absint($value) { return abs((int)$value); }
function esc_sql($value) { return $value; }
function seo_google_table_exists($table) { return $GLOBALS['trends_table_exists']; }
define('ARRAY_A','ARRAY_A');
$GLOBALS['trends_table_exists'] = true;
$GLOBALS['wpdb'] = new class {
    public $prefix = 'wp_';
    public $last_error = '';
    public $reads = 0;
    public $rows = array();
    public function prepare($sql,...$args) {
        if ( array(500) !== $args || false === strpos($sql,'LIMIT %d') ) throw new RuntimeException('Unexpected Trends query scope');
        return $sql;
    }
    public function get_results($sql,$format) { ++$this->reads; return $this->rows; }
    public function get_var($sql) { throw new RuntimeException('Read-only Trends must not install schema'); }
    public function query($sql) { throw new RuntimeException('Read-only Trends must not write'); }
};
require dirname(__DIR__) . '/includes/google/seo-google-trends.php';
$state = null;
$GLOBALS['wpdb']->rows = array(array('query_text'=>'Stored trend'));
if (1 !== count(seo_google_trends_get_signals(500,true,$state)) || 'observed_sample' !== $state || 1 !== $GLOBALS['wpdb']->reads) throw new RuntimeException('Stored Trends evidence not observed');
$GLOBALS['wpdb']->last_error = 'fixture SQL error';
if (array() !== seo_google_trends_get_signals(500,true,$state) || 'unavailable' !== $state) throw new RuntimeException('Failed Trends read must not report partial stale rows');
$GLOBALS['wpdb']->last_error = '';
$GLOBALS['wpdb']->rows = array();
if (array() !== seo_google_trends_get_signals(500,true,$state) || 'observed_sample' !== $state) throw new RuntimeException('Observed empty Trends sample differs from failure');
$GLOBALS['trends_table_exists'] = false;
$before = $GLOBALS['wpdb']->reads;
if (array() !== seo_google_trends_get_signals(500,true,$state) || 'unavailable' !== $state || $before !== $GLOBALS['wpdb']->reads) throw new RuntimeException('Missing table should not be read or installed');
echo "Trends read-only local reader: observed/empty/error/missing table without writes OK.\n";
