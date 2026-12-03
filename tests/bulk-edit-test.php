<?php
if ( ! function_exists( 'wp_parse_url' ) ) { function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); } }
if ( ! function_exists( 'wp_strip_all_tags' ) ) { function wp_strip_all_tags( $t ) { return trim( strip_tags( (string) $t ) ); } }
/**
 * Unit test for BulkEdit (the Bulk editor's logic). Run: php tests/bulk-edit-test.php
 */
define( 'ABSPATH', __DIR__ . '/' );
require __DIR__ . '/../includes/BulkEdit.php';
use SiteOwnerSEO\BulkEdit as B;

$failed = 0;
function check( string $n, bool $ok ): void { global $failed; echo ( $ok ? 'PASS ' : 'FAIL ' ) . $n . "\n"; $failed += $ok ? 0 : 1; }

check( 'empty', 'empty' === B::length_state( '   ', 30, 60 ) );
check( 'too short', 'too_short' === B::length_state( str_repeat( 'a', 29 ), 30, 60 ) );
check( 'good at the limits', 'good' === B::length_state( str_repeat( 'a', 30 ), 30, 60 ) && 'good' === B::length_state( str_repeat( 'a', 60 ), 30, 60 ) );
check( 'too long', 'too_long' === B::length_state( str_repeat( 'a', 61 ), 30, 60 ) );
check( 'arabic counted in characters not bytes', 'good' === B::length_state( str_repeat( 'م', 40 ), 30, 60 ) );

check( 'nothing wrong', array() === B::problems( str_repeat( 'a', 40 ), str_repeat( 'b', 100 ) ) );
check( 'no title and no description', array( 'title_missing', 'description_missing' ) === B::problems( '', '' ) );
check( 'title too long, description too short', array( 'title_too_long', 'description_too_short' ) === B::problems( str_repeat( 'a', 70 ), str_repeat( 'b', 20 ) ) );

// English 1, 2, 3 ; Arabic 11 (of 1), 12 (of 2), 99 (Arabic only). Page 3 has no Arabic copy.
$lang = array( 1 => 'en', 2 => 'en', 3 => 'en', 11 => 'ar', 12 => 'ar', 99 => 'ar' );
$map  = array( 1 => array( 'ar' => 11 ), 2 => array( 'ar' => 12 ), 11 => array( 'en' => 1 ), 12 => array( 'en' => 2 ) );
$lof  = static fn( int $id ): string => $lang[ $id ] ?? '';
$tof  = static fn( int $id, string $c ): int => $map[ $id ][ $c ] ?? 0;
$all  = array( 1, 2, 3, 11, 12, 99 );
$codes = array( 'en', 'ar' );

$en = B::rows_for_language( $all, 'en', 'en', $lof, $tof, $codes );
check( 'english tab: its 3 pages plus the arabic-only page as missing', array( 1, 2, 3, 99 ) === array_column( $en, 'id' ) && array( false, false, false, true ) === array_column( $en, 'missing' ) );
$ar = B::rows_for_language( $all, 'ar', 'en', $lof, $tof, $codes );
check( 'arabic tab: its 3 pages plus english page 3 as missing', array( 3, 11, 12, 99 ) === array_column( $ar, 'id' ) && array( true, false, false, false ) === array_column( $ar, 'missing' ) );
$fr = B::rows_for_language( $all, 'fr', 'en', $lof, $tof, array( 'en', 'ar', 'fr' ) );
check( 'a language with no pages lists each group once, as missing', 4 === count( $fr ) && ! in_array( false, array_column( $fr, 'missing' ), true ) );
check( 'groups are not listed twice (1 and 11 are one group)', ! ( in_array( 1, array_column( $fr, 'id' ), true ) && in_array( 11, array_column( $fr, 'id' ), true ) ) );

$c = B::parse_changes( '{"12":{"title":"A","description":"B"},"x":{"title":"A","description":"B"},"13":"no","14":{"title":1,"description":"B"},"-5":{"title":"A","description":"B"}}' );
check( 'only the well-formed change is kept', array( 12 ) === array_keys( $c ) && 'A' === $c[12]['title'] );
check( 'garbage gives no changes', array() === B::parse_changes( 'not json' ) && array() === B::parse_changes( '"x"' ) );
exit( $failed ? 1 : 0 );
