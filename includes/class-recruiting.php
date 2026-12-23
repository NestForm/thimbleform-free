<?php
/**
 * Site-wide Recruiting module toggle (Pro).
 *
 * Primary UI: Integrations → Recruiting. License page keeps a short link.
 *
 * @package Thimbleform_Pro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Thimbleform_Pro_Recruiting {

	const OPTION = 'thimbleform_pro_recruiting';

	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'handle_save' ) );
		add_filter( 'thimbleform_integrations_sections', array( __CLASS__, 'integrations_section' ) );
		add_action( 'thimbleform_integrations_section', array( __CLASS__, 'render_integrations_section' ), 10, 3 );
		add_action( 'thimbleform_pro_license_page_after', array( __CLASS__, 'render_license_note' ) );
	}

	/**
	 * @return bool
	 */
	public static function is_enabled() {
		return '1' === (string) get_option( self::OPTION, '0' );
	}

	/**
	 * @param bool $on Enable.
	 */
	public static function set_enabled( $on ) {
		update_option( self::OPTION, $on ? '1' : '0', false );
	}

	/**
	 * @return string
	 */
	public static function integrations_url() {
		if ( class_exists( 'Thimbleform_Integrations' ) ) {
			return Thimbleform_Integrations::url( array( 'section' => 'recruiting' ) );
		}
		return admin_url();
	}

	/**
	 * @param array<string, array{label:string,desc:string}> $sections Sections.
	 * @return array<string, array{label:string,desc:string}>
	 */
	public static function integrations_section( $sections ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return $sections;
		}
		$out     = array();
		$inserted = false;
		foreach ( (array) $sections as $id => $meta ) {
			if ( ! $inserted && 'more' === $id ) {
				$out['recruiting'] = array(
					'label' => __( 'Recruiting', 'thimbleform-pro' ),
					'desc'  => __( 'Optional HR module: job vacancies, recruiter inbox, pipeline, and dashboard.', 'thimbleform-pro' ),
				);
				$inserted = true;
			}
			$out[ $id ] = $meta;
		}
		if ( ! $inserted ) {
			$out['recruiting'] = array(
				'label' => __( 'Recruiting', 'thimbleform-pro' ),
				'desc'  => __( 'Optional HR module: job vacancies, recruiter inbox, pipeline, and dashboard.', 'thimbleform-pro' ),
			);
		}
		return $out;
	}

	public static function handle_save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( empty( $_POST['thimbleform_pro_recruiting_save'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return;
		}
		check_admin_referer( 'thimbleform_pro_recruiting_save' );
		self::set_enabled( ! empty( $_POST['thimbleform_pro_recruiting'] ) );

		$redirect = self::integrations_url();
		wp_safe_redirect( add_query_arg( 'recruiting_updated', '1', $redirect ) );
		exit;
	}

	/**
	 * @param string               $section Section id.
	 * @param array<string, mixed> $s       Settings.
	 * @param string               $opt     Option key.
	 */
	public static function render_integrations_section( $section, $s, $opt ) {
		unset( $s, $opt );
		if ( 'recruiting' !== $section || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		self::render_toggle_card();
	}

	/**
	 * Short note on License page pointing to Integrations.
	 */
	public static function render_license_note() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$on = self::is_enabled();
		?>
		<div class="thimbleform-license__card" style="margin-top:16px;">
			<div class="thimbleform-license__card-head">
				<h3 class="thimbleform-license__card-title"><?php esc_html_e( 'Recruiting', 'thimbleform-pro' ); ?></h3>
				<p class="thimbleform-license__card-desc">
					<?php
					echo $on
						? esc_html__( 'Recruiting is enabled on this site.', 'thimbleform-pro' )
						: esc_html__( 'Recruiting is optional and turned off.', 'thimbleform-pro' );
					?>
				</p>
			</div>
			<p>
				<a class="button button-secondary" href="<?php echo esc_url( self::integrations_url() ); ?>">
					<?php esc_html_e( 'Manage in Integrations', 'thimbleform-pro' ); ?>
				</a>
			</p>
		</div>
		<?php
	}

	/**
	 * Toggle card markup (Integrations).
	 */
	public static function render_toggle_card() {
		$on = self::is_enabled();
		?>
		<div class="thimbleform-admin__surface thimbleform-settings__card">
			<div class="thimbleform-admin__panel-head">
				<div>
					<h3 class="thimbleform-admin__panel-title"><?php esc_html_e( 'Recruiting (HR)', 'thimbleform-pro' ); ?></h3>
					<p class="thimbleform-admin__panel-desc">
						<?php esc_html_e( 'Turn Thimbleform into a light ATS: mark forms as job vacancies, assign a recruiter, private candidate inbox, pipeline stages, and a Recruiting dashboard.', 'thimbleform-pro' ); ?>
					</p>
				</div>
				<?php if ( $on ) : ?>
					<span class="thimbleform-badge thimbleform-badge--ok"><?php esc_html_e( 'Enabled', 'thimbleform-pro' ); ?></span>
				<?php else : ?>
					<span class="thimbleform-badge thimbleform-badge--draft"><?php esc_html_e( 'Off', 'thimbleform-pro' ); ?></span>
				<?php endif; ?>
			</div>
			<?php if ( ! empty( $_GET['recruiting_updated'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="notice notice-success inline"><p><?php esc_html_e( 'Recruiting setting saved.', 'thimbleform-pro' ); ?></p></div>
			<?php endif; ?>
			<form method="post" action="">
				<?php wp_nonce_field( 'thimbleform_pro_recruiting_save' ); ?>
				<table class="form-table thimbleform-settings__table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Module', 'thimbleform-pro' ); ?></th>
						<td>
							<label class="thimbleform-admin__check">
								<input type="checkbox" name="thimbleform_pro_recruiting" value="1" <?php checked( $on ); ?> />
								<span><?php esc_html_e( 'Enable Recruiting on this site', 'thimbleform-pro' ); ?></span>
							</label>
							<p class="description"><?php esc_html_e( 'When off, Recruiting UI (dashboard, pipeline, templates) is hidden. Candidate isolation for job forms stays active while vacancy meta remains.', 'thimbleform-pro' ); ?></p>
						</td>
					</tr>
				</table>
				<div class="thimbleform-settings__card-foot">
					<button type="submit" class="button button-primary" name="thimbleform_pro_recruiting_save" value="1">
						<?php esc_html_e( 'Save Recruiting', 'thimbleform-pro' ); ?>
					</button>
					<?php if ( $on && class_exists( 'Thimbleform_Pro_HR_Dashboard' ) ) : ?>
						<a class="button button-secondary" href="<?php echo esc_url( Thimbleform_Pro_HR_Dashboard::url() ); ?>">
							<?php esc_html_e( 'Open Recruiting', 'thimbleform-pro' ); ?>
						</a>
					<?php endif; ?>
				</div>
			</form>
		</div>
		<?php
	}

	/**
	 * Boot HR modules.
	 * Access rules always stay on for HR-marked forms (even if UI toggle is off).
	 */
	public static function boot_modules() {
		if ( defined( 'THIMBLEFORM_VERSION' ) && version_compare( (string) THIMBLEFORM_VERSION, '2.3.2', '<' ) ) {
			add_action( 'admin_notices', array( __CLASS__, 'free_version_notice' ) );
			return;
		}

		// Keep candidate isolation while vacancy meta exists, even if UI is off.
		Thimbleform_Pro_HR_Access::init();

		if ( ! self::is_enabled() ) {
			return;
		}

		Thimbleform_Pro_HR_Form_Meta::init();
		Thimbleform_Pro_HR_Pipeline::init();
		Thimbleform_Pro_HR_Mail::init();
		Thimbleform_Pro_HR_Templates::init();
		Thimbleform_Pro_HR_Dashboard::init();
		Thimbleform_Pro_HR_Entries_Filter::init();
	}

	public static function free_version_notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		echo '<div class="notice notice-warning"><p>';
		echo esc_html__( 'Recruiting needs Thimbleform Free 2.3.2 or newer for Entries filters and access hooks.', 'thimbleform-pro' );
		echo '</p></div>';
	}
}
