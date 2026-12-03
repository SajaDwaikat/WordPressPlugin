<?php
if ( ! function_exists( 'wp_parse_url' ) ) { function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); } }
if ( ! function_exists( 'wp_strip_all_tags' ) ) { function wp_strip_all_tags( $t ) { return trim( strip_tags( (string) $t ) ); } }
/**
 * Unit test for NoindexCheck. No WordPress needed.
 * Run: php tests/noindex-check-test.php
 */

define( 'ABSPATH', __DIR__ . '/' );
require __DIR__ . '/../includes/Checks/H1Check.php';
require __DIR__ . '/../includes/Checks/ImageAltCheck.php';
require __DIR__ . '/../includes/Checks/NoindexCheck.php';

use SiteOwnerSEO\Checks\NoindexCheck as Check;

$cases = array(
	'plain page'                 => array( Check::html_blocks( '<head><title>x</title></head>' ), false ),
	'robots index follow'        => array( Check::html_blocks( '<meta name="robots" content="index, follow">' ), false ),
	'robots noindex'             => array( Check::html_blocks( '<meta name="robots" content="noindex">' ), true ),
	'noindex with follow'        => array( Check::html_blocks( '<meta name="robots" content="noindex, follow">' ), true ),
	'wordpress style'            => array( Check::html_blocks( "<meta name='robots' content='noindex, nofollow' />" ), true ),
	'googlebot noindex'          => array( Check::html_blocks( '<meta name="googlebot" content="noindex">' ), true ),
	'uppercase'                  => array( Check::html_blocks( '<META NAME="ROBOTS" CONTENT="NOINDEX">' ), true ),
	'none means noindex'         => array( Check::html_blocks( '<meta name="robots" content="none">' ), true ),
	'nofollow only'              => array( Check::html_blocks( '<meta name="robots" content="nofollow">' ), false ),
	'max-image-preview large'    => array( Check::html_blocks( '<meta name="robots" content="index, follow, max-image-preview:large">' ), false ),
	'other bot is not Google'    => array( Check::html_blocks( '<meta name="bingbot" content="noindex">' ), false ),
	'noindex in a comment'       => array( Check::html_blocks( '<!-- <meta name="robots" content="noindex"> -->' ), false ),
	'noindex in a script'        => array( Check::html_blocks( '<script>var a=\'<meta name="robots" content="noindex">\';</script>' ), false ),
	'description mentions it'    => array( Check::html_blocks( '<meta name="description" content="how to noindex a page">' ), false ),
	'content before name'        => array( Check::html_blocks( '<meta content="noindex" name="robots">' ), true ),
	'header noindex'             => array( Check::header_blocks( 'noindex' ), true ),
	'header noindex nofollow'    => array( Check::header_blocks( 'noindex, nofollow' ), true ),
	'header googlebot'           => array( Check::header_blocks( 'googlebot: noindex' ), true ),
	'header other bot'           => array( Check::header_blocks( 'otherbot: noindex' ), false ),
	'header several values'      => array( Check::header_blocks( array( 'nofollow', 'noindex' ) ), true ),
	'header empty'               => array( Check::header_blocks( '' ), false ),
	'header all'                 => array( Check::header_blocks( 'all' ), false ),
	'header unavailable_after'   => array( Check::header_blocks( 'unavailable_after: 25 Jun 2030 15:00:00 PST' ), false ),
);

$r = Check::from_scan(
	array(
		'total'   => 3,
		'checked' => 2,
		'pages'   => array(
			1 => array( 'noindex' => true ),
			2 => array( 'noindex' => false ),
		),
	)
);
$cases['from_scan lists pages']  = array( $r['problems']['page'], array( 1 ) );
$cases['from_scan totals']       = array( array( $r['total'], $r['checked'] ), array( 3, 2 ) );

$failed = 0;
foreach ( $cases as $name => $case ) {
	$ok = $case[0] === $case[1];
	echo ( $ok ? 'PASS ' : 'FAIL ' ) . $name . ( $ok ? '' : ' (got ' . json_encode( $case[0] ) . ')' ) . "\n";
	$failed += $ok ? 0 : 1;
}
exit( $failed ? 1 : 0 );
