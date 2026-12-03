<?php
if ( ! function_exists( 'wp_parse_url' ) ) { function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); } }
if ( ! function_exists( 'wp_strip_all_tags' ) ) { function wp_strip_all_tags( $t ) { return trim( strip_tags( (string) $t ) ); } }
/**
 * Unit test for Multilingual, with stand-ins for Polylang and WPML. Run: php tests/multilingual-test.php
 * (WPML case is run in a second process: php tests/multilingual-test.php wpml)
 */
define( 'ABSPATH', __DIR__ . '/' );
$mode = $argv[1] ?? 'polylang';
$GLOBALS['filters'] = array();
function has_filter( $name ) { return isset( $GLOBALS['filters'][ $name ] ); }
function apply_filters( $name, $value, ...$args ) { return isset( $GLOBALS['filters'][ $name ] ) ? call_user_func( $GLOBALS['filters'][ $name ], $value, ...$args ) : $value; }
function get_post_type( $id ) { return 'page'; }
function home_url( $p = '' ) { return 'https://example.com' . $p; }
function trailingslashit( $s ) { return rtrim( $s, '/' ) . '/'; }
if ( 'polylang' === $mode ) {
	function pll_languages_list( $a = array() ) { return 'name' === ( $a['fields'] ?? '' ) ? array( 'English', 'العربية', 'Français' ) : array( 'en', 'ar', 'fr' ); }
	function pll_get_post_language( $id, $f = 'slug' ) { return array( 1 => 'en', 2 => 'ar', 3 => 'fr' )[ $id ] ?? false; }
	function pll_default_language( $f = 'slug' ) { return 'en'; }
	function pll_get_post( $id, $lang ) { $map = array( 1 => array( 'ar' => 2 ), 2 => array( 'en' => 1 ) ); return $map[ $id ][ $lang ] ?? 0; }
	function pll_home_url( $l ) { return 'en' === $l ? 'https://example.com/' : 'https://example.com/' . $l . '/'; }
} elseif ( 'custom' === $mode ) {
	$GLOBALS['filters']['site_owner_seo_site_languages'] = function () { return array( 'en' => 'English', 'ar' => 'العربية' ); };
	$GLOBALS['filters']['site_owner_seo_default_language'] = function () { return 'en'; };
	$GLOBALS['filters']['site_owner_seo_post_language'] = function ( $v, $id ) { return 1 === $id ? 'en' : 'ar'; };
	$GLOBALS['filters']['site_owner_seo_post_translation'] = function ( $v, $id, $lang ) { return 1 === $id && 'ar' === $lang ? 2 : 0; };
	$GLOBALS['filters']['site_owner_seo_language_home'] = function ( $v, $lang ) { return 'ar' === $lang ? 'https://example.com/ar/' : 'https://example.com/'; };
} else {
	$GLOBALS['filters']['wpml_active_languages'] = function () { return array( 'en' => array( 'native_name' => 'English' ), 'ar' => array( 'native_name' => 'العربية' ) ); };
	$GLOBALS['filters']['wpml_default_language'] = function () { return 'ar'; };
	$GLOBALS['filters']['wpml_post_language_details'] = function ( $v, $id ) { return array( 'language_code' => 1 === $id ? 'en' : 'ar' ); };
	$GLOBALS['filters']['wpml_object_id'] = function ( $id, $type, $ret, $lang ) { return 1 === $id && 'ar' === $lang ? 2 : null; };
	$GLOBALS['filters']['wpml_permalink'] = function ( $url, $lang ) { return 'ar' === $lang ? 'https://example.com/ar/' : $url; };
}
require __DIR__ . '/../includes/Multilingual.php';
use SiteOwnerSEO\Multilingual as M;
$failed = 0;
function check( string $n, bool $ok ): void { global $failed; echo ( $ok ? 'PASS ' : 'FAIL ' ) . $n . "\n"; $failed += $ok ? 0 : 1; }

check( 'system detected', $mode === M::system() );
$l = M::languages();
check( 'languages with own names', isset( $l['ar'] ) && 'العربية' === $l['ar'] && count( $l ) === ( 'polylang' === $mode ? 3 : 2 ) );
check( 'active with 2+ languages', M::active() );
check( 'default language', ( in_array( $mode, array( 'polylang', 'custom' ), true ) ? 'en' : 'ar' ) === M::default_language() );
check( 'page language', 'en' === M::post_language( 1 ) );
check( 'translation found', 2 === M::translation( 1, 'ar' ) );
check( 'translation of itself', 1 === M::translation( 1, 'en' ) );
check( 'missing translation is 0', 0 === M::translation( 1, 'fr' ) || ( 'wpml' === $mode && 0 === M::translation( 1, 'en-x' ) ) );
check( 'language home address', 'https://example.com/ar/' === M::home_url( 'ar' ) );
check( 'rtl', M::is_rtl( 'ar' ) && M::is_rtl( 'he-IL' ) && ! M::is_rtl( 'fr' ) );
exit( $failed ? 1 : 0 );
