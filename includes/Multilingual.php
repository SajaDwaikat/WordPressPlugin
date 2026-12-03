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
	 * Language of each page, by page ID.
	 *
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
		// A theme or small plugin can describe its own languages through the sos_* filters (see docs).
		if ( has_filter( 'site_owner_seo_site_languages' ) ) {
			return 'custom';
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
	 * Name to show for where the languages come from: the translation plugin, or the theme when the theme provides them.
	 *
	 * @return string
	 */
	public static function source_name(): string {
		$name = self::plugin_name();
		return '' !== $name ? $name : __( 'your theme', 'site-owner-seo' );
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
			$list = apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filter.
			foreach ( is_array( $list ) ? $list : array() as $code => $info ) {
				$found[ (string) $code ] = (string) ( is_array( $info ) ? ( $info['native_name'] ?? $code ) : $code );
			}
		} elseif ( 'custom' === $system ) {
			foreach ( (array) apply_filters( 'site_owner_seo_site_languages', array() ) as $code => $name ) {
				$found[ (string) $code ] = (string) $name;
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
			$code = (string) apply_filters( 'wpml_default_language', null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filter.
		} elseif ( 'custom' === $system ) {
			$code = (string) apply_filters( 'site_owner_seo_default_language', '' );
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
			$details = apply_filters( 'wpml_post_language_details', null, $post_id ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filter.
			$code    = is_array( $details ) ? (string) ( $details['language_code'] ?? '' ) : '';
		} elseif ( 'custom' === $system ) {
			$code = (string) apply_filters( 'site_owner_seo_post_language', '', $post_id );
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
			$found = (int) apply_filters( 'wpml_object_id', $post_id, $type, false, $lang ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filter.
		} elseif ( 'custom' === $system ) {
			$found = (int) apply_filters( 'site_owner_seo_post_translation', 0, $post_id, $lang );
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
			$url = (string) apply_filters( 'wpml_permalink', home_url( '/' ), $lang ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filter.
		} elseif ( 'custom' === $system ) {
			$url = (string) apply_filters( 'site_owner_seo_language_home', '', $lang );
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
	 * Prints the language chooser. Up to five languages show as buttons, more as a searchable list.
	 *
	 * @param string            $page      Admin page slug.
	 * @param string            $selected  Selected code or "all".
	 * @param bool              $allow_all Whether to offer "All languages".
	 * @param array             $extra     Other address parameters to keep.
	 * @param array<string,int> $counts    Optional number of problems per language code (and "all"), shown beside each name.
	 * @param string            $label     Words in front of the chooser.
	 * @param bool              $dropdown  Always use the list, even for few languages.
	 * @return void
	 */
	public static function render_selector( string $page, string $selected, bool $allow_all, array $extra = array(), array $counts = array(), string $label = '', bool $dropdown = false ): void {
		$languages = self::languages();
		if ( count( $languages ) < 2 ) {
			return;
		}
		$options = $languages;
		if ( $allow_all ) {
			$options = array( self::ALL => __( 'All languages', 'site-owner-seo' ) ) + $options;
		}
		$label = '' !== $label ? $label : __( 'Language', 'site-owner-seo' );
		$url   = static function ( string $code ) use ( $page, $extra ): string {
			return add_query_arg(
				array_merge(
					array(
						'page'     => $page,
						'sos_lang' => $code,
					),
					$extra
				),
				admin_url( 'admin.php' )
			);
		};
		$badge = static function ( string $code ) use ( $counts ): string {
			if ( empty( $counts[ $code ] ) ) { // Only a language that has problems gets a number.
				return '';
			}
			/* translators: %s: number of problems */
			$words = sprintf( __( '%s issues', 'site-owner-seo' ), number_format_i18n( (int) $counts[ $code ] ) );
			return ' <span class="sos-count" aria-hidden="true">' . esc_html( number_format_i18n( (int) $counts[ $code ] ) ) . '</span><span class="screen-reader-text"> (' . esc_html( $words ) . ')</span>';
		};

		echo '<nav class="sos-langbar" aria-label="' . esc_attr( $label ) . '">';
		echo '<span class="sos-langbar-label">' . esc_html( $label ) . '</span>';
		if ( ! $dropdown && count( $options ) <= 5 ) {
			echo '<span class="sos-seg">';
			foreach ( $options as $code => $name ) {
				printf(
					'<a href="%1$s" class="sos-seg-item%2$s"%3$s lang="%4$s" dir="auto">%5$s%6$s</a>',
					esc_url( $url( (string) $code ) ),
					(string) $code === $selected ? ' is-on' : '',
					(string) $code === $selected ? ' aria-current="true"' : '',
					esc_attr( self::ALL === $code ? get_user_locale() : (string) $code ),
					esc_html( $name ),
					$badge( (string) $code ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside.
				);
			}
			echo '</span>';
		} else {
			$name = (string) ( $options[ $selected ] ?? reset( $options ) );
			echo '<details class="sos-lang-dd">';
			printf(
				'<summary><bdi>%1$s</bdi>%2$s <span class="sos-muted">%3$s</span></summary>',
				esc_html( $name ),
				'', // The closed list shows no number; the numbers are only inside the full list.
				/* translators: %s: number of languages */
				esc_html( sprintf( __( '%s languages', 'site-owner-seo' ), number_format_i18n( count( $languages ) ) ) )
			);
			echo '<div class="sos-lang-panel">';
			if ( count( $languages ) > 8 ) {
				echo '<input type="search" class="sos-lang-search" placeholder="' . esc_attr__( 'Search languages', 'site-owner-seo' ) . '" aria-label="' . esc_attr__( 'Search languages', 'site-owner-seo' ) . '" />';
			}
			/* translators: %s: number of languages */
			echo '<p class="sos-muted sos-lang-total">' . esc_html( sprintf( __( '%s languages', 'site-owner-seo' ), number_format_i18n( count( $languages ) ) ) ) . '</p>';
			echo '<ul class="sos-lang-list">';
			foreach ( $options as $code => $option ) {
				printf(
					'<li><a href="%1$s"%2$s lang="%3$s" dir="auto" data-name="%4$s"><span>%5$s</span>%6$s</a></li>',
					esc_url( $url( (string) $code ) ),
					(string) $code === $selected ? ' class="is-on" aria-current="true"' : '',
					esc_attr( self::ALL === $code ? get_user_locale() : (string) $code ),
					esc_attr( mb_strtolower( (string) $option ) . ' ' . (string) $code ),
					esc_html( $option ),
					$badge( (string) $code ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside.
				);
			}
			echo '</ul>';
			echo '<p class="sos-muted sos-lang-none" hidden>' . esc_html__( 'No language matches.', 'site-owner-seo' ) . '</p>';
			echo '</div></details>';
		}
		echo '</nav>';
	}
}
