<?php
/**
 * Form-side Recruiting settings (enable + assignee).
 *
 * @package Thimbleform_Pro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Thimbleform_Pro_HR_Form_Meta {

	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'meta_box' ) );
		add_action( 'save_post_' . Thimbleform_Post_Type::POST_TYPE, array( __CLASS__, 'save' ), 20, 2 );
	}

	public static function meta_box() {
		add_meta_box(
			'thimbleform-hr-recruiting',
			__( 'Recruiting (HR)', 'thimbleform-pro' ),
			array( __CLASS__, 'render' ),
			Thimbleform_Post_Type::POST_TYPE,
			'side',
			'default'
		);
	}

	/**
	 * @param WP_Post $post Form post.
	 */
	public static function render( $post ) {
		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			return;
		}
		$enabled  = Thimbleform_Pro_HR_Access::is_hr_form( $post->ID );
		$assignee = Thimbleform_Pro_HR_Access::get_assignee_id( $post->ID );
		if ( $assignee <= 0 ) {
			$assignee = (int) get_current_user_id();
		}
		$can_configure = current_user_can( 'manage_options' );

		if ( ! $can_configure ) {
			?>
			<div class="thimbleform-hr-meta">
				<p class="thimbleform-hr-meta__lead">
					<?php
					echo $enabled
						? esc_html__( 'This form is a job vacancy assigned to you. Candidates appear under Recruiting.', 'thimbleform-pro' )
						: esc_html__( 'Recruiting is managed by a site administrator.', 'thimbleform-pro' );
					?>
				</p>
			</div>
			<?php
			return;
		}

		wp_nonce_field( 'thimbleform_hr_form_meta_' . $post->ID, 'thimbleform_hr_form_meta_nonce' );
		?>
		<div class="thimbleform-hr-meta">
			<p class="thimbleform-hr-meta__lead"><?php esc_html_e( 'When enabled, only the assigned recruiter (and administrators) see submissions. Notifications go to their email.', 'thimbleform-pro' ); ?></p>
			<label class="thimbleform-admin__check thimbleform-hr-meta__check">
				<input type="checkbox" name="thimbleform_hr_enabled" value="1" <?php checked( $enabled ); ?> />
				<span><?php esc_html_e( 'Treat as job vacancy form', 'thimbleform-pro' ); ?></span>
			</label>
			<label class="thimbleform-hr-meta__field" for="thimbleform_hr_assignee">
				<span class="thimbleform-admin__label"><?php esc_html_e( 'Assigned recruiter', 'thimbleform-pro' ); ?></span>
				<?php
				wp_dropdown_users(
					array(
						'name'              => 'thimbleform_hr_assignee',
						'id'                => 'thimbleform_hr_assignee',
						'class'             => 'thimbleform-admin__input thimbleform-hr-meta__select',
						'selected'          => $assignee,
						'show_option_none'  => __( '— Select —', 'thimbleform-pro' ),
						'option_none_value' => '0',
						'who'               => '',
						'capability'        => 'edit_posts',
					)
				);
				?>
			</label>
		</div>
		<?php
	}

	/**
	 * @param int     $post_id Form ID.
	 * @param WP_Post $post    Post.
	 */
	public static function save( $post_id, $post ) {
		unset( $post );
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( ! isset( $_POST['thimbleform_hr_form_meta_nonce'] ) ) {
			return;
		}
		$nonce = sanitize_text_field( wp_unslash( $_POST['thimbleform_hr_form_meta_nonce'] ) );
		if ( ! wp_verify_nonce( $nonce, 'thimbleform_hr_form_meta_' . $post_id ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$enabled  = ! empty( $_POST['thimbleform_hr_enabled'] ) ? '1' : '0';
		$assignee = isset( $_POST['thimbleform_hr_assignee'] ) ? (int) $_POST['thimbleform_hr_assignee'] : 0;

		if ( '1' === $enabled ) {
			if ( $assignee <= 0 || ! get_userdata( $assignee ) ) {
				$assignee = (int) get_current_user_id();
			}
			update_post_meta( $post_id, Thimbleform_Pro_HR_Access::META_ENABLED, '1' );
			update_post_meta( $post_id, Thimbleform_Pro_HR_Access::META_ASSIGNEE, $assignee );

			// So Author-role recruiters can edit their vacancy in wp-admin.
			$current = get_post( $post_id );
			if ( $current && (int) $current->post_author !== $assignee && user_can( $assignee, 'edit_posts' ) ) {
				wp_update_post(
					array(
						'ID'          => $post_id,
						'post_author' => $assignee,
					)
				);
			}
		} else {
			delete_post_meta( $post_id, Thimbleform_Pro_HR_Access::META_ENABLED );
			delete_post_meta( $post_id, Thimbleform_Pro_HR_Access::META_ASSIGNEE );
		}
	}
}
