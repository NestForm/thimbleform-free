<?php
/**
 * Submit automations: WHEN submitted → IF conditions → THEN actions.
 *
 * @package Thimbleform_Pro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Thimbleform_Pro_Automations {

	const META_RAN = '_thimbleform_automation_ran';

	public static function init() {
		if ( ! class_exists( 'Thimbleform_Features' ) || ! Thimbleform_Features::can( Thimbleform_Features::AUTOMATIONS ) ) {
			return;
		}
		add_action( 'thimbleform_submitted', array( __CLASS__, 'run' ), 30, 3 );
	}

	/**
	 * @param int                  $form_id  Form ID.
	 * @param array<string, mixed> $data     Sanitized data.
	 * @param int                  $entry_id Entry ID.
	 */
	public static function run( $form_id, $data, $entry_id ) {
		$form_id  = (int) $form_id;
		$entry_id = (int) $entry_id;
		if ( ! class_exists( 'Thimbleform_Form_Config' ) ) {
			return;
		}
		$settings = Thimbleform_Form_Config::get_settings( $form_id );

		if ( empty( $settings['automation_enabled'] ) || '1' !== (string) $settings['automation_enabled'] ) {
			return;
		}

		$then_status  = isset( $settings['automation_then_status'] ) ? sanitize_key( (string) $settings['automation_then_status'] ) : '';
		$then_email   = isset( $settings['automation_then_email'] ) ? sanitize_email( (string) $settings['automation_then_email'] ) : '';
		$then_webhook = isset( $settings['automation_then_webhook'] ) ? esc_url_raw( (string) $settings['automation_then_webhook'] ) : '';
		$has_then     = ( $then_status !== '' )
			|| ( $then_email !== '' && is_email( $then_email ) )
			|| ( $then_webhook !== '' && Thimbleform_Form_Config::is_safe_outbound_url( $then_webhook ) );
		if ( ! $has_then ) {
			return;
		}

		$skip_spam = ! isset( $settings['automation_skip_spam'] ) || '0' !== (string) $settings['automation_skip_spam'];
		$is_spam   = $entry_id > 0
			&& class_exists( 'Thimbleform_Submissions' )
			&& Thimbleform_Submissions::STATUS_SPAM === Thimbleform_Submissions::get_status( $entry_id );
		if ( $skip_spam && $is_spam && 'spam' !== $then_status ) {
			return;
		}

		$rules = self::rules_from_settings( $settings );
		$match = isset( $settings['automation_match'] ) ? sanitize_key( (string) $settings['automation_match'] ) : 'all';
		if ( ! in_array( $match, array( 'all', 'any' ), true ) ) {
			$match = 'all';
		}

		if ( array() !== $rules && ! self::rules_match( $rules, $match, $data ) ) {
			return;
		}

		$did = false;

		if ( $then_status !== '' && $entry_id > 0 && class_exists( 'Thimbleform_Submissions' ) ) {
			$allowed = array(
				Thimbleform_Submissions::STATUS_NEW,
				Thimbleform_Submissions::STATUS_READ,
				Thimbleform_Submissions::STATUS_SPAM,
			);
			if ( in_array( $then_status, $allowed, true ) ) {
				Thimbleform_Submissions::set_status( $entry_id, $then_status );
				$did = true;
			}
		}

		if ( $then_email !== '' && is_email( $then_email ) ) {
			self::notify_email( $then_email, $form_id, $entry_id, $data, $rules, $match );
			$did = true;
		}

		if ( $then_webhook !== '' && Thimbleform_Form_Config::is_safe_outbound_url( $then_webhook ) ) {
			self::fire_webhook( $then_webhook, $form_id, $entry_id, $data, $match );
			$did = true;
		}

		if ( $did && $entry_id > 0 ) {
			update_post_meta( $entry_id, self::META_RAN, time() );
		}
	}

	/**
	 * @param array<string, mixed> $settings Settings.
	 * @return array<int, array{field:string,op:string,value:string}>
	 */
	private static function rules_from_settings( array $settings ) {
		if ( method_exists( 'Thimbleform_Form_Config', 'get_automation_rules' ) ) {
			$rules = Thimbleform_Form_Config::get_automation_rules( $settings );
			if ( is_array( $rules ) ) {
				return $rules;
			}
		}
		$field = isset( $settings['automation_field'] ) ? (string) $settings['automation_field'] : '';
		if ( $field === '' ) {
			return array();
		}
		return array(
			array(
				'field' => $field,
				'op'    => isset( $settings['automation_op'] ) ? (string) $settings['automation_op'] : 'equals',
				'value' => isset( $settings['automation_value'] ) ? (string) $settings['automation_value'] : '',
			),
		);
	}

	/**
	 * @param array<int, array{field:string,op:string,value:string}> $rules Rules.
	 * @param string                                                 $match all|any.
	 * @param array<string, mixed>                                   $data  Submission.
	 * @return bool
	 */
	private static function rules_match( array $rules, $match, array $data ) {
		$any = false;
		foreach ( $rules as $rule ) {
			$field = isset( $rule['field'] ) ? (string) $rule['field'] : '';
			if ( $field === '' ) {
				continue;
			}
			$op   = isset( $rule['op'] ) ? (string) $rule['op'] : 'equals';
			$want = isset( $rule['value'] ) ? (string) $rule['value'] : '';
			$raw  = array_key_exists( $field, $data ) ? $data[ $field ] : null;
			$ok   = Thimbleform_Form_Config::match_condition( $op, $want, $raw );
			if ( 'any' === $match ) {
				if ( $ok ) {
					return true;
				}
				$any = true;
			} elseif ( ! $ok ) {
				return false;
			} else {
				$any = true;
			}
		}
		if ( ! $any ) {
			return true;
		}
		return 'all' === $match;
	}

	/**
	 * @param string                                                 $email    Recipient.
	 * @param int                                                    $form_id  Form ID.
	 * @param int                                                    $entry_id Entry ID.
	 * @param array<string, mixed>                                   $data     Data.
	 * @param array<int, array{field:string,op:string,value:string}> $rules    Matched rules.
	 * @param string                                                 $match    all|any.
	 */
	private static function notify_email( $email, $form_id, $entry_id, array $data, array $rules, $match ) {
		$title   = get_the_title( $form_id );
		$subject = sprintf(
			/* translators: %s: form title */
			__( '[Thimbleform] Automation matched: %s', 'thimbleform-pro' ),
			$title
		);
		$lines = array(
			sprintf(
				/* translators: 1: form title 2: form ID */
				__( 'Form: %1$s (#%2$d)', 'thimbleform-pro' ),
				$title,
				(int) $form_id
			),
			sprintf(
				/* translators: %d: entry ID */
				__( 'Entry ID: %d', 'thimbleform-pro' ),
				(int) $entry_id
			),
			sprintf(
				/* translators: %s: all|any */
				__( 'Match mode: %s', 'thimbleform-pro' ),
				$match
			),
		);
		if ( array() !== $rules ) {
			$lines[] = __( 'Conditions:', 'thimbleform-pro' );
			foreach ( $rules as $rule ) {
				$lines[] = sprintf(
					'- %1$s %2$s %3$s',
					(string) ( $rule['field'] ?? '' ),
					(string) ( $rule['op'] ?? '' ),
					(string) ( $rule['value'] ?? '' )
				);
			}
		} else {
			$lines[] = __( 'Conditions: always', 'thimbleform-pro' );
		}
		$lines[] = '';
		$lines[] = __( 'Submitted values:', 'thimbleform-pro' );
		foreach ( $data as $key => $value ) {
			if ( is_array( $value ) ) {
				$value = implode( ', ', array_map( 'strval', $value ) );
			}
			$lines[] = $key . ': ' . (string) $value;
		}
		wp_mail( $email, $subject, implode( "\n", $lines ) );
	}

	/**
	 * @param string               $url      Webhook URL.
	 * @param int                  $form_id  Form ID.
	 * @param int                  $entry_id Entry ID.
	 * @param array<string, mixed> $data     Data.
	 * @param string               $match    all|any.
	 */
	private static function fire_webhook( $url, $form_id, $entry_id, array $data, $match ) {
		$payload = array(
			'event'      => 'thimbleform.automation',
			'matched'    => true,
			'match'      => $match,
			'form_id'    => (int) $form_id,
			'form_title' => get_the_title( $form_id ),
			'entry_id'   => (int) $entry_id,
			'submitted'  => gmdate( 'c' ),
			'site_url'   => home_url( '/' ),
			'data'       => $data,
		);
		$payload = (array) apply_filters( 'thimbleform_automation_webhook_payload', $payload, $form_id, $data, $entry_id );

		wp_safe_remote_post(
			$url,
			array(
				'timeout'     => 8,
				'blocking'    => false,
				'redirection' => 0,
				'headers'     => array(
					'Content-Type' => 'application/json; charset=utf-8',
					'User-Agent'   => 'Thimbleform-Pro/' . ( defined( 'THIMBLEFORM_PRO_VERSION' ) ? THIMBLEFORM_PRO_VERSION : '1' ),
				),
				'body'        => wp_json_encode( $payload ),
			)
		);
	}
}
