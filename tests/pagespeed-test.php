<?php
/**
 * Unit test for PageSpeed::parse(), band() and strategy(), and for the key handling in Settings::normalize().
 * Run: php tests/pagespeed-test.php
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'DAY_IN_SECONDS', 86400 );
require __DIR__ . '/../includes/Settings.php';
require __DIR__ . '/../includes/Checks/PageSpeed.php';

use SiteOwnerSEO\Checks\PageSpeed;
use SiteOwnerSEO\Settings;

$failed = 0;
function check( string $name, bool $ok ): void {
	global $failed;
	echo ( $ok ? 'PASS ' : 'FAIL ' ) . $name . "\n";
	$failed += $ok ? 0 : 1;
}

$answer = array( 'lighthouseResult' => array( 'categories' => array( 'performance' => array( 'score' => 0.87 ) ) ) );
check( 'parse 0.87', 87 === PageSpeed::parse( $answer ) );
check( 'parse rounds', 56 === PageSpeed::parse( array( 'lighthouseResult' => array( 'categories' => array( 'performance' => array( 'score' => 0.555 ) ) ) ) ) );
check( 'parse zero', 0 === PageSpeed::parse( array( 'lighthouseResult' => array( 'categories' => array( 'performance' => array( 'score' => 0 ) ) ) ) ) );
check( 'parse clamps', 100 === PageSpeed::parse( array( 'lighthouseResult' => array( 'categories' => array( 'performance' => array( 'score' => 1.4 ) ) ) ) ) );
check( 'parse missing', null === PageSpeed::parse( array( 'error' => 'x' ) ) );
check( 'parse not array', null === PageSpeed::parse( 'oops' ) );
check( 'parse null score', null === PageSpeed::parse( array( 'lighthouseResult' => array( 'categories' => array( 'performance' => array( 'score' => null ) ) ) ) ) );

check( 'band 90 good', 'good' === PageSpeed::band( 90 ) );
check( 'band 89 warning', 'warning' === PageSpeed::band( 89 ) );
check( 'band 50 warning', 'warning' === PageSpeed::band( 50 ) );
check( 'band 49 critical', 'critical' === PageSpeed::band( 49 ) );

check( 'strategy desktop', 'desktop' === PageSpeed::strategy( 'desktop' ) );
check( 'strategy default', 'mobile' === PageSpeed::strategy( 'anything' ) );

// Key handling.
$cur = array( 'editors_can_use_form' => true, 'delete_on_uninstall' => false, 'psi_key' => 'OLDKEY1234' );
check( 'blank keeps key', 'OLDKEY1234' === Settings::normalize( array( 'psi_key' => '' ), $cur )['psi_key'] );
check( 'missing keeps key', 'OLDKEY1234' === Settings::normalize( array(), $cur )['psi_key'] );
check( 'new key replaces', 'NEWkey-9_x' === Settings::normalize( array( 'psi_key' => ' NEWkey-9_x ' ), $cur )['psi_key'] );
check( 'bad characters dropped', 'abcscript123' === Settings::normalize( array( 'psi_key' => 'abc<script>123' ), array() )['psi_key'] );
check( 'remove clears', '' === Settings::normalize( array( 'psi_key_remove' => '1', 'psi_key' => 'zzz' ), $cur )['psi_key'] );

exit( $failed ? 1 : 0 );
