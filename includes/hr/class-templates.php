<?php
/**
 * Job application starter template.
 *
 * @package Thimbleform_Pro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Thimbleform_Pro_HR_Templates {

	public static function init() {
		add_filter( 'thimbleform_templates', array( __CLASS__, 'register' ) );
		add_action( 'thimbleform_template_applied', array( __CLASS__, 'on_applied' ), 10, 2 );
	}

	/**
	 * Auto-enable Recruiting when the job template is applied.
	 *
	 * @param int    $form_id Form ID.
	 * @param string $key     Template key.
	 */
	public static function on_applied( $form_id, $key ) {
		if ( 'job_application' !== $key ) {
			return;
		}
		$form_id = (int) $form_id;
		if ( $form_id <= 0 || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$assignee = (int) get_current_user_id();
		update_post_meta( $form_id, Thimbleform_Pro_HR_Access::META_ENABLED, '1' );
		update_post_meta( $form_id, Thimbleform_Pro_HR_Access::META_ASSIGNEE, $assignee );
	}

	/**
	 * @param array<string, array<string, mixed>> $templates Templates.
	 * @return array<string, array<string, mixed>>
	 */
	public static function register( $templates ) {
		$admin = get_option( 'admin_email' );
		$admin = is_string( $admin ) ? $admin : '';

		$templates['job_application'] = array(
			'label'       => __( 'Job application', 'thimbleform-pro' ),
			'description' => __( 'Name, email, phone, LinkedIn, CV upload, cover letter.', 'thimbleform-pro' ),
			'category'    => 'hr',
			'config'      => array(
				'fields'   => array(
					array(
						'type'     => 'text',
						'name'     => 'full_name',
						'label'    => 'Full name',
						'required' => true,
						'width'    => 'half',
						'step'     => 1,
					),
					array(
						'type'     => 'email',
						'name'     => 'email',
						'label'    => 'Email',
						'required' => true,
						'width'    => 'half',
						'step'     => 1,
					),
					array(
						'type'     => 'tel',
						'name'     => 'phone',
						'label'    => 'Phone',
						'required' => false,
						'width'    => 'half',
						'step'     => 1,
					),
					array(
						'type'     => 'url',
						'name'     => 'linkedin',
						'label'    => 'LinkedIn / portfolio',
						'required' => false,
						'width'    => 'half',
						'step'     => 1,
					),
					array(
						'type'     => 'file',
						'name'     => 'cv',
						'label'    => 'CV / resume',
						'required' => true,
						'width'    => 'full',
						'step'     => 1,
					),
					array(
						'type'     => 'textarea',
						'name'     => 'cover_letter',
						'label'    => 'Cover letter',
						'required' => false,
						'width'    => 'full',
						'step'     => 1,
					),
					array(
						'type'     => 'acceptance',
						'name'     => 'consent',
						'label'    => 'I agree to the processing of my personal data for this application',
						'required' => true,
						'width'    => 'full',
						'step'     => 1,
					),
				),
				'settings' => array(
					'submit_label' => 'Submit application',
					'enable_steps' => '0',
					'success_message' => 'Thank you — we received your application.',
				),
				'mail'     => array(
					'to'             => $admin,
					'subject'        => 'Application: {form_title} — {full_name}',
					'reply_to_field' => 'email',
					'body_template'  => "New job application for {form_title}\n\n{all_fields}\n",
				),
			),
		);

		return $templates;
	}
}
