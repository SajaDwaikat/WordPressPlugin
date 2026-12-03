<?php
if ( ! function_exists( 'wp_parse_url' ) ) { function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); } }
if ( ! function_exists( 'wp_strip_all_tags' ) ) { function wp_strip_all_tags( $t ) { return trim( strip_tags( (string) $t ) ); } }
/**
 * Unit test for Compatibility::active_plugins(). No WordPress needed.
 * Run: php tests/compatibility-test.php
 */

define( 'ABSPATH', __DIR__ . '/' );
require __DIR__ . '/../includes/Compatibility.php';

use SiteOwnerSEO\Compatibility as C;

$none = static function ( string $c ): bool {
	return false;
};
$only = static function ( array $names ): callable {
	return static function ( string $c ) use ( $names ): bool {
		return in_array( $c, $names, true );
	};
};

$cases = array(
	'nothing active'          => array( C::active_plugins( $none ), array() ),
	'yoast'                   => array( C::active_plugins( $only( array( 'WPSEO_VERSION' ) ) ), array( 'Yoast SEO' ) ),
	'rank math'               => array( C::active_plugins( $only( array( 'RANK_MATH_VERSION' ) ) ), array( 'Rank Math SEO' ) ),
	'two at once'             => array( C::active_plugins( $only( array( 'AIOSEO_VERSION', 'SEOPRESS_VERSION' ) ) ), array( 'All in One SEO', 'SEOPress' ) ),
	'unknown constant ignored' => array( C::active_plugins( $only( array( 'SOMETHING_ELSE' ) ) ), array() ),
	'real defined() works'    => array( C::active_plugins(), array() ),
);

$failed = 0;
foreach ( $cases as $name => $case ) {
	$ok = $case[0] === $case[1];
	echo ( $ok ? 'PASS ' : 'FAIL ' ) . $name . ( $ok ? '' : ' (got ' . json_encode( $case[0] ) . ')' ) . "\n";
	$failed += $ok ? 0 : 1;
}
exit( $failed ? 1 : 0 );
