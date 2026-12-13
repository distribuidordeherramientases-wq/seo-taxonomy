<?php
/** Independent comparison and report view regressions, no live database. */
define( 'ABSPATH', __DIR__ . '/' );
function absint( $n ) { return abs( (int) $n ); }
function wp_json_encode( $v, $flags = 0 ) { return json_encode( $v, $flags ); }
function wp_upload_dir( ...$args ) { return array( 'basedir' => sys_get_temp_dir() . '/tcvp-peer-' . getmypid() ); }
function trailingslashit( $s ) { return rtrim( $s, '/' ) . '/'; }
function wp_mkdir_p( $s ) { return mkdir( $s, 0700, true ); }
function sanitize_file_name( $s ) { return basename( $s ); }
function wp_delete_file( $s ) { unlink( $s ); }
require dirname( __DIR__ ) . '/includes/class-tcv-pro-peer-audit.php';
require dirname( __DIR__ ) . '/modules/auditor/includes/class-export-store.php';
function verify( $ok, $label ) {
    if ( ! $ok ) { fwrite( STDERR, 'FAIL: ' . $label . PHP_EOL ); exit( 1 ); }
    echo 'PASS: ' . $label . PHP_EOL;
}
$profile = array(
    array( 'id'=>1,'label'=>'Power','supporters'=>99 ),
    array( 'id'=>2,'label'=>'Wheels','supporters'=>1 ),
    array( 'id'=>3,'label'=>'Weight','supporters'=>60 ),
    array( 'id'=>4,'label'=>'Colour','supporters'=>100 ),
);
$got = TCV_Pro_Peer_Audit::deviations( 100, $profile, array( 2=>true, 4=>true ) );
verify( array(1) === array_column($got['missing'],'id') && array(2) === array_column($got['rare'],'id'), 'missing common and unique unusual attribute; optional weight is not a defect' );
verify( 99 === $got['missing'][0]['peer_supporters'] && 0 === $got['rare'][0]['peer_supporters'] && 99 === $got['rare'][0]['peer_count'], 'target excluded from its own reference' );
verify( array() === TCV_Pro_Peer_Audit::deviations( 10, $profile, array() ), 'insufficient peers do not generate statistical anomalies' );
$edge = TCV_Pro_Peer_Audit::deviations( 21, array(array('id'=>1,'supporters'=>18),array('id'=>2,'supporters'=>2)), array(2=>true) );
verify( 90.0 === $edge['missing'][0]['peer_percent'] && 5.0 === $edge['rare'][0]['peer_percent'], 'inclusive threshold boundaries' );
$report = array('version'=>'test','processed'=>100,'finding_count'=>2,'quality'=>array('scored'=>100),'findings_sample'=>array(array('code'=>'sample')),'peer_comparison_policy'=>array('version'=>1),'full_findings_file'=>'test.jsonl');
use TaxoCommerce\Auditor\Export_Store;
verify( true === Export_Store::view_data('products','quality',$report)['sample_only'], 'quality export explicitly identifies sample' );
verify( array('version'=>1) === Export_Store::view_data('products','context',$report)['peer_comparison_policy'], 'saved policy included in context' );
verify( array(array('code'=>'x')) === Export_Store::view_data('products','ai',$report,array(array('code'=>'x')))['recommendations'], 'local AI recommendations export uses supplied saved evidence' );
verify( false === Export_Store::view_data('products','ai',$report)['external_api_called'], 'AI download does not invoke external API' );
ob_start();
Export_Store::stream_view('products','findings',$report);
$legacy = json_decode(ob_get_clean(),true);
verify( true === $legacy['sample_only'] && 1 === count($legacy['findings']), 'missing historical spool correctly reports sample' );
$path = Export_Store::path('test.jsonl');
try {
    verify( Export_Store::append('test.jsonl',array('code'=>'missing')) && Export_Store::append('test.jsonl',array('code'=>'rare')), 'persisted audit findings fixture' );
    foreach ( array('findings'=>'findings','plan'=>'priority_queue') as $view=>$key ) {
        ob_start(); Export_Store::stream_view('products',$view,$report); $data=json_decode(ob_get_clean(),true);
        verify( false === $data['sample_only'] && array('missing','rare') === array_column($data[$key],'code'), 'complete streamed ' . $view . ' JSON' );
    }
} finally {
    if ( is_file($path) ) { unlink($path); }
    rmdir(dirname($path)); rmdir(dirname(dirname($path)));
}
