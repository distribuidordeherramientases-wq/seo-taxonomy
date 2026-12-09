<?php
/**
 * SQL snapshot regression: render and export use the saved audit, never repeat it.
 *
 * @package TaxoCommerceSystemCheck
 */
if ('cli' !== PHP_SAPI) { exit(1); }
define('ABSPATH', __DIR__);
$GLOBALS['tcs_sql_options'] = array();
function get_option($key,$default=false) { return $GLOBALS['tcs_sql_options'][$key] ?? $default; }
function update_option($key,$value,$autoload=false) { if ($autoload!==false) { throw new RuntimeException('Unexpected autoload'); } $GLOBALS['tcs_sql_options'][$key]=$value; return true; }
function absint($value) { return abs((int)$value); }
function tcs_sql_assert($condition,$message) { if (!$condition) { fwrite(STDERR,'FAIL: '.$message.PHP_EOL); exit(1); } }
require dirname(__DIR__) . '/includes/system-check/seo-system-mysql-audit.php';
tcs_sql_assert(array()===seo_system_mysql_audit_load_snapshot(),'Missing audit is not collected implicitly.');
$audit=array('schema'=>array('name'=>'seo-system-mysql-audit','version'=>'2.0.0'),'generated_at'=>1234,'database'=>array('total_size'=>100),'runtime'=>array(),'custom'=>array(),'plans'=>array(),'query_profile'=>array('response_ms'=>0.5),'summary'=>array());
seo_system_mysql_audit_store_history($audit);
tcs_sql_assert($audit===seo_system_mysql_audit_load_snapshot(),'Full last audit saved without autoload.');
tcs_sql_assert(1===count(seo_system_mysql_audit_load_history()),'History retained.');
$server=file_get_contents(dirname(__DIR__).'/includes/system-check/seo-system-server-status.php');
$report=file_get_contents(dirname(__DIR__).'/includes/system-check/seo-system-diagnostics-reporting.php');
$mysql=file_get_contents(dirname(__DIR__).'/includes/system-check/seo-system-mysql-audit.php');
$start=strpos($server,'function seo_server_status_render_mysql_tab()');
$end=strpos($server,'function seo_server_status_render_largest_tables_section(',$start);
tcs_sql_assert($start!==false && $end!==false && strpos(substr($server,$start,$end-$start),'seo_server_status_mysql_query_benchmark(')===false,'MySQL tab cannot run benchmark.');
$start=strpos($report,'function seo_system_diagnostics_build_server_export_payload(');
$end=strpos($report,'function seo_system_diagnostics_build_validation_export_payload(',$start);
tcs_sql_assert($start!==false && $end!==false && strpos(substr($report,$start,$end-$start),'seo_system_mysql_audit_collect(')===false,'Server export cannot trigger full audit.');
$start=strpos($mysql,'function seo_system_mysql_audit_render(');
tcs_sql_assert($start!==false && strpos(substr($mysql,$start),'seo_system_mysql_audit_collect(')===false,'SQL audit renderer is passive.');
echo "PASS: saved SQL audit and passive render/export contracts.\n";
