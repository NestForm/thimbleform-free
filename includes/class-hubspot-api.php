<?php
/**
 * Thin HubSpot CRM REST client via wp_remote_* (Private App token).
 *
 * @package Thimbleform_Pro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Thimbleform_Pro_Hubspot_Api {

	const API_BASE = 'https://api.hubapi.com';

	/**
	 * @param string               $method GET|POST|PATCH.
	 * @param string               $path   Path after host.
	 * @param array<string, mixed> $body   JSON body.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function request( $method, $path, array $body = array() ) {
		if ( ! class_exists( 'Thimbleform_Settings' ) || ! Thimbleform_Settings::hubspot_ready() ) {
			return new WP_Error( 'thimbleform_hubspot_not_ready', __( 'HubSpot is not configured.', 'thimbleform-pro' ) );
		}

		$token  = Thimbleform_Settings::hubspot_access_token();
		$method = strtoupper( (string) $method );
		$path   = '/' . ltrim( (string) $path, '/' );
		$url    = self::API_BASE . $path;

		$args = array(
			'method'  => $method,
			'timeout' => 20,
			'headers' => array(
				'Authorization' => 'Bearer ' . $token,
				'Content-Type'  => 'application/json',
				'Accept'        => 'application/json',
			),
		);

		if ( in_array( $method, array( 'POST', 'PATCH', 'PUT' ), true ) ) {
			$args['body'] = wp_json_encode( $body );
		}

		$response = wp_remote_request( $url, $args );
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$raw  = (string) wp_remote_retrieve_body( $response );
		$data = '' !== $raw ? json_decode( $raw, true ) : array();
		if ( ! is_array( $data ) ) {
			$data = array();
		}

		if ( $code < 200 || $code >= 300 ) {
			$message = self::error_message( $data, $code );
			return new WP_Error(
				'thimbleform_hubspot_api',
				$message,
				array(
					'status' => $code,
					'body'   => $data,
				)
			);
		}

		return $data;
	}

	/**
	 * @param array<string, mixed> $data Response body.
	 * @param int                  $code HTTP status.
	 * @return string
	 */
	private static function error_message( array $data, $code ) {
		if ( ! empty( $data['message'] ) && is_string( $data['message'] ) ) {
			return (string) $data['message'];
		}
		if ( ! empty( $data['errors'][0]['message'] ) && is_string( $data['errors'][0]['message'] ) ) {
			return (string) $data['errors'][0]['message'];
		}
		return sprintf(
			/* translators: %d: HTTP status code */
			__( 'HubSpot request failed (HTTP %d).', 'thimbleform-pro' ),
			(int) $code
		);
	}

	/**
	 * @param string $email Contact email.
	 * @return string|\WP_Error Contact id, empty string if not found, or WP_Error.
	 */
	public static function find_contact_id_by_email( $email ) {
		$email = sanitize_email( (string) $email );
		if ( '' === $email || ! is_email( $email ) ) {
			return new WP_Error( 'thimbleform_hubspot_no_email', __( 'HubSpot sync requires a valid email.', 'thimbleform-pro' ) );
		}

		$result = self::request(
			'POST',
			'/crm/v3/objects/contacts/search',
			array(
				'filterGroups' => array(
					array(
						'filters' => array(
							array(
								'propertyName' => 'email',
								'operator'     => 'EQ',
								'value'        => $email,
							),
						),
					),
				),
				'limit'        => 1,
				'properties'   => array( 'email' ),
			)
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		if ( empty( $result['results'][0]['id'] ) ) {
			return '';
		}

		return (string) $result['results'][0]['id'];
	}

	/**
	 * @param array<string, string> $properties Contact properties.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function create_contact( array $properties ) {
		return self::request(
			'POST',
			'/crm/v3/objects/contacts',
			array(
				'properties' => $properties,
			)
		);
	}

	/**
	 * @param string                $contact_id Contact id.
	 * @param array<string, string> $properties Contact properties.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function update_contact( $contact_id, array $properties ) {
		$contact_id = preg_replace( '/[^0-9]/', '', (string) $contact_id );
		if ( '' === $contact_id ) {
			return new WP_Error( 'thimbleform_hubspot_bad_id', __( 'Invalid HubSpot contact id.', 'thimbleform-pro' ) );
		}

		return self::request(
			'PATCH',
			'/crm/v3/objects/contacts/' . $contact_id,
			array(
				'properties' => $properties,
			)
		);
	}

	/**
	 * Create or update a contact by email.
	 *
	 * @param array<string, string> $properties Must include email.
	 * @return array{contact_id:string,action:string}|\WP_Error
	 */
	public static function upsert_contact( array $properties ) {
		$email = isset( $properties['email'] ) ? sanitize_email( (string) $properties['email'] ) : '';
		if ( '' === $email || ! is_email( $email ) ) {
			return new WP_Error( 'thimbleform_hubspot_no_email', __( 'HubSpot sync requires a valid email.', 'thimbleform-pro' ) );
		}
		$properties['email'] = $email;

		$existing_id = self::find_contact_id_by_email( $email );
		if ( is_wp_error( $existing_id ) ) {
			return $existing_id;
		}
		if ( '' !== $existing_id ) {
			$result = self::update_contact( $existing_id, $properties );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			return array(
				'contact_id' => $existing_id,
				'action'     => 'updated',
			);
		}

		$result = self::create_contact( $properties );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$id = isset( $result['id'] ) ? (string) $result['id'] : '';
		if ( '' === $id ) {
			return new WP_Error( 'thimbleform_hubspot_no_id', __( 'HubSpot did not return a contact id.', 'thimbleform-pro' ) );
		}

		return array(
			'contact_id' => $id,
			'action'     => 'created',
		);
	}
}
