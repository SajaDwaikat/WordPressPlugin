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
		<div class="wrap sos-wrap">
			<h1><?php esc_html_e( 'SEO Insights', 'site-owner-seo' ); ?></h1>
			<?php Compatibility::render_notice(); ?>
			<?php $this->render_scan_progress( $scan ); ?>
			<?php $this->render_stale_note( $scan ); ?>
			<div class="sos-card">
				<h2><?php esc_html_e( 'Your SEO score', 'site-owner-seo' ); ?></h2>
				<?php $this->render_score( $summary ); ?>
			</div>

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
	 * Says so when some results come from an earlier check because the website was too busy to answer just now.
	 * The pages have not changed since, so those results are still true.
	 *
	 * @param array $scan Result of PageScan::run().
	 * @return void
	 */
	private function render_stale_note( array $scan ): void {
		$count = count( (array) ( $scan['stale'] ?? array() ) );
		if ( $count < 1 ) {
			return;
		}
		echo '<div class="notice notice-warning inline"><p>' . esc_html(
			sprintf(
				/* translators: %s: number of pages */
				__( 'Some pages (%s) could not be read just now because your website was busy. Their results are from the last successful check, and those pages have not changed since.', 'site-owner-seo' ),
				number_format_i18n( $count )
			)
		) . '</p></div>';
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
			'<p><a class="button" href="%1$s">%2$s</a></p>',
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

		$this->render_recheck_button();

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

		$this->render_recheck_button();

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
	 * Prints the score and the issues to fix first.
	 *
	 * @param array{score:?int,issues:array<int,array{key:string,count:int,post_ids:int[]}>} $summary Result of Score::compute().
	 * @return void
	 */
	private function render_score( array $summary ): void {
		if ( null === $summary['score'] ) {
			echo '<p>' . esc_html__( 'No published pages or posts were found, so there is nothing to score yet.', 'site-owner-seo' ) . '</p>';
			return;
		}

		$score = $summary['score'];
		$band  = $score >= 80 ? 'good' : ( $score >= 50 ? 'fair' : 'poor' );

		printf(
			'<p class="sos-score sos-score--%1$s"><strong>%2$s</strong> <span>/ 100</span></p>',
			esc_attr( $band ),
			esc_html( number_format_i18n( $score ) )
		);

		if ( ! $summary['issues'] ) {
			echo '<p class="sos-ok">' . esc_html__( 'No problems found. Your pages pass every check.', 'site-owner-seo' ) . '</p>';
		} else {
			echo '<h3>' . esc_html__( 'Fix these first', 'site-owner-seo' ) . '</h3>';
			echo '<ol class="sos-top-issues">';
			$labels = self::issue_labels();
			foreach ( $summary['issues'] as $issue ) {
				$url = 1 === preg_match( '/^(h1|noindex)_/', $issue['key'] )
					? (string) get_edit_post_link( $issue['post_ids'][0], 'raw' )
					: add_query_arg(
						array(
							'page'    => Menu::FORM_SLUG,
							'post_id' => $issue['post_ids'][0],
						),
						admin_url( 'admin.php' )
					);
				printf(
					'<li><span>%1$s <strong>(%2$s)</strong></span> <a href="%3$s">%4$s</a></li>',
					esc_html( $labels[ $issue['key'] ] ?? $issue['key'] ),
					esc_html( number_format_i18n( $issue['count'] ) ),
					esc_url( $url ),
					esc_html__( 'Fix the first one', 'site-owner-seo' )
				);
			}
			echo '</ol>';
		}

		echo '<p class="description">' . esc_html__( 'The score is the share of checks your pages pass: a good description, a good title, a sound canonical address, a single H1 heading, a description for every image, and being open to search engines, on every published page. Page speed will be added later.', 'site-owner-seo' ) . '</p>';
	}
}
