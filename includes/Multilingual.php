<?php
/**
 * Reads the site's languages from Polylang or WPML. This plugin never keeps a language list of its own.
 *
 * @package SiteOwnerSEO
 */

declare( strict_types=1 );

namespace SiteOwnerSEO;

defined( 'ABSPATH' ) || exit;

/**
 * Both Polylang and WPML keep every translation as its own page, so the SEO values of each language are
 * saved on that language's own page. This class only asks which languages exist, which language a page
 * belongs to and which page is its translation in another language. It never changes any of that (ML-07).
 */
final class Multilingual {

	public const USER_META = 'sos_lang';

	public const ALL = 'all';

	private const RTL = array( 'ar', 'he', 'fa', 'ur', 'ps', 'sd', 'ug', 'yi', 'dv', 'ku' );

	/**
	 * @var array<int,string>
	 */
	private static array $page_lang = array();

	/**
	 * Which supported system is active: polylang, wpml or none.
	 *
	 * @return string
	 */
	public static function system(): string {
		if ( function_exists( 'pll_languages_list' ) && function_exists( 'pll_get_post_language' ) ) {
			return 'polylang';
		}
		if ( defined( 'ICL_SITEPRESS_VERSION' ) || has_filter( 'wpml_active_languages' ) ) {
			return 'wpml';
		}
		return 'none';
	}

	/**
	 * Name of a translation plugin that is active but not supported, or an empty string (ML-13).
	 *
	 * @return string
	 */
	public static function unsupported(): string {
		if ( 'none' !== self::system() ) {
			return '';
		}
		if ( class_exists( 'TRP_Translate_Press' ) ) {
			return 'TranslatePress';
		}
		if ( defined( 'WEGLOT_VERSION' ) ) {
			return 'Weglot';
		}
		return '';
	}

	/**
	 * Name of the active supported plugin, for messages.
	 *
	 * @return string
	 */
	public static function plugin_name(): string {
		$system = self::system();
		return 'polylang' === $system ? 'Polylang' : ( 'wpml' === $system ? 'WPML' : '' );
	}

	/**
	 * Languages of the site, each under its own code with its own name (for example العربية, Français).
	 *
	 * @return array<string,string> Code => name written in that language.
	 */
	public static function languages(): array {
		$system = self::system();
		$found  = array();
		if ( 'polylang' === $system ) {
			$codes = (array) pll_languages_list( array( 'fields' => 'slug' ) );
			$names = (array) pll_languages_list( array( 'fields' => 'name' ) );
			foreach ( array_values( $codes ) as $i => $code ) {
				$found[ (string) $code ] = (string) ( array_values( $names )[ $i ] ?? $code );
			}
		} elseif ( 'wpml' === $system ) {
			$list = apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) );
			foreach ( is_array( $list ) ? $list : array() as $code => $info ) {
				$found[ (string) $code ] = (string) ( is_array( $info ) ? ( $info['native_name'] ?? $code ) : $code );
			}
		}
		return $found;
	}

	/**
	 * True when this plugin should show language controls: a supported system with at least two languages (ML-01).
	 *
	 * @return bool
	 */
	public static function active(): bool {
		return count( self::languages() ) > 1;
	}

	/**
	 * The site's main language code.
	 *
	 * @return string
	 */
	public static function default_language(): string {
		$system = self::system();
		$code   = '';
		if ( 'polylang' === $system && function_exists( 'pll_default_language' ) ) {
			$code = (string) pll_default_language( 'slug' );
		} elseif ( 'wpml' === $system ) {
			$code = (string) apply_filters( 'wpml_default_language', null );
		}
		$languages = self::languages();
		if ( '' === $code || ! isset( $languages[ $code ] ) ) {
			$code = (string) ( array_key_first( $languages ) ?? '' );
		}
		return $code;
	}

	/**
	 * Language code of a page, or an empty string when it has none.
	 *
	 * @param int $post_id Page ID.
	 * @return string
	 */
	public static function post_language( int $post_id ): string {
		if ( isset( self::$page_lang[ $post_id ] ) ) {
			return self::$page_lang[ $post_id ];
		}
		$system = self::system();
		$code   = '';
		if ( 'polylang' === $system ) {
			$value = pll_get_post_language( $post_id, 'slug' );
			$code  = is_string( $value ) ? $value : '';
		} elseif ( 'wpml' === $system ) {
			$details = apply_filters( 'wpml_post_language_details', null, $post_id );
			$code    = is_array( $details ) ? (string) ( $details['language_code'] ?? '' ) : '';
		}
		self::$page_lang[ $post_id ] = $code;
		return $code;
	}

	/**
	 * The page that is this page's translation in another language, or 0 when there is none.
	 *
	 * @param int    $post_id Page ID.
	 * @param string $lang    Wanted language code.
	 * @return int
	 */
	public static function translation( int $post_id, string $lang ): int {
		if ( self::post_language( $post_id ) === $lang ) {
			return $post_id;
		}
		$system = self::system();
		$found  = 0;
		if ( 'polylang' === $system && function_exists( 'pll_get_post' ) ) {
			$found = (int) pll_get_post( $post_id, $lang );
		} elseif ( 'wpml' === $system ) {
			$type  = (string) get_post_type( $post_id );
			$found = (int) apply_filters( 'wpml_object_id', $post_id, $type, false, $lang );
		}
		return $found;
	}

	/**
	 * Start of the web address of a language (its home page), for telling which language a canonical belongs to.
	 *
	 * @param string $lang Language code.
	 * @return string
	 */
	public static function home_url( string $lang ): string {
		$system = self::system();
		$url    = '';
		if ( 'polylang' === $system && function_exists( 'pll_home_url' ) ) {
			$url = (string) pll_home_url( $lang );
		} elseif ( 'wpml' === $system ) {
			$url = (string) apply_filters( 'wpml_permalink', home_url( '/' ), $lang );
		}
		return '' !== $url ? trailingslashit( $url ) : trailingslashit( home_url( '/' ) );
	}

	/**
	 * Whether a language is written right to left.
	 *
	 * @param string $code Language code.
	 * @return bool
	 */
	public static function is_rtl( string $code ): bool {
		return in_array( strtolower( substr( $code, 0, 2 ) ), self::RTL, true );
	}

	/**
	 * The language the person works in: from the address, else what they chose last time, else the site's main language.
	 * "All languages" is only allowed where the caller says so (the dashboard).
	 *
	 * @param bool $allow_all Whether "all" is a valid answer.
	 * @return string Language code, or "all", or an empty string on a single-language site.
	 */
	public static function current( bool $allow_all = false ): string {
		if ( ! self::active() ) {
			return '';
		}
		$languages = self::languages();
		// Reading which language to show changes nothing, so no nonce is needed.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$asked = isset( $_GET['sos_lang'] ) ? sanitize_key( wp_unslash( (string) $_GET['sos_lang'] ) ) : '';
		if ( '' !== $asked && ( isset( $languages[ $asked ] ) || self::ALL === $asked ) ) {
			self::remember( $asked );
		} else {
			$asked = (string) get_user_meta( get_current_user_id(), self::USER_META, true );
		}
		if ( self::ALL === $asked ) {
			return $allow_all ? self::ALL : self::default_language();
		}
		return isset( $languages[ $asked ] ) ? $asked : self::default_language();
	}

	/**
	 * Remembers the choice for this person.
	 *
	 * @param string $code Language code or "all".
	 * @return void
	 */
	public static function remember( string $code ): void {
		if ( get_current_user_id() ) {
			update_user_meta( get_current_user_id(), self::USER_META, $code );
		}
	}

	/**
	 * Prints the language chooser. Up to four languages show as buttons, more as a list.
	 *
	 * @param string $page      Admin page slug.
	 * @param string $selected  Selected code or "all".
	 * @param bool   $allow_all Whether to offer "All languages".
	 * @param array  $extra     Other address parameters to keep.
	 * @return void
	 */
	public static function render_selector( string $page, string $selected, bool $allow_all, array $extra = array() ): void {
		$languages = self::languages();
		if ( count( $languages ) < 2 ) {
			return;
		}
		$options = $languages;
		if ( $allow_all ) {
			$options = array( self::ALL => __( 'All languages', 'site-owner-seo' ) ) + $options;
		}
		echo '<nav class="sos-langbar" aria-label="' . esc_attr__( 'Language', 'site-owner-seo' ) . '">';
		echo '<span class="sos-langbar-label">' . esc_html__( 'Language', 'site-owner-seo' ) . '</span>';
		if ( count( $options ) <= 5 ) {
			echo '<span class="sos-seg">';
			foreach ( $options as $code => $name ) {
				$url = add_query_arg( array_merge( array( 'page' => $page, 'sos_lang' => $code ), $extra ), admin_url( 'admin.php' ) );
				printf(
					'<a href="%1$s" class="sos-seg-item%2$s"%3$s lang="%4$s" dir="auto">%5$s</a>',
					esc_url( $url ),
					(string) $code === $selected ? ' is-on' : '',
					(string) $code === $selected ? ' aria-current="true"' : '',
					esc_attr( self::ALL === $code ? get_user_locale() : (string) $code ),
					esc_html( $name )
				);
			}
			echo '</span>';
		} else {
			echo '<form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '" class="sos-langform">';
			printf( '<input type="hidden" name="page" value="%s" />', esc_attr( $page ) );
			foreach ( $extra as $key => $value ) {
				printf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( (string) $key ), esc_attr( (string) $value ) );
			}
			echo '<select name="sos_lang" aria-label="' . esc_attr__( 'Language', 'site-owner-seo' ) . '">';
			foreach ( $options as $code => $name ) {
				printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( (string) $code ), (string) $code === $selected ? ' selected' : '', esc_html( $name ) );
			}
			echo '</select> <button type="submit" class="button">' . esc_html__( 'Show', 'site-owner-seo' ) . '</button></form>';
		}
		echo '</nav>';
	}
}
