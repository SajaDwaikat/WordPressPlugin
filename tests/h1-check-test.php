<?php
if ( ! function_exists( 'wp_parse_url' ) ) { function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); } }
if ( ! function_exists( 'wp_strip_all_tags' ) ) { function wp_strip_all_tags( $t ) { return trim( strip_tags( (string) $t ) ); } }
/**
 * Unit test for H1Check::count_h1() and classify(). No WordPress needed.
 * Run: php tests/h1-check-test.php
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'HOUR_IN_SECONDS', 3600 );
require __DIR__ . '/../includes/Checks/H1Check.php';

use SiteOwnerSEO\Checks\H1Check as Check;

$cases = array(
	'no heading'              => array( Check::count_h1( '<h2>Hi</h2><p>x</p>' ), 0 ),
	'one heading'             => array( Check::count_h1( '<h1>Hi</h1>' ), 1 ),
	'with class'              => array( Check::count_h1( '<h1 class="wp-block-post-title">Hi</h1>' ), 1 ),
	'two headings'            => array( Check::count_h1( '<h1>A</h1><h1>B</h1>' ), 2 ),
	'capital tag'             => array( Check::count_h1( '<H1>Hi</H1>' ), 1 ),
	'ignores script text'     => array( Check::count_h1( '<script>var a="<h1>x</h1>";</script><h1>Hi</h1>' ), 1 ),
	'ignores comments'        => array( Check::count_h1( '<!-- <h1>old</h1> --><h1>Hi</h1>' ), 1 ),
	'h10 is not an h1'        => array( Check::count_h1( '<h10>x</h10>' ), 0 ),
	'header tag is not h1'    => array( Check::count_h1( '<header>x</header>' ), 0 ),
	'classify 0'              => array( Check::classify( 0 ), 'missing' ),
	'classify 1'              => array( Check::classify( 1 ), 'ok' ),
	'classify 3'              => array( Check::classify( 3 ), 'multiple' ),
);

$scan = array(
	'total'   => 4,
	'checked' => 3,
	'unread'  => array( 4 => 'HTTP 404' ),
	'pages'   => array(
		1 => array( 'h1' => 1, 'images' => 0, 'alt_missing' => 0 ),
		2 => array( 'h1' => 0, 'images' => 0, 'alt_missing' => 0 ),
		3 => array( 'h1' => 2, 'images' => 0, 'alt_missing' => 0 ),
	),
);
$r = Check::from_scan( $scan );
$cases['from_scan missing']  = array( $r['problems']['missing'], array( 2 ) );
$cases['from_scan multiple'] = array( $r['problems']['multiple'], array( 3 ) );
$cases['from_scan unread']   = array( $r['unread'], array( 4 => 'HTTP 404' ) );

$failed = 0;
foreach ( $cases as $name => $case ) {
	$ok = $case[0] === $case[1];
	echo ( $ok ? 'PASS ' : 'FAIL ' ) . $name . ( $ok ? '' : ' (got ' . var_export( $case[0], true ) . ')' ) . "\n";
	$failed += $ok ? 0 : 1;
}
exit( $failed ? 1 : 0 );
