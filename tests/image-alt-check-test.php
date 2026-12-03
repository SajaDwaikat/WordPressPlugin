<?php
if ( ! function_exists( 'wp_parse_url' ) ) { function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); } }
if ( ! function_exists( 'wp_strip_all_tags' ) ) { function wp_strip_all_tags( $t ) { return trim( strip_tags( (string) $t ) ); } }
/**
 * Unit test for ImageAltCheck. No WordPress needed.
 * Run: php tests/image-alt-check-test.php
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'HOUR_IN_SECONDS', 3600 );
require __DIR__ . '/../includes/Checks/H1Check.php';
require __DIR__ . '/../includes/Checks/ImageAltCheck.php';

use SiteOwnerSEO\Checks\ImageAltCheck as Check;

$main = static function ( string $inside ): string {
	return '<header><img src="logo.png" alt=""></header><main>' . $inside . '</main><footer><img src="f.png"></footer>';
};

$cases = array(
	'no images'                    => array( Check::analyse( '<main><p>Hi</p></main>' ), array( 'images' => 0, 'missing' => 0 ) ),
	'image with alt'               => array( Check::analyse( $main( '<img src="a.jpg" alt="A cat">' ) ), array( 'images' => 1, 'missing' => 0 ) ),
	'empty alt counts as missing'  => array( Check::analyse( $main( '<img src="a.jpg" alt="">' ) ), array( 'images' => 1, 'missing' => 1 ) ),
	'no alt attribute'             => array( Check::analyse( $main( '<img src="a.jpg">' ) ), array( 'images' => 1, 'missing' => 1 ) ),
	'spaces only'                  => array( Check::analyse( $main( '<img src="a.jpg" alt="   ">' ) ), array( 'images' => 1, 'missing' => 1 ) ),
	'single quotes'                => array( Check::analyse( $main( "<img src='a.jpg' alt='A dog'>" ) ), array( 'images' => 1, 'missing' => 0 ) ),
	'header and footer ignored'    => array( Check::analyse( $main( '<p>text</p>' ) ), array( 'images' => 0, 'missing' => 0 ) ),
	'no main: whole page counts'   => array( Check::analyse( '<img src="a.jpg">' ), array( 'images' => 1, 'missing' => 1 ) ),
	'decorative role'              => array( Check::analyse( $main( '<img src="a.jpg" alt="" role="presentation">' ) ), array( 'images' => 0, 'missing' => 0 ) ),
	'aria-hidden'                  => array( Check::analyse( $main( '<img src="a.jpg" alt="" aria-hidden="true">' ) ), array( 'images' => 0, 'missing' => 0 ) ),
	'tracking pixel'               => array( Check::analyse( $main( '<img src="p.gif" width="1" height="1">' ) ), array( 'images' => 0, 'missing' => 0 ) ),
	'lazy placeholder'             => array( Check::analyse( $main( '<img src="data:image/gif;base64,R0lG" data-src="a.jpg">' ) ), array( 'images' => 0, 'missing' => 0 ) ),
	'script text ignored'          => array( Check::analyse( $main( '<script>var a="<img src=x>";</script><img src="a.jpg" alt="ok">' ) ), array( 'images' => 1, 'missing' => 0 ) ),
	'greater-than inside alt'      => array( Check::analyse( $main( '<img src="a.jpg" alt="a > b">' ) ), array( 'images' => 1, 'missing' => 0 ) ),
	'two images, one missing'      => array( Check::analyse( $main( '<img src="a.jpg" alt="A"><img src="b.jpg" alt="">' ) ), array( 'images' => 2, 'missing' => 1 ) ),
	'uppercase tag and attribute'  => array( Check::analyse( $main( '<IMG SRC="a.jpg" ALT="Big">' ) ), array( 'images' => 1, 'missing' => 0 ) ),
	'picture/img with srcset'      => array( Check::analyse( $main( '<picture><source srcset="a.webp"><img src="a.jpg" alt="Photo" loading="lazy"></picture>' ) ), array( 'images' => 1, 'missing' => 0 ) ),
);

$scan = array(
	'total'   => 3,
	'checked' => 2,
	'unread'  => array( 9 => 'later' ),
	'pages'   => array(
		1 => array( 'h1' => 1, 'images' => 3, 'alt_missing' => 2 ),
		2 => array( 'h1' => 1, 'images' => 1, 'alt_missing' => 0 ),
	),
);
$r = Check::from_scan( $scan );
$cases['from_scan lists pages']  = array( $r['problems']['missing'], array( 1 ) );
$cases['from_scan counts']       = array( $r['counts'], array( 1 => 2 ) );
$cases['from_scan totals']       = array( array( $r['total'], $r['checked'], $r['images'] ), array( 3, 2, 4 ) );

$cases['missing_sources lists only missing'] = array( Check::missing_sources( $main( '<img src="/a.jpg" alt="ok"><img src="/b.jpg" alt=""><img src="/c.jpg">' ) ), array( '/b.jpg', '/c.jpg' ) );
$cases['missing_sources honours the limit']  = array( Check::missing_sources( $main( '<img src="/a.jpg"><img src="/b.jpg"><img src="/c.jpg">' ), 2 ), array( '/a.jpg', '/b.jpg' ) );
$cases['missing_sources ignores header']     = array( Check::missing_sources( $main( '<img src="/a.jpg" alt="x">' ) ), array() );
$cases['file name from a full address']      = array( Check::file_name( 'http://x.local/wp-content/uploads/2026/11/hero-300x200.jpg?v=2' ), 'hero-300x200.jpg' );
$cases['file name of an inline image']       = array( Check::file_name( '' ), '(inline image)' );
$r2 = Check::from_scan( array( 'total' => 1, 'checked' => 1, 'unread' => array(), 'pages' => array( 1 => array( 'h1' => 1, 'images' => 2, 'alt_missing' => 1, 'alt_srcs' => array( 'http://x.local/u/a.jpg' ) ) ) ) );
$cases['from_scan gives file names']         = array( $r2['files'], array( 1 => array( 'a.jpg' ) ) );

$cases['strip size']                  = array( Check::strip_size( 'sajaaa-1-1024x966.jpeg' ), 'sajaaa-1.jpeg' );
$cases['strip scaled']                = array( Check::strip_size( 'hero-scaled.jpg' ), 'hero.jpg' );
$cases['strip leaves normal names']   = array( Check::strip_size( 'my-photo.png' ), 'my-photo.png' );
$cases['base name from address']      = array( Check::base_name( 'https://old.com/wp-content/uploads/2026/10/Sajaaa-1-1024x966.JPEG' ), 'sajaaa-1.jpeg' );
$cases['paths from an old domain']    = array( Check::attachment_paths( 'https://old.com/wp-content/uploads/2026/10/sajaaa-1-1024x966.jpeg' ), array( '2026/10/sajaaa-1-1024x966.jpeg', '2026/10/sajaaa-1.jpeg', '2026/10/sajaaa-1-scaled.jpeg' ) );
$cases['paths: not an upload']        = array( Check::attachment_paths( 'https://x.com/theme/img/a.png' ), array() );
$cases['apply: empty alt replaced']   = array( Check::apply_alt( '<img src="/u/2026/10/a-300x200.jpg" alt="" class="x">', array( 'a.jpg' => 'A cat' ) ), '<img src="/u/2026/10/a-300x200.jpg" alt="A cat" class="x">' );
$cases['apply: missing alt added']    = array( Check::apply_alt( '<img src="/u/a.jpg">', array( 'a.jpg' => 'A cat' ) ), '<img alt="A cat" src="/u/a.jpg">' );
$cases['apply: existing alt kept']    = array( Check::apply_alt( '<img src="/u/a.jpg" alt="Old">', array( 'a.jpg' => 'New' ) ), '<img src="/u/a.jpg" alt="Old">' );
$cases['apply: other image kept']     = array( Check::apply_alt( '<img src="/u/b.jpg" alt="">', array( 'a.jpg' => 'A cat' ) ), '<img src="/u/b.jpg" alt="">' );
$cases['apply: quotes are escaped']   = array( Check::apply_alt( '<img src="a.jpg" alt="">', array( 'a.jpg' => 'The "big" one' ) ), '<img src="a.jpg" alt="The &quot;big&quot; one">' );
$cases['apply: dollar and backslash'] = array( Check::apply_alt( '<img src="a.jpg" alt="">', array( 'a.jpg' => 'Cost $1 \\ 2' ) ), '<img src="a.jpg" alt="Cost $1 \\ 2">' );
$cases['apply: arabic']               = array( Check::apply_alt( '<img src="a.jpg" alt="">', array( 'a.jpg' => 'صورة سجى' ) ), '<img src="a.jpg" alt="صورة سجى">' );
$cases['apply: no rules']             = array( Check::apply_alt( '<img src="a.jpg">', array() ), '<img src="a.jpg">' );

$failed = 0;
foreach ( $cases as $name => $case ) {
	$ok = $case[0] === $case[1];
	echo ( $ok ? 'PASS ' : 'FAIL ' ) . $name . ( $ok ? '' : ' (got ' . json_encode( $case[0] ) . ')' ) . "\n";
	$failed += $ok ? 0 : 1;
}
exit( $failed ? 1 : 0 );
