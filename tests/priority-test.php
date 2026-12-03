<?php
if ( ! function_exists( 'wp_parse_url' ) ) { function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); } }
if ( ! function_exists( 'wp_strip_all_tags' ) ) { function wp_strip_all_tags( $t ) { return trim( strip_tags( (string) $t ) ); } }
/**
 * Unit test for Priority::rank(). No WordPress needed.
 * Run: php tests/priority-test.php
 */

define( 'ABSPATH', __DIR__ . '/' );
require __DIR__ . '/../includes/Checks/Priority.php';

use SiteOwnerSEO\Checks\Priority;

$failed = 0;
function check( string $name, bool $ok ): void {
	global $failed;
	echo ( $ok ? 'PASS ' : 'FAIL ' ) . $name . "\n";
	$failed += $ok ? 0 : 1;
}

// The plan's example: a missing description on the home page (3 x 3 x 30 = 270) beats a short title on an ordinary page (1 x 1 x 30).
$all = array(
	array( 'key' => 'title_too_short', 'count' => 1, 'post_ids' => array( 5 ) ),
	array( 'key' => 'meta_missing', 'count' => 1, 'post_ids' => array( 9 ) ),
);
$r = Priority::rank( $all, array( 9 => 3 ) );
check( 'home page first', 9 === $r[0]['post_id'] && 270 === $r[0]['priority'] );
check( 'second is the warning', 5 === $r[1]['post_id'] && 30 === $r[1]['priority'] );

// More than five pages with the same problem become one grouped item.
$r = Priority::rank( array( array( 'key' => 'meta_missing', 'count' => 6, 'post_ids' => array( 1, 2, 3, 4, 5, 6 ) ) ), array() );
check( 'grouped into one', 1 === count( $r ) && $r[0]['grouped'] && 6 === $r[0]['count'] && 1 === $r[0]['post_id'] );

// At most two issues per page.
$all = array(
	array( 'key' => 'meta_missing', 'count' => 1, 'post_ids' => array( 3 ) ),
	array( 'key' => 'title_missing', 'count' => 1, 'post_ids' => array( 3 ) ),
	array( 'key' => 'h1_missing', 'count' => 1, 'post_ids' => array( 3 ) ),
	array( 'key' => 'noindex_page', 'count' => 1, 'post_ids' => array( 4 ) ),
);
$r      = Priority::rank( $all, array() );
$on_p3  = array_filter( $r, static fn( $i ) => 3 === $i['post_id'] );
check( 'two per page at most', 2 === count( $on_p3 ) );

// Missing fields win ties, then the lowest post ID; the order is the same every time.
$all = array(
	array( 'key' => 'meta_too_long', 'count' => 1, 'post_ids' => array( 2 ) ),
	array( 'key' => 'title_too_long', 'count' => 1, 'post_ids' => array( 1 ) ),
);
$a = Priority::rank( $all, array() );
$b = Priority::rank( array_reverse( $all ), array() );
check( 'stable order', $a === $b && 1 === $a[0]['post_id'] );

// Filtering by severity.
$all = array(
	array( 'key' => 'meta_missing', 'count' => 1, 'post_ids' => array( 1 ) ),
	array( 'key' => 'meta_too_long', 'count' => 1, 'post_ids' => array( 2 ) ),
);
$r = Priority::rank( $all, array(), 5, 'warning' );
check( 'warning filter', 1 === count( $r ) && 2 === $r[0]['post_id'] );
check( 'limit', 2 === count( Priority::rank( array( array( 'key' => 'h1_missing', 'count' => 3, 'post_ids' => array( 1, 2, 3 ) ) ), array(), 2 ) ) );

exit( $failed ? 1 : 0 );
