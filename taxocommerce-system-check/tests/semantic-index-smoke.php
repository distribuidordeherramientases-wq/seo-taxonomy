<?php
/**
 * Verify the indexed semantic match against the original exhaustive algorithm.
 * No database, site, network, or external provider is accessed.
 *
 * @package TaxoCommerceSystemCheck
 */
if ('cli' !== PHP_SAPI) { exit(1); }
define('ABSPATH', __DIR__);
function absint($value) { return abs((int) $value); }
function wp_strip_all_tags($value) { $GLOBALS['tcs_match_normalizations']++; return strip_tags($value); }
function remove_accents($value) { return strtr($value, array('á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ñ'=>'n','Á'=>'A')); }
require dirname(__DIR__) . '/includes/system-check/seo-core-validation-semantic.php';

function tcs_match_reference($supplier_leaf_tokens, $title_tokens, $category_token_map, $category_name_map) {
    $supplier_leaf_tokens = array_values((array) $supplier_leaf_tokens);
    if (!$supplier_leaf_tokens) {
        return array();
    }

    $best = array();
    $best_score = 0.0;
    foreach ((array) $category_token_map as $term_id => $category_tokens) {
        $category_tokens = array_values((array) $category_tokens);
        if (!$category_tokens) {
            continue;
        }

        $supplier_overlap = seo_core_system_test_semantic_token_overlap($supplier_leaf_tokens, $category_tokens);
        $title_overlap = seo_core_system_test_semantic_token_overlap($title_tokens, $category_tokens);
        $overlap_count = count($supplier_overlap);
        if ($overlap_count === 0 || count($title_overlap) === 0) {
            continue;
        }

        $supplier_ratio = $overlap_count / max(1, count($supplier_leaf_tokens));
        $category_ratio = $overlap_count / max(1, count($category_tokens));
        $score = min($supplier_ratio, $category_ratio);

        // Exige equivalencia fuerte de la hoja, no mera coincidencia con una
        // palabra generica de una ruta larga.
        if ($score < 0.75) {
            continue;
        }
        if ($score > $best_score) {
            $best_score = $score;
            $best = array(
                'term_id' => absint($term_id),
                'name' => (string) ($category_name_map[$term_id] ?? ''),
                'score' => round($score, 3),
                'shared_tokens' => $supplier_overlap,
            );
        }
    }

    return $best;
}

function tcs_match_assert($condition, $message) {
    if (!$condition) {
        fwrite(STDERR, 'FAIL: ' . $message . PHP_EOL);
        exit(1);
    }
}
$GLOBALS['tcs_match_normalizations'] = 0;
$categories = array(41=>array('soldadores'),2=>array('soldador'),99=>array('spas'),12=>array('soldadores','electricos'),5=>array('pinturas','paredes'),77=>array('soldadura'),60=>array('1234'),61=>array('tornillos','tornillos'),62=>array(),63=>array('limpiadores','industrial'));
$names = array_map(static function($tokens) { return implode(' ', $tokens); }, $categories);
$index = seo_core_system_test_semantic_category_match_index($categories);
$cases = array(
    array(array('soldador'),array('soldadores')),
    array(array('spa'),array('spas')),
    array(array('soldador','electrico'),array('soldadores')),
    array(array('pinturas','paredes'),array('pared')),
    array(array('1234'),array('1234')),
    array(array('soldador','soldador'),array('soldadores')),
    array(array('tornillo'),array('tornillos')),
    array(array('limpiador','industrial'),array('limpiadores')),
    array(array('píntura','pared'),array('pinturas')),
    array(array(),array('soldador')),
    array(array('soldadores'),array()),
    array(array('inexistente'),array('soldadores')),
);
foreach ($cases as $case) {
    $expected = tcs_match_reference($case[0],$case[1],$categories,$names);
    tcs_match_assert($expected === seo_core_system_test_semantic_best_internal_category_match($case[0],$case[1],$categories,$names,$index), 'Indexed match preserves result, order and score.');
    tcs_match_assert($expected === seo_core_system_test_semantic_best_internal_category_match($case[0],$case[1],$categories,$names), 'Original four-argument API remains compatible.');
}
for ($i=1000;$i<5000;$i++) { $categories[$i] = array('equipo'.$i, 'categoria'.$i); }
$index = seo_core_system_test_semantic_category_match_index($categories);
$GLOBALS['tcs_match_normalizations']=0;
$expected = tcs_match_reference(array('soldador'),array('soldadores'),$categories,$names);
$old_count=$GLOBALS['tcs_match_normalizations'];
$GLOBALS['tcs_match_normalizations']=0;
$actual = seo_core_system_test_semantic_best_internal_category_match(array('soldador'),array('soldadores'),$categories,$names,$index);
$new_count=$GLOBALS['tcs_match_normalizations'];
tcs_match_assert($expected === $actual && $new_count < $old_count / 100, 'Reused index avoids repeated full category normalizations.');
echo 'PASS: semantic equivalent matching; normalizations per lookup ' . $old_count . ' -> ' . $new_count . PHP_EOL;
