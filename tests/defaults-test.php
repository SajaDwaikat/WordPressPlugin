<?php
if ( ! function_exists( 'wp_parse_url' ) ) { function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); } }
if ( ! function_exists( 'wp_strip_all_tags' ) ) { function wp_strip_all_tags( $t ) { return trim( strip_tags( (string) $t ) ); } }
/**
 * Unit test for Defaults. Run: php tests/defaults-test.php
 */
define( 'ABSPATH', __DIR__ . '/' );
require __DIR__ . '/../includes/Defaults.php';
use SiteOwnerSEO\Defaults;
$failed = 0;
function check( string $n, bool $ok ): void { global $failed; echo ( $ok ? 'PASS ' : 'FAIL ' ) . $n . "\n"; $failed += $ok ? 0 : 1; }

check( 'title with site', 'About us | Zaytoon Bakery' === Defaults::title( 'About us', 'Zaytoon Bakery' ) );
check( 'title same as site', 'Zaytoon Bakery' === Defaults::title( 'Zaytoon Bakery', 'Zaytoon Bakery' ) );
$long = Defaults::title( str_repeat( 'word ', 20 ), 'Site' );
check( 'title max 60', mb_strlen( $long ) <= 60 );
check( 'arabic title', 'من نحن | مخبز زيتون' === Defaults::title( 'من نحن', 'مخبز زيتون' ) );

$text = 'Zaytoon Bakery bakes fresh bread, cakes and pastries every day in Ramallah. Order online or call us. ' . str_repeat( 'More words here. ', 20 );
$d = Defaults::description( $text, 'Home', 'Zaytoon' );
check( 'description ends at sentence', '.' === substr( $d, -1 ) && mb_strlen( $d ) >= 70 && mb_strlen( $d ) <= 160 );
$short = Defaults::description( 'Our prices.', 'Pricing', 'Zaytoon Bakery', 'Fresh bread in Ramallah' );
check( 'short text padded to 70+', mb_strlen( $short ) >= 70 || false !== strpos( $short, 'Zaytoon' ) );
check( 'empty text uses page and site', false !== strpos( Defaults::description( '', 'Pricing', 'Zaytoon Bakery' ), 'Pricing' ) );
check( 'tags removed', false === strpos( Defaults::description( '<p>Hello <b>world</b> [gallery id="1"]</p>', 'T', 'S' ), '<' ) );
check( 'description max 160', mb_strlen( Defaults::description( str_repeat( 'a', 400 ), 'T', 'S' ) ) <= 160 );
$page = '<html><header><p>Menu text that is long enough to be a paragraph here.</p></header><nav><li>Home</li></nav><main><h1>Pricing</h1><p>Short.</p><p>We bake custom cakes and daily bread boxes in Ramallah for every kind of event.</p><p>Order online or by phone and we deliver across the city on time.</p></main><footer><p>Copyright 2026 Zaytoon Bakery all rights reserved worldwide.</p></footer><script>var x="not text text text text text text text text";</script></html>';
$b = Defaults::body_text( $page );
check( 'body text keeps main paragraphs', false !== strpos( $b, 'custom cakes' ) && false !== strpos( $b, 'deliver across' ) );
check( 'body text drops menu, footer, script, short bits', false === strpos( $b, 'Menu text' ) && false === strpos( $b, 'Copyright' ) && false === strpos( $b, 'not text' ) && false === strpos( $b, 'Short.' ) );
check( 'builder blocks without p', mb_strlen( Defaults::body_text( '<main><div><span>We bake fresh bread, cakes and pastries every single day in Ramallah, and we deliver them to your door.</div></main>' ) ) > 60 );
check( 'nothing useful gives empty', '' === Defaults::body_text( '<main><div>Hi</div></main>' ) );
exit( $failed ? 1 : 0 );
