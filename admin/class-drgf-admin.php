<?php
/**
 * DRGF Admin Page.
 *
 * @package disable-remove-google-fonts
 */

/**
 * Create the admin pages.
 */
class DRGF_Admin {

	/**
	 * Start up.
	 */
	public function __construct() {
		register_activation_hook( DRGF_PLUGIN_FILE, array( $this, 'activate' ) );

		add_action( 'admin_menu', array( $this, 'add_submenu' ), 10 );
		add_action( 'admin_init', array( $this, 'admin_redirect' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_admin_bar' ) );
		add_action( 'admin_bar_menu', array( $this, 'add_admin_bar_menu' ), 100 );
		add_action( 'wp_ajax_drgf_run_audit', array( $this, 'ajax_run_audit' ) );
	}

	/**
	 * On activation, set a flag so the welcome page triggers the first scan.
	 */
	public function activate() {
		add_option( 'drgf_do_activation_redirect', true );
		set_transient( 'drgf_needs_initial_scan', true, 300 );
	}

	/**
	 * Redirect to the welcome page after activation.
	 */
	public function admin_redirect() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		if ( get_option( 'drgf_do_activation_redirect', false ) ) {
			delete_option( 'drgf_do_activation_redirect' );
			if ( ! isset( $_GET['activate-multi'] ) && ! is_network_admin() ) {
				wp_safe_redirect( admin_url( 'themes.php?page=drgf' ) );
				exit;
			}
		}
	}

	/**
	 * Register the admin submenu page.
	 */
	public function add_submenu() {
		add_submenu_page(
			'themes.php',
			__( 'Google Fonts', 'disable-remove-google-fonts' ),
			__( 'Google Fonts', 'disable-remove-google-fonts' ),
			'manage_options',
			'drgf',
			array( $this, 'render_welcome_page' ),
			50
		);
	}

	/**
	 * Enqueue admin assets on the plugin page only.
	 *
	 * @param string $hook The current admin page hook.
	 */
	public function enqueue( $hook ) {
		if ( 'appearance_page_drgf' !== $hook ) {
			return;
		}

		wp_enqueue_style( 'drgf-admin', esc_url( DRGF_DIR_URL . 'admin/style.css' ), array(), DRGF_VERSION );
		wp_enqueue_script( 'drgf-admin', esc_url( DRGF_DIR_URL . 'admin/scripts.js' ), array( 'jquery' ), DRGF_VERSION, true );

		wp_localize_script(
			'drgf-admin',
			'drgfAudit',
			array(
				'ajaxurl'   => admin_url( 'admin-ajax.php' ),
				'nonce'     => wp_create_nonce( 'drgf_font_audit' ),
				'homeUrl'   => home_url( '/' ),
				'scanToken' => drgf_generate_scan_token(),
				'i18n'      => array(
					'scanning'     => __( 'Scanning your site for Google Fonts…', 'disable-remove-google-fonts' ),
					'source'       => __( 'Source', 'disable-remove-google-fonts' ),
					'noFontsTitle' => __( 'No Google Fonts detected', 'disable-remove-google-fonts' ),
					'noFontsDesc'  => __( 'Your site is not loading any fonts from Google\'s servers.', 'disable-remove-google-fonts' ),
					'errorTitle'   => __( 'Scan couldn\'t complete', 'disable-remove-google-fonts' ),
					'errorDesc'    => sprintf(
						/* translators: %s: link to online checker */
						__( 'Your server may block loopback requests. Try clicking Re-scan, or use our %s instead.', 'disable-remove-google-fonts' ),
						'<a href="https://fontsplugin.com/google-fonts-checker/" target="_blank">' . __( 'online Google Fonts checker', 'disable-remove-google-fonts' ) . '</a>'
					),
					'proCta'       => sprintf(
						/* translators: %s: link to Fonts Plugin Pro */
						__( 'These Google Fonts were detected on your site. This plugin removes them for visitors. Want to keep using them while staying GDPR compliant? %s', 'disable-remove-google-fonts' ),
						'<a href="https://fontsplugin.com/drgf-upgrade/" target="_blank">' . __( 'Host them locally with Fonts Plugin Pro →', 'disable-remove-google-fonts' ) . '</a>'
					),
					'lastScanned'  => __( 'Last scanned:', 'disable-remove-google-fonts' ),
					'fontFamilies' => __( 'font families detected', 'disable-remove-google-fonts' ),
				),
			)
		);

		// Load detected fonts from Google for the preview cards.
		$audit = drgf_get_font_audit();
		if ( ! empty( $audit['fonts'] ) ) {
			$preview_url = drgf_build_preview_url( $audit['fonts'] );
			if ( $preview_url ) {
				wp_enqueue_style( 'drgf-font-preview', $preview_url, array(), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
			}
		}
	}

	/**
	 * Ensure Dashicons are available for the admin bar icon on the frontend.
	 */
	public function enqueue_admin_bar() {
		if ( is_admin() || ! is_admin_bar_showing() || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		wp_enqueue_style( 'dashicons' );
	}

	/**
	 * Add admin bar menu item linking to the Font Audit page.
	 *
	 * @param WP_Admin_Bar $wp_admin_bar Admin bar instance.
	 */
	public function add_admin_bar_menu( $wp_admin_bar ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// Only show on public-facing pages (not admin pages).
		if ( is_admin() ) {
			return;
		}

		$current_url = drgf_get_current_page_url();

		$wp_admin_bar->add_menu(
			array(
				'id'    => 'drgf-check-fonts',
				'title' => sprintf(
					'<span class="ab-icon dashicons dashicons-search" aria-hidden="true" style="margin-top: 2px; margin-right: 3px;"></span> %s',
					esc_html__( 'Check Google Fonts', 'disable-remove-google-fonts' )
				),
				'href'  => admin_url(
					'themes.php?page=drgf&drgf_rescan=1&drgf_scan_url=' . rawurlencode( $current_url )
				),
				'meta'  => array(
					'target' => '_blank',
				),
			)
		);
	}

	/**
	 * AJAX handler — run the font audit.
	 */
	public function ajax_run_audit() {
		check_ajax_referer( 'drgf_font_audit', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'disable-remove-google-fonts' ) ) );
		}

		$scan_url = isset( $_POST['scan_url'] ) ? drgf_validate_scan_url( wp_unslash( $_POST['scan_url'] ) ) : '';
		$html     = isset( $_POST['html'] ) ? wp_unslash( $_POST['html'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		$result = drgf_run_font_audit( $scan_url, $html );

		wp_send_json_success( $result );
	}

	/**
	 * Render the main admin / welcome page.
	 */
	public function render_welcome_page() {
		update_option( 'dismissed-drgf-welcome', true );

		$site_url = site_url( '', 'https' );
		$url      = preg_replace( '(^https?://)', '', $site_url );

		$audit          = drgf_get_font_audit();
		$needs_scan     = get_transient( 'drgf_needs_initial_scan' );
		$has_results    = ! empty( $audit['scanned_at'] );
		$force_rescan   = isset( $_GET['drgf_rescan'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$trigger_scan   = $force_rescan || ( $needs_scan && ! $has_results );
		$scan_url       = '';

		if ( isset( $_GET['drgf_scan_url'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$scan_url = drgf_validate_scan_url( wp_unslash( $_GET['drgf_scan_url'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		} elseif ( ! empty( $audit['scanned_url'] ) ) {
			$scan_url = $audit['scanned_url'];
		}

		if ( $trigger_scan ) {
			delete_transient( 'drgf_needs_initial_scan' );
		}
		?>
		<style>.notice { display: none; }</style>

		<div class="drgf-admin__wrap">
			<div class="drgf-admin__content">
				<div class="drgf-admin__content__header">
					<h1><?php esc_html_e( 'Your Quickstart Guide', 'disable-remove-google-fonts' ); ?></h1>
				</div>
				<div class="drgf-admin__content__inner">
					<p><?php esc_html_e( 'Thank you for installing the Remove Google Fonts plugin!', 'disable-remove-google-fonts' ); ?></p>
					<p><strong><?php esc_html_e( '✅ Now the plugin is active, it will begin working right away.', 'disable-remove-google-fonts' ); ?></strong></p>

					<h3><?php esc_html_e( 'How This Plugin Works', 'disable-remove-google-fonts' ); ?></h3>
					<p>
						<?php
						printf(
							/* translators: %s: link to web safe fonts article */
							esc_html__( 'This plugin completely removes all references to Google Fonts from your website. That means that your website will no longer render Google Fonts and will instead revert to a %s.', 'disable-remove-google-fonts' ),
							'<a target="_blank" href="https://fontsplugin.com/web-safe-system-fonts/">' . esc_html__( 'fallback font', 'disable-remove-google-fonts' ) . '</a>'
						);
						?>
					</p>
					<p>
						<?php
						printf(
							/* translators: %s: link to article about YouTube etc. */
							esc_html__( 'However, some services load Google Fonts within an embedded iFrame. These include YouTube, Google Maps and ReCaptcha. It\'s not possible for this plugin to remove those services for the reasons %s.', 'disable-remove-google-fonts' ),
							'<a target="_blank" href="https://fontsplugin.com/remove-disable-google-fonts/#youtube">' . esc_html__( 'outlined here', 'disable-remove-google-fonts' ) . '</a>'
						);
						?>
					</p>

					<?php $this->render_font_audit( $audit, $trigger_scan, $scan_url ); ?>

					<?php if ( function_exists( 'ogf_initiate' ) ) : ?>
						<h3><?php esc_html_e( '⭐️ Fonts Plugin Pro', 'disable-remove-google-fonts' ); ?></h3>
						<p>
							<?php
							printf(
								/* translators: %1$s: link to Pro, %2$s: site domain */
								esc_html__( 'Instead of removing the fonts completely, %1$s enables you to host the fonts from your own domain (%2$s) with the click of a button. Locally hosted fonts are more efficient, quicker to load and don\'t connect to any third-parties (GDPR & DSGVO-friendly).', 'disable-remove-google-fonts' ),
								'<a target="_blank" href="https://fontsplugin.com/drgf-upgrade">' . esc_html__( 'Fonts Plugin Pro', 'disable-remove-google-fonts' ) . '</a>',
								esc_html( $url )
							);
							?>
						</p>
						<a class="drgf-admin__button button" href="https://fontsplugin.com/drgf-upgrade" target="_blank"><?php esc_html_e( 'Learn More', 'disable-remove-google-fonts' ); ?></a>
					<?php else : ?>
						<h3><?php esc_html_e( '⭐️ Host Google Fonts Locally', 'disable-remove-google-fonts' ); ?></h3>
						<p>
							<?php
							printf(
								/* translators: %1$s: link to Pro, %2$s: site domain */
								esc_html__( 'Instead of removing the fonts completely, our %1$s enables you to host the fonts from your own domain (%2$s) with the click of a button. Locally hosted fonts are more efficient, quicker to load and don\'t connect to any third-parties (GDPR & DSGVO-friendly).', 'disable-remove-google-fonts' ),
								'<a href="https://fontsplugin.com/drgf-upgrade" target="_blank">' . esc_html__( 'Pro upgrade', 'disable-remove-google-fonts' ) . '</a>',
								esc_html( $url )
							);
							?>
						</p>
						<a class="drgf-admin__button button" href="https://fontsplugin.com/drgf-upgrade" target="_blank"><?php esc_html_e( 'Get Started', 'disable-remove-google-fonts' ); ?></a>
					<?php endif; ?>

				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Render the font audit section.
	 *
	 * @param array  $audit        Stored audit data.
	 * @param bool   $trigger_scan Whether to auto-trigger a scan via JS.
	 * @param string $scan_url     URL to scan (empty = homepage).
	 */
	private function render_font_audit( $audit, $trigger_scan, $scan_url = '' ) {
		$fonts      = $audit['fonts'];
		$scanned_at = $audit['scanned_at'];
		$error      = isset( $audit['error'] ) ? $audit['error'] : '';
		?>
		<div class="drgf-audit" id="drgf-audit"<?php echo $scan_url ? ' data-scan-url="' . esc_attr( $scan_url ) . '"' : ''; ?>>
			<div class="drgf-audit__header">
				<div class="drgf-audit__header-left">
					<h3 class="drgf-audit__title"><?php esc_html_e( 'Font audit', 'disable-remove-google-fonts' ); ?></h3>
					<?php if ( $scanned_at && ! $trigger_scan ) : ?>
						<span class="drgf-audit__meta">
							<?php
							$display_url = ! empty( $audit['scanned_url'] ) ? $audit['scanned_url'] : home_url( '/' );
							echo wp_kses_post(
								sprintf(
									/* translators: %1$s: date, %2$d: number of fonts, %3$s: scanned URL link */
									__( 'Last scanned: %1$s &middot; %2$d font families detected &middot; %3$s', 'disable-remove-google-fonts' ),
									esc_html( date_i18n( get_option( 'date_format' ), strtotime( $scanned_at ) ) ),
									count( $fonts ),
									'<a href="' . esc_url( $display_url ) . '" target="_blank">' . esc_html( drgf_truncate_url( $display_url ) ) . '</a>'
								)
							);
							?>
						</span>
					<?php endif; ?>
				</div>
				<button type="button" class="button drgf-audit__rescan" id="drgf-rescan">
					<span class="dashicons dashicons-update-alt drgf-audit__rescan-icon"></span>
					<?php esc_html_e( 'Re-scan', 'disable-remove-google-fonts' ); ?>
				</button>
			</div>

			<div id="drgf-audit-results">
				<?php if ( $trigger_scan ) : ?>
					<div class="drgf-audit__loading" id="drgf-audit-loading">
						<span class="spinner is-active"></span>
						<span><?php esc_html_e( 'Scanning your site for Google Fonts…', 'disable-remove-google-fonts' ); ?></span>
					</div>
				<?php elseif ( $error && strpos( $error, 'loopback_failed' ) === 0 ) : ?>
					<?php $this->render_audit_error( $error ); ?>
				<?php elseif ( ! empty( $fonts ) ) : ?>
					<?php $this->render_audit_fonts( $fonts ); ?>
				<?php elseif ( $scanned_at ) : ?>
					<?php $this->render_audit_empty(); ?>
				<?php endif; ?>
			</div>
		</div>

		<?php if ( $trigger_scan ) : ?>
			<script>
			jQuery( document ).ready( function( $ ) {
				$( '#drgf-rescan' ).trigger( 'click' );
			} );
			</script>
		<?php endif; ?>
		<?php
	}

	/**
	 * Render the font cards when fonts were detected.
	 *
	 * @param array $fonts Font entries.
	 */
	private function render_audit_fonts( $fonts ) {
		foreach ( $fonts as $font ) :
			$family_css = esc_attr( $font['name'] );
			?>
			<div class="drgf-audit__card">
				<div class="drgf-audit__card-left">
					<p class="drgf-audit__font-name" style="font-family: '<?php echo $family_css; ?>', sans-serif;">
						<?php echo esc_html( $font['name'] ); ?>
					</p>
					<div class="drgf-audit__weights">
						<?php foreach ( $font['weights'] as $w ) : ?>
							<span class="drgf-audit__weight"><?php echo esc_html( $w ); ?></span>
						<?php endforeach; ?>
					</div>
				</div>
				<?php if ( ! empty( $font['handle'] ) ) : ?>
					<div class="drgf-audit__card-right">
						<span class="drgf-audit__source-label"><?php esc_html_e( 'Source', 'disable-remove-google-fonts' ); ?></span>
						<code class="drgf-audit__source-handle"><?php echo esc_html( $font['handle'] ); ?></code>
					</div>
				<?php endif; ?>
			</div>
		<?php endforeach; ?>

		<div class="drgf-audit__pro-cta">
			<span class="dashicons dashicons-lightbulb drgf-audit__pro-icon"></span>
			<p>
				<?php
				printf(
					/* translators: %s: link to Fonts Plugin Pro */
					esc_html__( 'These Google Fonts were detected on your site. This plugin removes them for visitors. Want to keep using them while staying GDPR compliant? %s', 'disable-remove-google-fonts' ),
					'<a href="https://fontsplugin.com/drgf-upgrade/" target="_blank">' . esc_html__( 'Host them locally with Fonts Plugin Pro →', 'disable-remove-google-fonts' ) . '</a>'
				);
				?>
			</p>
		</div>
		<?php
	}

	/**
	 * Render the "no fonts detected" state.
	 */
	private function render_audit_empty() {
		?>
		<div class="drgf-audit__status drgf-audit__status--success">
			<span class="dashicons dashicons-yes-alt"></span>
			<div>
				<p class="drgf-audit__status-title"><?php esc_html_e( 'No Google Fonts detected', 'disable-remove-google-fonts' ); ?></p>
				<p class="drgf-audit__status-desc"><?php esc_html_e( 'Your site is not loading any fonts from Google\'s servers.', 'disable-remove-google-fonts' ); ?></p>
			</div>
		</div>
		<?php
	}

	/**
	 * Render the loopback-error state.
	 *
	 * @param string $error Error message.
	 */
	private function render_audit_error( $error = '' ) {
		$error_message = '';
		if ( $error && strpos( $error, 'loopback_failed: ' ) === 0 ) {
			$error_message = substr( $error, 17 );
		}
		?>
		<div class="drgf-audit__status drgf-audit__status--warning">
			<span class="dashicons dashicons-warning"></span>
			<div>
				<p class="drgf-audit__status-title"><?php esc_html_e( 'Scan couldn\'t complete', 'disable-remove-google-fonts' ); ?></p>
				<p class="drgf-audit__status-desc">
					<?php
					printf(
						/* translators: %s: link to online Google Fonts checker */
						esc_html__( 'Your server may block loopback requests. Try clicking Re-scan, or use our %s instead.', 'disable-remove-google-fonts' ),
						'<a href="https://fontsplugin.com/google-fonts-checker/" target="_blank">' . esc_html__( 'online Google Fonts checker', 'disable-remove-google-fonts' ) . '</a>'
					);
					?>
				</p>
				<?php if ( $error_message ) : ?>
					<p class="drgf-audit__error-details" style="margin-top: 10px; font-size: 11px; opacity: 0.8; font-family: monospace;">
						<?php echo esc_html( $error_message ); ?>
					</p>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}
}

if ( is_admin() || is_user_logged_in() ) {
	$drgf_admin = new DRGF_Admin();
}
