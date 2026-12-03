<?php
if ( ! function_exists( 'wp_parse_url' ) ) { function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); } }
if ( ! function_exists( 'wp_strip_all_tags' ) ) { function wp_strip_all_tags( $t ) { return trim( strip_tags( (string) $t ) ); } }
/**
 * Unit test for the weighted score (plan, section 7). Run: php tests/score-weighted-test.php
 */
define( 'ABSPATH', __DIR__ . '/' );
require __DIR__ . '/../includes/Checks/Priority.php';
require __DIR__ . '/../includes/Checks/Score.php';
use SiteOwnerSEO\Checks\Score;

$failed = 0;
function check( string $name, bool $ok ): void { global $failed; echo ( $ok ? 'PASS ' : 'FAIL ' ) . $name . "\n"; $failed += $ok ? 0 : 1; }
function m( array $missing = array() ): array { return array( 'total' => 0, 'problems' => array( 'missing' => $missing, 'too_short' => array(), 'too_long' => array() ) ); }
function t( int $n, array $p = array() ): array { return array( 'total' => $n, 'problems' => $p + array( 'missing' => array(), 'too_short' => array(), 'too_long' => array(), 'duplicate' => array() ) ); }
function c( array $p = array() ): array { return array( 'total' => 0, 'custom' => 0, 'problems' => $p + array( 'invalid' => array(), 'other_domain' => array(), 'insecure' => array(), 'other_page' => array() ) ); }

$ids = array( 1, 2, 3, 4, 5 );
$imp = array( 1 => 3, 2 => 2 ); // home 3, menu page 2, three ordinary pages 1: total importance 8.

$r = Score::compute( m(), t( 5 ), c(), null, null, null, $imp, $ids, null );
check( 'all clean is 100', 100 === $r['score'] );

// Home page has no description: description category = 1 - 3/8 = 0.625. Titles and canonical 1.
// Weights 30 + 30 + 30: score = 100 x (30 + 30 x 0.625 + 30) / 90 = 87.5 -> 88.
$r = Score::compute( m( array( 1 ) ), t( 5 ), c(), null, null, null, $imp, $ids, null );
check( 'home page without description costs more than an ordinary page (88)', 88 === $r['score'] );

$r = Score::compute( m( array( 5 ) ), t( 5 ), c(), null, null, null, $imp, $ids, null );
check( 'an ordinary page without description: 1 - 1/8 -> 96', 96 === $r['score'] );

// A warning counts half: home title too long -> value 0.5 -> penalty 1.5 of 8 -> 0.8125.
$r = Score::compute( m(), t( 5, array( 'too_long' => array( 1 ) ) ), c(), null, null, null, $imp, $ids, null );
check( 'a warning counts half (94)', 94 === $r['score'] );

// Worst check decides: missing + too short on the same page is critical once.
$r = Score::compute( m(), t( 5, array( 'missing' => array( 5 ), 'too_short' => array( 5 ) ) ), c(), null, null, null, $imp, $ids, null );
check( 'the worst check of a page decides (96)', 96 === $r['score'] );

// Canonical counts as much as titles: home canonical invalid is exactly as bad as home title missing.
$a = Score::compute( m(), t( 5, array( 'missing' => array( 1 ) ) ), c(), null, null, null, $imp, $ids, null );
$b = Score::compute( m(), t( 5 ), c( array( 'invalid' => array( 1 ) ) ), null, null, null, $imp, $ids, null );
check( 'canonical weighs the same as titles', $a['score'] === $b['score'] );

// Speed: mobile 40 (critical 0), desktop 95 (1) -> 0.4; weight 20.
$r = Score::compute( m(), t( 5 ), c(), null, null, null, $imp, $ids, array( 'mobile' => 40, 'desktop' => 95 ) );
check( 'speed is included and says so (100 x (90 + 20 x 0.4) / 110 = 89)', 89 === $r['score'] && true === $r['speed'] );

$r = Score::compute( m(), t( 5 ), c(), null, null, null, $imp, $ids, null );
check( 'without speed it is left out', false === $r['speed'] );

$r = Score::compute( m( array( 1 ) ), t( 5 ), c(), null, null, null, null, array(), null );
check( 'without importance the old equal-weight score is kept (1 of 15 fails = 93)', 93 === $r['score'] );

exit( $failed ? 1 : 0 );
