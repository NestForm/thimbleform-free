<?php
/**
 * Route vacancy notifications to the assigned recruiter.
 *
 * @package Thimbleform_Pro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Thimbleform_Pro_HR_Mail {

	public static function init() {
		add_filter( 'thimbleform_mail_args', array( __CLASS__, 'filter_mail_args' ), 10, 3 );
	}

	/**
	 * @param array<string, mixed> $args    Mail args.
	 * @param int                  $form_id Form ID.
	 * @param array<string, mixed> $data    Submission data.
	 * @return array<string, mixed>
	 */
	public static function filter_mail_args( $args, $form_id, $data ) {
		unset( $data );
		$form_id = (int) $form_id;
		if ( ! Thimbleform_Pro_HR_Access::is_hr_form( $form_id ) ) {
			return $args;
		}
		$assignee = Thimbleform_Pro_HR_Access::get_assignee_id( $form_id );
		if ( $assignee <= 0 ) {
			return $args;
		}
		$user = get_userdata( $assignee );
		if ( ! $user || ! is_email( $user->user_email ) ) {
			return $args;
		}
		$args['to'] = array( $user->user_email );
		return $args;
	}
}
