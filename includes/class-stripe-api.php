<?php
/**
 * Thin Stripe REST client via wp_remote_* (no Composer SDK).
 *
 * @package Thimbleform_Pro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Thimbleform_Pro_Stripe_Api {

	const API_BASE = 'https://api.stripe.com/v1';

	/**
	 * @param string               $method GET|POST.
	 * @param string               $path   e.g. payment_intents.
	 * @param array<string, mixed> $body   Form body for POST.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function request( $method, $path, array $body = array() ) {
		if ( ! class_exists( 'Thimbleform_Settings' ) || ! Thimbleform_Settings::stripe_ready() ) {
			return new WP_Error( 'thimbleform_stripe_not_ready', __( 'Stripe is not configured.', 'thimbleform-pro' ) );
		}

		$secret = Thimbleform_Settings::stripe_secret_key();
		$method = strtoupper( (string) $method );
		$path   = ltrim( (string) $path, '/' );
		$url    = self::API_BASE . '/' . $path;

		$args = array(
			'method'  => $method,
			'timeout' => 30,
			'headers' => array(
				'Authorization' => 'Bearer ' . $secret,
				'Stripe-Version' => '2024-06-20',
			),
		);

		if ( 'POST' === $method ) {
			$args['headers']['Content-Type'] = 'application/x-www-form-urlencoded';
			$args['body']                    = self::build_body( $body );
		}

		$response = wp_remote_request( $url, $args );
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$raw  = (string) wp_remote_retrieve_body( $response );
		$data = json_decode( $raw, true );
		if ( ! is_array( $data ) ) {
			return new WP_Error( 'thimbleform_stripe_bad_json', __( 'Unexpected response from Stripe.', 'thimbleform-pro' ) );
		}

		if ( $code < 200 || $code >= 300 ) {
			$message = isset( $data['error']['message'] ) ? (string) $data['error']['message'] : __( 'Stripe request failed.', 'thimbleform-pro' );
			return new WP_Error( 'thimbleform_stripe_api', $message, array( 'status' => $code, 'body' => $data ) );
		}

		return $data;
	}

	/**
	 * @param array<string, mixed> $body Nested params.
	 * @param string               $prefix Prefix for nested keys.
	 * @return array<string, string>
	 */
	private static function build_body( array $body, $prefix = '' ) {
		$out = array();
		foreach ( $body as $key => $value ) {
			$name = '' === $prefix ? (string) $key : $prefix . '[' . $key . ']';
			if ( is_array( $value ) ) {
				$out = array_merge( $out, self::build_body( $value, $name ) );
			} elseif ( is_bool( $value ) ) {
				$out[ $name ] = $value ? 'true' : 'false';
			} elseif ( null !== $value ) {
				$out[ $name ] = (string) $value;
			}
		}
		return $out;
	}

	/**
	 * @param array<string, mixed> $params Intent params.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function create_payment_intent( array $params ) {
		return self::request( 'POST', 'payment_intents', $params );
	}

	/**
	 * @param string $intent_id PaymentIntent id.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function retrieve_payment_intent( $intent_id ) {
		$intent_id = sanitize_text_field( (string) $intent_id );
		if ( '' === $intent_id || 0 !== strpos( $intent_id, 'pi_' ) ) {
			return new WP_Error( 'thimbleform_stripe_bad_intent', __( 'Invalid payment reference.', 'thimbleform-pro' ) );
		}
		return self::request( 'GET', 'payment_intents/' . rawurlencode( $intent_id ) );
	}
}
