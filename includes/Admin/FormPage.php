<?php
/**
 * SEO Management Form: pick a page, edit its SEO text, save.
 *
 * @package SiteOwnerSEO
 */

declare( strict_types=1 );

namespace SiteOwnerSEO\Admin;

use SiteOwnerSEO\Checks\H1Check;
use SiteOwnerSEO\Checks\ImageAltCheck;
use SiteOwnerSEO\Checks\MetaDescriptionCheck;
use SiteOwnerSEO\Checks\PageScan;
use SiteOwnerSEO\Checks\TitleCheck;
use SiteOwnerSEO\Compatibility;
use SiteOwnerSEO\Defaults;
use SiteOwnerSEO\Multilingual;
use SiteOwnerSEO\PostTypes;
use SiteOwnerSEO\SeoFields;

defined( 'ABSPATH' ) || exit;

/**
 * Slice 1 of milestone M2: the form and saving (MF-01 to MF-08).
 * Language handling and showing the saved text on the live page come in the next slices.
 */
final class FormPage {

	private const ACTION = 'sos_save_seo';

	private const SCAN_ACTION = 'sos_scan_page';

	/**
	 * Suggested values for the page being shown (title, description, canonical).
	 *
	 * @var array<string,string>
	 */
	private $defaults = array();

	/**
	 * Longest image description that is saved.
	 */
	private const ALT_MAX = 300;

	/**
	 * Hooks the save handler.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle_save' ) );
		add_action( 'admin_post_' . self::SCAN_ACTION, array( $this, 'handle_scan' ) );
	}

	/**
	 * Content types the form can edit.
	 *
	 * @return string[]
	 */
	private static function post_types(): array {
		return PostTypes::supported();
	}

	/**
	 * Stops the request unless the person may use the form.
	 *
	 * @return void
	 */
	private static function require_form_access(): void {
		if ( ! current_user_can( Menu::form_capability() ) ) {
			wp_die(
				esc_html__( 'You do not have permission to open this page.', 'site-owner-seo' ),
				'',
				array( 'response' => 403 )
			);
		}
	}

	/**
	 * Pages and posts this person is allowed to edit.
	 *
	 * @return \WP_Post[]
	 */
	private static function choices(): array {
		$posts = get_posts(
			array(
				'post_type'      => self::post_types(),
				'post_status'    => array( 'publish', 'future', 'draft', 'pending', 'private' ),
				'posts_per_page' => 200, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- Capped list for the page finder.
				'orderby'        => 'title',
				'order'          => 'ASC',
				'no_found_rows'  => true,
			)
		);

		return array_values(
			array_filter(
				$posts,
				static function ( $post ) {
					return current_user_can( 'edit_post', $post->ID );
				}
			)
		);
	}

	/**
	 * Wording for each problem the rules can report.
	 *
	 * @return array<string,array<string,string>>
	 */
	private static function error_messages(): array {
		return array(
			'title'       => array(
				/* translators: %d: maximum number of characters */
				'too_long' => sprintf( __( 'The page title is too long. Please keep it under %d characters.', 'site-owner-seo' ), SeoFields::TITLE_MAX + 1 ),
			),
			'description' => array(
				/* translators: %d: maximum number of characters */
				'too_long' => sprintf( __( 'The description is too long. Please keep it under %d characters.', 'site-owner-seo' ), SeoFields::DESCRIPTION_MAX + 1 ),
			),
			'slug'        => array(
				'empty'    => __( 'The page address cannot be empty for a page that is live.', 'site-owner-seo' ),
				'too_long' => __( 'The page address is too long.', 'site-owner-seo' ),
			),
			'canonical'   => array(
				'invalid'  => __( 'The canonical address must be a full web address that starts with http:// or https://.', 'site-owner-seo' ),
				'too_long' => __( 'The canonical address is too long.', 'site-owner-seo' ),
			),
		);
	}

	/**
	 * Reads one posted text field. The nonce is checked in handle_save() before this runs.
	 *
	 * @param string $key Field name.
	 * @return string
	 */
	private static function posted( string $key ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		return isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( (string) $_POST[ $key ] ) ) : '';
	}

	/**
	 * Address that reads one page again and comes back to the dashboard.
	 *
	 * @param int $post_id Page ID.
	 * @return string
	 */
	public static function recheck_url( int $post_id ): string {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action'  => self::SCAN_ACTION,
					'post_id' => $post_id,
					'return'  => 'dashboard',
				),
				admin_url( 'admin-post.php' )
			),
			self::SCAN_ACTION . '_' . $post_id
		);
	}

	/**
	 * Reads this one page on the website, so its images can be listed without going to the dashboard.
	 *
	 * @return void
	 */
	public function handle_scan(): void {
		// Reading which page to check changes nothing by itself; the nonce below protects the action.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$post_id = isset( $_GET['post_id'] ) ? absint( wp_unslash( (string) $_GET['post_id'] ) ) : 0;
		check_admin_referer( self::SCAN_ACTION . '_' . $post_id );
		self::require_form_access();

		$post = $post_id ? get_post( $post_id ) : null;
		if ( ! $post || ! in_array( $post->post_type, self::post_types(), true ) || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_die(
				esc_html__( 'You are not allowed to edit this page.', 'site-owner-seo' ),
				'',
				array( 'response' => 403 )
			);
		}

		$read = PageScan::read_one( $post_id );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The nonce was checked above.
		if ( isset( $_GET['return'] ) && 'dashboard' === $_GET['return'] ) {
			wp_safe_redirect(
				add_query_arg(
					array(
						'page'        => Menu::DASHBOARD_SLUG,
						'sos_checked' => null === $read['answer'] ? 'fail' : 'ok',
					),
					admin_url( 'admin.php' )
				)
			);
			exit;
		}
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'    => Menu::FORM_SLUG,
					'post_id' => $post_id,
					'sos_msg' => null === $read['answer'] ? 'scan_failed' : 'scanned',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Saves the form (MF-07, MF-08).
	 *
	 * @return void
	 */
	public function handle_save(): void {
		check_admin_referer( self::ACTION );
		self::require_form_access();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$post_id = isset( $_POST['post_id'] ) ? absint( wp_unslash( (string) $_POST['post_id'] ) ) : 0;
		$post    = $post_id ? get_post( $post_id ) : null;

		// Per-page check: the person must be allowed to edit this very page (MF-08).
		if ( ! $post || ! in_array( $post->post_type, self::post_types(), true ) || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_die(
				esc_html__( 'You are not allowed to edit this page.', 'site-owner-seo' ),
				'',
				array( 'response' => 403 )
			);
		}

		$values = array(
			'title'       => self::posted( 'sos_title' ),
			'description' => self::posted( 'sos_description' ),
			'slug'        => sanitize_title( self::posted( 'sos_slug' ) ),
			'canonical'   => self::posted( 'sos_canonical' ),
		);

		// Image descriptions are saved on their own, so a problem in the title or description never loses them.
		$alt_saved = self::save_alt_texts( $post );

		$is_live = in_array( $post->post_status, array( 'publish', 'private' ), true );
		$errors  = SeoFields::validate( $values, $is_live );
		$back    = array(
			'page'    => Menu::FORM_SLUG,
			'post_id' => $post_id,
		);

		if ( $errors ) {
			// Keep what was typed so nothing is lost, and show it again with the problems.
			set_transient(
				self::state_key(),
				array(
					'post_id' => $post_id,
					'errors'  => $errors,
					'values'  => $values,
				),
				5 * MINUTE_IN_SECONDS
			);
			$back['sos_msg'] = 'error';
			wp_safe_redirect( add_query_arg( $back, admin_url( 'admin.php' ) ) );
			exit;
		}

		self::store( $post_id, SeoFields::META_TITLE, $values['title'] );
		self::store( $post_id, SeoFields::META_DESCRIPTION, $values['description'] );
		self::store( $post_id, SeoFields::META_CANONICAL, '' === $values['canonical'] ? '' : esc_url_raw( $values['canonical'] ) );

		$message = 'saved';
		if ( '' !== $values['slug'] && $values['slug'] !== $post->post_name ) {
			$result = wp_update_post(
				array(
					'ID'        => $post_id,
					'post_name' => $values['slug'],
				),
				true
			);
			if ( is_wp_error( $result ) ) {
				$message = 'slug_failed';
			} elseif ( get_post_field( 'post_name', $post_id ) !== $values['slug'] ) {
				// Another page already uses that address; WordPress picked the next free one (MF-06).
				$message = 'slug_adjusted';
			}
		}

		if ( $alt_saved && 'saved' === $message ) {
			$message = 'alt_saved';
		}

		$back['sos_msg'] = $message;
		wp_safe_redirect( add_query_arg( $back, admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Saves the image descriptions typed in the form. An image from the media library gets its description there,
	 * so other pages that use it get it too. Images written into this page's content get it in the content,
	 * because the page editor keeps the description of an image inside the page. The nonce is checked in
	 * handle_save() before this runs.
	 *
	 * @param \WP_Post $post The page being saved.
	 * @return bool True when at least one description was saved.
	 */
	private static function save_alt_texts( \WP_Post $post ): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$posted = isset( $_POST['sos_alt'] ) && is_array( $_POST['sos_alt'] ) ? wp_unslash( $_POST['sos_alt'] ) : array();
		if ( ! $posted ) {
			return false;
		}

		$rules = array();
		$saved = false;
		foreach ( self::missing_images( $post ) as $image ) {
			$text = $posted[ $image['key'] ] ?? '';
			$text = is_string( $text ) ? trim( sanitize_text_field( $text ) ) : '';
			if ( '' === $text ) {
				continue;
			}
			$text = mb_substr( $text, 0, self::ALT_MAX );

			if ( $image['attachment'] && current_user_can( 'edit_post', $image['attachment'] ) ) {
				update_post_meta( $image['attachment'], '_wp_attachment_image_alt', wp_slash( $text ) );
				$saved = true;
			}
			if ( $image['in_content'] ) {
				$rules[ $image['base'] ] = $text;
			}
		}

		if ( $rules ) {
			$changed = ImageAltCheck::apply_alt( $post->post_content, $rules );
			if ( $changed !== $post->post_content ) {
				wp_update_post(
					array(
						'ID'           => $post->ID,
						'post_content' => wp_slash( $changed ),
					)
				);
				$saved = true;
			}
		}

		if ( $saved ) {
			PageScan::forget_all(); // Other pages may show the same image; read them again on the next dashboard visit.
		}
		return $saved;
	}

	/**
	 * Finds the media library entry of an image, even when the address in the page is an old website address.
	 *
	 * @param string $src Image address as written in the page.
	 * @return int Attachment ID, or 0.
	 */
	private static function find_attachment( string $src ): int {
		global $wpdb;

		$paths = ImageAltCheck::attachment_paths( $src );
		if ( ! $paths ) {
			return 0;
		}
		$placeholders = implode( ',', array_fill( 0, count( $paths ), '%s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$id = $wpdb->get_var( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value IN ($placeholders) LIMIT 1", $paths ) );
		return $id ? (int) $id : 0;
	}

	/**
	 * The images the last dashboard check found without a description on this page, and where each one can be fixed.
	 *
	 * @param \WP_Post $post The page.
	 * @return array<int,array{key:string,src:string,file:string,base:string,attachment:int,in_content:bool}>
	 *         Key is a short name for the image in the form; attachment is its media library ID (0 if none);
	 *         in_content says the image is written in the page's own content.
	 */
	private static function missing_images( \WP_Post $post ): array {
		$scan = PageScan::cached( $post->ID );
		if ( null === $scan ) {
			return array();
		}

		$content = H1Check::strip_noise( $post->post_content );
		$images  = array();
		foreach ( array_unique( $scan['alt_srcs'] ) as $src ) {
			$base       = ImageAltCheck::base_name( $src );
			$attachment = self::find_attachment( $src );
			$images[]   = array(
				'key'        => md5( $src ),
				'src'        => $src,
				'file'       => ImageAltCheck::file_name( $src ),
				'base'       => $base,
				'attachment' => $attachment,
				'in_content' => in_array( $base, self::content_image_names( $content ), true ),
			);
		}
		return $images;
	}

	/**
	 * Base names of the images written in some content.
	 *
	 * @param string $content Page content.
	 * @return string[]
	 */
	private static function content_image_names( string $content ): array {
		$names = array();
		if ( preg_match_all( '#<img\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>#i', $content, $tags ) ) {
			foreach ( $tags[0] as $tag ) {
				$attributes = ImageAltCheck::attributes( $tag );
				$names[]    = ImageAltCheck::base_name( html_entity_decode( $attributes['src'] ?? '' ) );
			}
		}
		return $names;
	}

	/**
	 * Saves a value, or removes it when empty so the site's normal text is used.
	 *
	 * @param int    $post_id Page ID.
	 * @param string $key     Meta key.
	 * @param string $value   Value to save.
	 * @return void
	 */
	public static function store( int $post_id, string $key, string $value ): void {
		if ( '' === $value ) {
			delete_post_meta( $post_id, $key );
			return;
		}
		update_post_meta( $post_id, $key, wp_slash( $value ) );
	}

	/**
	 * Where a failed save is kept for a moment, per person.
	 *
	 * @return string
	 */
	private static function state_key(): string {
		return 'sos_form_' . get_current_user_id();
	}

	/**
	 * Prints the page.
	 *
	 * @return void
	 */
	public function render(): void {
		self::require_form_access();

		// Reading which page to show changes nothing, so no nonce is needed.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$post_id = isset( $_GET['post_id'] ) ? absint( wp_unslash( (string) $_GET['post_id'] ) ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$message = isset( $_GET['sos_msg'] ) ? sanitize_key( wp_unslash( (string) $_GET['sos_msg'] ) ) : '';
		$post    = $post_id ? get_post( $post_id ) : null;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$fix = isset( $_GET['sos_fix'] ) ? DashboardPage::issue_line( sanitize_key( wp_unslash( (string) $_GET['sos_fix'] ) ) ) : '';

		if ( $post && ( ! in_array( $post->post_type, self::post_types(), true ) || ! current_user_can( 'edit_post', $post_id ) ) ) {
			$post = null;
		}

		// Language: the selector decides; arriving from a "Fix this" link without a choice follows the page's own language (ML-14).
		$multi   = Multilingual::active();
		$lang    = '';
		$missing = null;
		$note    = '';
		if ( $multi ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( $post && ! isset( $_GET['sos_lang'] ) && '' !== Multilingual::post_language( $post->ID ) ) {
				Multilingual::remember( Multilingual::post_language( $post->ID ) );
			}
			$saved_choice = (string) get_user_meta( get_current_user_id(), Multilingual::USER_META, true );
			$lang         = Multilingual::current();
			if ( Multilingual::ALL === $saved_choice ) {
				$note = sprintf(
					/* translators: %s: language name */
					__( 'The form edits one language at a time, so it shows %s, your site\'s main language.', 'site-owner-seo' ),
					Multilingual::languages()[ $lang ] ?? $lang
				);
			}
			if ( $post && Multilingual::post_language( $post->ID ) !== $lang ) {
				$other = Multilingual::translation( $post->ID, $lang );
				if ( $other && current_user_can( 'edit_post', $other ) ) {
					$post = get_post( $other );
				} else {
					$missing = $post;
					$post    = null;
				}
			}
		}

		$errors = array();
		$values = null;
		$state  = get_transient( self::state_key() );
		if ( is_array( $state ) ) {
			delete_transient( self::state_key() );
			if ( $post && (int) ( $state['post_id'] ?? 0 ) === $post->ID && 'error' === $message ) {
				$errors = (array) ( $state['errors'] ?? array() );
				$values = (array) ( $state['values'] ?? array() );
			}
		}

		?>
		<div class="wrap sos-wrap sos-app">
			<header class="sos-head">
				<div>
					<h1><?php esc_html_e( 'SEO Management', 'site-owner-seo' ); ?></h1>
					<p class="sos-muted"><?php esc_html_e( 'Choose a page, then change how it looks in search results.', 'site-owner-seo' ); ?></p>
				</div>
			</header>
			<?php Compatibility::render_notice(); ?>
			<?php
			if ( $multi ) {
				$keep = $post ? $post->ID : ( $missing ? $missing->ID : 0 );
				Multilingual::render_selector( Menu::FORM_SLUG, $lang, false, $keep ? array( 'post_id' => $keep ) : array() );
				if ( '' !== $note ) {
					echo '<p class="sos-muted">' . esc_html( $note ) . '</p>';
				}
			}
			?>
			<?php $this->render_notice( $message, $post ); ?>
			<?php if ( $post && '' !== $fix && '' === $message ) : ?>
				<div class="sos-fixing" role="status">
					<span><strong><?php esc_html_e( 'You came here to fix:', 'site-owner-seo' ); ?></strong> <?php echo esc_html( $fix ); ?></span>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . Menu::DASHBOARD_SLUG ) ); ?>"><?php esc_html_e( 'Back to SEO Insights', 'site-owner-seo' ); ?></a>
				</div>
			<?php endif; ?>

			<div class="sos-cols">
				<?php $this->render_finder( $post ? $post->ID : 0, $multi ? $lang : '' ); ?>
				<div class="sos-main">
					<?php if ( $post ) : ?>
						<?php $this->render_form( $post, $values, $errors ); ?>
					<?php elseif ( $missing ) : ?>
						<?php $this->render_missing( $missing, $lang ); ?>
					<?php else : ?>
						<div class="sos-panel"><p><?php esc_html_e( 'Select a page on the left to start.', 'site-owner-seo' ); ?></p></div>
					<?php endif; ?>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Prints the result message after saving.
	 *
	 * @param string        $message Message code from the address.
	 * @param \WP_Post|null $post    Page the message refers to, if any.
	 * @return void
	 */
	private function render_notice( string $message, ?\WP_Post $post = null ): void {
		$notices = array(
			'saved'         => array( 'success', __( 'Saved. Your changes are stored for this page.', 'site-owner-seo' ) ),
			'alt_saved'     => array( 'success', __( 'Saved, including the image descriptions. Check the page again to see the new score.', 'site-owner-seo' ) ),
			'slug_adjusted' => array( 'warning', __( 'Saved, but another page already uses that address, so a different one was chosen. Check the page address below.', 'site-owner-seo' ) ),
			'slug_failed'   => array( 'error', __( 'The title, description and canonical address were saved, but the page address could not be changed.', 'site-owner-seo' ) ),
			'scanned'       => array( 'success', __( 'Checked. The images of this page are listed below.', 'site-owner-seo' ) ),
			'scan_failed'   => array( 'warning', __( 'This page could not be read in time. Please try again in a few minutes.', 'site-owner-seo' ) ),
			'error'         => array( 'error', __( 'Nothing was saved. Please fix the problems marked below.', 'site-owner-seo' ) ),
		);
		if ( ! isset( $notices[ $message ] ) ) {
			return;
		}
		$view = '';
		if ( $post && in_array( $message, array( 'saved', 'alt_saved', 'slug_adjusted' ), true ) && 'publish' === $post->post_status ) {
			$view = sprintf(
				' <a href="%1$s" target="_blank" rel="noopener">%2$s<span class="screen-reader-text"> %3$s</span></a>',
				esc_url( (string) get_permalink( $post ) ),
				esc_html__( 'View page', 'site-owner-seo' ),
				esc_html__( '(opens in a new tab)', 'site-owner-seo' )
			);
		}
		printf(
			'<div class="notice notice-%1$s is-dismissible" role="status"><p>%2$s%3$s</p></div>',
			esc_attr( $notices[ $message ][0] ),
			esc_html( $notices[ $message ][1] ),
			$view // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
		);
	}

	/**
	 * Prints the list of pages with a search box (MF-02). Each page shows its state with an icon and a hidden word.
	 *
	 * @param int    $selected Selected page ID, or 0.
	 * @param string $lang     Language code to show, or '' for all.
	 * @return void
	 */
	private function render_finder( int $selected, string $lang = '' ): void {
		$choices = self::choices();
		if ( '' !== $lang ) {
			$choices = array_values(
				array_filter(
					$choices,
					static function ( $choice ) use ( $lang ) {
						return Multilingual::post_language( $choice->ID ) === $lang;
					}
				)
			);
		}
		$status = DashboardPage::page_status();
		$words  = array(
			'critical' => __( 'Critical problem', 'site-owner-seo' ),
			'warning'  => __( 'Needs work', 'site-owner-seo' ),
			'good'     => __( 'Good', 'site-owner-seo' ),
		);
		?>
		<section class="sos-panel sos-find" aria-labelledby="sos-find-h"
			data-one="<?php echo esc_attr__( 'Showing 1 page', 'site-owner-seo' ); ?>"
			data-many="<?php /* translators: %s: number of pages */ echo esc_attr__( 'Showing %s pages', 'site-owner-seo' ); ?>"
			data-none="<?php echo esc_attr__( 'No page matches your search.', 'site-owner-seo' ); ?>">
			<h2 id="sos-find-h"><?php esc_html_e( 'Find a page', 'site-owner-seo' ); ?></h2>
			<?php if ( '' !== $lang ) : ?>
				<p class="sos-muted"><?php echo esc_html( sprintf( /* translators: %s: language name */ __( 'Showing pages in %s only', 'site-owner-seo' ), Multilingual::languages()[ $lang ] ?? $lang ) ); ?></p>
			<?php endif; ?>
			<label for="sos-find-q" class="screen-reader-text"><?php esc_html_e( 'Find a page', 'site-owner-seo' ); ?></label>
			<input type="search" id="sos-find-q" class="sos-input" placeholder="<?php esc_attr_e( 'Search by title or address', 'site-owner-seo' ); ?>" aria-describedby="sos-find-count" />
			<p class="sos-muted" id="sos-find-count" aria-live="polite"></p>
			<ul class="sos-find-list" aria-label="<?php esc_attr_e( 'Pages', 'site-owner-seo' ); ?>">
				<?php
				foreach ( $choices as $choice ) :
					$label = '' !== trim( $choice->post_title ) ? $choice->post_title : __( '(no title)', 'site-owner-seo' );
					$path  = (string) wp_parse_url( (string) get_permalink( $choice ), PHP_URL_PATH );
					$level = $status[ $choice->ID ] ?? '';
					$url   = add_query_arg(
						array(
							'page'    => Menu::FORM_SLUG,
							'post_id' => $choice->ID,
						),
						admin_url( 'admin.php' )
					);
					?>
					<li data-find="<?php echo esc_attr( function_exists( 'mb_strtolower' ) ? mb_strtolower( $label . ' ' . $path ) : strtolower( $label . ' ' . $path ) ); ?>">
						<a href="<?php echo esc_url( $url ); ?>" class="sos-find-item<?php echo $selected === $choice->ID ? ' is-current' : ''; ?>"<?php echo $selected === $choice->ID ? ' aria-current="page"' : ''; ?>>
						<?php if ( '' !== $level ) : ?>
							<span class="sos-find-state sos-find-state--<?php echo esc_attr( $level ); ?>"><?php echo DashboardPage::icon( $level ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed markup. ?></span>
						<?php else : ?>
							<span class="sos-find-state"></span>
						<?php endif; ?>
							<span class="sos-find-text">
								<strong dir="auto"><?php echo esc_html( $label ); ?></strong>
								<span class="sos-find-path" dir="ltr"><?php echo esc_html( '' !== $path ? $path : '/' ); ?></span>
								<?php if ( '' !== $level ) : ?>
									<span class="screen-reader-text"><?php echo esc_html( $words[ $level ] ); ?></span>
								<?php elseif ( 'publish' !== $choice->post_status ) : ?>
									<span class="sos-muted"><?php esc_html_e( 'Not published', 'site-owner-seo' ); ?></span>
								<?php endif; ?>
							</span>
						</a>
					</li>
				<?php endforeach; ?>
			</ul>
		</section>
		<?php
	}

	/**
	 * Prints the four fields for one page (MF-03 to MF-06).
	 *
	 * @param \WP_Post   $post   The page.
	 * @param array|null $values Values to show instead of the saved ones (after a failed save).
	 * @param array      $errors Problem codes per field.
	 * @return void
	 */
	private function render_form( \WP_Post $post, ?array $values, array $errors ): void {
		if ( null === $values ) {
			$values = array(
				'title'       => (string) get_post_meta( $post->ID, SeoFields::META_TITLE, true ),
				'description' => (string) get_post_meta( $post->ID, SeoFields::META_DESCRIPTION, true ),
				'slug'        => $post->post_name,
				'canonical'   => (string) get_post_meta( $post->ID, SeoFields::META_CANONICAL, true ),
			);
		}
		$messages       = self::error_messages();
		$this->defaults = self::suggest( $post );
		$is_live        = in_array( $post->post_status, array( 'publish', 'private' ), true );
		wp_enqueue_script( 'sos-form-preview', SOS_URL . 'assets/js/form-preview.js', array(), self::asset_version( 'assets/js/form-preview.js' ), true );
		wp_enqueue_script( 'sos-form-page', SOS_URL . 'assets/js/form-page.js', array(), self::asset_version( 'assets/js/form-page.js' ), true );
		?>
		<div class="sos-edit">
		<div class="sos-edit-main">
		<div class="sos-panel">
			<h2 class="sos-form-title"><?php esc_html_e( 'SEO settings for', 'site-owner-seo' ); ?> <bdi dir="auto"><?php echo esc_html( '' !== trim( $post->post_title ) ? $post->post_title : __( '(no title)', 'site-owner-seo' ) ); ?></bdi></h2>
			<p class="sos-muted sos-card-sub"><?php esc_html_e( 'How this page appears in Google and other search engines.', 'site-owner-seo' ); ?> <a href="<?php echo esc_url( (string) get_permalink( $post ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View this page', 'site-owner-seo' ); ?></a></p>

			<form method="post" class="sos-form" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
				data-unsaved="<?php echo esc_attr__( 'You have changes that are not saved yet.', 'site-owner-seo' ); ?>">
				<?php wp_nonce_field( self::ACTION ); ?>
				<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>" />
				<input type="hidden" name="post_id" value="<?php echo esc_attr( (string) $post->ID ); ?>" />

				<input type="hidden" id="sos-live" value="<?php echo $is_live ? '1' : '0'; ?>" />
				<div class="sos-fields">
					<?php
					$this->render_row(
						'sos_title',
						__( 'Page title', 'site-owner-seo' ),
						'title',
						$values,
						$errors,
						$messages,
						'text',
						__( 'This is the title people see in Google. Leave empty to use the page\'s normal title.', 'site-owner-seo' )
					);
					$this->render_row(
						'sos_description',
						__( 'Meta description', 'site-owner-seo' ),
						'description',
						$values,
						$errors,
						$messages,
						'textarea',
						__( 'A short summary shown under the title in Google. Leave empty to let Google choose.', 'site-owner-seo' )
					);
					$this->render_row(
						'sos_slug',
						__( 'Page address (URL slug)', 'site-owner-seo' ),
						'slug',
						$values,
						$errors,
						$messages,
						'text',
						$is_live
							? __( 'This page is live. If you change its address, visitors who use the old address are sent to the new one automatically.', 'site-owner-seo' )
							: __( 'The last part of the page web address. Leave empty to let WordPress choose.', 'site-owner-seo' )
					);
					$this->render_row(
						'sos_canonical',
						__( 'Canonical address', 'site-owner-seo' ),
						'canonical',
						$values,
						$errors,
						$messages,
						'url',
						__( 'The main web address for this page, starting with https://. Leave empty to use the page\'s own address.', 'site-owner-seo' )
					);
					?>
				</div>

				<?php $this->render_images( $post ); ?>

				<div class="sos-actionbar">
					<p class="sos-muted sos-scope"><?php esc_html_e( 'Saves the values for this page only.', 'site-owner-seo' ); ?></p>
					<button type="submit" class="button button-primary sos-btn-primary"><?php esc_html_e( 'Save changes', 'site-owner-seo' ); ?></button>
					<button type="button" class="button sos-btn-secondary" id="sos-reset-all"><?php esc_html_e( 'Reset to default', 'site-owner-seo' ); ?></button>
					<button type="button" class="button sos-btn-secondary" id="sos-restore-all"><?php esc_html_e( 'Restore previous value', 'site-owner-seo' ); ?></button>
					<p class="sos-muted sos-tools-msg" id="sos-tools-msg" role="status" aria-live="polite"
						data-reset="<?php echo esc_attr__( 'Suggested values filled in from this page. Check them, then save.', 'site-owner-seo' ); ?>"
						data-restore="<?php echo esc_attr__( 'Previous values restored. Save to keep them.', 'site-owner-seo' ); ?>"></p>
				</div>

				<div class="sos-confirm" id="sos-confirm" role="alertdialog" aria-modal="true" aria-labelledby="sos-confirm-h" aria-describedby="sos-confirm-d" hidden>
					<h3 id="sos-confirm-h"><?php esc_html_e( 'Check before saving', 'site-owner-seo' ); ?></h3>
					<div id="sos-confirm-d">
						<div id="sos-confirm-slug" hidden>
							<p><?php esc_html_e( 'You are changing the address of a live page. People who saved the old link may see an error page.', 'site-owner-seo' ); ?></p>
							<p><?php esc_html_e( 'Old:', 'site-owner-seo' ); ?> <bdi dir="ltr" id="sos-confirm-old"></bdi><br /><?php esc_html_e( 'New:', 'site-owner-seo' ); ?> <bdi dir="ltr" id="sos-confirm-new"></bdi></p>
						</div>
						<p id="sos-confirm-canon" hidden></p>
					</div>
					<p>
						<button type="button" class="button button-primary sos-btn-primary" id="sos-confirm-yes"><?php esc_html_e( 'Yes, save these changes', 'site-owner-seo' ); ?></button>
						<button type="button" class="button sos-btn-secondary" id="sos-confirm-no"><?php esc_html_e( 'Go back and edit', 'site-owner-seo' ); ?></button>
					</p>
				</div>
			</form>
		</div>
		</div>
		<aside class="sos-edit-side" aria-labelledby="sos-prev-h">
			<?php $this->render_preview( $post ); ?>
		</aside>
		</div>
		<?php
	}

	/**
	 * Version for a script file: it changes when the file changes, so a browser never keeps an old copy.
	 *
	 * @param string $path Path inside the plugin.
	 * @return string
	 */
	private static function asset_version( string $path ): string {
		$time = @filemtime( SOS_PATH . $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		return SOS_VERSION . ( $time ? '.' . $time : '' );
	}

	/**
	 * Text of the page as a visitor receives it. Kept for ten minutes per version of the page.
	 *
	 * @param \WP_Post $post The page.
	 * @return string
	 */
	private static function rendered_text( \WP_Post $post ): string {
		$key  = 'sos_sugg_' . $post->ID . '_' . md5( $post->post_modified_gmt );
		$kept = get_transient( $key );
		if ( is_string( $kept ) ) {
			return $kept;
		}
		$response = wp_remote_get(
			(string) get_permalink( $post ),
			array(
				'timeout'    => 8,
				'sslverify'  => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core filter, used the same way core does for requests to itself.
				'user-agent' => 'SiteOwnerSEO/' . SOS_VERSION,
			)
		);
		$text     = '';
		if ( ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) ) {
			$text = Defaults::body_text( (string) wp_remote_retrieve_body( $response ) );
		}
		set_transient( $key, $text, 10 * MINUTE_IN_SECONDS );
		return $text;
	}

	/**
	 * Builds the suggested values for a page from its own words.
	 *
	 * @param \WP_Post $post The page.
	 * @return array{title:string,description:string,canonical:string}
	 */
	private static function suggest( \WP_Post $post ): array {
		$site = (string) get_bloginfo( 'name' );
		$text = '' !== trim( $post->post_excerpt ) ? Defaults::clean( $post->post_excerpt ) : Defaults::body_text( (string) strip_shortcodes( $post->post_content ) );
		if ( mb_strlen( $text ) < Defaults::DESC_MIN && 'publish' === $post->post_status ) {
			// Page builders keep their text outside the normal content, so read the page the way a visitor sees it.
			$text = self::rendered_text( $post );
		}
		return array(
			'title'       => Defaults::title( (string) $post->post_title, $site ),
			'description' => Defaults::description( (string) $text, (string) $post->post_title, $site, (string) get_bloginfo( 'description' ) ),
			'canonical'   => 'publish' === $post->post_status ? (string) get_permalink( $post ) : '',
		);
	}

	/**
	 * Prints a box for every image on this page that has no description yet, using the last dashboard check.
	 * Images from the media library can be described here. Others are written into the theme or the page.
	 *
	 * @param \WP_Post $post The page.
	 * @return void
	 */
	private function render_images( \WP_Post $post ): void {
		echo '<h3>' . esc_html__( 'Image descriptions (alt text)', 'site-owner-seo' ) . '</h3>';

		if ( null === PageScan::cached( $post->ID ) ) {
			$url = wp_nonce_url(
				add_query_arg(
					array(
						'action'  => self::SCAN_ACTION,
						'post_id' => $post->ID,
					),
					admin_url( 'admin-post.php' )
				),
				self::SCAN_ACTION . '_' . $post->ID
			);
			echo '<p class="description">' . esc_html__( 'The images on this page have not been checked yet.', 'site-owner-seo' ) . '</p>';
			printf( '<p><a class="button" href="%1$s">%2$s</a></p>', esc_url( $url ), esc_html__( 'Check the images of this page', 'site-owner-seo' ) );
			return;
		}

		$images = self::missing_images( $post );
		if ( ! $images ) {
			echo '<p class="sos-ok">' . esc_html__( 'Every image in the main content of this page has a description.', 'site-owner-seo' ) . '</p>';
			return;
		}

		$other = array();
		$items = '';
		foreach ( $images as $image ) {
			$can_fix = $image['in_content'] || ( $image['attachment'] && current_user_can( 'edit_post', $image['attachment'] ) );
			if ( ! $can_fix ) {
				$other[] = $image['file'];
				continue;
			}
			$thumb  = 0 === strpos( $image['src'], '//' ) ? set_url_scheme( $image['src'] ) : ( 0 === strpos( $image['src'], '/' ) ? home_url( $image['src'] ) : $image['src'] );
			$items .= sprintf(
				'<li><img src="%1$s" alt="" width="64" height="64" /><span class="sos-image-body"><label for="sos-alt-%2$s"><code dir="ltr">%3$s</code></label><input type="text" id="sos-alt-%2$s" name="sos_alt[%2$s]" value="" maxlength="%4$d" class="large-text" dir="auto" /></span></li>',
				esc_url( $thumb ),
				esc_attr( $image['key'] ),
				esc_html( $image['file'] ),
				self::ALT_MAX
			);
		}

		if ( '' !== $items ) {
			echo '<p class="description">' . esc_html__( 'Describe what each image shows in a short sentence. If an image is only decoration, you can leave it empty.', 'site-owner-seo' ) . '</p>';
			echo '<ul class="sos-images">' . $items . '</ul>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Every part is escaped above.
		}

		if ( $other ) {
			echo '<p class="description">' . esc_html(
				sprintf(
					/* translators: %s: file names separated by commas */
					__( 'These images are not in this page\'s content or in your media library, so they cannot be described here. They come from your theme or template: %s', 'site-owner-seo' ),
					implode( ', ', $other )
				)
			) . '</p>';
		}
	}

	/**
	 * Start of the web address of every language, so a canonical that points to another language can be spotted.
	 *
	 * @return array<string,string>
	 */
	private static function language_bases(): array {
		$bases = array();
		if ( Multilingual::active() ) {
			foreach ( array_keys( Multilingual::languages() ) as $code ) {
				$bases[ (string) $code ] = Multilingual::home_url( (string) $code );
			}
		}
		return $bases;
	}

	/**
	 * Shown when the chosen language has no version of the page yet (ML-02). Nothing is created here.
	 *
	 * @param \WP_Post $page The page in its own language.
	 * @param string   $lang Chosen language code.
	 * @return void
	 */
	private function render_missing( \WP_Post $page, string $lang ): void {
		$name   = Multilingual::languages()[ $lang ] ?? $lang;
		$plugin = Multilingual::source_name();
		$label  = '' !== trim( $page->post_title ) ? $page->post_title : __( '(no title)', 'site-owner-seo' );
		echo '<div class="sos-panel sos-missing">';
		/* translators: %s: language name */
		echo '<h2 class="sos-form-title">' . esc_html( sprintf( __( 'No %s version yet', 'site-owner-seo' ), $name ) ) . '</h2>';
		echo '<p>' . esc_html(
			sprintf(
				/* translators: 1: page title, 2: language name */
				__( 'The page "%1$s" has no version in %2$s, so there are no search settings to edit in this language. Create the translation first, then come back here.', 'site-owner-seo' ),
				$label,
				$name
			)
		) . '</p>';
		$edit = get_edit_post_link( $page, 'raw' );
		if ( $edit ) {
			printf(
				'<p><a class="button sos-btn-secondary" href="%1$s">%2$s</a></p>',
				esc_url( $edit ),
				esc_html(
					sprintf(
						/* translators: 1: language name, 2: translation plugin name */
						__( 'Add a version in %1$s with %2$s', 'site-owner-seo' ),
						$name,
						$plugin
					)
				)
			);
		}
		echo '</div>';
	}

	/**
	 * Prints the Google-style preview. The script fills it and keeps it in step with the fields.
	 *
	 * @param \WP_Post $post The page.
	 * @return void
	 */
	private function render_preview( \WP_Post $post ): void {
		$title = '' !== trim( $post->post_title ) ? $post->post_title : __( '(no title)', 'site-owner-seo' );
		$attrs = array(
			'data-site'           => get_bloginfo( 'name' ),
			'data-url'            => (string) get_permalink( $post ),
			'data-slug'           => $post->post_name,
			'data-lang'           => Multilingual::post_language( $post->ID ),
			'data-lang-bases'     => wp_json_encode( self::language_bases() ),
			'data-lang-names'     => wp_json_encode( Multilingual::languages() ),
			'data-live'           => in_array( $post->post_status, array( 'publish', 'private' ), true ) ? '1' : '0',
			'data-fallback-title' => $title,
			'data-no-description' => __( 'No description yet. Google will choose the text itself.', 'site-owner-seo' ),
			'data-title-min'      => (string) TitleCheck::MIN_LENGTH,
			'data-title-max'      => (string) TitleCheck::MAX_LENGTH,
			'data-desc-min'       => (string) MetaDescriptionCheck::MIN_LENGTH,
			'data-desc-max'       => (string) MetaDescriptionCheck::MAX_LENGTH,
			/* translators: %s: number of characters */
			'data-count'          => __( '%s characters', 'site-owner-seo' ),
			'data-short'          => __( 'a little short', 'site-owner-seo' ),
			'data-good'           => __( 'good length', 'site-owner-seo' ),
			'data-long'           => __( 'may be cut off in Google', 'site-owner-seo' ),
		);
		?>
		<?php
		$page_lang = Multilingual::post_language( $post->ID );
		?>
		<div class="sos-preview" id="sos-preview"<?php echo '' !== $page_lang ? ' lang="' . esc_attr( $page_lang ) . '" dir="' . ( Multilingual::is_rtl( $page_lang ) ? 'rtl' : 'ltr' ) . '"' : ''; ?>
		<?php
		foreach ( $attrs as $name => $value ) {
			printf( ' %1$s="%2$s"', esc_attr( $name ), esc_attr( $value ) );
		}
		?>
		>
			<h2 id="sos-prev-h"><?php esc_html_e( 'Search result preview', 'site-owner-seo' ); ?></h2>
			<div class="sos-serp">
				<div class="sos-serp-site"><span class="sos-serp-name" dir="auto"></span><span class="sos-serp-url" dir="ltr"></span></div>
				<div class="sos-serp-title" dir="auto"></div>
				<div class="sos-serp-desc" dir="auto"></div>
			</div>
			<p class="description"><?php esc_html_e( 'This is a guide that updates as you type. Google decides what it really shows.', 'site-owner-seo' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Prints one labelled field with its help text and any problem.
	 *
	 * @param string $name     Form field name.
	 * @param string $label    Visible label.
	 * @param string $key      Key in $values and $errors.
	 * @param array  $values   Values to show.
	 * @param array  $errors   Problem codes per field.
	 * @param array  $messages Wording per problem code.
	 * @param string $type     text, textarea or url.
	 * @param string $help     Help text.
	 * @return void
	 */
	private function render_row( string $name, string $label, string $key, array $values, array $errors, array $messages, string $type, string $help ): void {
		$value   = (string) ( $values[ $key ] ?? '' );
		$problem = isset( $errors[ $key ], $messages[ $key ][ $errors[ $key ] ] ) ? $messages[ $key ][ $errors[ $key ] ] : '';
		// Text follows its own direction (Arabic reads right to left); web addresses always read left to right.
		$dir = 'url' === $type ? 'ltr' : 'auto';
		?>
		<div class="sos-field">
			<div class="sos-field-head">
				<label for="<?php echo esc_attr( $name ); ?>"><?php echo esc_html( $label ); ?></label>
				<?php if ( 'title' === $key || 'description' === $key ) : ?>
					<span class="sos-counter" id="<?php echo esc_attr( $name ); ?>-counter" aria-live="polite"></span>
				<?php endif; ?>
			</div>
			<?php if ( 'textarea' === $type ) : ?>
				<textarea id="<?php echo esc_attr( $name ); ?>" name="<?php echo esc_attr( $name ); ?>" rows="3" class="large-text sos-input" dir="<?php echo esc_attr( $dir ); ?>" data-initial="<?php echo esc_attr( $value ); ?>"<?php echo isset( $this->defaults[ $key ] ) ? ' data-default="' . esc_attr( $this->defaults[ $key ] ) . '"' : ''; ?> aria-describedby="<?php echo esc_attr( $name ); ?>-help"><?php echo esc_textarea( $value ); ?></textarea>
			<?php else : ?>
				<input type="text" id="<?php echo esc_attr( $name ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>" class="large-text sos-input" dir="<?php echo esc_attr( $dir ); ?>" data-initial="<?php echo esc_attr( $value ); ?>"<?php echo isset( $this->defaults[ $key ] ) ? ' data-default="' . esc_attr( $this->defaults[ $key ] ) . '"' : ''; ?> aria-describedby="<?php echo esc_attr( $name ); ?>-help" />
			<?php endif; ?>
			<p class="description sos-help" id="<?php echo esc_attr( $name ); ?>-help"><?php echo esc_html( $help ); ?></p>
			<?php if ( 'title' === $key ) : ?>
				<p class="sos-warn-line" id="sos_title-warn" hidden data-text="<?php /* translators: %s: number of characters */ echo esc_attr__( 'This title is %s characters. Google usually shows about 60, so the end will be cut off.', 'site-owner-seo' ); ?>"></p>
			<?php endif; ?>
			<?php if ( 'title' === $key || 'description' === $key ) : ?>
				<p class="sos-help sos-empty-note" id="<?php echo esc_attr( $name ); ?>-empty" hidden><?php esc_html_e( 'Empty, so your site uses the grey text shown in the box.', 'site-owner-seo' ); ?></p>
			<?php endif; ?>
			<?php if ( 'canonical' === $key ) : ?>
				<p class="sos-warn-line" id="sos_canonical-warn" hidden data-text="<?php /* translators: 1: language of the address, 2: language of this page */ echo esc_attr__( 'This address belongs to the %1$s version of this page. Google may send people searching in %2$s there instead.', 'site-owner-seo' ); ?>"></p>
			<?php endif; ?>
			<?php if ( 'slug' === $key ) : ?>
				<p class="sos-help sos-fulladdr"><?php esc_html_e( 'Full address:', 'site-owner-seo' ); ?> <bdi dir="ltr" id="sos-fulladdr"></bdi></p>
				<p class="sos-warn-line" id="sos_slug-warn" hidden><?php esc_html_e( 'This page is already live. Changing its address can break links people have saved. You will be asked to confirm when you save.', 'site-owner-seo' ); ?></p>
			<?php endif; ?>
			<?php if ( '' !== $problem ) : ?>
				<p class="sos-error" role="alert"><?php echo DashboardPage::icon( 'critical', 14 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed markup. ?> <?php echo esc_html( $problem ); ?></p>
			<?php endif; ?>
			<p class="sos-field-tools">
				<button type="button" class="button-link sos-reset" data-target="<?php echo esc_attr( $name ); ?>" hidden><?php esc_html_e( 'Restore previous value', 'site-owner-seo' ); ?></button>
				<?php if ( 'sos_slug' !== $name ) : ?>
					<button type="button" class="button-link sos-clear" data-target="<?php echo esc_attr( $name ); ?>"><?php esc_html_e( 'Reset to default', 'site-owner-seo' ); ?></button>
				<?php endif; ?>
			</p>
		</div>
		<?php
	}
}
