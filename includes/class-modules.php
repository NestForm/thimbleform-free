<?php
/**
 * Bundled former Pro modules.
 *
 * Loads advanced fields, payments, HubSpot, PDF, and optional Recruiting
 * unless the legacy Thimbleform Pro add-on is still active.
 *
 * @package Thimbleform
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Thimbleform_Modules {

	const LEGACY_PLUGIN = 'thimbleform-pro/thimbleform-pro.php';

	/**
	 * Whether bundled modules were required on this request.
	 *
	 * @var bool
	 */
	private static $loaded = false;

	/**
	 * Whether bundled modules finished booting.
	 *
	 * @var bool
	 */
	private static $booted = false;

	/**
	 * Require bundled module classes unless the legacy add-on owns them.
	 */
	public static function load() {
		if ( self::$loaded ) {
			return;
		}
		self::$loaded = true;

		if ( self::legacy_pro_is_active() ) {
			add_action( 'admin_notices', array( __CLASS__, 'legacy_pro_notice' ) );
			return;
		}

		if ( ! defined( 'THIMBLEFORM_PRO_VERSION' ) ) {
			define( 'THIMBLEFORM_PRO_VERSION', THIMBLEFORM_VERSION );
		}
		if ( ! defined( 'THIMBLEFORM_PRO_FILE' ) ) {
			define( 'THIMBLEFORM_PRO_FILE', THIMBLEFORM_FILE );
		}
		if ( ! defined( 'THIMBLEFORM_PRO_PATH' ) ) {
			define( 'THIMBLEFORM_PRO_PATH', THIMBLEFORM_PATH );
		}
		if ( ! defined( 'THIMBLEFORM_PRO_URL' ) ) {
			define( 'THIMBLEFORM_PRO_URL', THIMBLEFORM_URL );
		}

		$files = array(
			'includes/class-recruiting.php',
			'includes/hr/class-access.php',
			'includes/hr/class-form-meta.php',
			'includes/hr/class-pipeline.php',
			'includes/hr/class-mail.php',
			'includes/hr/class-templates.php',
			'includes/hr/class-dashboard.php',
			'includes/hr/class-entries-filter.php',
			'includes/class-fields.php',
			'includes/class-stripe-api.php',
			'includes/class-payments.php',
			'includes/class-hubspot-api.php',
			'includes/class-hubspot.php',
			'includes/class-analytics.php',
			'includes/class-lead-insights.php',
			'includes/class-quiz.php',
			'includes/class-survey-charts.php',
			'includes/class-pdf.php',
			'includes/class-automations.php',
			'includes/class-formula.php',
			'includes/class-mail-html.php',
			'includes/class-runtime.php',
		);

		foreach ( $files as $relative ) {
			$path = THIMBLEFORM_PATH . $relative;
			if ( is_readable( $path ) ) {
				require_once $path;
			}
		}

		add_action( 'thimbleform_loaded', array( __CLASS__, 'boot' ) );
		add_action( 'admin_init', array( __CLASS__, 'redirect_retired_pages' ) );
	}

	/**
	 * Register capabilities and boot bundled modules.
	 */
	public static function boot() {
		if ( self::$booted || self::legacy_pro_is_active() ) {
			return;
		}
		self::$booted = true;

		load_plugin_textdomain( 'thimbleform-pro', false, dirname( plugin_basename( THIMBLEFORM_FILE ) ) . '/languages' );

		add_filter( 'thimbleform_is_pro', '__return_true' );

		if ( class_exists( 'Thimbleform_Pro_Recruiting' ) ) {
			Thimbleform_Pro_Recruiting::init();
		}

		if ( class_exists( 'Thimbleform_Features' ) ) {
			$features = array(
				Thimbleform_Features::MULTI_STEP,
				Thimbleform_Features::ADVANCED_FIELDS,
				Thimbleform_Features::ADVANCED_ANALYTICS,
				Thimbleform_Features::LEAD_INSIGHTS,
				Thimbleform_Features::QUIZ_SURVEY,
				Thimbleform_Features::EMAIL_DESIGNER,
				Thimbleform_Features::CALCULATED_FIELDS,
				Thimbleform_Features::REPEATERS,
				Thimbleform_Features::PDF_EXPORT,
				Thimbleform_Features::AUTOMATIONS,
				Thimbleform_Features::PAYMENTS,
				Thimbleform_Features::HUBSPOT,
				Thimbleform_Features::UNLIMITED_FORMS,
			);
			if ( class_exists( 'Thimbleform_Pro_Recruiting' ) && Thimbleform_Pro_Recruiting::is_enabled() ) {
				$features[] = Thimbleform_Features::RECRUITING;
			}
			Thimbleform_Features::register_many( $features );
		}

		if ( class_exists( 'Thimbleform_Pro_Fields' ) ) {
			Thimbleform_Pro_Fields::init();
		}
		if ( class_exists( 'Thimbleform_Pro_Payments' ) ) {
			Thimbleform_Pro_Payments::init();
		}
		if ( class_exists( 'Thimbleform_Pro_Hubspot' ) ) {
			Thimbleform_Pro_Hubspot::init();
		}
		if ( class_exists( 'Thimbleform_Pro_Analytics' ) ) {
			Thimbleform_Pro_Analytics::init();
		}
		if ( class_exists( 'Thimbleform_Pro_Lead_Insights' ) ) {
			Thimbleform_Pro_Lead_Insights::init();
		}
		if ( class_exists( 'Thimbleform_Pro_Quiz' ) ) {
			Thimbleform_Pro_Quiz::init();
		}
		if ( class_exists( 'Thimbleform_Pro_Survey_Charts' ) ) {
			Thimbleform_Pro_Survey_Charts::init();
		}
		if ( class_exists( 'Thimbleform_Pro_Runtime' ) ) {
			Thimbleform_Pro_Runtime::init();
		}
		if ( class_exists( 'Thimbleform_Pro_Pdf' ) ) {
			Thimbleform_Pro_Pdf::init();
		}
		if ( class_exists( 'Thimbleform_Pro_Automations' ) ) {
			Thimbleform_Pro_Automations::init();
		}
		if ( class_exists( 'Thimbleform_Pro_Recruiting' ) ) {
			Thimbleform_Pro_Recruiting::boot_modules();
		}

		/**
		 * Bundled modules are active and features are registered.
		 */
		do_action( 'thimbleform_pro_ready' );
	}

	/**
	 * Whether bundled modules are the active runtime.
	 *
	 * @return bool
	 */
	public static function is_bundled() {
		return self::$loaded && ! self::legacy_pro_is_active() && class_exists( 'Thimbleform_Pro_Runtime' );
	}

	/**
	 * Legacy add-on still ships its own runtime classes.
	 *
	 * @return bool
	 */
	public static function legacy_pro_is_active() {
		if ( ! self::plugin_is_active( self::LEGACY_PLUGIN ) ) {
			return false;
		}

		$dir = trailingslashit( WP_PLUGIN_DIR ) . 'thimbleform-pro/includes/';
		return is_readable( $dir . 'class-bootstrap.php' ) || is_readable( $dir . 'class-license.php' );
	}

	/**
	 * Ask the site owner to deactivate the retired add-on.
	 */
	public static function legacy_pro_notice() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		$plugins_url = admin_url( 'plugins.php' );
		echo '<div class="notice notice-warning"><p>';
		echo esc_html__( 'Thimbleform now includes the former Pro features. Deactivate the old Thimbleform Pro plugin. Your forms and entries stay in place.', 'thimbleform' );
		echo ' <a href="' . esc_url( $plugins_url ) . '">' . esc_html__( 'Open Plugins', 'thimbleform' ) . '</a>';
		echo '</p></div>';
	}

	/**
	 * Old license and account screens are gone after the merge.
	 */
	public static function redirect_retired_pages() {
		if ( ! is_admin() || self::legacy_pro_is_active() ) {
			return;
		}

		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$retired = array(
			'thimbleform-account',
			'thimbleform-forms-account',
			'thimbleform-pro-license',
			'thimbleform-upgrade',
		);
		if ( ! in_array( $page, $retired, true ) ) {
			return;
		}

		$target = class_exists( 'Thimbleform_Dashboard' ) ? Thimbleform_Dashboard::url() : admin_url();
		wp_safe_redirect( $target );
		exit;
	}

	/**
	 * @param string $plugin Plugin basename.
	 * @return bool
	 */
	private static function plugin_is_active( $plugin ) {
		$plugin = (string) $plugin;
		$active = (array) get_option( 'active_plugins', array() );
		if ( in_array( $plugin, $active, true ) ) {
			return true;
		}
		if ( is_multisite() ) {
			$network = (array) get_site_option( 'active_sitewide_plugins', array() );
			if ( isset( $network[ $plugin ] ) ) {
				return true;
			}
		}
		return false;
	}
}
