<?php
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

$failed = 0;
foreach ( $cases as $name => $case ) {
	$ok = $case[0] === $case[1];
	echo ( $ok ? 'PASS ' : 'FAIL ' ) . $name . ( $ok ? '' : ' (got ' . json_encode( $case[0] ) . ')' ) . "\n";
	$failed += $ok ? 0 : 1;
}
exit( $failed ? 1 : 0 );
