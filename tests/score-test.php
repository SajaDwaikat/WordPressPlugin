<?php
if ( ! function_exists( 'wp_parse_url' ) ) { function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); } }
if ( ! function_exists( 'wp_strip_all_tags' ) ) { function wp_strip_all_tags( $t ) { return trim( strip_tags( (string) $t ) ); } }
/**
 * Unit test for Score::compute(). No WordPress needed.
 * Run: php tests/score-test.php
 */

define( 'ABSPATH', __DIR__ . '/' );
require __DIR__ . '/../includes/Checks/Score.php';

use SiteOwnerSEO\Checks\Score;

function t_meta( array $missing, array $other = array() ): array {
	return array( 'total' => 0, 'problems' => $other + array( 'missing' => $missing, 'too_short' => array(), 'too_long' => array() ) );
}
function t_titles( int $total, array $p = array() ): array {
	return array( 'total' => $total, 'problems' => $p + array( 'missing' => array(), 'too_short' => array(), 'too_long' => array(), 'duplicate' => array() ) );
}
function t_canon( array $p = array() ): array {
	return array( 'total' => 0, 'custom' => 0, 'problems' => $p + array( 'invalid' => array(), 'other_domain' => array(), 'insecure' => array(), 'other_page' => array() ) );
}

$failed = 0;
function check( string $name, bool $ok ): void {
	global $failed;
	echo ( $ok ? 'PASS ' : 'FAIL ' ) . $name . "\n";
	$failed += $ok ? 0 : 1;
}

$r = Score::compute( t_meta( array() ), t_titles( 5 ), t_canon() );
check( 'all clean is 100', 100 === $r['score'] && array() === $r['issues'] );

$r = Score::compute( t_meta( array() ), t_titles( 0 ), t_canon() );
check( 'no pages gives null score', null === $r['score'] );

$r = Score::compute( t_meta( array( 1, 2, 3, 4, 5 ) ), t_titles( 5 ), t_canon() );
check( 'every description missing: 5 of 15 fail = 67', 67 === $r['score'] );

$r = Score::compute( t_meta( array() ), t_titles( 5, array( 'too_short' => array( 1 ), 'duplicate' => array( 1 ) ) ), t_canon() );
check( 'one page with two title problems fails the title test once: 14 of 15 = 93', 93 === $r['score'] );
check( 'but lists both issues', 2 === count( $r['issues'] ) );

$r = Score::compute( t_meta( array( 1, 2, 3 ) ), t_titles( 5, array( 'too_long' => array( 4 ) ) ), t_canon( array( 'other_page' => array( 5 ) ) ) );
check( 'issues sorted by pages affected', 'meta_missing' === $r['issues'][0]['key'] && 3 === $r['issues'][0]['count'] );
check( 'tie broken by severity (title_too_long before canonical_other_page)', 'title_too_long' === $r['issues'][1]['key'] && 'canonical_other_page' === $r['issues'][2]['key'] );

$r = Score::compute( t_meta( array() ), t_titles( 10, array( 'missing' => array( 1 ), 'too_short' => array( 2, 3 ), 'too_long' => array( 4, 5, 6 ), 'duplicate' => array( 7, 8 ) ) ), t_canon( array( 'invalid' => array( 9 ), 'other_page' => array( 10 ) ) ) );
check( 'only the top 5 issues are kept', 5 === count( $r['issues'] ) && 'title_too_long' === $r['issues'][0]['key'] );

$r = Score::compute( t_meta( array(), array( 'too_short' => array( 1 ), 'too_long' => array( 1 ) ) ), t_titles( 5 ), t_canon() );
check( 'one page with a short and a long description fails once: 14 of 15 = 93', 93 === $r['score'] && 2 === count( $r['issues'] ) );

$r = Score::compute( t_meta( array(), array( 'too_short' => array( 1 ) ) ), t_titles( 5, array( 'too_short' => array( 2 ) ) ), t_canon() );
check( 'tie: meta_too_short ranks before title_too_short', 'meta_too_short' === $r['issues'][0]['key'] && 'title_too_short' === $r['issues'][1]['key'] );


function t_h1( int $checked, array $p = array() ): array {
	return array( 'total' => $checked, 'checked' => $checked, 'problems' => $p + array( 'missing' => array(), 'multiple' => array() ) );
}

$r = Score::compute( t_meta( array() ), t_titles( 5 ), t_canon(), t_h1( 5 ) );
check( 'H1 all fine is still 100', 100 === $r['score'] );

$r = Score::compute( t_meta( array() ), t_titles( 5 ), t_canon(), t_h1( 5, array( 'missing' => array( 1 ) ) ) );
check( 'one page without H1: 1 of 20 fails = 95', 95 === $r['score'] && 'h1_missing' === $r['issues'][0]['key'] );

$r = Score::compute( t_meta( array() ), t_titles( 5 ), t_canon(), t_h1( 0 ) );
check( 'pages whose H1 could not be read do not hurt the score', 100 === $r['score'] );

$r = Score::compute( t_meta( array() ), t_titles( 5 ), t_canon(), t_h1( 5, array( 'missing' => array( 1 ), 'multiple' => array( 1 ) ) ) );
check( 'a page with H1 missing and multiple fails H1 once', 95 === $r['score'] );


function t_alt( int $checked, array $missing = array() ): array {
	return array( 'total' => $checked, 'checked' => $checked, 'images' => 0, 'counts' => array(), 'problems' => array( 'missing' => $missing ) );
}

$r = Score::compute( t_meta( array() ), t_titles( 5 ), t_canon(), t_h1( 5 ), t_alt( 5 ) );
check( 'alt all fine is still 100', 100 === $r['score'] );

$r = Score::compute( t_meta( array() ), t_titles( 5 ), t_canon(), t_h1( 5 ), t_alt( 5, array( 1, 2 ) ) );
check( 'two pages with missing alt: 2 of 25 fail = 92', 92 === $r['score'] && 'alt_missing' === $r['issues'][0]['key'] );

$r = Score::compute( t_meta( array() ), t_titles( 5 ), t_canon(), t_h1( 5 ), t_alt( 0 ) );
check( 'pages whose images could not be read do not hurt the score', 100 === $r['score'] );

$r = Score::compute( t_meta( array() ), t_titles( 5 ), t_canon(), null, t_alt( 5, array( 1 ) ) );
check( 'alt works without the H1 test: 1 of 20 fails = 95', 95 === $r['score'] );

function t_noindex( int $checked, array $pages = array() ): array {
	return array( 'total' => $checked, 'checked' => $checked, 'problems' => array( 'page' => $pages ) );
}

$r = Score::compute( t_meta( array() ), t_titles( 5 ), t_canon(), t_h1( 5 ), t_alt( 5 ), t_noindex( 5 ) );
check( 'noindex all fine is still 100', 100 === $r['score'] );

$r = Score::compute( t_meta( array() ), t_titles( 5 ), t_canon(), t_h1( 5 ), t_alt( 5 ), t_noindex( 5, array( 1, 2, 3, 4, 5 ) ) );
check( 'every page noindex: 5 of 30 fail = 83', 83 === $r['score'] && 'noindex_page' === $r['issues'][0]['key'] && 5 === $r['issues'][0]['count'] );

$r = Score::compute( t_meta( array( 1 ) ), t_titles( 5 ), t_canon(), t_h1( 5 ), t_alt( 5 ), t_noindex( 5, array( 1 ) ) );
check( 'tie: noindex ranks before a missing description', 'noindex_page' === $r['issues'][0]['key'] && 'meta_missing' === $r['issues'][1]['key'] );

$r = Score::compute( t_meta( array() ), t_titles( 5 ), t_canon(), t_h1( 5 ), t_alt( 5 ), t_noindex( 0 ) );
check( 'pages that could not be read do not hurt the noindex test', 100 === $r['score'] );

exit( $failed ? 1 : 0 );
