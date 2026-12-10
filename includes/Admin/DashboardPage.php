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
use SiteOwnerSEO\Checks\LanguageCoverage;
use SiteOwnerSEO\Checks\NoindexCheck;
use SiteOwnerSEO\Checks\PageIndex;
use SiteOwnerSEO\Checks\PageScan;
use SiteOwnerSEO\Checks\PageSpeed;
use SiteOwnerSEO\Checks\Priority;
use SiteOwnerSEO\Compatibility;
use SiteOwnerSEO\Multilingual;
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

		$this->maybe_start();
		$this->maybe_skip();
		$this->maybe_recheck();

		$started = (bool) get_option( 'sos_started', false ) || (int) get_option( PageScan::LAST_READ_OPTION, 0 ) > 0;
		// One language at a time, or all of them (ML-09, ML-14). Reading is done for every language, only the results are limited.
		$multi    = Multilingual::active();
		$lang     = $multi ? Multilingual::current( true ) : '';
		$scan_all = PageScan::run();
		$counts   = $multi && $started ? self::issue_counts( $scan_all ) : array();
		PageIndex::scope( $multi && Multilingual::ALL !== $lang ? $lang : '' );
		$meta      = MetaDescriptionCheck::run();
		$titles    = TitleCheck::run();
		$canonical = CanonicalCheck::run();
		$scan      = $multi && Multilingual::ALL !== $lang ? PageScan::only( $scan_all, PageIndex::ids() ) : $scan_all;
		$h1        = H1Check::from_scan( $scan );
		$alt       = ImageAltCheck::from_scan( $scan );
		$noindex   = NoindexCheck::from_scan( $scan );
		// With every language shown there is no single page to measure, so speed stays out.
		$all_langs = $multi && Multilingual::ALL === $lang;
		$speed     = array(
			'mobile'  => $all_langs ? null : PageSpeed::cached( 'mobile', $multi ? $lang : '' ),
			'desktop' => $all_langs ? null : PageSpeed::cached( 'desktop', $multi ? $lang : '' ),
		);
		$has_speed = null !== $speed['mobile'] || null !== $speed['desktop'];
		$summary   = Score::compute( $meta, $titles, $canonical, $h1, $alt, $noindex, self::importance(), PageIndex::ids(), $has_speed ? $speed : null );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks which problems to show.
		$only = isset( $_GET['sos_sev'] ) && in_array( $_GET['sos_sev'], array( 'critical', 'warning' ), true ) ? sanitize_key( wp_unslash( (string) $_GET['sos_sev'] ) ) : '';
		?>
		<div class="wrap sos-wrap sos-app">
			<header class="sos-head">
				<div>
					<h1><?php esc_html_e( 'SEO Insights', 'site-owner-seo' ); ?></h1>
					<p class="sos-muted"><?php echo esc_html( $started ? self::last_checked_text() : __( 'Not scanned yet', 'site-owner-seo' ) ); ?></p>
				</div>
				<?php
				if ( $started ) {
					$this->render_recheck_button();
				}
				?>
			</header>
			<?php Compatibility::render_notice(); ?>
			<?php
			if ( $multi ) {
				Multilingual::render_selector( Menu::DASHBOARD_SLUG, $lang, true, array(), $counts, __( 'Show results for', 'site-owner-seo' ) );
				$this->render_language_notes( $lang );
			}
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks which message to show.
			$checked = isset( $_GET['sos_checked'] ) ? sanitize_key( wp_unslash( (string) $_GET['sos_checked'] ) ) : '';
			if ( 'ok' === $checked ) {
				echo '<div class="notice notice-success is-dismissible" role="status"><p>' . esc_html__( 'The page was checked again.', 'site-owner-seo' ) . '</p></div>';
			} elseif ( 'fail' === $checked ) {
				echo '<div class="notice notice-warning is-dismissible" role="status"><p>' . esc_html__( 'This page still could not be read in time. Please try again in a few minutes.', 'site-owner-seo' ) . '</p></div>';
			}
			// The welcome card shows once, before the first scan. "Skip for now" hides it, and the Settings page can bring it back.
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks what to show.
			$again = isset( $_GET['sos_welcome'] );
			if ( $again || ( ! $started && ! get_option( 'sos_welcome_skipped', false ) ) ) {
				$this->render_welcome( $started );
				echo '</div>';
				return;
			}
			if ( ! $started ) {
				$this->render_not_started();
				echo '</div>';
				return;
			}
			$this->render_scan_progress( $scan_all );
			$this->render_score( $summary, (int) $scan['total'], $only, (array) $scan['unread'], $multi ? $lang : '' );
			?>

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
			<p class="sos-scan-error" hidden><?php esc_html_e( 'Could not finish reading the pages. Press "Scan now" to try again.', 'site-owner-seo' ); ?></p>
		</div>
		<?php
	}

	/**
	 * The first-run button: remembers that the owner has started, so the welcome card is not shown again.
	 * The link carries a nonce, so another website cannot trigger it.
	 *
	 * @return void
	 */
	private function maybe_start(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $_GET['sos_start'] ) ) {
			return;
		}
		check_admin_referer( 'sos_start' );
		update_option( 'sos_started', 1, false );
	}

	/**
	 * "Skip for now": remembers that the owner chose not to scan yet, so the welcome card is not shown again.
	 * The link carries a nonce, so another website cannot trigger it.
	 *
	 * @return void
	 */
	private function maybe_skip(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $_GET['sos_skip'] ) ) {
			return;
		}
		check_admin_referer( 'sos_skip' );
		update_option( 'sos_welcome_skipped', 1, false );
	}

	/**
	 * Short welcome card: why this matters and how the plugin helps. Shown before the first scan, and again when
	 * the owner asks for it on the Settings page.
	 *
	 * @param bool $started Whether a scan was already started (the card is then only a reminder).
	 * @return void
	 */
	private function render_welcome( bool $started ): void {
		$home = admin_url( 'admin.php?page=' . Menu::DASHBOARD_SLUG );
		$go   = $started ? $home : wp_nonce_url( add_query_arg( 'sos_start', '1', $home ), 'sos_start' );
		$skip = wp_nonce_url( add_query_arg( 'sos_skip', '1', $home ), 'sos_skip' );
		?>
		<section class="sos-panel sos-welcome" aria-labelledby="sos-welcome-h">
			<div class="sos-welcome-art" aria-hidden="true"><span></span></div>
			<div class="sos-welcome-body">
				<h2 id="sos-welcome-h"><?php esc_html_e( 'Welcome! Let\'s see how search engines see your site', 'site-owner-seo' ); ?></h2>
				<p><?php esc_html_e( 'Site Owner SEO checks your pages and tells you, in plain words, what to fix first.', 'site-owner-seo' ); ?></p>
				<p><?php esc_html_e( 'Search engines can only show your pages to the right people when they understand them. Clear titles and descriptions bring more visitors who are looking for what you offer.', 'site-owner-seo' ); ?></p>
				<ul class="sos-welcome-list">
					<li><?php echo self::icon( 'good' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed markup. ?><span><?php esc_html_e( 'It finds problems such as missing titles, slow pages and pages hidden from Google.', 'site-owner-seo' ); ?></span></li>
					<li><?php echo self::icon( 'good' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed markup. ?><span><?php esc_html_e( 'It explains why each problem matters, so you know what to fix first.', 'site-owner-seo' ); ?></span></li>
					<li><?php echo self::icon( 'good' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed markup. ?><span><?php esc_html_e( 'It lets you edit titles, descriptions and page addresses for every language your site has.', 'site-owner-seo' ); ?></span></li>
				</ul>
				<p class="sos-welcome-note"><?php esc_html_e( 'Nothing on your site changes until you press Save.', 'site-owner-seo' ); ?></p>
				<p class="sos-welcome-actions">
					<a class="button button-primary sos-btn-primary" href="<?php echo esc_url( $go ); ?>"><?php echo esc_html( $started ? __( 'Back to my results', 'site-owner-seo' ) : __( 'Get started', 'site-owner-seo' ) ); ?></a>
					<?php if ( ! $started ) : ?>
						<a href="<?php echo esc_url( $skip ); ?>"><?php esc_html_e( 'Skip for now', 'site-owner-seo' ); ?></a>
					<?php endif; ?>
				</p>
			</div>
		</section>
		<p class="sos-muted"><?php esc_html_e( 'You can see this welcome again from Site Owner SEO › Settings.', 'site-owner-seo' ); ?></p>
		<?php
	}

	/**
	 * Shown when the welcome card was skipped and no scan has run yet.
	 *
	 * @return void
	 */
	private function render_not_started(): void {
		$url = wp_nonce_url( add_query_arg( 'sos_start', '1', admin_url( 'admin.php?page=' . Menu::DASHBOARD_SLUG ) ), 'sos_start' );
		?>
		<section class="sos-panel" aria-labelledby="sos-notscanned-h">
			<h2 id="sos-notscanned-h"><?php esc_html_e( 'Not scanned yet', 'site-owner-seo' ); ?></h2>
			<p><?php esc_html_e( 'Run your first scan to see how search engines see your site. It checks every published page and takes about a minute.', 'site-owner-seo' ); ?></p>
			<p><a class="button button-primary sos-btn-primary" href="<?php echo esc_url( $url ); ?>"><?php esc_html_e( 'Run first scan', 'site-owner-seo' ); ?></a></p>
		</section>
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
	 * @param bool                $to_editor Link to the page editor instead of the form.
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
			esc_html__( 'Scan now', 'site-owner-seo' )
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
	 * How serious a kind of problem is.
	 *
	 * @param string $key Issue key from Score::compute().
	 * @return string 'critical' or 'warning'
	 */
	public static function severity( string $key ): string {
		return Priority::severity( $key );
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
	 * A small label with the language of a page, shown only when all languages are listed together (ML-09).
	 *
	 * @param int $post_id Page ID.
	 * @return string Escaped markup, or an empty string.
	 */
	private static function lang_chip( int $post_id ): string {
		if ( ! Multilingual::active() || Multilingual::ALL !== Multilingual::current( true ) ) {
			return '';
		}
		$code      = Multilingual::post_language( $post_id );
		$languages = Multilingual::languages();
		if ( '' === $code || ! isset( $languages[ $code ] ) ) {
			return '';
		}
		return ' <span class="sos-lang-chip" lang="' . esc_attr( $code ) . '" dir="auto">' . esc_html( $languages[ $code ] ) . '</span>';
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
	 * Importance of each page for the ranking: home page 3, pages in a menu 2, all others 1.
	 *
	 * @return array<int,int>
	 */
	private static function importance(): array {
		$map  = array();
		$home = (int) get_option( 'page_on_front' );
		foreach ( (array) get_nav_menu_locations() as $menu_id ) {
			foreach ( (array) wp_get_nav_menu_items( (int) $menu_id ) as $item ) {
				if ( 'post_type' === $item->type ) {
					$map[ (int) $item->object_id ] = 2;
				}
			}
		}
		if ( $home > 0 ) {
			$map[ $home ] = 3;
		}
		// Every language counts its own home page and menu pages as important too (ML-11).
		if ( Multilingual::active() ) {
			foreach ( $map as $id => $weight ) {
				foreach ( array_keys( Multilingual::languages() ) as $code ) {
					$t = Multilingual::translation( (int) $id, (string) $code );
					if ( $t > 0 && ! isset( $map[ $t ] ) ) {
						$map[ $t ] = $weight;
					}
				}
			}
		}
		return $map;
	}

	/**
	 * Plain wording for each problem: one page, many pages, and why it matters.
	 *
	 * @return array<string,array{one:string,many:string,why:string,group:string}>
	 */
	private static function issue_texts(): array {
		/* translators: %s: number of pages */
		$no_desc = __( '%s pages have no description', 'site-owner-seo' );
		return array(
			'meta_missing'           => array(
				'one'   => __( 'This page has no description', 'site-owner-seo' ),
				'many'  => $no_desc,
				'why'   => __( 'Without one, Google picks random text from the page.', 'site-owner-seo' ),
				'group' => 'descs',
			),
			'meta_too_short'         => array(
				'one'   => __( 'The description is too short', 'site-owner-seo' ),
				/* translators: %s: number of pages */
				'many'  => __( '%s descriptions are too short', 'site-owner-seo' ),
				'why'   => __( 'A very short description gives people little reason to click.', 'site-owner-seo' ),
				'group' => 'descs',
			),
			'meta_too_long'          => array(
				'one'   => __( 'The description is too long', 'site-owner-seo' ),
				/* translators: %s: number of pages */
				'many'  => __( '%s descriptions are too long', 'site-owner-seo' ),
				'why'   => __( 'Google cuts it short, so the last part won’t show.', 'site-owner-seo' ),
				'group' => 'descs',
			),
			'title_missing'          => array(
				'one'   => __( 'This page has no SEO title', 'site-owner-seo' ),
				/* translators: %s: number of pages */
				'many'  => __( '%s pages have no SEO title', 'site-owner-seo' ),
				'why'   => __( 'Google will write its own title, which may not say what you offer.', 'site-owner-seo' ),
				'group' => 'titles',
			),
			'title_too_short'        => array(
				'one'   => __( 'The title is too short', 'site-owner-seo' ),
				/* translators: %s: number of pages */
				'many'  => __( '%s titles are too short', 'site-owner-seo' ),
				'why'   => __( 'A very short title says little about what the page offers.', 'site-owner-seo' ),
				'group' => 'titles',
			),
			'title_too_long'         => array(
				'one'   => __( 'The title is too long', 'site-owner-seo' ),
				/* translators: %s: number of pages */
				'many'  => __( '%s titles are too long', 'site-owner-seo' ),
				'why'   => __( 'Google cuts long titles short, so people won’t see the end.', 'site-owner-seo' ),
				'group' => 'titles',
			),
			'title_duplicate'        => array(
				'one'   => __( 'This page has the same title as another page', 'site-owner-seo' ),
				/* translators: %s: number of pages */
				'many'  => __( '%s pages share a title with another page', 'site-owner-seo' ),
				'why'   => __( 'Google can’t tell which one to show, so both may appear lower.', 'site-owner-seo' ),
				'group' => 'titles',
			),
			'canonical_invalid'      => array(
				'one'   => __( 'The canonical address is not a full web address', 'site-owner-seo' ),
				/* translators: %s: number of pages */
				'many'  => __( '%s pages have a canonical that is not a full web address', 'site-owner-seo' ),
				'why'   => __( 'Google ignores a canonical it cannot read.', 'site-owner-seo' ),
				'group' => 'canon',
			),
			'canonical_other_domain' => array(
				'one'   => __( 'This page points Google to another website', 'site-owner-seo' ),
				/* translators: %s: number of pages */
				'many'  => __( '%s pages point Google to another website', 'site-owner-seo' ),
				'why'   => __( 'Searchers may be sent to a different website instead of yours.', 'site-owner-seo' ),
				'group' => 'canon',
			),
			'canonical_insecure'     => array(
				'one'   => __( 'The canonical address uses http instead of https', 'site-owner-seo' ),
				/* translators: %s: number of pages */
				'many'  => __( '%s pages have a canonical that uses http instead of https', 'site-owner-seo' ),
				'why'   => __( 'Google may prefer an insecure version of the page.', 'site-owner-seo' ),
				'group' => 'canon',
			),
			'canonical_other_page'   => array(
				'one'   => __( 'This page points Google to a different page', 'site-owner-seo' ),
				/* translators: %s: number of pages */
				'many'  => __( '%s pages point Google to a different page', 'site-owner-seo' ),
				'why'   => __( 'This page may not appear in search results at all.', 'site-owner-seo' ),
				'group' => 'canon',
			),
			'h1_missing'             => array(
				'one'   => __( 'This page has no main heading (H1)', 'site-owner-seo' ),
				/* translators: %s: number of pages */
				'many'  => __( '%s pages have no main heading (H1)', 'site-owner-seo' ),
				'why'   => __( 'The main heading tells people and Google what the page is about.', 'site-owner-seo' ),
				'group' => 'content',
			),
			'h1_multiple'            => array(
				'one'   => __( 'This page has more than one main heading (H1)', 'site-owner-seo' ),
				/* translators: %s: number of pages */
				'many'  => __( '%s pages have more than one main heading (H1)', 'site-owner-seo' ),
				'why'   => __( 'Several main headings make the topic of the page unclear.', 'site-owner-seo' ),
				'group' => 'content',
			),
			'alt_missing'            => array(
				'one'   => __( 'Some images on this page have no description', 'site-owner-seo' ),
				/* translators: %s: number of pages */
				'many'  => __( '%s pages have images with no description', 'site-owner-seo' ),
				'why'   => __( 'Image descriptions help people who use screen readers and help Google understand your images.', 'site-owner-seo' ),
				'group' => 'content',
			),
			'noindex_page'           => array(
				'one'   => __( 'This page is hidden from Google', 'site-owner-seo' ),
				/* translators: %s: number of pages */
				'many'  => __( '%s pages are hidden from Google', 'site-owner-seo' ),
				'why'   => __( 'A setting tells search engines to skip it, so nobody finds it in search.', 'site-owner-seo' ),
				'group' => 'content',
			),
		);
	}

	/**
	 * Link that opens the right screen to fix a problem on one page.
	 *
	 * @param string $key     Issue key.
	 * @param int    $post_id Page ID.
	 * @return string
	 */
	private static function fix_url( string $key, int $post_id ): string {
		if ( 1 === preg_match( '/^(h1|noindex)_/', $key ) ) {
			return (string) get_edit_post_link( $post_id, 'raw' );
		}
		return add_query_arg(
			array(
				'page'    => Menu::FORM_SLUG,
				'post_id' => $post_id,
				'sos_fix' => $key,
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * One-line wording of a problem, for the "Fixing" banner on the form.
	 *
	 * @param string $key Issue key.
	 * @return string Empty when the key is unknown.
	 */
	public static function issue_line( string $key ): string {
		$texts = self::issue_texts();
		return isset( $texts[ $key ]['one'] ) ? $texts[ $key ]['one'] : '';
	}

	/**
	 * Prints the score ring, the issues to fix first, the count by severity and the recommendations.
	 *
	 * @param array             $summary Result of Score::compute().
	 * @param int               $total   Published pages.
	 * @param string            $only   Show only 'critical' or 'warning' problems, or '' for all.
	 * @param array<int,string> $unread Pages that could not be read yet, with the reason.
	 * @param string            $lang   Language code, or the all-languages value.
	 * @return void
	 */
	private function render_score( array $summary, int $total, string $only = '', array $unread = array(), string $lang = '' ): void {
		if ( null === $summary['score'] ) {
			echo '<div class="sos-panel"><p>' . esc_html__( 'No published pages or posts were found, so there is nothing to score yet.', 'site-owner-seo' ) . '</p></div>';
			return;
		}

		$score  = (int) $summary['score'];
		$band   = $score >= 80 ? 'good' : ( $score >= 50 ? 'warning' : 'critical' );
		$names  = array(
			'good'     => __( 'Good', 'site-owner-seo' ),
			'warning'  => __( 'Needs work', 'site-owner-seo' ),
			'critical' => __( 'Poor', 'site-owner-seo' ),
		);
		$helps  = array(
			'good'     => __( 'Your site is in good shape. Keep an eye on new pages.', 'site-owner-seo' ),
			'warning'  => __( 'Fix the issues below to raise your score.', 'site-owner-seo' ),
			'critical' => __( 'Start with the critical issues below. They hurt the most.', 'site-owner-seo' ),
		);
		$circ   = 2 * M_PI * 56;
		$dash   = round( $circ * $score / 100, 2 ) . ' ' . round( $circ, 2 );
		$texts  = self::issue_texts();
		$counts = array(
			'critical' => 0,
			'warning'  => 0,
		);
		foreach ( $summary['all'] as $issue ) {
			$counts[ Priority::severity( $issue['key'] ) ] += (int) $issue['count'];
		}
		$passed = max( 0, (int) $summary['tests'] - (int) $summary['failed'] );
		$top    = Priority::rank( $summary['all'], self::importance(), 5, $only );
		$base   = admin_url( 'admin.php?page=' . Menu::DASHBOARD_SLUG );
		?>
		<div class="sos-grid">
			<section class="sos-panel sos-score-panel" aria-labelledby="sos-score-h">
				<h2 id="sos-score-h"><?php esc_html_e( 'Overall score', 'site-owner-seo' ); ?></h2>
				<p class="sos-muted sos-tight"><?php echo esc_html( self::scope_label( $lang ) ); ?></p>
				<div class="sos-score-row">
					<div class="sos-ring sos-ring--<?php echo esc_attr( $band ); ?>">
						<svg width="132" height="132" viewBox="0 0 132 132" aria-hidden="true" focusable="false">
							<circle cx="66" cy="66" r="56" class="sos-ring-track"/>
							<circle cx="66" cy="66" r="56" class="sos-ring-bar" stroke-dasharray="<?php echo esc_attr( $dash ); ?>" transform="rotate(-90 66 66)"/>
						</svg>
						<div class="sos-ring-text"><strong><?php echo esc_html( number_format_i18n( $score ) ); ?></strong><span><?php esc_html_e( 'out of 100', 'site-owner-seo' ); ?></span></div>
					</div>
					<div class="sos-score-side">
						<?php echo self::band_pill( $band, $names[ $band ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside. ?>
						<p><?php echo esc_html( $helps[ $band ] ); ?></p>
						<p class="sos-muted"><?php esc_html_e( 'Good 80-100 · Needs work 50-79 · Poor 0-49', 'site-owner-seo' ); ?></p>
						<?php if ( empty( $summary['speed'] ) ) : ?>
							<p class="sos-muted"><?php esc_html_e( 'Score excludes page speed', 'site-owner-seo' ); ?></p>
						<?php endif; ?>
					</div>
				</div>
				<p class="sos-muted"><?php esc_html_e( 'The score is the share of checks your pages pass: a good description, a good title, a sound canonical address, a single H1 heading, a description for every image, and being open to search engines, on every published page.', 'site-owner-seo' ); ?></p>
			</section>

			<?php $this->render_speed_card( $lang ); ?>
		</div>

		<?php GooglePanel::render(); ?>

		<section class="sos-panel" aria-labelledby="sos-top-h">
			<div class="sos-panel-head">
				<h2 id="sos-top-h"><?php esc_html_e( 'Top 5 issues to fix first', 'site-owner-seo' ); ?></h2>
				<?php if ( '' !== $only ) : ?>
					<span class="sos-muted">
						<?php echo esc_html( 'critical' === $only ? __( 'Showing only: Critical', 'site-owner-seo' ) : __( 'Showing only: Warnings', 'site-owner-seo' ) ); ?>
						<a href="<?php echo esc_url( $base ); ?>"><?php esc_html_e( 'Show all', 'site-owner-seo' ); ?></a>
					</span>
				<?php endif; ?>
			</div>
			<?php if ( ! $summary['all'] ) : ?>
				<div class="sos-allclear">
					<span class="sos-allclear-icon"><?php echo self::icon( 'good', 48 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed markup. ?></span>
					<div>
						<p><strong><?php esc_html_e( 'Nothing to fix right now', 'site-owner-seo' ); ?></strong></p>
						<?php /* translators: %s: number of checks */ ?>
						<p><?php echo esc_html( sprintf( __( 'All %s checks passed. Look again after you publish or change pages.', 'site-owner-seo' ), number_format_i18n( $passed ) ) ); ?></p>
					</div>
				</div>
			<?php elseif ( ! $top ) : ?>
				<p><?php esc_html_e( 'Nothing to show for this filter.', 'site-owner-seo' ); ?></p>
			<?php else : ?>
				<ol class="sos-issues">
					<?php
					foreach ( $top as $item ) :
						$t     = $texts[ $item['key'] ] ?? array(
							'one'  => $item['key'],
							'many' => '%s',
							'why'  => '',
						);
						$title = (string) get_the_title( $item['post_id'] );
						$line  = $item['grouped'] ? sprintf( $t['many'], number_format_i18n( $item['count'] ) ) : $t['one'];
						?>
						<li>
							<span class="sos-issue-sev"><?php echo self::pill( $item['severity'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside. ?></span>
							<div class="sos-issue-body">
								<p class="sos-issue-text"><?php echo esc_html( $line ); ?></p>
								<p class="sos-muted">
									<?php echo esc_html( $item['grouped'] ? __( 'Start with:', 'site-owner-seo' ) : __( 'Page:', 'site-owner-seo' ) ); ?>
									<bdi><strong><?php echo esc_html( '' !== $title ? $title : __( '(no title)', 'site-owner-seo' ) ); ?></strong></bdi><?php echo self::lang_chip( (int) $item['post_id'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside. ?>
								</p>
								<?php if ( '' !== $t['why'] ) : ?>
									<p><strong><?php esc_html_e( 'Why it matters:', 'site-owner-seo' ); ?></strong> <?php echo esc_html( $t['why'] ); ?></p>
								<?php endif; ?>
							</div>
							<a class="button sos-btn-secondary" href="<?php echo esc_url( self::fix_url( $item['key'], $item['post_id'] ) ); ?>"><?php esc_html_e( 'Fix this', 'site-owner-seo' ); ?><span class="screen-reader-text">: <?php echo esc_html( $line ); ?></span></a>
						</li>
					<?php endforeach; ?>
				</ol>
			<?php endif; ?>
		</section>

		<section aria-labelledby="sos-sum-h" class="sos-summary">
			<h2 id="sos-sum-h" class="sos-section-title"><?php esc_html_e( 'Results by severity', 'site-owner-seo' ); ?></h2>
			<div class="sos-sev-cards">
				<?php
				$cards = array(
					'critical' => array( __( 'Critical', 'site-owner-seo' ), $counts['critical'] ),
					'warning'  => array( __( 'Warnings', 'site-owner-seo' ), $counts['warning'] ),
					'good'     => array( __( 'Passed', 'site-owner-seo' ), $passed ),
				);
				foreach ( $cards as $kind => $card ) :
					$on = $only === $kind;
					?>
					<div class="sos-sev-card<?php echo $on ? ' is-on' : ''; ?>">
						<div class="sos-sev-label sos-sev-label--<?php echo esc_attr( $kind ); ?>"><?php echo self::icon( $kind, 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed markup. ?><span><?php echo esc_html( $card[0] ); ?></span></div>
						<strong class="sos-sev-num"><?php echo esc_html( number_format_i18n( $card[1] ) ); ?></strong>
						<?php if ( 'good' === $kind ) : ?>
							<?php /* translators: %s: number of checks that were run */ ?>
							<p class="sos-muted"><?php echo esc_html( sprintf( __( 'out of %s checks', 'site-owner-seo' ), number_format_i18n( (int) $summary['tests'] ) ) ); ?></p>
						<?php endif; ?>
						<?php if ( 'good' !== $kind ) : ?>
							<a class="button sos-btn-secondary" aria-pressed="<?php echo $on ? 'true' : 'false'; ?>" href="<?php echo esc_url( $on ? $base : add_query_arg( 'sos_sev', $kind, $base ) ); ?>"><?php echo esc_html( $on ? __( 'Showing these now', 'site-owner-seo' ) : __( 'Show only these', 'site-owner-seo' ) ); ?><span class="screen-reader-text">: <?php echo esc_html( $card[0] ); ?></span></a>
						<?php endif; ?>
					</div>
				<?php endforeach; ?>
			</div>
		</section>

		<?php $this->render_problem_pages( $summary['all'], $texts, $unread ); ?>
		<?php $this->render_recommendations( $summary['all'], $texts ); ?>
		<?php
		if ( Multilingual::active() && Multilingual::ALL === $lang ) {
			$this->render_coverage( (array) $summary['all'] );
		}
		?>
		<?php
	}

	/**
	 * Words under the overall score saying which pages it covers.
	 *
	 * @param string $lang Language code, "all", or an empty string on a single-language site.
	 * @return string
	 */
	private static function scope_label( string $lang ): string {
		if ( '' === $lang || Multilingual::ALL === $lang ) {
			return __( 'All published pages', 'site-owner-seo' );
		}
		/* translators: %s: language name */
		return sprintf( __( 'Pages in %s', 'site-owner-seo' ), Multilingual::languages()[ $lang ] ?? $lang );
	}

	/**
	 * Two short lines under the language chooser: what is shown, and where the languages come from.
	 *
	 * @param string $lang Language code or "all".
	 * @return void
	 */
	private function render_language_notes( string $lang ): void {
		$languages = Multilingual::languages();
		if ( Multilingual::ALL === $lang ) {
			$line = esc_html__( 'Showing all languages together.', 'site-owner-seo' );
		} elseif ( Multilingual::default_language() === $lang ) {
			/* translators: %s: language name */
			$line = sprintf( esc_html__( 'Showing %s, your site\'s main language.', 'site-owner-seo' ), '<strong dir="auto">' . esc_html( $languages[ $lang ] ?? $lang ) . '</strong>' );
		} else {
			/* translators: %s: language name */
			$line = sprintf( esc_html__( 'Showing %s.', 'site-owner-seo' ), '<strong dir="auto">' . esc_html( $languages[ $lang ] ?? $lang ) . '</strong>' );
		}
		echo '<p class="sos-muted sos-tight">' . wp_kses( $line, array( 'strong' => array( 'dir' => true ) ) ) . '</p>';
		/* translators: %s: name of the translation plugin */
		echo '<p class="sos-muted sos-tight">' . esc_html( sprintf( __( 'Languages come from %s. Add or remove a language there and this list updates by itself.', 'site-owner-seo' ), Multilingual::source_name() ) ) . '</p>';
	}

	/**
	 * Number of problems for every language and for all languages together, shown beside each name in the chooser.
	 * Each language is checked on its own, so a title used in two languages is not counted as a duplicate.
	 *
	 * @param array $scan_all Result of PageScan::run() for every page.
	 * @return array<string,int> Language code (or "all") => number of problems.
	 */
	private static function issue_counts( array $scan_all ): array {
		$counts = array();
		$codes  = array_merge( array( Multilingual::ALL ), array_map( 'strval', array_keys( Multilingual::languages() ) ) );
		foreach ( $codes as $code ) {
			PageIndex::scope( Multilingual::ALL === $code ? '' : $code );
			$scan   = Multilingual::ALL === $code ? $scan_all : PageScan::only( $scan_all, PageIndex::ids() );
			$result = Score::compute( MetaDescriptionCheck::run(), TitleCheck::run(), CanonicalCheck::run(), H1Check::from_scan( $scan ), ImageAltCheck::from_scan( $scan ), NoindexCheck::from_scan( $scan ) );
			$sum    = 0;
			foreach ( (array) $result['all'] as $issue ) {
				$sum += (int) $issue['count'];
			}
			$counts[ (string) $code ] = $sum;
		}
		PageIndex::scope( '' );
		return $counts;
	}

	/**
	 * The language coverage table: every page, and in each language whether it has a version and whether that
	 * version is complete (ML-10). Shown only when all languages are listed together.
	 *
	 * @param array<int,array{key:string,count:int,post_ids:int[]}> $issues Every problem found.
	 * @return void
	 */
	private function render_coverage( array $issues ): void {
		$languages = Multilingual::languages();
		$data      = LanguageCoverage::compute(
			PageIndex::ids(),
			$languages,
			Multilingual::default_language(),
			array( Multilingual::class, 'post_language' ),
			array( Multilingual::class, 'translation' ),
			$issues
		);
		if ( ! $data['rows'] ) {
			return;
		}
		$total = count( $data['rows'] );
		?>
		<section class="sos-panel" aria-labelledby="sos-cov-h">
			<h2 id="sos-cov-h"><?php esc_html_e( 'Language coverage', 'site-owner-seo' ); ?></h2>
			<p class="sos-muted sos-tight"><?php esc_html_e( 'Every page in every language. A page with no version in a language can\'t show up in searches in that language.', 'site-owner-seo' ); ?></p>
			<?php /* translators: 1: number of pages complete in every language, 2: number of pages */ ?>
			<p><strong><?php echo esc_html( sprintf( __( '%1$s of %2$s pages are complete in every language.', 'site-owner-seo' ), number_format_i18n( (int) $data['complete'] ), number_format_i18n( $total ) ) ); ?></strong></p>
			<div class="sos-table-wrap" tabindex="0" role="region" aria-label="<?php esc_attr_e( 'Language coverage', 'site-owner-seo' ); ?>">
				<table class="sos-cov">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Page', 'site-owner-seo' ); ?></th>
							<?php foreach ( $languages as $code => $name ) : ?>
								<th scope="col" lang="<?php echo esc_attr( (string) $code ); ?>" dir="auto"><?php echo esc_html( $name ); ?></th>
							<?php endforeach; ?>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $data['rows'] as $lead => $cells ) : ?>
							<?php $row_title = (string) get_the_title( (int) $lead ); ?>
							<tr>
								<th scope="row" dir="auto"><?php echo esc_html( '' !== $row_title ? $row_title : __( '(no title)', 'site-owner-seo' ) ); ?></th>
								<?php foreach ( $languages as $code => $name ) : ?>
									<?php
									$cell  = $cells[ (string) $code ];
									$title = $cell['id'] ? (string) get_the_title( (int) $cell['id'] ) : '';
									$title = '' !== $title || ! $cell['id'] ? $title : __( '(no title)', 'site-owner-seo' );
									?>
									<td>
										<?php if ( 'good' === $cell['status'] ) : ?>
											<span class="sos-cov-ok"><?php echo self::icon( 'good' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed markup. ?><?php esc_html_e( 'Complete', 'site-owner-seo' ); ?></span>
											<span class="sos-muted sos-cov-sub" dir="auto"><?php echo esc_html( $title ); ?></span>
										<?php else : ?>
											<?php
											if ( $cell['id'] ) {
												$href = add_query_arg(
													array(
														'page'     => Menu::FORM_SLUG,
														'post_id'  => (int) $cell['id'],
														'sos_lang' => (string) $code,
													),
													admin_url( 'admin.php' )
												);
											} else {
												$href = (string) get_edit_post_link( (int) $lead, 'raw' );
											}
											?>
											<a class="sos-cov-bad" href="<?php echo esc_url( $href ); ?>"><?php echo self::icon( 'warning' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed markup. ?><?php esc_html_e( 'Needs attention', 'site-owner-seo' ); ?><span class="screen-reader-text">: <?php echo esc_html( ( '' !== $row_title ? $row_title : __( '(no title)', 'site-owner-seo' ) ) . ', ' . $name ); ?></span></a>
											<span class="sos-muted sos-cov-sub" dir="auto">
												<?php
												if ( $cell['id'] ) {
													echo esc_html( __( 'Has things to fix', 'site-owner-seo' ) . ' · ' . $title );
												} else {
													esc_html_e( 'No version yet', 'site-owner-seo' );
												}
												?>
											</span>
										<?php endif; ?>
									</td>
								<?php endforeach; ?>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		</section>
		<?php
	}

	/**
	 * Lists every page that has a problem, with each problem named, and every page that could not be read yet.
	 *
	 * @param array<int,array{key:string,count:int,post_ids:int[]}> $all    Every problem.
	 * @param array                                                 $texts  Wording per problem.
	 * @param array<int,string>                                     $unread Page ID => why the page could not be read.
	 * @return void
	 */
	private function render_problem_pages( array $all, array $texts, array $unread ): void {
		$pages = array();
		foreach ( $all as $issue ) {
			foreach ( $issue['post_ids'] as $id ) {
				$pages[ (int) $id ][] = (string) $issue['key'];
			}
		}
		if ( ! $pages && ! $unread ) {
			return;
		}
		// Pages with a critical problem first, then by title.
		uasort(
			$pages,
			static function ( array $a, array $b ): int {
				$ca = count( array_filter( $a, static fn( string $k ): bool => 'critical' === Priority::severity( $k ) ) );
				$cb = count( array_filter( $b, static fn( string $k ): bool => 'critical' === Priority::severity( $k ) ) );
				return $cb <=> $ca;
			}
		);
		$reasons = array(
			'later'   => __( 'Waiting to be read', 'site-owner-seo' ),
			'timeout' => __( 'The page took too long to open', 'site-owner-seo' ),
		);
		?>
		<section class="sos-panel" aria-labelledby="sos-pages-h">
			<h2 id="sos-pages-h"><?php esc_html_e( 'Pages that need attention', 'site-owner-seo' ); ?></h2>
			<ul class="sos-page-list">
				<?php foreach ( $pages as $id => $keys ) : ?>
					<?php $title = (string) get_the_title( $id ); ?>
					<li>
						<div class="sos-page-main">
							<strong dir="auto"><?php echo esc_html( '' !== $title ? $title : __( '(no title)', 'site-owner-seo' ) ); ?></strong><?php echo self::lang_chip( (int) $id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside. ?>
							<ul class="sos-page-issues">
								<?php foreach ( $keys as $key ) : ?>
									<li><?php echo self::pill( Priority::severity( $key ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside. ?> <span><?php echo esc_html( $texts[ $key ]['one'] ?? $key ); ?></span> <a href="<?php echo esc_url( self::fix_url( $key, $id ) ); ?>"><?php esc_html_e( 'Fix this', 'site-owner-seo' ); ?><span class="screen-reader-text">: <?php echo esc_html( $texts[ $key ]['one'] ?? $key ); ?></span></a></li>
								<?php endforeach; ?>
							</ul>
						</div>
					</li>
				<?php endforeach; ?>
				<?php foreach ( $unread as $id => $reason ) : ?>
					<?php $title = (string) get_the_title( (int) $id ); ?>
					<li>
						<div class="sos-page-main">
							<strong dir="auto"><?php echo esc_html( '' !== $title ? $title : __( '(no title)', 'site-owner-seo' ) ); ?></strong>
							<ul class="sos-page-issues">
								<li><span class="sos-pill sos-pill--warning"><?php echo self::icon( 'warning' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed markup. ?><?php esc_html_e( 'Not checked', 'site-owner-seo' ); ?></span> <span><?php echo esc_html( $reasons[ $reason ] ?? sprintf( /* translators: %s: technical reason, for example HTTP 404 */ __( 'The page could not be read (%s)', 'site-owner-seo' ), $reason ) ); ?></span> <a href="<?php echo esc_url( FormPage::recheck_url( (int) $id ) ); ?>"><?php esc_html_e( 'Check this page again', 'site-owner-seo' ); ?><span class="screen-reader-text">: <?php echo esc_html( '' !== $title ? $title : __( '(no title)', 'site-owner-seo' ) ); ?></span></a></li>
							</ul>
						</div>
					</li>
				<?php endforeach; ?>
			</ul>
		</section>
		<?php
	}

	/**
	 * A band label (Good, Needs work or Poor) with its icon.
	 *
	 * @param string $kind  good, warning or critical.
	 * @param string $label Words to show.
	 * @return string HTML.
	 */
	private static function band_pill( string $kind, string $label ): string {
		return '<span class="sos-pill sos-pill--' . esc_attr( $kind ) . '">' . self::icon( $kind ) . esc_html( $label ) . '</span>';
	}

	/**
	 * The page speed card: shows the saved scores, or asks Google in the background and fills them in.
	 * The score for phones and for computers each get a band with an icon and a word.
	 *
	 * @param string $lang Language code, or an empty string. With the all-languages value the main home page is measured.
	 * @return void
	 */
	private function render_speed_card( string $lang = '' ): void {
		if ( Multilingual::active() && Multilingual::ALL === $lang ) {
			return;
		}
		$tiles   = array(
			'mobile'  => array( __( 'On phones', 'site-owner-seo' ), PageSpeed::cached( 'mobile', $lang ) ),
			'desktop' => array( __( 'On computers', 'site-owner-seo' ), PageSpeed::cached( 'desktop', $lang ) ),
		);
		$pending = array();
		foreach ( $tiles as $strategy => $tile ) {
			if ( null === $tile[1] ) {
				$pending[] = $strategy;
			}
		}
		$names = array(
			'good'     => __( 'Good', 'site-owner-seo' ),
			'warning'  => __( 'Needs work', 'site-owner-seo' ),
			'critical' => __( 'Poor', 'site-owner-seo' ),
		);
		if ( $pending ) {
			wp_enqueue_script( 'sos-speed-card', SOS_URL . 'assets/js/speed-card.js', array(), SOS_VERSION, true );
		}
		?>
		<section class="sos-panel sos-speed-panel" id="sos-speed" aria-labelledby="sos-speed-h" aria-busy="<?php echo $pending ? 'true' : 'false'; ?>"
			<?php if ( $pending ) : ?>
				data-pending="<?php echo esc_attr( implode( ',', $pending ) ); ?>"
				data-url="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>"
				data-action="<?php echo esc_attr( SpeedAjax::ACTION ); ?>"
				data-lang="<?php echo esc_attr( $lang ); ?>"
				data-nonce="<?php echo esc_attr( wp_create_nonce( SpeedAjax::ACTION ) ); ?>"
			<?php endif; ?>
		>
			<h2 id="sos-speed-h"><?php esc_html_e( 'Page speed', 'site-owner-seo' ); ?></h2>
			<p class="sos-muted sos-tight"><?php esc_html_e( 'How fast your home page opens, from Google PageSpeed:', 'site-owner-seo' ); ?> <bdi dir="ltr" class="sos-mono"><?php echo esc_html( PageSpeed::url( $lang ) ); ?></bdi></p>
			<div class="sos-tiles">
				<?php foreach ( $tiles as $strategy => $tile ) : ?>
					<div class="sos-tile">
						<div class="sos-tile-label"><?php echo esc_html( $tile[0] ); ?></div>
						<?php if ( null === $tile[1] ) : ?>
							<div class="sos-skeleton" aria-hidden="true"></div>
						<?php else : ?>
							<?php $band = PageSpeed::band( $tile[1] ); ?>
							<div class="sos-tile-score"><strong><?php echo esc_html( number_format_i18n( $tile[1] ) ); ?></strong><span class="sos-muted"><?php esc_html_e( 'out of 100', 'site-owner-seo' ); ?></span></div>
							<?php echo self::band_pill( $band, $names[ $band ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside. ?>
						<?php endif; ?>
					</div>
				<?php endforeach; ?>
			</div>
			<?php if ( $pending ) : ?>
				<p class="sos-muted sos-speed-loading" role="status"><?php esc_html_e( 'Checking page speed…', 'site-owner-seo' ); ?></p>
				<div class="sos-speed-error sos-alert" role="alert" hidden>
					<span class="sos-alert-icon"><?php echo self::icon( 'critical' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed markup. ?></span>
					<div class="sos-alert-body">
						<p data-reason="network"><?php esc_html_e( 'We couldn’t reach Google PageSpeed. Your other results are still up to date.', 'site-owner-seo' ); ?></p>
						<p data-reason="quota" hidden><?php esc_html_e( 'Google PageSpeed refused the request or has reached its limit. Add your own free key in Settings. Your other results are still up to date.', 'site-owner-seo' ); ?></p>
						<p data-reason="local" hidden><?php esc_html_e( 'Google can’t open this website because it runs on your own computer. Page speed works once the website is online. Your other results are still up to date.', 'site-owner-seo' ); ?></p>
						<p data-reason="unreachable" hidden><?php esc_html_e( 'Google could not open your home page. Check that the website is online and open to the public, then try again. Your other results are still up to date.', 'site-owner-seo' ); ?></p>
						<p data-reason="key" hidden><?php esc_html_e( 'Google did not accept your PageSpeed key. Check it in Settings. Your other results are still up to date.', 'site-owner-seo' ); ?></p>
					</div>
					<button type="button" class="button sos-btn-secondary sos-speed-retry"><?php esc_html_e( 'Retry', 'site-owner-seo' ); ?></button>
				</div>
			<?php endif; ?>
		</section>
		<?php
	}

	/**
	 * Recommendations grouped by topic, each group opens and closes.
	 *
	 * @param array<int,array{key:string,count:int,post_ids:int[]}> $all   Every problem.
	 * @param array                                                 $texts Wording per problem.
	 * @return void
	 */
	private function render_recommendations( array $all, array $texts ): void {
		$groups = array(
			'titles'  => array( __( 'Titles', 'site-owner-seo' ), __( 'The headline people see in search results.', 'site-owner-seo' ) ),
			'descs'   => array( __( 'Descriptions', 'site-owner-seo' ), __( 'The short text under your link in search results.', 'site-owner-seo' ) ),
			'canon'   => array( __( 'Canonicals', 'site-owner-seo' ), __( 'Tells Google which address is the main one for a page.', 'site-owner-seo' ) ),
			'content' => array( __( 'Page content', 'site-owner-seo' ), __( 'Headings, images and whether search engines may show the page.', 'site-owner-seo' ) ),
		);
		$rows   = array_fill_keys( array_keys( $groups ), array() );
		foreach ( $all as $issue ) {
			$t = $texts[ $issue['key'] ] ?? null;
			if ( ! $t || ! isset( $rows[ $t['group'] ] ) ) {
				continue;
			}
			$rows[ $t['group'] ][] = array(
				'text' => $issue['count'] > 1 ? sprintf( $t['many'], number_format_i18n( $issue['count'] ) ) : $t['one'],
				'url'  => self::fix_url( $issue['key'], (int) $issue['post_ids'][0] ),
			);
		}
		?>
		<section class="sos-panel" aria-labelledby="sos-rec-h">
			<h2 id="sos-rec-h"><?php esc_html_e( 'Recommendations', 'site-owner-seo' ); ?></h2>
			<?php if ( ! $all ) : ?>
				<p class="sos-muted"><?php esc_html_e( 'No recommendations right now.', 'site-owner-seo' ); ?></p>
			<?php else : ?>
				<?php
				$first = true;
				foreach ( $groups as $key => $info ) :
					$items = $rows[ $key ];
					?>
					<details class="sos-group"<?php echo ( $first && $items ) ? ' open' : ''; ?>>
						<summary>
							<svg class="sos-chev" width="16" height="16" viewBox="0 0 16 16" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 3l5 5-5 5"/></svg>
							<span class="sos-group-text">
								<span class="sos-group-name"><?php echo esc_html( $info[0] ); ?> <span class="sos-muted">(<?php echo esc_html( number_format_i18n( count( $items ) ) ); ?>)</span></span>
								<span class="sos-muted"><?php echo esc_html( $info[1] ); ?></span>
							</span>
						</summary>
						<ul class="sos-group-list">
							<?php if ( ! $items ) : ?>
								<li class="sos-muted"><?php esc_html_e( 'Nothing to fix here.', 'site-owner-seo' ); ?></li>
							<?php endif; ?>
							<?php foreach ( $items as $row ) : ?>
								<li><span><?php echo esc_html( $row['text'] ); ?></span> <a href="<?php echo esc_url( $row['url'] ); ?>"><?php esc_html_e( 'Show pages', 'site-owner-seo' ); ?></a></li>
							<?php endforeach; ?>
						</ul>
					</details>
					<?php
					if ( $items ) {
						$first = false;
					}
				endforeach;
				?>
			<?php endif; ?>
		</section>
		<?php
	}
}
