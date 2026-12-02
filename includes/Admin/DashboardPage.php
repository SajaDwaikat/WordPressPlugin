<?php
/**
 * SEO Insights Dashboard.
 *
 * @package SiteOwnerSEO
 */

declare( strict_types=1 );

namespace SiteOwnerSEO\Admin;

use SiteOwnerSEO\Checks\CanonicalCheck;
use SiteOwnerSEO\Checks\H1Check;
use SiteOwnerSEO\Checks\ImageAltCheck;
use SiteOwnerSEO\Checks\NoindexCheck;
use SiteOwnerSEO\Checks\PageIndex;
use SiteOwnerSEO\Checks\PageScan;
use SiteOwnerSEO\Compatibility;
use SiteOwnerSEO\Checks\MetaDescriptionCheck;
use SiteOwnerSEO\Checks\Score;
use SiteOwnerSEO\Checks\TitleCheck;

defined( 'ABSPATH' ) || exit;

/**
 * The dashboard: SEO score, top issues and one card per check. Page speed arrives in a later milestone.
 */
final class DashboardPage {

	/**
	 * Prints the page.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die(
				esc_html__( 'You do not have permission to open this page.', 'site-owner-seo' ),
				'',
				array( 'response' => 403 )
			);
		}

		$this->maybe_recheck();

		$meta      = MetaDescriptionCheck::run();
		$titles    = TitleCheck::run();
		$canonical = CanonicalCheck::run();
		$scan      = PageScan::run();
		$h1        = H1Check::from_scan( $scan );
		$alt       = ImageAltCheck::from_scan( $scan );
		$noindex   = NoindexCheck::from_scan( $scan );
		$summary   = Score::compute( $meta, $titles, $canonical, $h1, $alt, $noindex );
		?>
		<div class="wrap sos-wrap sos-app">
			<header class="sos-head">
				<div>
					<h1><?php esc_html_e( 'SEO Insights', 'site-owner-seo' ); ?></h1>
					<p class="sos-muted"><?php echo esc_html( self::last_checked_text() ); ?></p>
				</div>
				<?php $this->render_recheck_button(); ?>
			</header>
			<?php Compatibility::render_notice(); ?>
			<?php $this->render_scan_progress( $scan ); ?>
			<?php $this->render_score( $summary, (int) $scan['total'] ); ?>

			<h2 class="sos-section-title"><?php esc_html_e( 'Details for each check', 'site-owner-seo' ); ?></h2>
			<div class="sos-card">
				<h2><?php esc_html_e( 'Meta descriptions', 'site-owner-seo' ); ?></h2>
				<?php $this->render_meta_description( $meta ); ?>
			</div>

			<div class="sos-card">
				<h2><?php esc_html_e( 'Page titles', 'site-owner-seo' ); ?></h2>
				<?php $this->render_titles( $titles ); ?>
			</div>

			<div class="sos-card">
				<h2><?php esc_html_e( 'Canonical addresses', 'site-owner-seo' ); ?></h2>
				<?php $this->render_canonical( $canonical ); ?>
			</div>

			<div class="sos-card">
				<h2><?php esc_html_e( 'Main heading (H1)', 'site-owner-seo' ); ?></h2>
				<?php $this->render_h1( $h1 ); ?>
			</div>

			<div class="sos-card">
				<h2><?php esc_html_e( 'Image descriptions (alt text)', 'site-owner-seo' ); ?></h2>
				<?php $this->render_alt( $alt ); ?>
			</div>

			<div class="sos-card">
				<h2><?php esc_html_e( 'Visible to search engines', 'site-owner-seo' ); ?></h2>
				<?php $this->render_noindex( $noindex ); ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Prints the progress box while pages are still being read in the background, and starts the script.
	 *
	 * @param array $scan Result of PageScan::run().
	 * @return void
	 */
	private function render_scan_progress( array $scan ): void {
		if ( $scan['pending'] < 1 ) {
			return;
		}

		wp_enqueue_script( 'sos-scan-progress', SOS_URL . 'assets/js/scan-progress.js', array(), SOS_VERSION, true );
		$attrs = array(
			'data-url'     => admin_url( 'admin-ajax.php' ),
			'data-action'  => ScanAjax::ACTION,
			'data-nonce'   => wp_create_nonce( ScanAjax::ACTION ),
			'data-total'   => (string) $scan['total'],
			'data-pending' => (string) $scan['pending'],
			/* translators: 1: pages read so far, 2: total published pages and posts */
			'data-count'   => __( '%1$s of %2$s pages read', 'site-owner-seo' ),
		);
		?>
		<div class="notice notice-info inline sos-scan" id="sos-scan"
		<?php
		foreach ( $attrs as $name => $value ) {
			printf( ' %1$s="%2$s"', esc_attr( $name ), esc_attr( $value ) );
		}
		?>
		>
			<p><strong><?php esc_html_e( 'Reading your pages in the background. The results below update when it is done.', 'site-owner-seo' ); ?></strong> <span class="sos-scan-count"></span></p>
			<p><progress max="<?php echo esc_attr( (string) $scan['total'] ); ?>" value="0"></progress></p>
			<p class="sos-scan-error" hidden><?php esc_html_e( 'Could not finish reading the pages. Press "Check again now" to try again.', 'site-owner-seo' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Throws away the saved H1 results when the owner asked for a fresh check.
	 * The link carries a nonce, so another website cannot trigger it.
	 *
	 * @return void
	 */
	private function maybe_recheck(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $_GET['sos_recheck'] ) ) {
			return;
		}
		check_admin_referer( 'sos_recheck' );
		update_option( PageScan::EPOCH_OPTION, (string) time(), false );
	}

	/**
	 * Prints the result of the meta description check.
	 *
	 * @param array{total:int,problems:array<string,int[]>} $meta Result of MetaDescriptionCheck::run().
	 * @return void
	 */
	private function render_meta_description( array $meta ): void {
		if ( 0 === $meta['total'] ) {
			echo '<p>' . esc_html__( 'No published pages or posts were found.', 'site-owner-seo' ) . '</p>';
			return;
		}

		$labels = array(
			'missing'   => __( 'No description', 'site-owner-seo' ),
			'too_short' => __( 'Too short', 'site-owner-seo' ),
			'too_long'  => __( 'Too long', 'site-owner-seo' ),
		);

		$by_page = array();
		foreach ( $meta['problems'] as $kind => $ids ) {
			foreach ( $ids as $post_id ) {
				$by_page[ $post_id ][] = $labels[ $kind ];
			}
		}

		if ( ! $by_page ) {
			echo '<p class="sos-ok">' . esc_html__( 'All your published pages have a good meta description.', 'site-owner-seo' ) . '</p>';
			return;
		}

		printf(
			'<p class="sos-number"><strong>%1$s</strong> %2$s</p>',
			esc_html( number_format_i18n( count( $by_page ) ) ),
			esc_html(
				sprintf(
					/* translators: %s: total number of published pages and posts */
					__( 'of %s published pages need a better meta description.', 'site-owner-seo' ),
					number_format_i18n( $meta['total'] )
				)
			)
		);

		$this->render_problem_list( $by_page, __( 'Edit description', 'site-owner-seo' ) );
	}

	/**
	 * Prints the result of the page title check.
	 *
	 * @param array{total:int,problems:array<string,int[]>} $result Result of TitleCheck::run().
	 * @return void
	 */
	private function render_titles( array $result ): void {
		if ( 0 === $result['total'] ) {
			echo '<p>' . esc_html__( 'No published pages or posts were found.', 'site-owner-seo' ) . '</p>';
			return;
		}

		$labels = array(
			'missing'   => __( 'No title', 'site-owner-seo' ),
			'too_short' => __( 'Too short', 'site-owner-seo' ),
			'too_long'  => __( 'Too long', 'site-owner-seo' ),
			'duplicate' => __( 'Same title as another page', 'site-owner-seo' ),
		);

		// Group the problems by page, so a page with two problems is listed once.
		$by_page = array();
		foreach ( $result['problems'] as $kind => $ids ) {
			foreach ( $ids as $post_id ) {
				$by_page[ $post_id ][] = $labels[ $kind ];
			}
		}

		if ( ! $by_page ) {
			echo '<p class="sos-ok">' . esc_html__( 'All your published pages have a good title.', 'site-owner-seo' ) . '</p>';
			return;
		}

		printf(
			'<p class="sos-number"><strong>%1$s</strong> %2$s</p>',
			esc_html( number_format_i18n( count( $by_page ) ) ),
			esc_html(
				sprintf(
					/* translators: %s: total number of published pages and posts */
					__( 'of %s published pages need a better title.', 'site-owner-seo' ),
					number_format_i18n( $result['total'] )
				)
			)
		);

		$this->render_problem_list( $by_page, __( 'Edit title', 'site-owner-seo' ) );
	}

	/**
	 * Prints up to ten pages with their problems and a link to the SEO Management form.
	 *
	 * @param array<int,string[]> $by_page   Page ID => problem labels.
	 * @param string              $link_text Text of the link.
	 * @return void
	 */
	private function render_problem_list( array $by_page, string $link_text, bool $to_editor = false ): void {
		echo '<ul class="sos-list">';
		foreach ( array_slice( $by_page, 0, 10, true ) as $post_id => $problems ) {
			$title = get_the_title( $post_id );
			$url   = $to_editor ? (string) get_edit_post_link( $post_id, 'raw' ) : add_query_arg(
				array(
					'page'    => Menu::FORM_SLUG,
					'post_id' => $post_id,
				),
				admin_url( 'admin.php' )
			);
			printf(
				'<li><span dir="auto">%1$s</span> <span class="description">%2$s</span> <a href="%3$s">%4$s</a></li>',
				esc_html( '' !== $title ? $title : __( '(no title)', 'site-owner-seo' ) ),
				esc_html( implode( ', ', $problems ) ),
				esc_url( $url ),
				esc_html( $link_text )
			);
		}
		echo '</ul>';
	}

	/**
	 * Prints the result of the canonical check.
	 *
	 * @param array{total:int,custom:int,problems:array<string,int[]>} $result Result of CanonicalCheck::run().
	 * @return void
	 */
	private function render_canonical( array $result ): void {
		if ( 0 === $result['total'] ) {
			echo '<p>' . esc_html__( 'No published pages or posts were found.', 'site-owner-seo' ) . '</p>';
			return;
		}

		$labels = array(
			'invalid'      => __( 'Not a full web address', 'site-owner-seo' ),
			'other_domain' => __( 'Points to another website', 'site-owner-seo' ),
			'insecure'     => __( 'Uses http instead of https', 'site-owner-seo' ),
			'other_page'   => __( 'Points to a different page', 'site-owner-seo' ),
		);

		$by_page = array();
		foreach ( $result['problems'] as $kind => $ids ) {
			foreach ( $ids as $post_id ) {
				$by_page[ $post_id ][] = $labels[ $kind ];
			}
		}

		if ( ! $by_page ) {
			echo '<p class="sos-ok">' . esc_html__( 'No canonical problems found.', 'site-owner-seo' ) . '</p>';
		} else {
			printf(
				'<p class="sos-number"><strong>%1$s</strong> %2$s</p>',
				esc_html( number_format_i18n( count( $by_page ) ) ),
				esc_html__( 'pages have a canonical address worth a look. If it is on purpose, you can leave it.', 'site-owner-seo' )
			);
			$this->render_problem_list( $by_page, __( 'Edit canonical', 'site-owner-seo' ) );
		}

		echo '<p class="description">' . esc_html(
			sprintf(
				/* translators: 1: pages with their own canonical, 2: total published pages and posts */
				__( '%1$s of %2$s pages have their own canonical address. The others use the default one from WordPress.', 'site-owner-seo' ),
				number_format_i18n( $result['custom'] ),
				number_format_i18n( $result['total'] )
			)
		) . '</p>';
	}

	/**
	 * Prints the button that reads the pages again instead of using the saved results.
	 *
	 * @return void
	 */
	private function render_recheck_button(): void {
		printf(
			'<a class="button sos-btn-secondary" href="%1$s">%2$s</a>',
			esc_url( wp_nonce_url( add_query_arg( 'sos_recheck', '1', admin_url( 'admin.php?page=' . Menu::DASHBOARD_SLUG ) ), 'sos_recheck' ) ),
			esc_html__( 'Check again now', 'site-owner-seo' )
		);
	}

	/**
	 * Prints the result of the search visibility (noindex) check.
	 *
	 * @param array{total:int,checked:int,problems:array<string,int[]>} $result Result of NoindexCheck::from_scan().
	 * @return void
	 */
	private function render_noindex( array $result ): void {
		if ( 0 === $result['total'] ) {
			echo '<p>' . esc_html__( 'No published pages or posts were found.', 'site-owner-seo' ) . '</p>';
			return;
		}

		if ( '0' === (string) get_option( 'blog_public' ) ) {
			printf(
				'<div class="notice notice-warning inline"><p>%1$s <a href="%2$s">%3$s</a></p></div>',
				esc_html__( 'WordPress is set to discourage search engines from indexing this whole website.', 'site-owner-seo' ),
				esc_url( admin_url( 'options-reading.php' ) ),
				esc_html__( 'Open the Reading settings', 'site-owner-seo' )
			);
		}

		$by_page = array();
		foreach ( $result['problems']['page'] as $post_id ) {
			$by_page[ $post_id ][] = __( 'Asks search engines not to show this page', 'site-owner-seo' );
		}

		if ( ! $by_page ) {
			echo '<p class="sos-ok">' . esc_html__( 'Every page we could read is open to search engines.', 'site-owner-seo' ) . '</p>';
		} else {
			printf(
				'<p class="sos-number"><strong>%1$s</strong> %2$s</p>',
				esc_html( number_format_i18n( count( $by_page ) ) ),
				esc_html__( 'pages tell search engines not to show them in results. If you did this on purpose, for example for a thank-you page, you can leave it.', 'site-owner-seo' )
			);
			echo '<p class="description">' . esc_html__( 'The setting can come from WordPress, your theme, or another plugin. Check the page settings and the Reading settings first.', 'site-owner-seo' ) . '</p>';
			$this->render_problem_list( $by_page, __( 'Open page', 'site-owner-seo' ), true );
		}

		if ( $result['checked'] < $result['total'] ) {
			echo '<p class="description">' . esc_html__( 'Some pages could not be read yet. They are listed in the Main heading card above.', 'site-owner-seo' ) . '</p>';
		}
	}

	/**
	 * Prints the result of the image alt text check.
	 *
	 * @param array{total:int,checked:int,images:int,problems:array<string,int[]>,counts:array<int,int>} $result Result of ImageAltCheck::from_scan().
	 * @return void
	 */
	private function render_alt( array $result ): void {
		if ( 0 === $result['total'] ) {
			echo '<p>' . esc_html__( 'No published pages or posts were found.', 'site-owner-seo' ) . '</p>';
			return;
		}


		$by_page = array();
		foreach ( $result['counts'] as $post_id => $count ) {
			/* translators: %s: number of images on the page that have no alt text */
			$by_page[ $post_id ][] = sprintf( __( 'Images without a description: %s', 'site-owner-seo' ), number_format_i18n( $count ) );
			if ( ! empty( $result['files'][ $post_id ] ) ) {
				/* translators: %s: file names of images without alt text, separated by commas */
				$by_page[ $post_id ][] = sprintf( __( 'Files: %s', 'site-owner-seo' ), implode( ', ', $result['files'][ $post_id ] ) );
			}
		}

		if ( ! $by_page ) {
			echo '<p class="sos-ok">' . esc_html__( 'Every image we could read has a description.', 'site-owner-seo' ) . '</p>';
		} else {
			printf(
				'<p class="sos-number"><strong>%1$s</strong> %2$s</p>',
				esc_html( number_format_i18n( count( $by_page ) ) ),
				esc_html__( 'pages have images without a description. If an image is only decoration, you can leave it.', 'site-owner-seo' )
			);
			echo '<p class="description">' . esc_html__( 'Open the page in SEO Management and write a short description for each image. Images that are written into your theme or page code cannot be described there, so the file name is shown to help you find them.', 'site-owner-seo' ) . '</p>';
			$this->render_problem_list( $by_page, __( 'Describe the images', 'site-owner-seo' ) );
		}

		if ( $result['checked'] < $result['total'] ) {
			echo '<p class="description">' . esc_html__( 'Some pages could not be read yet. They are listed in the Main heading card above.', 'site-owner-seo' ) . '</p>';
		}
	}

	/**
	 * Prints the result of the H1 check.
	 *
	 * @param array{total:int,checked:int,problems:array<string,int[]>} $result Result of H1Check::run().
	 * @return void
	 */
	private function render_h1( array $result ): void {
		if ( 0 === $result['total'] ) {
			echo '<p>' . esc_html__( 'No published pages or posts were found.', 'site-owner-seo' ) . '</p>';
			return;
		}


		$labels = array(
			'missing'  => __( 'No H1 heading', 'site-owner-seo' ),
			'multiple' => __( 'More than one H1 heading', 'site-owner-seo' ),
		);

		$by_page = array();
		foreach ( $result['problems'] as $kind => $ids ) {
			foreach ( $ids as $post_id ) {
				$by_page[ $post_id ][] = $labels[ $kind ];
			}
		}

		if ( ! $by_page ) {
			echo '<p class="sos-ok">' . esc_html__( 'Every page we could read has exactly one H1 heading.', 'site-owner-seo' ) . '</p>';
		} else {
			printf(
				'<p class="sos-number"><strong>%1$s</strong> %2$s</p>',
				esc_html( number_format_i18n( count( $by_page ) ) ),
				esc_html__( 'pages need a fix to their main heading. The heading comes from your theme or page content, not from this plugin.', 'site-owner-seo' )
			);
			echo '<p class="description">' . esc_html__( 'Open the page in the editor and make sure the page title is the only H1.', 'site-owner-seo' ) . '</p>';
			$this->render_problem_list( $by_page, __( 'Open page', 'site-owner-seo' ), true );
		}

		if ( $result['checked'] < $result['total'] ) {
			echo '<p class="description">' . esc_html(
				sprintf(
					/* translators: 1: pages read, 2: total published pages and posts */
					__( 'Read %1$s of %2$s pages. The others could not be read, or are still being read.', 'site-owner-seo' ),
					number_format_i18n( $result['checked'] ),
					number_format_i18n( $result['total'] )
				)
			) . '</p>';

			echo '<ul class="sos-list">';
			foreach ( array_slice( $result['unread'], 0, 10, true ) as $post_id => $reason ) {
				$title = get_the_title( $post_id );
				printf(
					'<li><span dir="auto">%1$s</span> <span class="description">%2$s</span></li>',
					esc_html( '' !== $title ? $title : __( '(no title)', 'site-owner-seo' ) ) . ( 'later' === $reason ? '' : ' <code dir="ltr">' . esc_html( (string) get_permalink( $post_id ) ) . '</code>' ),
					esc_html( 'later' === $reason ? __( 'Waiting to be read', 'site-owner-seo' ) : ( 'timeout' === $reason ? __( 'The page took too long to answer. It will be tried again in a few minutes.', 'site-owner-seo' ) : $reason ) )
				);
			}
			echo '</ul>';
		}
	}

	/**
	 * Wording for each issue the score can list.
	 *
	 * @return array<string,string>
	 */
	private static function issue_labels(): array {
		return array(
			'meta_missing'           => __( 'Pages with no meta description', 'site-owner-seo' ),
			'meta_too_short'         => __( 'Pages with a meta description that is too short', 'site-owner-seo' ),
			'meta_too_long'          => __( 'Pages with a meta description that is too long', 'site-owner-seo' ),
			'title_missing'          => __( 'Pages with no title', 'site-owner-seo' ),
			'title_too_short'        => __( 'Pages with a title that is too short', 'site-owner-seo' ),
			'title_too_long'         => __( 'Pages with a title that is too long', 'site-owner-seo' ),
			'title_duplicate'        => __( 'Pages that share a title with another page', 'site-owner-seo' ),
			'canonical_invalid'      => __( 'Pages whose canonical is not a full web address', 'site-owner-seo' ),
			'canonical_other_domain' => __( 'Pages whose canonical points to another website', 'site-owner-seo' ),
			'canonical_insecure'     => __( 'Pages whose canonical uses http instead of https', 'site-owner-seo' ),
			'canonical_other_page'   => __( 'Pages whose canonical points to a different page', 'site-owner-seo' ),
			'h1_missing'             => __( 'Pages with no H1 heading', 'site-owner-seo' ),
			'h1_multiple'            => __( 'Pages with more than one H1 heading', 'site-owner-seo' ),
			'alt_missing'            => __( 'Pages with images that have no description (alt text)', 'site-owner-seo' ),
			'noindex_page'           => __( 'Pages that ask search engines not to show them (noindex)', 'site-owner-seo' ),
		);
	}

	/**
	 * Says when the pages were last read, in words.
	 *
	 * @return string
	 */
	private static function last_checked_text(): string {
		$when = (int) get_option( PageScan::LAST_READ_OPTION, 0 );
		if ( $when < 1 ) {
			return __( 'Not checked yet.', 'site-owner-seo' );
		}
		/* translators: %s: how long ago, for example "5 minutes" */
		return sprintf( __( 'Last checked %s ago.', 'site-owner-seo' ), human_time_diff( $when, time() ) );
	}

	/**
	 * How serious each kind of problem is. Critical problems can keep a page out of search results or leave it
	 * without the basics; warnings make a page weaker but do not hide it.
	 *
	 * @param string $key Issue key from Score::compute().
	 * @return string 'critical' or 'warning'
	 */
	public static function severity( string $key ): string {
		$critical = array( 'meta_missing', 'title_missing', 'title_duplicate', 'h1_missing', 'noindex_page', 'canonical_invalid', 'canonical_other_domain' );
		return in_array( $key, $critical, true ) ? 'critical' : 'warning';
	}

	/**
	 * How each published page does on the checks that need no page reading: critical, warning or good.
	 * Pages that are not published are not in the result.
	 *
	 * @return array<int,string>
	 */
	public static function page_status(): array {
		$status = array();
		$groups = array(
			'meta_'      => MetaDescriptionCheck::run(),
			'title_'     => TitleCheck::run(),
			'canonical_' => CanonicalCheck::run(),
		);
		foreach ( $groups as $prefix => $result ) {
			foreach ( $result['problems'] as $kind => $ids ) {
				$level = self::severity( $prefix . $kind );
				foreach ( $ids as $id ) {
					$id = (int) $id;
					if ( 'critical' === $level || ! isset( $status[ $id ] ) || 'good' === $status[ $id ] ) {
						$status[ $id ] = 'critical' === ( $status[ $id ] ?? '' ) ? 'critical' : $level;
					}
				}
			}
		}
		foreach ( PageIndex::ids() as $id ) {
			$status[ $id ] = $status[ $id ] ?? 'good';
		}
		return $status;
	}

	/**
	 * Small icon that always comes with a word, so meaning never depends on colour alone.
	 *
	 * @param string $kind critical, warning or good.
	 * @param int    $size Width and height in pixels.
	 * @return string SVG markup (fixed, contains no user data).
	 */
	public static function icon( string $kind, int $size = 16 ): string {
		$open = '<svg class="sos-icon" width="' . $size . '" height="' . $size . '" viewBox="0 0 16 16" aria-hidden="true" focusable="false">';
		if ( 'critical' === $kind ) {
			return $open . '<path d="M5 .8h6L15.2 5v6L11 15.2H5L.8 11V5z" fill="currentColor"/><path d="M5.6 5.6l4.8 4.8M10.4 5.6l-4.8 4.8" stroke="#fff" stroke-width="1.8" stroke-linecap="round"/></svg>';
		}
		if ( 'warning' === $kind ) {
			return $open . '<path d="M8 1l7.4 13.4H.6z" fill="currentColor"/><path d="M8 5.8v4" stroke="#fff" stroke-width="1.8" stroke-linecap="round"/><circle cx="8" cy="12.2" r="1" fill="#fff"/></svg>';
		}
		return $open . '<circle cx="8" cy="8" r="7.5" fill="currentColor"/><path d="M4.6 8.3l2.2 2.2 4.6-4.7" stroke="#fff" stroke-width="1.8" fill="none" stroke-linecap="round" stroke-linejoin="round"/></svg>';
	}

	/**
	 * A severity label: icon plus word.
	 *
	 * @param string $kind critical, warning or good.
	 * @return string HTML.
	 */
	public static function pill( string $kind ): string {
		$labels = array(
			'critical' => __( 'Critical', 'site-owner-seo' ),
			'warning'  => __( 'Warning', 'site-owner-seo' ),
			'good'     => __( 'Good', 'site-owner-seo' ),
		);
		return '<span class="sos-pill sos-pill--' . esc_attr( $kind ) . '">' . self::icon( $kind ) . esc_html( $labels[ $kind ] ?? '' ) . '</span>';
	}

	/**
	 * Prints the score ring, the issues to fix first and the count of problems by severity.
	 *
	 * @param array{score:?int,issues:array<int,array{key:string,count:int,post_ids:int[]}>} $summary Result of Score::compute().
	 * @param int                                                                            $total   Published pages.
	 * @return void
	 */
	private function render_score( array $summary, int $total ): void {
		if ( null === $summary['score'] ) {
			echo '<div class="sos-panel"><p>' . esc_html__( 'No published pages or posts were found, so there is nothing to score yet.', 'site-owner-seo' ) . '</p></div>';
			return;
		}

		$score  = $summary['score'];
		$band   = $score >= 80 ? 'good' : ( $score >= 50 ? 'warning' : 'critical' );
		$names  = array(
			'good'     => __( 'Good', 'site-owner-seo' ),
			'warning'  => __( 'Needs work', 'site-owner-seo' ),
			'critical' => __( 'Poor', 'site-owner-seo' ),
		);
		$helps  = array(
			'good'     => __( 'Your pages are in good shape.', 'site-owner-seo' ),
			'warning'  => __( 'A few things need your attention.', 'site-owner-seo' ),
			'critical' => __( 'Several important problems are holding your pages back.', 'site-owner-seo' ),
		);
		$radius = 56;
		$circ   = 2 * M_PI * $radius;
		$dash   = round( $circ * $score / 100, 2 ) . ' ' . round( $circ, 2 );

		$labels   = self::issue_labels();
		$counts   = array(
			'critical' => 0,
			'warning'  => 0,
		);
		$affected = array();
		foreach ( $summary['issues'] as $issue ) {
			$counts[ self::severity( $issue['key'] ) ] += (int) $issue['count'];
			foreach ( $issue['post_ids'] as $pid ) {
				$affected[ (int) $pid ] = true;
			}
		}
		$passed = max( 0, $total - count( $affected ) );
		?>
		<div class="sos-grid">
			<section class="sos-panel sos-score-panel" aria-labelledby="sos-score-h">
				<h2 id="sos-score-h"><?php esc_html_e( 'Your SEO score', 'site-owner-seo' ); ?></h2>
				<div class="sos-score-row">
					<div class="sos-ring sos-ring--<?php echo esc_attr( $band ); ?>">
						<svg width="132" height="132" viewBox="0 0 132 132" aria-hidden="true" focusable="false">
							<circle cx="66" cy="66" r="56" class="sos-ring-track"/>
							<circle cx="66" cy="66" r="56" class="sos-ring-bar" stroke-dasharray="<?php echo esc_attr( $dash ); ?>" transform="rotate(-90 66 66)"/>
						</svg>
						<div class="sos-ring-text"><strong><?php echo esc_html( number_format_i18n( $score ) ); ?></strong><span><?php esc_html_e( 'out of 100', 'site-owner-seo' ); ?></span></div>
					</div>
					<div class="sos-score-side">
						<span class="sos-pill sos-pill--<?php echo esc_attr( $band ); ?>"><?php echo self::icon( $band ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed markup. ?><?php echo esc_html( $names[ $band ] ); ?></span>
						<p><?php echo esc_html( $helps[ $band ] ); ?></p>
						<p class="sos-muted"><?php esc_html_e( '80 and above is Good, 50 to 79 needs work, below 50 is Poor.', 'site-owner-seo' ); ?></p>
					</div>
				</div>
				<p class="sos-muted"><?php esc_html_e( 'The score is the share of checks your pages pass: a good description, a good title, a sound canonical address, a single H1 heading, a description for every image, and being open to search engines, on every published page. Page speed will be added later.', 'site-owner-seo' ); ?></p>
			</section>

			<section class="sos-panel sos-summary-panel" aria-labelledby="sos-sum-h">
				<h2 id="sos-sum-h"><?php esc_html_e( 'Summary', 'site-owner-seo' ); ?></h2>
				<ul class="sos-sev-list">
					<?php foreach ( array( 'critical' => $counts['critical'], 'warning' => $counts['warning'], 'good' => $passed ) as $kind => $num ) : ?>
						<li class="sos-sev sos-sev--<?php echo esc_attr( $kind ); ?>">
							<?php echo self::pill( $kind ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside. ?>
							<strong><?php echo esc_html( number_format_i18n( $num ) ); ?></strong>
							<span class="sos-muted">
								<?php echo esc_html( 'good' === $kind ? __( 'pages with no problems', 'site-owner-seo' ) : __( 'problems found', 'site-owner-seo' ) ); ?>
							</span>
						</li>
					<?php endforeach; ?>
				</ul>
			</section>
		</div>

		<section class="sos-panel" aria-labelledby="sos-top-h">
			<h2 id="sos-top-h"><?php esc_html_e( 'Fix these first', 'site-owner-seo' ); ?></h2>
			<?php if ( ! $summary['issues'] ) : ?>
				<div class="sos-allclear">
					<span class="sos-allclear-icon"><?php echo self::icon( 'good', 40 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed markup. ?></span>
					<div>
						<p><strong><?php esc_html_e( 'All clear', 'site-owner-seo' ); ?></strong></p>
						<p><?php esc_html_e( 'No problems found. Your pages pass every check.', 'site-owner-seo' ); ?></p>
					</div>
				</div>
			<?php else : ?>
				<ol class="sos-issues">
					<?php
					foreach ( $summary['issues'] as $issue ) :
						$url = 1 === preg_match( '/^(h1|noindex)_/', $issue['key'] )
							? (string) get_edit_post_link( $issue['post_ids'][0], 'raw' )
							: add_query_arg(
								array(
									'page'    => Menu::FORM_SLUG,
									'post_id' => $issue['post_ids'][0],
								),
								admin_url( 'admin.php' )
							);
						$label = $labels[ $issue['key'] ] ?? $issue['key'];
						$first = (string) get_the_title( $issue['post_ids'][0] );
						?>
						<li>
							<span class="sos-issue-sev"><?php echo self::pill( self::severity( $issue['key'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside. ?></span>
							<div class="sos-issue-body">
								<p class="sos-issue-text"><?php echo esc_html( $label ); ?> <span class="sos-muted">(<?php echo esc_html( number_format_i18n( $issue['count'] ) ); ?>)</span></p>
								<?php if ( '' !== $first ) : ?>
									<p class="sos-muted"><?php esc_html_e( 'Start with:', 'site-owner-seo' ); ?> <bdi><?php echo esc_html( $first ); ?></bdi></p>
								<?php endif; ?>
							</div>
							<a class="button sos-btn-secondary" href="<?php echo esc_url( $url ); ?>"><?php esc_html_e( 'Fix this', 'site-owner-seo' ); ?><span class="screen-reader-text">: <?php echo esc_html( $label ); ?></span></a>
						</li>
					<?php endforeach; ?>
				</ol>
			<?php endif; ?>
		</section>
		<?php
	}
}
