<?php
/**
 * Detects other SEO plugins that would print the same tags.
 *
 * @package SiteOwnerSEO
 */

declare( strict_types=1 );

namespace SiteOwnerSEO;

defined( 'ABSPATH' ) || exit;

/**
 * Two SEO plugins printing a title, description and canonical on the same page gives search engines
 * two answers. When another SEO plugin is active it keeps control of the live pages and this plugin
 * stops printing, so nothing is doubled.
 */
final class Compatibility {

	/**
	 * Constant each known SEO plugin defines => its name.
	 */
	public const KNOWN = array(
		'WPSEO_VERSION'                 => 'Yoast SEO',
		'RANK_MATH_VERSION'             => 'Rank Math SEO',
		'AIOSEO_VERSION'                => 'All in One SEO',
		'SEOPRESS_VERSION'              => 'SEOPress',
		'THE_SEO_FRAMEWORK_VERSION'     => 'The SEO Framework',
		'SMARTCRAWL_VERSION'            => 'SmartCrawl',
	);

	/**
	 * Names of the other SEO plugins that are active. Pure PHP when a lookup is given, so it can be tested.
	 *
	 * @param callable|null $is_defined Takes a constant name and says whether it exists. Defaults to PHP's defined().
	 * @return string[]
	 */
	public static function active_plugins( ?callable $is_defined = null ): array {
		$is_defined = $is_defined ?? 'defined';
		$found      = array();
		foreach ( self::KNOWN as $constant => $name ) {
			if ( $is_defined( $constant ) ) {
				$found[] = $name;
			}
		}
		return $found;
	}

	/**
	 * Whether this plugin may print the saved title, description and canonical on live pages.
	 * Developers can force it with the `sos_output_enabled` filter.
	 *
	 * @return bool
	 */
	public static function output_enabled(): bool {
		return (bool) apply_filters( 'sos_output_enabled', array() === self::active_plugins() );
	}

	/**
	 * Prints a warning on the plugin's own pages when another SEO plugin is active.
	 *
	 * @return void
	 */
	public static function render_notice(): void {
		$unsupported = Multilingual::unsupported();
		if ( '' !== $unsupported ) {
			printf(
				'<div class="notice notice-warning"><p>%s</p></div>',
				esc_html(
					sprintf(
						/* translators: %s: name of the translation plugin */
						__( '%s is active, but Site Owner SEO works with Polylang and WPML only. Your site is treated as single-language: saving affects only the page you are editing, and you manage each translation yourself.', 'site-owner-seo' ),
						$unsupported
					)
				)
			);
		}
		$others = self::active_plugins();
		if ( ! $others || self::output_enabled() ) {
			return;
		}

		printf(
			'<div class="notice notice-warning"><p>%s</p></div>',
			esc_html(
				sprintf(
					/* translators: %s: names of the other SEO plugins, separated by commas */
					__( '%s is active. To avoid showing your titles, descriptions and canonical addresses twice, Site Owner SEO is not printing them on your live pages. The dashboard and the form still work, but the values you save here will not appear on your site until you turn the other SEO plugin off.', 'site-owner-seo' ),
					implode( ', ', $others )
				)
			)
		);
	}
}
