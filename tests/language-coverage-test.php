<?php
if ( ! function_exists( 'wp_parse_url' ) ) { function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); } }
if ( ! function_exists( 'wp_strip_all_tags' ) ) { function wp_strip_all_tags( $t ) { return trim( strip_tags( (string) $t ) ); } }
/**
 * Unit test for LanguageCoverage (ML-10). Run: php tests/language-coverage-test.php
 */
define( 'ABSPATH', __DIR__ . '/' );
require __DIR__ . '/../includes/Checks/Priority.php';
require __DIR__ . '/../includes/Checks/LanguageCoverage.php';
use SiteOwnerSEO\Checks\LanguageCoverage as C;

$failed = 0;
function check( string $n, bool $ok ): void { global $failed; echo ( $ok ? 'PASS ' : 'FAIL ' ) . $n . "\n"; $failed += $ok ? 0 : 1; }

// English 1, 2, 3 ; Arabic 11 (of 1), 12 (of 2), 99 (no English page). Page 3 has no Arabic copy.
$lang = array( 1 => 'en', 2 => 'en', 3 => 'en', 11 => 'ar', 12 => 'ar', 99 => 'ar' );
$map  = array( 1 => array( 'ar' => 11 ), 2 => array( 'ar' => 12 ) );
$lof  = static fn( int $id ): string => $lang[ $id ] ?? '';
$tof  = static fn( int $id, string $c ): int => $map[ $id ][ $c ] ?? 0;
$issues = array(
	array( 'key' => 'meta_missing', 'count' => 2, 'post_ids' => array( 11, 2 ) ),
	array( 'key' => 'title_too_long', 'count' => 2, 'post_ids' => array( 12, 11 ) ),
);
$r = C::compute( array( 1, 2, 3, 11, 12, 99 ), array( 'en' => 'English', 'ar' => 'العربية' ), 'en', $lof, $tof, $issues );

check( 'one row per group, main-language pages first, then a page that exists only in Arabic', array( 1, 2, 3, 99 ) === array_keys( $r['rows'] ) );
check( 'main language cell is the page itself', 1 === $r['rows'][1]['en']['id'] );
check( 'translation found', 11 === $r['rows'][1]['ar']['id'] );
check( 'page without a translation is missing', 'missing' === $r['rows'][3]['ar']['status'] && 0 === $r['rows'][3]['ar']['id'] );
check( 'worst problem wins (11: critical beats warning)', 'critical' === $r['rows'][1]['ar']['status'] );
check( 'a warning alone shows as warning (12)', 'warning' === $r['rows'][2]['ar']['status'] );
check( 'clean page is good (1 english)', 'good' === $r['rows'][1]['en']['status'] );
check( 'arabic-only page: english is missing, arabic is good', 'missing' === $r['rows'][99]['en']['status'] && 'good' === $r['rows'][99]['ar']['status'] );
check( 'translations are not listed twice', ! isset( $r['rows'][11] ) && ! isset( $r['rows'][12] ) );
check( 'no row is complete here', 0 === $r['complete'] );

// A draft translation (not published) counts as missing; a clean fully translated page is complete.
$r = C::compute( array( 1, 2, 3, 11 ), array( 'en' => 'English', 'ar' => 'العربية' ), 'en', $lof, $tof, array() );
check( 'unpublished translation is missing', 'missing' === $r['rows'][2]['ar']['status'] );
check( 'a page that is good everywhere is complete (page 1)', 1 === $r['complete'] );
exit( $failed ? 1 : 0 );
