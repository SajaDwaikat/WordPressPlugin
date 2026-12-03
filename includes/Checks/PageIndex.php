<?php
/**
 * One shared, cheap way to list the published pages and read the plugin's saved values for all of them.
 *
 * @package SiteOwnerSEO
 */

declare( strict_types=1 );

namespace SiteOwnerSEO\Checks;

use SiteOwnerSEO\Multilingual;
use SiteOwnerSEO\PostTypes;

defined( 'ABSPATH' ) || exit;

/**
 * Every check needs the same list of pages and the saved values. Asking the database once per page makes the
 * dashboard slow on a big website, so the list and each saved value are loaded with one question and kept for
 * the rest of the request.
 */
final class PageIndex {

	/**
	 * Cached page IDs.
	 *
	 * @var int[]|null
	 */
	private static ?array $ids = null;

	/**
	 * Cached meta values.
	 *
	 * @var array<string,array<int,string>>
	 */
	private static array $meta = array();

	/**
	 * Cached scope.
	 *
	 * @var array<int,string>|null
	 */
	private static ?array $modified = null;

	/**
	 * Language the checks are limited to, or an empty string for all languages.
	 *
	 * @var string
	 */
	private static string $scope = '';

	/**
	 * Limits every check to one language (ML-09). An empty string means all languages.
	 *
	 * @param string $lang Language code or an empty string.
	 * @return void
	 */
	public static function scope( string $lang ): void {
		if ( $lang !== self::$scope ) {
			self::$scope = $lang;
			self::$ids   = null;
		}
	}

	/**
	 * IDs of all published pages and posts, sorted by title.
	 *
	 * @return int[]
	 */
	public static function ids(): array {
		if ( null === self::$ids ) {
			self::$ids = array_map(
				'intval',
				get_posts(
					array(
						'post_type'      => PostTypes::supported(),
						'post_status'    => 'publish',
						'fields'         => 'ids',
						'posts_per_page' => -1,
						'orderby'        => 'title',
						'order'          => 'ASC',
						'no_found_rows'  => true,
					)
				)
			);
			if ( '' !== self::$scope && Multilingual::active() ) {
				self::$ids = array_values(
					array_filter(
						self::$ids,
						static function ( $id ) {
							return Multilingual::post_language( $id ) === self::$scope;
						}
					)
				);
			}
		}
		return self::$ids;
	}

	/**
	 * One saved value for every page that has it, from a single database question.
	 *
	 * @param string $key Post meta key.
	 * @return array<int,string> Page ID => value. Pages without the value are not in the list.
	 */
	public static function meta( string $key ): array {
		if ( ! isset( self::$meta[ $key ] ) ) {
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s ORDER BY meta_id ASC", $key ) );

			$values = array();
			foreach ( (array) $rows as $row ) {
				$id = (int) $row->post_id;
				if ( ! isset( $values[ $id ] ) ) { // The first value wins, like get_post_meta() with a single value.
					$values[ $id ] = (string) $row->meta_value;
				}
			}
			self::$meta[ $key ] = $values;
		}
		return self::$meta[ $key ];
	}

	/**
	 * When each published page was last changed (GMT), from a single database question.
	 *
	 * @return array<int,string> Page ID => date.
	 */
	public static function modified(): array {
		if ( null === self::$modified ) {
			global $wpdb;
			self::$modified = array();
			$types          = PostTypes::supported();
			if ( $types ) {
				$marks = implode( ',', array_fill( 0, count( $types ), '%s' ) );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
				$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_modified_gmt FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ($marks)", $types ) );
				foreach ( (array) $rows as $row ) {
					self::$modified[ (int) $row->ID ] = (string) $row->post_modified_gmt;
				}
			}
		}
		return self::$modified;
	}
}
