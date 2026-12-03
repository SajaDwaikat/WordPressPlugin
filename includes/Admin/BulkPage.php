<?php
/**
 * The Bulk editor: SEO titles and descriptions for many pages at once, one language at a time.
 *
 * @package SiteOwnerSEO
 */

declare( strict_types=1 );

namespace SiteOwnerSEO\Admin;

use SiteOwnerSEO\BulkEdit;
use SiteOwnerSEO\Checks\PageIndex;
use SiteOwnerSEO\Defaults;
use SiteOwnerSEO\Multilingual;
use SiteOwnerSEO\PostTypes;
use SiteOwnerSEO\SeoFields;

defined( 'ABSPATH' ) || exit;

/**
 * Shows a table of pages with an SEO title box and a description box on each row. What the person types is kept
 * in the browser while they change language, search or move between pages, and one button saves all of it.
 * Each value is stored on the page of its own language.
 */
final class BulkPage {

	private const ACTION   = 'sos_bulk_save';
	private const PER_PAGE = 20;

	/**
	 * Hooks the save handler.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle_save' ) );
	}

	/**
	 * Stops the request unless the person may use the editor.
	 *
	 * @return void
	 */
	private static function require_access(): void {
		if ( ! current_user_can( Menu::form_capability() ) ) {
			wp_die(
				esc_html__( 'You do not have permission to open this page.', 'site-owner-seo' ),
				'',
				array( 'response' => 403 )
			);
		}
	}

	/**
	 * Saves every change sent by the page. Each page is checked on its own: it must exist, be a supported type,
	 * be editable by this person, and pass the same length rules as the SEO Management form.
	 *
	 * @return void
	 */
	public function handle_save(): void {
		check_admin_referer( self::ACTION );
		self::require_access();

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Checked above.
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON, decoded and validated by BulkEdit::parse_changes().
		$raw = isset( $_POST['sos_changes'] ) ? (string) wp_unslash( $_POST['sos_changes'] ) : '';
		// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Missing
		$changes = BulkEdit::parse_changes( $raw );
		$types   = PostTypes::supported();
		$saved   = 0;
		$failed  = array();
		foreach ( $changes as $post_id => $values ) {
			$post = get_post( $post_id );
			if ( ! $post || ! in_array( $post->post_type, $types, true ) || ! current_user_can( 'edit_post', $post_id ) ) {
				$failed[] = $post_id;
				continue;
			}
			$clean  = array(
				'title'       => sanitize_text_field( $values['title'] ),
				'description' => sanitize_text_field( $values['description'] ),
			);
			$errors = SeoFields::validate(
				$clean + array(
					'slug'      => 'x',
					'canonical' => '',
				),
				false
			);
			if ( $errors ) {
				$failed[] = $post_id;
				continue;
			}
			FormPage::store( $post_id, SeoFields::META_TITLE, $clean['title'] );
			FormPage::store( $post_id, SeoFields::META_DESCRIPTION, $clean['description'] );
			++$saved;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked above.
		$back = isset( $_POST['sos_lang'] ) ? sanitize_key( wp_unslash( (string) $_POST['sos_lang'] ) ) : '';
		$args = array(
			'page'    => Menu::BULK_SLUG,
			'sos_msg' => $failed ? 'partial' : 'saved',
			'sos_n'   => $saved,
		);
		if ( '' !== $back ) {
			$args['sos_lang'] = $back;
		}
		if ( $failed ) {
			$args['sos_keep'] = implode( ',', array_map( 'intval', $failed ) );
		}
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Words for the status column of one row.
	 *
	 * @param string[] $codes Problems from BulkEdit::problems().
	 * @return string
	 */
	private static function problem_text( array $codes ): string {
		$words = array(
			'title_missing'         => __( 'No SEO title', 'site-owner-seo' ),
			'title_too_short'       => __( 'Title too short', 'site-owner-seo' ),
			'title_too_long'        => __( 'Title too long', 'site-owner-seo' ),
			'description_missing'   => __( 'No description', 'site-owner-seo' ),
			'description_too_short' => __( 'Description too short', 'site-owner-seo' ),
			'description_too_long'  => __( 'Description too long', 'site-owner-seo' ),
		);
		$out   = array();
		foreach ( $codes as $code ) {
			$out[] = $words[ $code ] ?? $code;
		}
		return implode( ' · ', $out );
	}

	/**
	 * Grey hint for an empty box: what the site uses today. It is not saved. Reads the page's own words only,
	 * so a long list opens quickly.
	 *
	 * @param \WP_Post $post The page.
	 * @return array{title:string,description:string}
	 */
	private static function hints( \WP_Post $post ): array {
		$site = (string) get_bloginfo( 'name' );
		$text = '' !== trim( $post->post_excerpt ) ? Defaults::clean( $post->post_excerpt ) : Defaults::body_text( (string) strip_shortcodes( $post->post_content ) );
		return array(
			'title'       => Defaults::title( (string) $post->post_title, $site ),
			'description' => Defaults::description( (string) $text, (string) $post->post_title, $site, (string) get_bloginfo( 'description' ) ),
		);
	}

	/**
	 * Prints the page.
	 *
	 * @return void
	 */
	public function render(): void {
		self::require_access();

		$multi     = Multilingual::active();
		$languages = $multi ? Multilingual::languages() : array();
		$lang      = $multi ? Multilingual::current() : '';
		$titles    = PageIndex::meta( SeoFields::META_TITLE );
		$descs     = PageIndex::meta( SeoFields::META_DESCRIPTION );

		// The rows of this language: its pages, plus the pages that have no version in it yet.
		$ids = PageIndex::ids();
		if ( $multi ) {
			$rows = BulkEdit::rows_for_language(
				$ids,
				$lang,
				Multilingual::default_language(),
				array( Multilingual::class, 'post_language' ),
				array( Multilingual::class, 'translation' ),
				array_map( 'strval', array_keys( $languages ) )
			);
		} else {
			$rows = array_map(
				static function ( int $id ): array {
					return array(
						'id'      => $id,
						'missing' => false,
					);
				},
				$ids
			);
		}
		$rows = array_values(
			array_filter(
				$rows,
				static function ( array $row ): bool {
					return current_user_can( 'edit_post', $row['id'] );
				}
			)
		);

		// Status of every row from the saved values.
		$need = 0;
		foreach ( $rows as $i => $row ) {
			$codes                = $row['missing'] ? array() : BulkEdit::problems( $titles[ $row['id'] ] ?? '', $descs[ $row['id'] ] ?? '' );
			$rows[ $i ]['codes']  = $codes;
			$rows[ $i ]['attend'] = $row['missing'] || (bool) $codes;
			$need                += $rows[ $i ]['attend'] ? 1 : 0;
		}
		$total = count( $rows );

		// Search and filter (they change what is listed, never what has been typed).
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only picks what to list.
		$q    = isset( $_GET['sos_q'] ) ? trim( sanitize_text_field( wp_unslash( (string) $_GET['sos_q'] ) ) ) : '';
		$show = isset( $_GET['sos_show'] ) && in_array( $_GET['sos_show'], array( 'attention', 'complete' ), true ) ? sanitize_key( wp_unslash( (string) $_GET['sos_show'] ) ) : 'all';
		$page = isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( (string) $_GET['paged'] ) ) ) : 1;
		$msg  = isset( $_GET['sos_msg'] ) ? sanitize_key( wp_unslash( (string) $_GET['sos_msg'] ) ) : '';
		$n    = isset( $_GET['sos_n'] ) ? absint( wp_unslash( (string) $_GET['sos_n'] ) ) : 0;
		$keep = isset( $_GET['sos_keep'] ) ? preg_replace( '/[^0-9,]/', '', sanitize_text_field( wp_unslash( (string) $_GET['sos_keep'] ) ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$shown = array_values(
			array_filter(
				$rows,
				static function ( array $row ) use ( $q, $show ): bool {
					if ( 'attention' === $show && ! $row['attend'] ) {
						return false;
					}
					if ( 'complete' === $show && $row['attend'] ) {
						return false;
					}
					if ( '' !== $q ) {
						$title = (string) get_the_title( $row['id'] );
						$slug  = (string) get_post_field( 'post_name', $row['id'] );
						if ( false === mb_stripos( $title . ' ' . $slug, $q ) ) {
							return false;
						}
					}
					return true;
				}
			)
		);
		$count = count( $shown );
		$pages = max( 1, (int) ceil( $count / self::PER_PAGE ) );
		$page  = min( $page, $pages );
		$slice = array_slice( $shown, ( $page - 1 ) * self::PER_PAGE, self::PER_PAGE );

		$base = array( 'page' => Menu::BULK_SLUG );
		if ( $multi ) {
			$base['sos_lang'] = $lang;
		}
		$lang_name = $multi ? (string) ( $languages[ $lang ] ?? $lang ) : '';

		$time = @filemtime( SOS_PATH . 'assets/js/bulk-editor.js' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		wp_enqueue_script( 'sos-bulk-editor', SOS_URL . 'assets/js/bulk-editor.js', array(), SOS_VERSION . ( $time ? '.' . $time : '' ), true );
		?>
		<div class="wrap sos-wrap sos-app sos-bulk-app">
			<header class="sos-head">
				<div>
					<h1><?php esc_html_e( 'Bulk editor', 'site-owner-seo' ); ?></h1>
					<p class="sos-muted">
						<?php
						echo esc_html( $multi ? __( 'Edit SEO titles and descriptions for many pages at once. Each language keeps its own values.', 'site-owner-seo' ) : __( 'Edit SEO titles and descriptions for many pages at once.', 'site-owner-seo' ) );
						?>
					</p>
				</div>
			</header>

			<?php if ( 'saved' === $msg || 'partial' === $msg ) : ?>
				<div class="notice <?php echo 'saved' === $msg ? 'notice-success' : 'notice-warning'; ?> is-dismissible" role="status" id="sos-bulk-notice" data-keep="<?php echo esc_attr( $keep ); ?>">
					<p>
						<?php
						/* translators: %s: number of pages saved */
						echo esc_html( sprintf( __( 'Pages saved: %s.', 'site-owner-seo' ), number_format_i18n( $n ) ) );
						if ( 'partial' === $msg ) {
							echo ' ' . esc_html__( 'Some pages could not be saved (a value is too long, or you may not edit that page). They are still in the table so you can fix them.', 'site-owner-seo' );
						}
						?>
					</p>
				</div>
			<?php endif; ?>

			<?php if ( $multi ) : ?>
				<?php $this->render_tabs( $languages, $lang ); ?>
				<p class="sos-muted sos-tight">
					<?php
					echo wp_kses(
						Multilingual::default_language() === $lang
							/* translators: %s: language name */
							? sprintf( esc_html__( 'Showing %s, your site\'s main language.', 'site-owner-seo' ), '<strong dir="auto">' . esc_html( $lang_name ) . '</strong>' )
							/* translators: %s: language name */
							: sprintf( esc_html__( 'Showing %s.', 'site-owner-seo' ), '<strong dir="auto">' . esc_html( $lang_name ) . '</strong>' ),
						array( 'strong' => array( 'dir' => true ) )
					);
					?>
				</p>
				<?php /* translators: %s: name of the translation plugin */ ?>
				<p class="sos-muted sos-tight"><?php echo esc_html( sprintf( __( 'Languages come from %s. A language added there shows up here by itself.', 'site-owner-seo' ), Multilingual::source_name() ) ); ?></p>
			<?php endif; ?>

			<section class="sos-panel sos-bulk" aria-labelledby="sos-bulk-h">
				<div class="sos-panel-head">
					<h2 id="sos-bulk-h">
						<?php
						echo esc_html( $multi ? sprintf( /* translators: %s: language name */ __( 'Pages in %s', 'site-owner-seo' ), $lang_name ) : __( 'Pages', 'site-owner-seo' ) );
						?>
					</h2>
					<?php /* translators: 1: number of pages, 2: number that need attention */ ?>
					<span class="sos-muted"><?php echo esc_html( sprintf( __( '%1$s pages · %2$s need attention', 'site-owner-seo' ), number_format_i18n( $total ), number_format_i18n( $need ) ) ); ?></span>
				</div>

				<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="sos-bulk-filter" id="sos-bulk-filter">
					<?php foreach ( $base as $key => $value ) : ?>
						<input type="hidden" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( (string) $value ); ?>" />
					<?php endforeach; ?>
					<div class="sos-bulk-find">
						<label for="sos-bulk-q"><?php esc_html_e( 'Find a page', 'site-owner-seo' ); ?></label>
						<input type="search" id="sos-bulk-q" name="sos_q" value="<?php echo esc_attr( $q ); ?>" placeholder="<?php esc_attr_e( 'Search by page name', 'site-owner-seo' ); ?>" />
					</div>
					<div class="sos-bulk-show">
						<label for="sos-bulk-show"><?php esc_html_e( 'Show', 'site-owner-seo' ); ?></label>
						<select id="sos-bulk-show" name="sos_show">
							<option value="all"<?php selected( $show, 'all' ); ?>><?php esc_html_e( 'All pages', 'site-owner-seo' ); ?></option>
							<option value="attention"<?php selected( $show, 'attention' ); ?>><?php esc_html_e( 'Needs attention', 'site-owner-seo' ); ?></option>
							<option value="complete"<?php selected( $show, 'complete' ); ?>><?php esc_html_e( 'Complete', 'site-owner-seo' ); ?></option>
						</select>
					</div>
					<button type="submit" class="button sos-bulk-apply"><?php esc_html_e( 'Show', 'site-owner-seo' ); ?></button>
				</form>

				<p class="sos-bulk-hint"><?php esc_html_e( 'Grey text in an empty box is only a hint showing what your site uses today. It is not saved.', 'site-owner-seo' ); ?></p>

				<?php if ( ! $slice ) : ?>
					<p><?php esc_html_e( 'No pages match.', 'site-owner-seo' ); ?></p>
				<?php else : ?>
					<div class="sos-table-wrap">
						<table class="sos-bulk-table"
							data-t-empty="<?php esc_attr_e( 'Empty', 'site-owner-seo' ); ?>"
							data-t-short="<?php esc_attr_e( 'Too short', 'site-owner-seo' ); ?>"
							data-t-good="<?php esc_attr_e( 'Good length', 'site-owner-seo' ); ?>"
							data-t-long="<?php esc_attr_e( 'Too long', 'site-owner-seo' ); ?>">
							<thead>
								<tr>
									<th scope="col"><?php esc_html_e( 'Page', 'site-owner-seo' ); ?></th>
									<th scope="col"><?php esc_html_e( 'SEO title', 'site-owner-seo' ); ?> <span class="sos-muted"><?php echo esc_html( BulkEdit::TITLE_MIN . '–' . BulkEdit::TITLE_MAX ); ?></span></th>
									<th scope="col"><?php esc_html_e( 'Meta description', 'site-owner-seo' ); ?> <span class="sos-muted"><?php echo esc_html( BulkEdit::DESC_MIN . '–' . BulkEdit::DESC_MAX ); ?></span></th>
									<th scope="col"><?php esc_html_e( 'Status', 'site-owner-seo' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php
								foreach ( $slice as $row ) {
									$this->render_row( $row, $titles, $descs, $lang, $lang_name );
								}
								?>
							</tbody>
						</table>
					</div>
					<div class="sos-bulk-foot">
						<?php
						$from = ( $page - 1 ) * self::PER_PAGE + 1;
						$to   = min( $count, $page * self::PER_PAGE );
						/* translators: 1: first row number, 2: last row number, 3: total number of pages listed */
						echo '<span class="sos-muted">' . esc_html( sprintf( __( 'Showing %1$s–%2$s of %3$s pages', 'site-owner-seo' ), number_format_i18n( $from ), number_format_i18n( $to ), number_format_i18n( $count ) ) ) . '</span>';
						$args = $base + array(
							'sos_q'    => $q,
							'sos_show' => $show,
						);
						?>
						<span class="sos-pager">
							<?php if ( $page > 1 ) : ?>
								<a class="button sos-btn-secondary" href="<?php echo esc_url( add_query_arg( $args + array( 'paged' => $page - 1 ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Previous', 'site-owner-seo' ); ?></a>
							<?php else : ?>
								<span class="button sos-btn-secondary disabled" aria-disabled="true"><?php esc_html_e( 'Previous', 'site-owner-seo' ); ?></span>
							<?php endif; ?>
							<?php if ( $page < $pages ) : ?>
								<a class="button sos-btn-secondary" href="<?php echo esc_url( add_query_arg( $args + array( 'paged' => $page + 1 ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Next', 'site-owner-seo' ); ?></a>
							<?php else : ?>
								<span class="button sos-btn-secondary disabled" aria-disabled="true"><?php esc_html_e( 'Next', 'site-owner-seo' ); ?></span>
							<?php endif; ?>
						</span>
					</div>
				<?php endif; ?>
			</section>

			<?php
			/* translators: %s: number of unsaved changes. */
			$text_many = __( '%s unsaved changes', 'site-owner-seo' );
			/* translators: %s: number of changes the button saves. */
			$text_save_many = __( 'Save %s changes', 'site-owner-seo' );
			?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="sos-bulk-save" class="sos-bulk-bar" hidden
				data-langs="<?php echo esc_attr( (string) wp_json_encode( $languages ) ); ?>"
				data-one="<?php echo esc_attr__( '1 unsaved change', 'site-owner-seo' ); ?>"
				data-many="<?php echo esc_attr( $text_many ); ?>"
				data-save-one="<?php echo esc_attr__( 'Save 1 change', 'site-owner-seo' ); ?>"
				data-save-many="<?php echo esc_attr( $text_save_many ); ?>"
				data-leave="<?php echo esc_attr__( 'You have unsaved changes.', 'site-owner-seo' ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>" />
				<?php wp_nonce_field( self::ACTION ); ?>
				<input type="hidden" name="sos_lang" value="<?php echo esc_attr( $lang ); ?>" />
				<input type="hidden" name="sos_changes" id="sos-bulk-changes" value="" />
				<div class="sos-bulk-bar-text" role="status" aria-live="polite">
					<strong id="sos-bulk-count"></strong>
					<span class="sos-muted" id="sos-bulk-split"></span>
					<?php if ( $multi ) : ?>
						<span class="sos-muted"><?php esc_html_e( 'Changes are kept when you switch language. Saving stores each value in its own language only.', 'site-owner-seo' ); ?></span>
					<?php endif; ?>
				</div>
				<div class="sos-bulk-bar-buttons">
					<button type="button" class="button sos-btn-secondary" id="sos-bulk-discard"><?php esc_html_e( 'Discard changes', 'site-owner-seo' ); ?></button>
					<button type="submit" class="button button-primary sos-btn-primary" id="sos-bulk-submit"></button>
				</div>
			</form>
		</div>
		<?php
	}

	/**
	 * Language tabs with the number of unsaved changes in each (filled by the script), or the searchable list for many languages.
	 *
	 * @param array<string,string> $languages Code => name.
	 * @param string               $lang      Chosen code.
	 * @return void
	 */
	private function render_tabs( array $languages, string $lang ): void {
		if ( count( $languages ) > 5 ) {
			Multilingual::render_selector( Menu::BULK_SLUG, $lang, false, array(), array(), __( 'Edit language', 'site-owner-seo' ) );
			return;
		}
		echo '<nav class="sos-langbar" aria-label="' . esc_attr__( 'Edit language', 'site-owner-seo' ) . '">';
		echo '<span class="sos-langbar-label">' . esc_html__( 'Edit language', 'site-owner-seo' ) . '</span><span class="sos-seg">';
		foreach ( $languages as $code => $name ) {
			$url = add_query_arg(
				array(
					'page'     => Menu::BULK_SLUG,
					'sos_lang' => (string) $code,
				),
				admin_url( 'admin.php' )
			);
			printf(
				'<a href="%1$s" class="sos-seg-item%2$s"%3$s lang="%4$s" dir="auto">%5$s <span class="sos-count" data-pending-for="%4$s" hidden></span></a>',
				esc_url( $url ),
				(string) $code === $lang ? ' is-on' : '',
				(string) $code === $lang ? ' aria-current="true"' : '',
				esc_attr( (string) $code ),
				esc_html( $name )
			);
		}
		echo '</span></nav>';
	}

	/**
	 * One row of the table.
	 *
	 * @param array             $row       Row from the list: id, missing, codes, attend.
	 * @param array<int,string> $titles    Saved titles.
	 * @param array<int,string> $descs     Saved descriptions.
	 * @param string            $lang      Chosen language code.
	 * @param string            $lang_name Chosen language name.
	 * @return void
	 */
	private function render_row( array $row, array $titles, array $descs, string $lang, string $lang_name ): void {
		$id   = (int) $row['id'];
		$post = get_post( $id );
		if ( ! $post ) {
			return;
		}
		$label = '' !== trim( $post->post_title ) ? $post->post_title : __( '(no title)', 'site-owner-seo' );
		$path  = (string) wp_parse_url( (string) get_permalink( $post ), PHP_URL_PATH );
		?>
		<tr data-id="<?php echo esc_attr( (string) $id ); ?>"<?php echo $row['missing'] ? ' class="is-missing"' : ''; ?>>
			<th scope="row">
				<strong dir="auto"><?php echo esc_html( $label ); ?></strong>
				<code class="sos-bulk-path"><?php echo esc_html( $path ); ?></code>
				<?php if ( ! $row['missing'] ) : ?>
					<span class="sos-changed-tag" hidden><?php esc_html_e( 'Changed', 'site-owner-seo' ); ?></span>
				<?php endif; ?>
			</th>
			<?php if ( $row['missing'] ) : ?>
				<?php $edit = get_edit_post_link( $id, 'raw' ); ?>
				<td>
					<?php /* translators: %s: language name */ ?>
					<p><?php echo esc_html( sprintf( __( 'No version in %s yet', 'site-owner-seo' ), $lang_name ) ); ?></p>
					<?php if ( $edit ) : ?>
						<?php /* translators: %s: name of the translation plugin */ ?>
						<a href="<?php echo esc_url( $edit ); ?>"><?php echo esc_html( sprintf( __( 'Add it in %s', 'site-owner-seo' ), Multilingual::source_name() ) ); ?> <span aria-hidden="true"><?php echo is_rtl() ? '←' : '→'; ?></span></a>
					<?php endif; ?>
				</td>
				<td>–</td>
				<td>
					<span class="sos-cov-bad"><?php echo DashboardPage::icon( 'warning' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed markup. ?><?php esc_html_e( 'Needs attention', 'site-owner-seo' ); ?></span>
					<span class="sos-muted sos-cov-sub"><?php esc_html_e( 'No version yet', 'site-owner-seo' ); ?></span>
				</td>
			<?php else : ?>
				<?php
				$title = $titles[ $id ] ?? '';
				$desc  = $descs[ $id ] ?? '';
				$hint  = self::hints( $post );
				$ts    = BulkEdit::length_state( $title, BulkEdit::TITLE_MIN, BulkEdit::TITLE_MAX );
				$ds    = BulkEdit::length_state( $desc, BulkEdit::DESC_MIN, BulkEdit::DESC_MAX );
				$words = array(
					'empty'     => __( 'Empty', 'site-owner-seo' ),
					'too_short' => __( 'Too short', 'site-owner-seo' ),
					'good'      => __( 'Good length', 'site-owner-seo' ),
					'too_long'  => __( 'Too long', 'site-owner-seo' ),
				);
				?>
				<td>
					<input type="text" class="sos-bulk-title" maxlength="<?php echo esc_attr( (string) SeoFields::TITLE_MAX ); ?>" dir="auto"
						value="<?php echo esc_attr( $title ); ?>" data-initial="<?php echo esc_attr( $title ); ?>"
						placeholder="<?php echo esc_attr( $hint['title'] ); ?>"
						aria-label="<?php echo esc_attr( sprintf( /* translators: %s: page title */ __( 'SEO title: %s', 'site-owner-seo' ), $label ) ); ?>" />
					<p class="sos-bulk-count sos-state-<?php echo esc_attr( $ts ); ?>" data-for="title" data-min="<?php echo esc_attr( (string) BulkEdit::TITLE_MIN ); ?>" data-max="<?php echo esc_attr( (string) BulkEdit::TITLE_MAX ); ?>"><?php echo esc_html( mb_strlen( trim( $title ) ) . ' / ' . BulkEdit::TITLE_MAX . ' · ' . $words[ $ts ] ); ?></p>
				</td>
				<td>
					<textarea class="sos-bulk-desc" rows="2" maxlength="<?php echo esc_attr( (string) SeoFields::DESCRIPTION_MAX ); ?>" dir="auto"
						data-initial="<?php echo esc_attr( $desc ); ?>"
						placeholder="<?php echo esc_attr( $hint['description'] ); ?>"
						aria-label="<?php echo esc_attr( sprintf( /* translators: %s: page title */ __( 'Meta description: %s', 'site-owner-seo' ), $label ) ); ?>"><?php echo esc_textarea( $desc ); ?></textarea>
					<p class="sos-bulk-count sos-state-<?php echo esc_attr( $ds ); ?>" data-for="description" data-min="<?php echo esc_attr( (string) BulkEdit::DESC_MIN ); ?>" data-max="<?php echo esc_attr( (string) BulkEdit::DESC_MAX ); ?>"><?php echo esc_html( mb_strlen( trim( $desc ) ) . ' / ' . BulkEdit::DESC_MAX . ' · ' . $words[ $ds ] ); ?></p>
				</td>
				<td>
					<?php if ( $row['codes'] ) : ?>
						<span class="sos-cov-bad"><?php echo DashboardPage::icon( 'warning' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed markup. ?><?php esc_html_e( 'Needs attention', 'site-owner-seo' ); ?></span>
						<span class="sos-muted sos-cov-sub"><?php echo esc_html( self::problem_text( $row['codes'] ) ); ?></span>
					<?php else : ?>
						<span class="sos-cov-ok"><?php echo DashboardPage::icon( 'good' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed markup. ?><?php esc_html_e( 'Complete', 'site-owner-seo' ); ?></span>
						<span class="sos-muted sos-cov-sub"><?php esc_html_e( 'Title and description look good', 'site-owner-seo' ); ?></span>
					<?php endif; ?>
					<?php
					$form = add_query_arg(
						array(
							'page'    => Menu::FORM_SLUG,
							'post_id' => $id,
						) + ( '' !== $lang ? array( 'sos_lang' => $lang ) : array() ),
						admin_url( 'admin.php' )
					);
					?>
					<a href="<?php echo esc_url( $form ); ?>"><?php esc_html_e( 'Open in SEO Management', 'site-owner-seo' ); ?><span class="screen-reader-text">: <?php echo esc_html( $label ); ?></span></a>
				</td>
			<?php endif; ?>
		</tr>
		<?php
	}
}
