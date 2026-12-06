<?php
/** Isolated rotation fixtures, never use a real WordPress log. */
if ( 'cli' !== PHP_SAPI ) { exit( 1 ); }
$base = sys_get_temp_dir() . '/tcs-rotation-test-' . bin2hex( random_bytes( 6 ) );
mkdir( $base . '/site/content', 0700, true );
mkdir( $base . '/private', 0700, true );
define( 'ABSPATH', $base . '/site/' );
define( 'WP_CONTENT_DIR', $base . '/site/content' );
define( 'WP_DEBUG_LOG', true );
$_SERVER['DOCUMENT_ROOT'] = $base . '/site';
$GLOBALS['opts'] = array();
$GLOBALS['hooks'] = array();
$GLOBALS['multi'] = false;
$GLOBALS['admin'] = true;
$GLOBALS['nonce'] = false;
function get_option( $k, $d = false ) { return $GLOBALS['opts'][$k] ?? $d; }
function update_option( $k, $v, $a = false ) { $GLOBALS['opts'][$k] = $v; return true; }
function add_option( $k, $v, $unused = '', $a = false ) { if ( isset( $GLOBALS['opts'][$k] ) ) return false; $GLOBALS['opts'][$k] = $v; return true; }
function delete_option( $k ) { unset( $GLOBALS['opts'][$k] ); }
function add_action( $k, $c ) { $GLOBALS['hooks'][$k] = $c; }
function current_user_can( $cap ) { return $GLOBALS['admin'] && 'manage_options' === $cap; }
function wp_die( $m ) { throw new RuntimeException( $m ); }
function check_admin_referer( $a ) { if ( ! $GLOBALS['nonce'] ) throw new RuntimeException( 'bad nonce' ); }
function __($s,$d='') { return $s; }
function esc_html__($s,$d='') { return $s; }
function is_multisite() { return $GLOBALS['multi']; }
function wp_normalize_path($p) { return str_replace('\\','/',$p); }
function wp_unslash($p) { return $p; }
function sanitize_text_field($p) { return trim(strip_tags($p)); }
function get_current_blog_id() { return 1; }
function get_temp_dir() { return dirname( rtrim( ABSPATH, '/' ) ) . '/private/'; }
function wp_is_writable($p) { return is_writable($p); }
function wp_generate_uuid4() { return bin2hex(random_bytes(16)); }
function add_filter($k,$f,$p) { $GLOBALS['delete_filter']=$f; }
function remove_filter($k,$f,$p) { unset($GLOBALS['delete_filter']); }
function wp_delete_file_from_directory($f,$d) {
    $target=$GLOBALS['redirect_delete'] ?? $f;
    if (isset($GLOBALS['delete_filter'])) $target=($GLOBALS['delete_filter'])($target);
    if ($target && dirname(realpath($target))===realpath($d)) unlink($target);
}
function wp_clear_scheduled_hook($hook) { $GLOBALS['cleared']=$hook; }
function assert_rotation($ok,$msg) { if (!$ok) throw new RuntimeException('FAIL: '.$msg); echo 'PASS: '.$msg."\n"; }
function rm_rotation($dir) { foreach (new FilesystemIterator($dir,FilesystemIterator::SKIP_DOTS) as $e) { if ($e->isDir()&&!$e->isLink()) rm_rotation($e->getPathname()); else unlink($e->getPathname()); } rmdir($dir); }
function big_log($p,$byte) { file_put_contents($p,str_repeat($byte,5*1048576+123)); clearstatcache(true,$p); }
require dirname(__DIR__).'/includes/class-taxocommerce-system-check-log-rotation.php';
try {
    $c='TaxoCommerce_System_Check_Log_Rotation';
    $c::boot();
    assert_rotation(isset($GLOBALS['hooks'][$c::HOOK],$GLOBALS['hooks']['admin_post_'.$c::ACTION]),'Cron and authenticated admin handler registered');
    $log=WP_CONTENT_DIR.'/debug.log';
    big_log($log,'a');
    $hash=hash_file('sha256',$log);
    $c::run();
    assert_rotation(is_file($log)&&hash_file('sha256',$log)===$hash&&!isset($GLOBALS['opts'][$c::RESULT]),'Off by default: no file or result change');
    $target=new ReflectionMethod($c,'target');$target->setAccessible(true);
    $find=new ReflectionMethod($c,'find_archive');$find->setAccessible(true);
    assert_rotation($target->invoke(null)===$log,'Only configured site debug log discovered');
    $dir=$find->invoke(null,$log,rtrim(ABSPATH,'/'));
    assert_rotation(is_string($dir)&&strpos($dir,$base.'/private/')===0&&(fileperms($dir)&0777)===0700,'Dedicated private archive created with mode 0700');
    $settings=array('enabled'=>true,'size'=>5,'copies'=>1,'target'=>$log,'webroot'=>rtrim(ABSPATH,'/'),'archive'=>$dir);
    $GLOBALS['opts'][$c::OPTION]=$settings;
    $c::run();
    $archives=glob($dir.'/*.log');
    assert_rotation(!file_exists($log)&&count($archives)===1&&hash_file('sha256',$archives[0])===$hash,'Atomic rotation preserves complete contents without truncation');
    assert_rotation($GLOBALS['opts'][$c::RESULT]['status']==='rotated'&&$GLOBALS['opts'][$c::RESULT]['removed']===0,'Rotated bytes and recovered bytes distinguished');
    file_put_contents($log,'new log');
    $c::run();
    assert_rotation(file_get_contents($log)==='new log'&&$GLOBALS['opts'][$c::RESULT]['status']==='below','New log below threshold unchanged');
    big_log($log,'b');
    $new_hash=hash_file('sha256',$log);
    $c::run();
    $archives=glob($dir.'/*.log');
    assert_rotation(count($archives)===1&&hash_file('sha256',$archives[0])===$new_hash&&$GLOBALS['opts'][$c::RESULT]['removed']===5*1048576+123,'Retention removes only old owned archive and verifies recovered bytes');
    $GLOBALS['opts'][$c::OPTION]['copies']=0;
    big_log($log,'c');
    $c::run();
    assert_rotation(!file_exists($log)&&glob($dir.'/*.log')===array()&&$GLOBALS['opts'][$c::RESULT]['removed']===2*(5*1048576+123),'Zero retained copies explicitly frees historical log space');
    $other=WP_CONTENT_DIR.'/other.log';
    big_log($other,'d');
    symlink($other,$log);
    $c::run();
    assert_rotation(is_link($log)&&is_file($other)&&$GLOBALS['opts'][$c::RESULT]['status']==='blocked','Symlink log rejected');
    unlink($log);
    link($other,$log);
    $c::run();
    assert_rotation(is_file($log)&&is_file($other)&&$GLOBALS['opts'][$c::RESULT]['status']==='blocked','Hardlinked log rejected');
    unlink($log);
    big_log($log,'e');
    $GLOBALS['opts'][$c::OPTION]['archive']=WP_CONTENT_DIR.'/'.basename($dir);
    $c::run();
    assert_rotation(is_file($log)&&$GLOBALS['opts'][$c::RESULT]['status']==='blocked','Public archive location refused');
    $GLOBALS['opts'][$c::OPTION]=$settings;
    file_put_contents($dir.'/foreign.txt','not a managed log');
    $GLOBALS['opts'][$c::OPTION]['copies']=0;
    $c::run();
    assert_rotation(is_file($dir.'/foreign.txt')&&!file_exists($log),'Unmanaged archive-directory files preserved');
    big_log($log,'f');
    $GLOBALS['opts'][$c::OPTION]=$settings;
    $GLOBALS['multi']=true;
    $c::run();
    assert_rotation(is_file($log),'Multisite never rotates shared logs');
    $GLOBALS['multi']=false;
    $GLOBALS['opts'][$c::LOCK]=1;
    $c::run();
    assert_rotation(is_file($log),'Concurrent request lock protects log');
    unset($GLOBALS['opts'][$c::LOCK]);
    $GLOBALS['admin']=false;
    try {$c::handle();throw new LogicException('Unauthorized accepted');}catch(RuntimeException $e){assert_rotation($e->getMessage()==='Acceso no autorizado.','Non-admin rejected');}
    $GLOBALS['admin']=true;
    try {$c::handle();throw new LogicException('Nonce bypass');}catch(RuntimeException $e){assert_rotation($e->getMessage()==='bad nonce','Nonce required');}
    $c::deactivate();
    assert_rotation(!$GLOBALS['opts'][$c::OPTION]['enabled']&&$GLOBALS['cleared']===$c::HOOK&&is_file($log),'Deactivation disables schedule without touching log');
    echo "Debug log rotation regression passed.\n";
} finally { rm_rotation($base); }
