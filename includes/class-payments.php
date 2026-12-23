<?php
/**
 * Pro Payment field (Stripe Payment Element).
 *
 * @package Thimbleform_Pro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Thimbleform_Pro_Payments {

	/** @var bool */
	private static $front_queued = false;

	/** @var bool */
	private static $needs_assets = false;

	/**
	 * Currencies Thimbleform allows in v1 (Stripe-supported ISO).
	 *
	 * @return array<int, string>
	 */
	public static function currencies() {
		$codes = array( 'USD', 'EUR', 'GBP', 'RUB', 'CAD', 'AUD', 'CHF', 'JPY', 'PLN', 'SEK', 'NOK', 'DKK', 'CZK', 'UAH', 'BRL', 'MXN', 'INR', 'SGD', 'HKD', 'NZD' );
		/**
		 * Filter allowed Stripe currency codes for Thimbleform payment fields.
		 *
		 * @param array<int, string> $codes Uppercase ISO codes.
		 */
		return array_values( array_unique( array_map( 'strtoupper', (array) apply_filters( 'thimbleform_stripe_currencies', $codes ) ) ) );
	}

	/**
	 * Zero-decimal Stripe currencies.
	 *
	 * @return array<int, string>
	 */
	public static function zero_decimal_currencies() {
		return array( 'BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA', 'PYG', 'RWF', 'UGX', 'VND', 'VUV', 'XAF', 'XOF', 'XPF' );
	}

	public static function init() {
		if ( ! class_exists( 'Thimbleform_Features' ) || ! Thimbleform_Features::can( Thimbleform_Features::PAYMENTS ) ) {
			return;
		}

		add_filter( 'thimbleform_input_field_types', array( __CLASS__, 'register_types' ) );
		add_filter( 'thimbleform_sanitize_field_row', array( __CLASS__, 'sanitize_row' ), 10, 2 );
		add_filter( 'thimbleform_render_field', array( __CLASS__, 'render_field' ), 10, 4 );
		add_filter( 'thimbleform_pre_validate_field', array( __CLASS__, 'validate_field' ), 10, 5 );
		add_filter( 'thimbleform_format_entry_value', array( __CLASS__, 'format_entry_value' ), 10, 4 );
		add_filter( 'thimbleform_export_cell_value', array( __CLASS__, 'export_cell_value' ), 10, 2 );
		add_action( 'thimbleform_render_form', array( __CLASS__, 'on_render_form' ), 10, 2 );
		add_action( 'thimbleform_enqueue_front', array( __CLASS__, 'enqueue_front' ) );
		add_action( 'wp_ajax_thimbleform_stripe_intent', array( __CLASS__, 'ajax_create_intent' ) );
		add_action( 'wp_ajax_nopriv_thimbleform_stripe_intent', array( __CLASS__, 'ajax_create_intent' ) );
	}

	/**
	 * @param array<string, string> $labels Labels.
	 * @return array<string, string>
	 */
	public static function register_types( $labels ) {
		$labels['payment'] = __( 'Payment', 'thimbleform-pro' );
		return $labels;
	}

	/**
	 * Parse amount + currency from field options textarea.
	 *
	 * @param string $raw Options.
	 * @return array{amount:string,currency:string,amount_minor:int}
	 */
	public static function parse_options( $raw ) {
		$lines    = preg_split( '/\r\n|\r|\n/', (string) $raw );
		$amount   = is_array( $lines ) && isset( $lines[0] ) ? trim( (string) $lines[0] ) : '9.99';
		$currency = is_array( $lines ) && isset( $lines[1] ) ? strtoupper( trim( (string) $lines[1] ) ) : 'USD';
		if ( ! preg_match( '/^\d+(\.\d{1,2})?$/', $amount ) ) {
			$amount = '9.99';
		}
		if ( ! in_array( $currency, self::currencies(), true ) ) {
			$currency = 'USD';
		}
		return array(
			'amount'       => $amount,
			'currency'     => $currency,
			'amount_minor' => self::to_minor_units( $amount, $currency ),
		);
	}

	/**
	 * @param string $amount   Decimal amount.
	 * @param string $currency ISO currency.
	 * @return int
	 */
	public static function to_minor_units( $amount, $currency ) {
		$currency = strtoupper( (string) $currency );
		$amount   = (string) $amount;
		if ( in_array( $currency, self::zero_decimal_currencies(), true ) ) {
			return max( 1, (int) round( (float) $amount ) );
		}
		return max( 1, (int) round( (float) $amount * 100 ) );
	}

	/**
	 * @param string $minor    Minor units.
	 * @param string $currency ISO.
	 * @return string
	 */
	public static function from_minor_units( $minor, $currency ) {
		$currency = strtoupper( (string) $currency );
		$minor    = (int) $minor;
		if ( in_array( $currency, self::zero_decimal_currencies(), true ) ) {
			return (string) $minor;
		}
		return number_format( $minor / 100, 2, '.', '' );
	}

	/**
	 * @param array $out Sanitized.
	 * @param array $row Raw.
	 * @return array
	 */
	public static function sanitize_row( $out, $row ) {
		if ( ! is_array( $out ) || 'payment' !== (string) ( $out['type'] ?? '' ) ) {
			return $out;
		}
		$parsed         = self::parse_options( (string) ( $out['options'] ?? '' ) );
		$out['options'] = $parsed['amount'] . "\n" . $parsed['currency'];
		$out['default'] = '';
		$out['required'] = true;
		return $out;
	}

	/**
	 * @param int   $form_id Form ID.
	 * @param array $config  Config.
	 */
	public static function on_render_form( $form_id, $config ) {
		$settings = isset( $config['settings'] ) && is_array( $config['settings'] ) ? $config['settings'] : array();
		if ( empty( $settings['enable_stripe'] ) || '0' === (string) $settings['enable_stripe'] ) {
			return;
		}
		if ( ! class_exists( 'Thimbleform_Settings' ) || ! Thimbleform_Settings::stripe_ready() ) {
			return;
		}
		$fields = isset( $config['fields'] ) && is_array( $config['fields'] ) ? $config['fields'] : array();
		foreach ( $fields as $field ) {
			if ( is_array( $field ) && 'payment' === (string) ( $field['type'] ?? '' ) ) {
				self::$needs_assets = true;
				return;
			}
		}
	}

	public static function enqueue_front() {
		if ( self::$front_queued || ! self::$needs_assets ) {
			return;
		}
		self::$front_queued = true;

		wp_enqueue_script(
			'stripe-js',
			'https://js.stripe.com/v3/',
			array(),
			THIMBLEFORM_PRO_VERSION,
			true
		);

		$css = THIMBLEFORM_PRO_PATH . 'assets/front-payments.css';
		$js  = THIMBLEFORM_PRO_PATH . 'assets/front-payments.js';
		$ver_css = is_readable( $css ) ? (string) filemtime( $css ) : THIMBLEFORM_PRO_VERSION;
		$ver_js  = is_readable( $js ) ? (string) filemtime( $js ) : THIMBLEFORM_PRO_VERSION;

		wp_enqueue_style(
			'thimbleform-pro-payments',
			THIMBLEFORM_PRO_URL . 'assets/front-payments.css',
			array( 'thimbleform-front' ),
			$ver_css ? $ver_css : THIMBLEFORM_PRO_VERSION
		);
		wp_enqueue_script(
			'thimbleform-pro-payments',
			THIMBLEFORM_PRO_URL . 'assets/front-payments.js',
			array( 'thimbleform-front', 'stripe-js' ),
			$ver_js ? $ver_js : THIMBLEFORM_PRO_VERSION,
			true
		);

		wp_localize_script(
			'thimbleform-pro-payments',
			'thimbleformPayments',
			array(
				'ajaxUrl'         => admin_url( 'admin-ajax.php' ),
				'publishableKey'  => class_exists( 'Thimbleform_Settings' ) ? Thimbleform_Settings::stripe_publishable_key() : '',
				'action'          => 'thimbleform_stripe_intent',
				'i18n'            => array(
					'payFailed'   => __( 'Payment could not be completed. Please try again.', 'thimbleform-pro' ),
					'payRequired' => __( 'Please complete the payment.', 'thimbleform-pro' ),
					'payConfig'   => __( 'Payments are not configured on this site.', 'thimbleform-pro' ),
				),
			)
		);
	}

	/**
	 * @param string|null $html Custom HTML.
	 * @param array       $field Field.
	 * @param string      $uid Form uid.
	 * @param bool        $start_hidden Hidden.
	 * @return string|null
	 */
	public static function render_field( $html, $field, $uid, $start_hidden ) {
		if ( null !== $html || ! is_array( $field ) || 'payment' !== (string) ( $field['type'] ?? '' ) ) {
			return $html;
		}

		$form_id = 0;
		if ( preg_match( '/^thimbleform-(\d+)/', (string) $uid, $m ) ) {
			$form_id = (int) $m[1];
		}

		$name    = (string) $field['name'];
		$id      = $uid . '-' . $name;
		$width   = ( isset( $field['width'] ) && 'half' === $field['width'] ) ? 'half' : 'full';
		$label   = (string) $field['label'];
		$desc    = (string) ( $field['description'] ?? '' );
		$step    = isset( $field['step'] ) ? max( 1, (int) $field['step'] ) : 1;
		$extra   = sanitize_html_class( (string) ( $field['css_class'] ?? '' ) );
		$parsed  = self::parse_options( (string) ( $field['options'] ?? '' ) );
		$ready   = class_exists( 'Thimbleform_Settings' ) && Thimbleform_Settings::stripe_ready();
		$form_ok = self::form_stripe_enabled( $form_id );

		$classes = array(
			'field',
			'thimbleform__field',
			'thimbleform__field--payment',
			'thimbleform__field--' . $width,
			'thimbleform__field--required',
			'thimbleform-payment',
		);
		if ( $extra !== '' ) {
			$classes[] = $extra;
		}

		ob_start();
		echo '<div class="' . esc_attr( implode( ' ', $classes ) ) . '" data-field-name="' . esc_attr( $name ) . '" data-field-type="payment" data-field-step="' . esc_attr( (string) $step ) . '"' . ( $start_hidden ? ' hidden' : '' ) . ' data-thimbleform-payment';
		echo ' data-form-id="' . esc_attr( (string) $form_id ) . '"';
		echo ' data-field-id="' . esc_attr( $name ) . '"';
		echo ' data-amount="' . esc_attr( $parsed['amount'] ) . '"';
		echo ' data-currency="' . esc_attr( $parsed['currency'] ) . '"';
		echo ' data-amount-minor="' . esc_attr( (string) $parsed['amount_minor'] ) . '"';
		echo '>';

		echo '<label class="thimbleform__label" for="' . esc_attr( $id ) . '">' . esc_html( $label ) . ' <span class="thimbleform__req" aria-hidden="true">*</span></label>';
		if ( $desc !== '' ) {
			echo '<p class="thimbleform__help">' . esc_html( $desc ) . '</p>';
		}

		echo '<p class="thimbleform-payment__summary">';
		echo esc_html(
			sprintf(
				/* translators: 1: amount, 2: currency */
				__( 'Amount due: %1$s %2$s', 'thimbleform-pro' ),
				$parsed['amount'],
				$parsed['currency']
			)
		);
		echo '</p>';

		if ( $ready && $form_ok ) {
			echo '<div class="thimbleform-payment__mount" data-thimbleform-payment-mount></div>';
			printf(
				'<input type="hidden" class="thimbleform__input thimbleform-payment__intent" name="%1$s" id="%2$s" value="" data-thimbleform-payment-intent autocomplete="off" />',
				esc_attr( $name ),
				esc_attr( $id )
			);
			echo '<input type="hidden" name="' . esc_attr( $name ) . '__nonce" value="' . esc_attr( wp_create_nonce( 'thimbleform_stripe_intent_' . $form_id . '_' . $name ) ) . '" data-thimbleform-payment-nonce />';
		} else {
			echo '<p class="thimbleform-payment__unavailable">' . esc_html__( 'Card payments are unavailable. The site administrator needs to configure Stripe.', 'thimbleform-pro' ) . '</p>';
			printf(
				'<input type="hidden" class="thimbleform__input" name="%1$s" id="%2$s" value="" />',
				esc_attr( $name ),
				esc_attr( $id )
			);
		}

		echo '<p class="thimbleform__error" data-thimbleform-error id="' . esc_attr( $id ) . '-error" hidden></p>';
		echo '</div>';

		return (string) ob_get_clean();
	}

	/**
	 * @param int $form_id Form ID.
	 * @return bool
	 */
	private static function form_stripe_enabled( $form_id ) {
		$form_id = (int) $form_id;
		if ( $form_id <= 0 || ! class_exists( 'Thimbleform_Form_Config' ) ) {
			return false;
		}
		$settings = Thimbleform_Form_Config::get_settings( $form_id );
		return ! empty( $settings['enable_stripe'] ) && '0' !== (string) $settings['enable_stripe'];
	}

	/**
	 * AJAX: create PaymentIntent for a payment field.
	 */
	public static function ajax_create_intent() {
		$form_id   = isset( $_POST['form_id'] ) ? absint( wp_unslash( $_POST['form_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$field_id  = isset( $_POST['field_id'] ) ? sanitize_key( wp_unslash( $_POST['field_id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$nonce     = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing

		if ( $form_id <= 0 || '' === $field_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid payment request.', 'thimbleform-pro' ) ), 400 );
		}

		if ( ! wp_verify_nonce( $nonce, 'thimbleform_stripe_intent_' . $form_id . '_' . $field_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'thimbleform-pro' ) ), 403 );
		}

		if ( ! class_exists( 'Thimbleform_Settings' ) || ! Thimbleform_Settings::stripe_ready() ) {
			wp_send_json_error( array( 'message' => __( 'Stripe is not configured.', 'thimbleform-pro' ) ), 400 );
		}

		if ( ! self::form_stripe_enabled( $form_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Stripe is disabled for this form.', 'thimbleform-pro' ) ), 400 );
		}

		$ip = '';
		if ( class_exists( 'Thimbleform_Security' ) && method_exists( 'Thimbleform_Security', 'client_ip' ) ) {
			$ip = (string) Thimbleform_Security::client_ip();
		} elseif ( ! empty( $_SERVER['REMOTE_ADDR'] ) ) {
			$ip = sanitize_text_field( wp_unslash( (string) $_SERVER['REMOTE_ADDR'] ) );
		}
		$throttle_key = 'thimbleform_stripe_intent_' . md5( $ip . '|' . $form_id );
		$hits         = (int) get_transient( $throttle_key );
		if ( $hits >= 20 ) {
			wp_send_json_error( array( 'message' => __( 'Too many payment attempts. Please wait and try again.', 'thimbleform-pro' ) ), 429 );
		}
		set_transient( $throttle_key, $hits + 1, 10 * MINUTE_IN_SECONDS );

		$field = self::find_payment_field( $form_id, $field_id );
		if ( ! $field ) {
			wp_send_json_error( array( 'message' => __( 'Payment field not found.', 'thimbleform-pro' ) ), 404 );
		}

		$parsed = self::parse_options( (string) ( $field['options'] ?? '' ) );
		$desc   = trim( (string) ( $field['label'] ?? '' ) );
		if ( '' === $desc ) {
			$desc = sprintf(
				/* translators: %d: form ID */
				__( 'Thimbleform payment (form %d)', 'thimbleform-pro' ),
				$form_id
			);
		}

		$intent = Thimbleform_Pro_Stripe_Api::create_payment_intent(
			array(
				'amount'               => $parsed['amount_minor'],
				'currency'             => strtolower( $parsed['currency'] ),
				'automatic_payment_methods' => array(
					'enabled' => true,
				),
				'description'          => $desc,
				'metadata'             => array(
					'thimbleform_form_id'  => (string) $form_id,
					'thimbleform_field_id' => $field_id,
					'thimbleform_site'     => home_url( '/' ),
				),
			)
		);

		if ( is_wp_error( $intent ) ) {
			wp_send_json_error( array( 'message' => $intent->get_error_message() ), 502 );
		}

		$client_secret = isset( $intent['client_secret'] ) ? (string) $intent['client_secret'] : '';
		$intent_id     = isset( $intent['id'] ) ? (string) $intent['id'] : '';
		if ( '' === $client_secret || '' === $intent_id ) {
			wp_send_json_error( array( 'message' => __( 'Could not start payment.', 'thimbleform-pro' ) ), 502 );
		}

		wp_send_json_success(
			array(
				'clientSecret' => $client_secret,
				'intentId'     => $intent_id,
			)
		);
	}

	/**
	 * @param int    $form_id  Form ID.
	 * @param string $field_id Field name.
	 * @return array<string, mixed>|null
	 */
	private static function find_payment_field( $form_id, $field_id ) {
		if ( ! class_exists( 'Thimbleform_Form_Config' ) ) {
			return null;
		}
		$fields = Thimbleform_Form_Config::get_fields( (int) $form_id );
		foreach ( (array) $fields as $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}
			if ( 'payment' === (string) ( $field['type'] ?? '' ) && $field_id === sanitize_key( (string) ( $field['name'] ?? '' ) ) ) {
				return $field;
			}
		}
		return null;
	}

	/**
	 * @param array|null            $result   Prior.
	 * @param array<string, mixed>  $field    Field.
	 * @param mixed                 $raw      Raw POST.
	 * @param array<string, string> $messages Messages.
	 * @param bool                  $required Required.
	 * @return array|null
	 */
	public static function validate_field( $result, $field, $raw, $messages, $required ) {
		if ( ! is_array( $field ) || 'payment' !== (string) ( $field['type'] ?? '' ) ) {
			return $result;
		}

		$required_msg = isset( $messages['required'] ) ? (string) $messages['required'] : __( 'This field is required.', 'thimbleform-pro' );
		$invalid_msg  = __( 'Payment could not be verified.', 'thimbleform-pro' );

		$intent_id = is_string( $raw ) ? trim( $raw ) : '';
		if ( '' === $intent_id ) {
			return array( 'handled' => true, 'error' => $required_msg );
		}

		if ( ! class_exists( 'Thimbleform_Settings' ) || ! Thimbleform_Settings::stripe_ready() ) {
			return array( 'handled' => true, 'error' => __( 'Payments are not configured.', 'thimbleform-pro' ) );
		}

		$parsed = self::parse_options( (string) ( $field['options'] ?? '' ) );
		$intent = Thimbleform_Pro_Stripe_Api::retrieve_payment_intent( $intent_id );
		if ( is_wp_error( $intent ) ) {
			return array( 'handled' => true, 'error' => $invalid_msg );
		}

		$status   = isset( $intent['status'] ) ? (string) $intent['status'] : '';
		$amount   = isset( $intent['amount'] ) ? (int) $intent['amount'] : 0;
		$currency = isset( $intent['currency'] ) ? strtoupper( (string) $intent['currency'] ) : '';

		if ( 'succeeded' !== $status ) {
			return array( 'handled' => true, 'error' => $invalid_msg );
		}
		if ( $amount !== (int) $parsed['amount_minor'] || $currency !== $parsed['currency'] ) {
			return array( 'handled' => true, 'error' => $invalid_msg );
		}

		$meta_form  = isset( $intent['metadata']['thimbleform_form_id'] ) ? (string) $intent['metadata']['thimbleform_form_id'] : '';
		$meta_field = isset( $intent['metadata']['thimbleform_field_id'] ) ? (string) $intent['metadata']['thimbleform_field_id'] : '';
		$field_name = sanitize_key( (string) ( $field['name'] ?? '' ) );
		if ( '' !== $meta_field && $meta_field !== $field_name ) {
			return array( 'handled' => true, 'error' => $invalid_msg );
		}

		$value = array(
			'intent_id' => (string) ( $intent['id'] ?? $intent_id ),
			'amount'    => self::from_minor_units( $amount, $currency ),
			'currency'  => $currency,
			'status'    => $status,
			'mode'      => class_exists( 'Thimbleform_Settings' ) ? Thimbleform_Settings::stripe_mode() : 'test',
		);

		return array( 'handled' => true, 'value' => $value );
	}

	/**
	 * @param string|null $custom   Prior custom HTML/text.
	 * @param mixed       $value    Stored value.
	 * @param bool        $truncate Truncate.
	 * @param string      $type     Field type.
	 * @return string|null
	 */
	public static function format_entry_value( $custom, $value, $truncate, $type ) {
		if ( null !== $custom ) {
			return $custom;
		}
		$is_payment = 'payment' === (string) $type
			|| ( is_array( $value ) && isset( $value['intent_id'], $value['amount'], $value['currency'] ) );
		if ( ! $is_payment ) {
			return null;
		}
		$formatted = self::format_payment_value( $value );
		if ( $truncate && strlen( $formatted ) > 80 ) {
			return substr( $formatted, 0, 77 ) . '…';
		}
		return $formatted;
	}

	/**
	 * @param string|null $custom Prior.
	 * @param mixed       $value  Stored.
	 * @return string|null
	 */
	public static function export_cell_value( $custom, $value ) {
		if ( null !== $custom ) {
			return $custom;
		}
		if ( is_array( $value ) && isset( $value['intent_id'], $value['amount'], $value['currency'] ) ) {
			return self::format_payment_value( $value );
		}
		return null;
	}

	/**
	 * @param mixed $value Stored payment.
	 * @return string
	 */
	private static function format_payment_value( $value ) {
		if ( ! is_array( $value ) ) {
			return is_scalar( $value ) ? (string) $value : '';
		}
		$amount    = isset( $value['amount'] ) ? (string) $value['amount'] : '';
		$currency  = isset( $value['currency'] ) ? (string) $value['currency'] : '';
		$intent_id = isset( $value['intent_id'] ) ? (string) $value['intent_id'] : '';
		$status    = isset( $value['status'] ) ? (string) $value['status'] : '';
		$mode      = isset( $value['mode'] ) ? (string) $value['mode'] : '';
		if ( '' === $amount && '' === $intent_id ) {
			return '';
		}
		if ( '' === $amount ) {
			return $intent_id;
		}
		$line = sprintf(
			/* translators: 1: amount, 2: currency */
			__( 'Paid %1$s %2$s', 'thimbleform-pro' ),
			$amount,
			$currency
		);
		if ( 'test' === $mode ) {
			$line .= ' · ' . __( 'test', 'thimbleform-pro' );
		}
		if ( '' !== $status && 'succeeded' !== $status ) {
			$line .= ' · ' . $status;
		}
		if ( '' !== $intent_id ) {
			$line .= ' (' . $intent_id . ')';
		}
		return $line;
	}
}
