<?php
/**
 * Candidate pipeline stages on entries.
 *
 * @package Thimbleform_Pro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Thimbleform_Pro_HR_Pipeline {

	const META_STAGE = '_thimbleform_hr_stage';

	const STAGE_NEW        = 'new';
	const STAGE_SCREENING  = 'screening';
	const STAGE_INTERVIEW  = 'interview';
	const STAGE_OFFER      = 'offer';
	const STAGE_HIRED      = 'hired';
	const STAGE_REJECTED   = 'rejected';

	public static function init() {
		add_action( 'thimbleform_submitted', array( __CLASS__, 'on_submitted' ), 15, 3 );
		add_action( 'thimbleform_entry_meta_after_triage', array( __CLASS__, 'render_stage_ui' ) );
		add_action( 'admin_footer', array( __CLASS__, 'render_stage_form_footer' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_thimbleform_hr_set_stage', array( __CLASS__, 'handle_set_stage' ) );
		add_action( 'admin_notices', array( __CLASS__, 'stage_saved_notice' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'relabel_entry_meta_box' ), 99 );
	}

	/**
	 * @return array<string, string>
	 */
	public static function stage_labels() {
		return array(
			self::STAGE_NEW       => __( 'New', 'thimbleform-pro' ),
			self::STAGE_SCREENING => __( 'Screening', 'thimbleform-pro' ),
			self::STAGE_INTERVIEW => __( 'Interview', 'thimbleform-pro' ),
			self::STAGE_OFFER     => __( 'Offer', 'thimbleform-pro' ),
			self::STAGE_HIRED     => __( 'Hired', 'thimbleform-pro' ),
			self::STAGE_REJECTED  => __( 'Rejected', 'thimbleform-pro' ),
		);
	}

	/**
	 * @param int $entry_id Entry ID.
	 * @return string
	 */
	public static function get_stage( $entry_id ) {
		$stage  = (string) get_post_meta( (int) $entry_id, self::META_STAGE, true );
		$labels = self::stage_labels();
		if ( ! isset( $labels[ $stage ] ) ) {
			return self::STAGE_NEW;
		}
		return $stage;
	}

	/**
	 * @param int    $entry_id Entry ID.
	 * @param string $stage    Stage key.
	 * @return bool
	 */
	public static function set_stage( $entry_id, $stage ) {
		$labels = self::stage_labels();
		$stage  = sanitize_key( (string) $stage );
		if ( ! isset( $labels[ $stage ] ) ) {
			return false;
		}
		update_post_meta( (int) $entry_id, self::META_STAGE, $stage );
		return true;
	}

	/**
	 * @param int                  $form_id  Form ID.
	 * @param array<string, mixed> $data     Data.
	 * @param int                  $entry_id Entry ID.
	 */
	public static function on_submitted( $form_id, $data, $entry_id ) {
		unset( $data );
		$entry_id = (int) $entry_id;
		$form_id  = (int) $form_id;
		if ( $entry_id <= 0 || ! Thimbleform_Pro_HR_Access::is_hr_form( $form_id ) ) {
			return;
		}
		self::set_stage( $entry_id, self::STAGE_NEW );
	}

	/**
	 * @param int $entry_id Entry ID.
	 * @return string
	 */
	private static function edit_url( $entry_id ) {
		$entry_id = (int) $entry_id;
		$edit     = get_edit_post_link( $entry_id, 'raw' );
		if ( $edit ) {
			return $edit;
		}
		return add_query_arg(
			array(
				'post'   => $entry_id,
				'action' => 'edit',
			),
			admin_url( 'post.php' )
		);
	}

	/**
	 * @param string $hook Hook.
	 */
	public static function assets( $hook ) {
		unset( $hook );
		if ( ! class_exists( 'Thimbleform_Submissions' ) || ! Thimbleform_Submissions::is_entry_edit_screen() ) {
			return;
		}
		$post_id = isset( $_GET['post'] ) ? (int) $_GET['post'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $post_id <= 0 ) {
			return;
		}
		$form_id = (int) get_post_meta( $post_id, Thimbleform_Submissions::META_FORM, true );
		if ( ! Thimbleform_Pro_HR_Access::is_hr_form( $form_id ) ) {
			return;
		}

		$js = THIMBLEFORM_PRO_PATH . 'assets/admin-hr-stage.js';
		if ( ! is_readable( $js ) ) {
			return;
		}
		wp_enqueue_script(
			'thimbleform-hr-stage',
			THIMBLEFORM_PRO_URL . 'assets/admin-hr-stage.js',
			array(),
			(string) filemtime( $js ),
			true
		);
	}

	/**
	 * Rename Entry details → Candidate on HR entries.
	 */
	public static function relabel_entry_meta_box() {
		global $wp_meta_boxes, $post;
		if ( ! $post || ! class_exists( 'Thimbleform_Submissions' ) || Thimbleform_Submissions::POST_TYPE !== $post->post_type ) {
			return;
		}
		$form_id = (int) get_post_meta( $post->ID, Thimbleform_Submissions::META_FORM, true );
		if ( ! Thimbleform_Pro_HR_Access::is_hr_form( $form_id ) ) {
			return;
		}
		$screen = Thimbleform_Submissions::POST_TYPE;
		if ( empty( $wp_meta_boxes[ $screen ]['side']['high']['thimbleform_entry_meta'] ) ) {
			return;
		}
		$wp_meta_boxes[ $screen ]['side']['high']['thimbleform_entry_meta']['title'] = __( 'Candidate', 'thimbleform-pro' );
	}

	/**
	 * Hidden form outside WP #post — avoids nested forms (same pattern as entry notes).
	 */
	public static function render_stage_form_footer() {
		if ( ! class_exists( 'Thimbleform_Submissions' ) || ! Thimbleform_Submissions::is_entry_edit_screen() ) {
			return;
		}
		$post_id = isset( $_GET['post'] ) ? (int) $_GET['post'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $post_id <= 0 || Thimbleform_Submissions::POST_TYPE !== get_post_type( $post_id ) ) {
			return;
		}
		$form_id = (int) get_post_meta( $post_id, Thimbleform_Submissions::META_FORM, true );
		if ( ! Thimbleform_Pro_HR_Access::is_hr_form( $form_id ) ) {
			return;
		}
		$form_attr = 'thimbleform-hr-stage-form-' . $post_id;
		?>
		<form
			id="<?php echo esc_attr( $form_attr ); ?>"
			method="post"
			action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
			class="thimbleform-hr-stage-form"
			hidden
		>
			<input type="hidden" name="action" value="thimbleform_hr_set_stage" />
			<input type="hidden" name="entry_id" value="<?php echo (int) $post_id; ?>" />
			<?php wp_nonce_field( 'thimbleform_hr_set_stage_' . (int) $post_id ); ?>
		</form>
		<?php
	}

	/**
	 * @param WP_Post $post Entry post.
	 */
	public static function render_stage_ui( $post ) {
		if ( ! $post || Thimbleform_Submissions::POST_TYPE !== $post->post_type ) {
			return;
		}
		$form_id = (int) get_post_meta( $post->ID, Thimbleform_Submissions::META_FORM, true );
		if ( ! Thimbleform_Pro_HR_Access::is_hr_form( $form_id ) ) {
			return;
		}
		if ( ! Thimbleform_Submissions::user_can_manage_form_entries( $form_id ) ) {
			return;
		}

		$stage     = self::get_stage( $post->ID );
		$labels    = self::stage_labels();
		$form_attr = 'thimbleform-hr-stage-form-' . (int) $post->ID;
		$select_id = 'thimbleform_hr_stage_' . (int) $post->ID;
		?>
		<div class="thimbleform-hr-stage" data-thimbleform-hr-stage>
			<p class="thimbleform-hr-stage__label"><?php esc_html_e( 'Stage', 'thimbleform-pro' ); ?></p>
			<select
				name="stage"
				class="thimbleform-admin__input thimbleform-hr-stage__select"
				id="<?php echo esc_attr( $select_id ); ?>"
				form="<?php echo esc_attr( $form_attr ); ?>"
				data-thimbleform-hr-stage-select
				aria-label="<?php esc_attr_e( 'Candidate stage', 'thimbleform-pro' ); ?>"
			>
				<?php foreach ( $labels as $key => $label ) : ?>
					<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $stage, $key ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
			<p class="thimbleform-hr-stage__status" data-thimbleform-hr-stage-status hidden></p>
		</div>
		<?php
	}

	public static function handle_set_stage() {
		if ( ! is_user_logged_in() ) {
			wp_die( esc_html__( 'Forbidden', 'thimbleform-pro' ) );
		}
		$entry_id = isset( $_POST['entry_id'] ) ? (int) $_POST['entry_id'] : 0;
		$stage    = isset( $_POST['stage'] ) ? sanitize_key( wp_unslash( $_POST['stage'] ) ) : '';
		check_admin_referer( 'thimbleform_hr_set_stage_' . $entry_id );

		$entry = get_post( $entry_id );
		if ( ! $entry || Thimbleform_Submissions::POST_TYPE !== $entry->post_type ) {
			wp_die( esc_html__( 'Invalid entry.', 'thimbleform-pro' ) );
		}
		$form_id = (int) get_post_meta( $entry_id, Thimbleform_Submissions::META_FORM, true );
		if ( ! Thimbleform_Pro_HR_Access::is_hr_form( $form_id ) || ! Thimbleform_Submissions::user_can_manage_form_entries( $form_id ) ) {
			wp_die( esc_html__( 'Forbidden', 'thimbleform-pro' ) );
		}

		self::set_stage( $entry_id, $stage );

		$redirect = self::edit_url( $entry_id );
		if ( self::get_stage( $entry_id ) === $stage ) {
			$redirect = add_query_arg( 'thimbleform_hr_stage_saved', '1', $redirect );
		}
		wp_safe_redirect( $redirect );
		exit;
	}

	public static function stage_saved_notice() {
		if ( ! class_exists( 'Thimbleform_Submissions' ) || ! Thimbleform_Submissions::is_entry_edit_screen() ) {
			return;
		}
		if ( empty( $_GET['thimbleform_hr_stage_saved'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		printf(
			'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
			esc_html__( 'Candidate stage updated.', 'thimbleform-pro' )
		);
	}
}
