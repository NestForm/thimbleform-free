<?php
/**
 * HubSpot contact sync on successful submit (Thimbleform Pro).
 *
 * @package Thimbleform_Pro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Thimbleform_Pro_Hubspot {

	const META_RESULT = '_thimbleform_hubspot';

	public static function init() {
		add_action( 'thimbleform_submitted', array( __CLASS__, 'sync' ), 25, 3 );
	}

	/**
	 * @param int                  $form_id  Form ID.
	 * @param array<string, mixed> $data     Sanitized data.
	 * @param int                  $entry_id Entry ID.
	 */
	public static function sync( $form_id, $data, $entry_id ) {
		$form_id  = (int) $form_id;
		$entry_id = (int) $entry_id;
		$settings = Thimbleform_Form_Config::get_settings( $form_id );

		if ( empty( $settings['enable_hubspot'] ) || '1' !== (string) $settings['enable_hubspot'] ) {
			return;
		}

		if ( ! class_exists( 'Thimbleform_Features' ) || ! Thimbleform_Features::can( Thimbleform_Features::HUBSPOT ) ) {
			self::store_result(
				$entry_id,
				array(
					'status'  => 'skipped',
					'message' => 'pro_required',
				)
			);
			return;
		}

		if ( ! class_exists( 'Thimbleform_Settings' ) || ! Thimbleform_Settings::hubspot_ready() ) {
			self::store_result(
				$entry_id,
				array(
					'status'  => 'skipped',
					'message' => 'not_configured',
				)
			);
			return;
		}

		$properties = self::build_properties( $form_id, $settings, $data );
		if ( empty( $properties['email'] ) ) {
			self::store_result(
				$entry_id,
				array(
					'status'  => 'error',
					'message' => 'missing_email',
				)
			);
			return;
		}

		/**
		 * Filter HubSpot contact properties before upsert.
		 *
		 * @param array<string, string> $properties Properties.
		 * @param int                   $form_id    Form ID.
		 * @param array                 $data       Entry data.
		 * @param int                   $entry_id   Entry ID.
		 */
		$properties = (array) apply_filters( 'thimbleform_hubspot_properties', $properties, $form_id, $data, $entry_id );
		$clean      = array();
		foreach ( $properties as $key => $value ) {
			$prop = sanitize_key( (string) $key );
			$val  = is_scalar( $value ) ? trim( (string) $value ) : '';
			if ( '' === $prop || '' === $val ) {
				continue;
			}
			$clean[ $prop ] = $val;
		}

		if ( empty( $clean['email'] ) || ! is_email( $clean['email'] ) ) {
			self::store_result(
				$entry_id,
				array(
					'status'  => 'error',
					'message' => 'invalid_email',
				)
			);
			return;
		}

		$result = Thimbleform_Pro_Hubspot_Api::upsert_contact( $clean );
		if ( is_wp_error( $result ) ) {
			self::store_result(
				$entry_id,
				array(
					'status'  => 'error',
					'message' => $result->get_error_message(),
					'code'    => $result->get_error_code(),
				)
			);
			/**
			 * Fires when HubSpot sync fails.
			 *
			 * @param \WP_Error $result   Error.
			 * @param int       $form_id  Form ID.
			 * @param int       $entry_id Entry ID.
			 */
			do_action( 'thimbleform_hubspot_sync_failed', $result, $form_id, $entry_id );
			return;
		}

		self::store_result(
			$entry_id,
			array(
				'status'     => 'ok',
				'contact_id' => (string) ( $result['contact_id'] ?? '' ),
				'action'     => (string) ( $result['action'] ?? '' ),
			)
		);

		/**
		 * Fires after a successful HubSpot sync.
		 *
		 * @param array $result   Sync result.
		 * @param int   $form_id  Form ID.
		 * @param int   $entry_id Entry ID.
		 */
		do_action( 'thimbleform_hubspot_synced', $result, $form_id, $entry_id );
	}

	/**
	 * @param int                  $form_id  Form ID.
	 * @param array<string, mixed> $settings Form settings.
	 * @param array<string, mixed> $data     Entry data.
	 * @return array<string, string>
	 */
	private static function build_properties( $form_id, array $settings, array $data ) {
		$map = Thimbleform_Form_Config::sanitize_hubspot_map( isset( $settings['hubspot_map'] ) ? $settings['hubspot_map'] : array() );
		$out = array();

		foreach ( $map as $prop => $field_name ) {
			if ( '' === $field_name || ! array_key_exists( $field_name, $data ) ) {
				continue;
			}
			$value = self::stringify_value( $data[ $field_name ] );
			if ( '' === $value ) {
				continue;
			}
			$out[ $prop ] = $value;
		}

		if ( empty( $out['email'] ) ) {
			$auto = self::first_email_value( $form_id, $data );
			if ( '' !== $auto ) {
				$out['email'] = $auto;
			}
		}

		return $out;
	}

	/**
	 * @param int                  $form_id Form ID.
	 * @param array<string, mixed> $data    Entry data.
	 * @return string
	 */
	private static function first_email_value( $form_id, array $data ) {
		$fields = Thimbleform_Form_Config::get_fields( (int) $form_id );
		foreach ( $fields as $field ) {
			if ( ! is_array( $field ) || 'email' !== ( $field['type'] ?? '' ) ) {
				continue;
			}
			$name = sanitize_key( (string) ( $field['name'] ?? '' ) );
			if ( '' === $name || ! array_key_exists( $name, $data ) ) {
				continue;
			}
			$value = self::stringify_value( $data[ $name ] );
			$email = sanitize_email( $value );
			if ( '' !== $email && is_email( $email ) ) {
				return $email;
			}
		}
		return '';
	}

	/**
	 * @param mixed $value Field value.
	 * @return string
	 */
	private static function stringify_value( $value ) {
		if ( is_array( $value ) ) {
			$flat = array();
			foreach ( $value as $item ) {
				if ( is_scalar( $item ) ) {
					$item = trim( (string) $item );
					if ( '' !== $item ) {
						$flat[] = $item;
					}
				}
			}
			return implode( ', ', $flat );
		}
		if ( is_scalar( $value ) ) {
			return trim( (string) $value );
		}
		return '';
	}

	/**
	 * @param int                  $entry_id Entry ID.
	 * @param array<string, mixed> $result   Result payload.
	 */
	private static function store_result( $entry_id, array $result ) {
		$entry_id = (int) $entry_id;
		if ( $entry_id <= 0 ) {
			return;
		}
		$result['at'] = gmdate( 'c' );
		update_post_meta( $entry_id, self::META_RESULT, $result );
	}
}
