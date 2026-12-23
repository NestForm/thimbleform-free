<?php
/**
 * Quiz / survey engine: scoring, results, timer, attempts, partial save, share.
 *
 * @package Thimbleform_Pro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Thimbleform_Pro_Quiz {

	const META_QUIZ  = '_thimbleform_quiz';
	const META_SHARE = '_thimbleform_share_key';
	const TRANSIENT_PREFIX = 'thimbleform_partial_';

	public static function init() {
		if ( ! class_exists( 'Thimbleform_Features' ) || ! Thimbleform_Features::can( Thimbleform_Features::QUIZ_SURVEY ) ) {
			return;
		}

		add_action( 'wp_ajax_thimbleform_partial_save', array( __CLASS__, 'ajax_partial_save' ) );
		add_action( 'wp_ajax_nopriv_thimbleform_partial_save', array( __CLASS__, 'ajax_partial_save' ) );
		add_action( 'wp_ajax_thimbleform_partial_load', array( __CLASS__, 'ajax_partial_load' ) );
		add_action( 'wp_ajax_nopriv_thimbleform_partial_load', array( __CLASS__, 'ajax_partial_load' ) );
		add_action( 'wp_ajax_thimbleform_shared_result', array( __CLASS__, 'ajax_shared_result' ) );
		add_action( 'wp_ajax_nopriv_thimbleform_shared_result', array( __CLASS__, 'ajax_shared_result' ) );

		add_action( 'thimbleform_before_validate', array( __CLASS__, 'before_validate' ), 10, 2 );
		add_filter( 'thimbleform_submit_success_data', array( __CLASS__, 'success_payload' ), 10, 5 );
		add_filter( 'thimbleform_form_html_attrs', array( __CLASS__, 'form_attrs' ), 10, 3 );
		add_action( 'thimbleform_enqueue_front', array( __CLASS__, 'assets' ) );
	}

	public static function assets() {
		$js  = THIMBLEFORM_PRO_PATH . 'assets/front-quiz.js';
		$css = THIMBLEFORM_PRO_PATH . 'assets/front-quiz.css';
		if ( file_exists( $css ) ) {
			wp_enqueue_style(
				'thimbleform-pro-quiz',
				THIMBLEFORM_PRO_URL . 'assets/front-quiz.css',
				array( 'thimbleform-front' ),
				(string) filemtime( $css ) ?: THIMBLEFORM_PRO_VERSION
			);
		}
		if ( file_exists( $js ) ) {
			wp_enqueue_script(
				'thimbleform-pro-quiz',
				THIMBLEFORM_PRO_URL . 'assets/front-quiz.js',
				array( 'thimbleform-front' ),
				(string) filemtime( $js ) ?: THIMBLEFORM_PRO_VERSION,
				true
			);
			wp_localize_script(
				'thimbleform-pro-quiz',
				'thimbleformQuiz',
				array(
					'ajaxUrl' => admin_url( 'admin-ajax.php' ),
					'i18n'    => array(
						'timeUp'       => __( 'Time is up — submitting…', 'thimbleform-pro' ),
						'attemptLimit' => __( 'You have reached the attempt limit for this form.', 'thimbleform-pro' ),
						'shareCopied'  => __( 'Link copied', 'thimbleform-pro' ),
						'yourScore'    => __( 'Your score', 'thimbleform-pro' ),
						'answers'      => __( 'Your answers', 'thimbleform-pro' ),
						'share'        => __( 'Share result', 'thimbleform-pro' ),
						'continue'     => __( 'Continue', 'thimbleform-pro' ),
					),
				)
			);
		}
	}

	/**
	 * @param array<string, string> $attrs   Attrs.
	 * @param int                   $form_id Form ID.
	 * @param array                 $config  Config.
	 * @return array<string, string>
	 */
	public static function form_attrs( $attrs, $form_id, $config ) {
		$settings = isset( $config['settings'] ) && is_array( $config['settings'] ) ? $config['settings'] : array();
		$mode     = isset( $settings['form_mode'] ) ? (string) $settings['form_mode'] : 'form';
		if ( in_array( $mode, array( 'quiz', 'survey' ), true ) ) {
			$attrs['data-thimbleform-mode'] = $mode;
		}
		$timer = isset( $settings['quiz_timer_seconds'] ) ? (int) $settings['quiz_timer_seconds'] : 0;
		if ( $timer > 0 && 'quiz' === $mode ) {
			$attrs['data-thimbleform-timer'] = (string) $timer;
		}
		if ( ! empty( $settings['partial_save'] ) && '1' === (string) $settings['partial_save'] ) {
			$attrs['data-thimbleform-partial'] = '1';
			$attrs['data-thimbleform-form-id'] = (string) (int) $form_id;
		}
		return $attrs;
	}

	/**
	 * @param int   $form_id Form ID.
	 * @param array $config  Config.
	 */
	public static function before_validate( $form_id, $config ) {
		$settings = isset( $config['settings'] ) && is_array( $config['settings'] ) ? $config['settings'] : array();
		$mode     = isset( $settings['form_mode'] ) ? (string) $settings['form_mode'] : 'form';

		$timer = isset( $settings['quiz_timer_seconds'] ) ? (int) $settings['quiz_timer_seconds'] : 0;
		if ( $timer > 0 && 'quiz' === $mode ) {
			$started = isset( $_POST['thimbleform_quiz_started_at'] ) ? (int) $_POST['thimbleform_quiz_started_at'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
			if ( $started > 0 ) {
				$elapsed = time() - $started;
				if ( $elapsed > ( $timer + 15 ) ) {
					wp_send_json_error(
						array(
							'message' => __( 'This quiz session expired.', 'thimbleform-pro' ),
						),
						422
					);
				}
			}
		}

		$max = isset( $settings['quiz_max_attempts'] ) ? (int) $settings['quiz_max_attempts'] : 0;
		if ( $max > 0 && in_array( $mode, array( 'quiz', 'survey' ), true ) ) {
			$count = self::count_attempts( $form_id, $settings );
			if ( $count >= $max ) {
				wp_send_json_error(
					array(
						'message' => __( 'You have reached the attempt limit for this form.', 'thimbleform-pro' ),
						'code'    => 'attempt_limit',
					),
					429
				);
			}
		}
	}

	/**
	 * @param array                $payload  Payload.
	 * @param array<string, mixed> $data     Data.
	 * @param int                  $form_id  Form ID.
	 * @param int                  $entry_id Entry ID.
	 * @param array                $config   Config.
	 * @return array
	 */
	public static function success_payload( $payload, $data, $form_id, $entry_id, $config ) {
		$settings = isset( $config['settings'] ) && is_array( $config['settings'] ) ? $config['settings'] : array();
		$mode     = isset( $settings['form_mode'] ) ? (string) $settings['form_mode'] : 'form';
		$fields   = isset( $config['fields'] ) && is_array( $config['fields'] ) ? $config['fields'] : array();

		if ( ! empty( $settings['partial_save'] ) ) {
			self::clear_partial( (int) $form_id );
		}

		if ( 'quiz' !== $mode && 'survey' !== $mode ) {
			return $payload;
		}

		$result = self::build_result( $fields, $data, $settings, $mode );
		if ( $entry_id > 0 ) {
			update_post_meta( (int) $entry_id, self::META_QUIZ, $result['meta'] );
			if ( ! empty( $settings['share_results'] ) && '1' === (string) $settings['share_results'] ) {
				$key = wp_generate_password( 20, false, false );
				update_post_meta( (int) $entry_id, self::META_SHARE, $key );
				$result['client']['share_url'] = add_query_arg(
					array(
						'action' => 'thimbleform_shared_result',
						'key'    => $key,
					),
					admin_url( 'admin-ajax.php' )
				);
			}
		}

		if ( ! empty( $result['redirect'] ) ) {
			$payload['redirect'] = class_exists( 'Thimbleform_Submit' )
				? Thimbleform_Submit::resolve_redirect_url( (string) $result['redirect'], (int) $form_id, $data, (int) $entry_id )
				: (string) $result['redirect'];
		}
		if ( ! empty( $result['message'] ) ) {
			$payload['message'] = $result['message'];
		}
		$payload['result'] = $result['client'];
		return $payload;
	}

	/**
	 * @param array<int, array<string, mixed>> $fields   Fields.
	 * @param array<string, mixed>             $data     Data.
	 * @param array<string, string>            $settings Settings.
	 * @param string                           $mode     Mode.
	 * @return array{meta:array,client:array,message:string,redirect:string}
	 */
	private static function build_result( array $fields, array $data, array $settings, $mode ) {
		$score = 0.0;
		$max   = 0.0;
		$answers = array();

		foreach ( $fields as $field ) {
			$type = (string) ( $field['type'] ?? '' );
			$name = (string) ( $field['name'] ?? '' );
			if ( $name === '' || ! array_key_exists( $name, $data ) ) {
				continue;
			}
			if ( ! in_array( $type, array( 'radio', 'select', 'checkboxes' ), true ) ) {
				if ( 'quiz' === $mode && in_array( $type, array( 'rating', 'nps', 'scale' ), true ) && is_numeric( $data[ $name ] ) ) {
					$val = (float) $data[ $name ];
					$score += $val;
					$max   += ( 'nps' === $type ) ? 10 : max( $val, 5 );
				}
				continue;
			}
			$choices = Thimbleform_Form_Config::parse_choice_lines( (string) ( $field['options'] ?? '' ) );
			$field_max = 0.0;
			foreach ( $choices as $choice ) {
				$field_max = ( 'checkboxes' === $type )
					? $field_max + max( 0, (float) $choice['score'] )
					: max( $field_max, (float) $choice['score'] );
			}
			$max += $field_max;
			$raw = $data[ $name ];
			$picked = is_array( $raw ) ? $raw : array( $raw );
			$field_score = 0.0;
			$labels = array();
			foreach ( $picked as $val ) {
				$val = (string) $val;
				$labels[] = $val;
				foreach ( $choices as $choice ) {
					if ( $choice['value'] === $val || $choice['label'] === $val ) {
						$field_score += (float) $choice['score'];
						break;
					}
				}
			}
			$score += $field_score;
			$answers[] = array(
				'name'  => $name,
				'label' => (string) ( $field['label'] ?? $name ),
				'value' => is_array( $raw ) ? implode( ', ', array_map( 'strval', $raw ) ) : (string) $raw,
			);
		}

		if ( $max <= 0 ) {
			$max = max( $score, 1 );
		}
		$percent = (int) round( ( $score / $max ) * 100 );
		$band    = self::match_band( (string) ( $settings['quiz_results'] ?? '' ), $score, $percent );

		$title   = $band['title'] !== '' ? $band['title'] : __( 'Results', 'thimbleform-pro' );
		$message = $band['message'] !== '' ? $band['message'] : (string) ( $settings['submit_label'] ?? '' );
		$show_score = ! isset( $settings['quiz_show_score'] ) || '1' === (string) $settings['quiz_show_score'];
		$show_answers = ! empty( $settings['quiz_show_answers'] ) && '1' === (string) $settings['quiz_show_answers'];

		$client = array(
			'mode'         => $mode,
			'score'        => $score,
			'max'          => $max,
			'percent'      => $percent,
			'title'        => $title,
			'message'      => $message,
			'show_score'   => $show_score,
			'show_answers' => $show_answers,
			'answers'      => $show_answers ? $answers : array(),
			'share_url'    => '',
		);

		return array(
			'meta'     => array(
				'score'   => $score,
				'max'     => $max,
				'percent' => $percent,
				'title'   => $title,
			),
			'client'   => $client,
			'message'  => $message !== '' ? $message : (string) ( $client['title'] ?? '' ),
			'redirect' => $band['redirect'],
		);
	}

	/**
	 * @param string $raw     Bands textarea.
	 * @param float  $score   Points.
	 * @param int    $percent Percent.
	 * @return array{title:string,message:string,redirect:string}
	 */
	private static function match_band( $raw, $score, $percent ) {
		$empty = array(
			'title'    => '',
			'message'  => '',
			'redirect' => '',
		);
		$lines = preg_split( '/\r\n|\r|\n/', (string) $raw );
		if ( ! is_array( $lines ) ) {
			return $empty;
		}
		foreach ( $lines as $line ) {
			$line = trim( (string) $line );
			if ( $line === '' || '#' === $line[0] ) {
				continue;
			}
			$parts = array_map( 'trim', explode( '|', $line ) );
			if ( count( $parts ) < 3 ) {
				continue;
			}
			$min = is_numeric( $parts[0] ) ? (float) $parts[0] : 0;
			$max = is_numeric( $parts[1] ) ? (float) $parts[1] : 100;
			// Prefer percent when band max <= 100 and score looks like percent scale.
			$needle = ( $max <= 100 && $min >= 0 ) ? (float) $percent : $score;
			if ( $needle < $min || $needle > $max ) {
				continue;
			}
			return array(
				'title'    => sanitize_text_field( $parts[2] ),
				'message'  => isset( $parts[3] ) ? sanitize_text_field( $parts[3] ) : '',
				'redirect' => isset( $parts[4] )
					? ( class_exists( 'Thimbleform_Security' )
						? Thimbleform_Security::sanitize_redirect_template( $parts[4] )
						: esc_url_raw( $parts[4] ) )
					: '',
			);
		}
		return $empty;
	}

	/**
	 * @param int                   $form_id  Form ID.
	 * @param array<string, string> $settings Settings.
	 * @return int
	 */
	private static function count_attempts( $form_id, array $settings ) {
		$by = isset( $settings['quiz_attempt_by'] ) ? (string) $settings['quiz_attempt_by'] : 'ip';
		if ( 'email' === $by ) {
			$field = isset( $settings['quiz_attempt_field'] ) ? sanitize_key( (string) $settings['quiz_attempt_field'] ) : 'email';
			$email = isset( $_POST[ $field ] ) ? sanitize_email( wp_unslash( (string) $_POST[ $field ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
			if ( $email === '' || ! is_email( $email ) ) {
				return 0;
			}
			$q = new WP_Query(
				array(
					'post_type'      => Thimbleform_Submissions::POST_TYPE,
					'post_status'    => 'publish',
					'posts_per_page' => 50,
					'fields'         => 'ids',
					'meta_query'     => array(
						array(
							'key'   => Thimbleform_Submissions::META_FORM,
							'value' => (int) $form_id,
						),
					),
				)
			);
			$count = 0;
			foreach ( $q->posts as $eid ) {
				$payload = get_post_meta( (int) $eid, Thimbleform_Submissions::META_DATA, true );
				if ( is_array( $payload ) && isset( $payload[ $field ] ) && strcasecmp( (string) $payload[ $field ], $email ) === 0 ) {
					++$count;
				}
			}
			return $count;
		}

		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['REMOTE_ADDR'] ) ) : '';
		if ( $ip === '' ) {
			return 0;
		}
		$q = new WP_Query(
			array(
				'post_type'      => Thimbleform_Submissions::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_query'     => array(
					'relation' => 'AND',
					array(
						'key'   => Thimbleform_Submissions::META_FORM,
						'value' => (int) $form_id,
					),
					array(
						'key'   => Thimbleform_Submissions::META_IP,
						'value' => $ip,
					),
				),
			)
		);
		// Count properly.
		$q2 = new WP_Query(
			array(
				'post_type'      => Thimbleform_Submissions::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => 100,
				'fields'         => 'ids',
				'meta_query'     => array(
					'relation' => 'AND',
					array(
						'key'   => Thimbleform_Submissions::META_FORM,
						'value' => (int) $form_id,
					),
					array(
						'key'   => Thimbleform_Submissions::META_IP,
						'value' => $ip,
					),
				),
			)
		);
		unset( $q );
		return (int) $q2->found_posts;
	}

	public static function ajax_partial_save() {
		$form_id = isset( $_POST['form_id'] ) ? (int) $_POST['form_id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( $form_id <= 0 || ! get_post( $form_id ) ) {
			wp_send_json_error( array( 'message' => 'Invalid form' ), 400 );
		}
		$config = Thimbleform_Form_Config::get( $form_id );
		if ( empty( $config['settings']['partial_save'] ) || '1' !== (string) $config['settings']['partial_save'] ) {
			wp_send_json_error( array( 'message' => 'Disabled' ), 403 );
		}
		$token = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['token'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( $token === '' || strlen( $token ) < 16 ) {
			$token = wp_generate_password( 24, false, false );
		}
		$raw = isset( $_POST['payload'] ) ? wp_unslash( $_POST['payload'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.NonceVerification.Missing
		$data = array();
		if ( is_string( $raw ) && $raw !== '' ) {
			$decoded = json_decode( $raw, true );
			if ( is_array( $decoded ) ) {
				foreach ( $decoded as $k => $v ) {
					$key = sanitize_key( (string) $k );
					if ( $key === '' ) {
						continue;
					}
					if ( is_array( $v ) ) {
						$data[ $key ] = array_map( 'sanitize_text_field', array_map( 'strval', $v ) );
					} else {
						$data[ $key ] = sanitize_text_field( (string) $v );
					}
				}
			}
		}
		$step = isset( $_POST['step'] ) ? max( 1, (int) $_POST['step'] ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$ttl  = isset( $config['settings']['partial_ttl_days'] ) ? max( 1, min( 30, (int) $config['settings']['partial_ttl_days'] ) ) : 7;
		set_transient(
			self::TRANSIENT_PREFIX . $token,
			array(
				'form_id' => $form_id,
				'data'    => $data,
				'step'    => $step,
			),
			$ttl * DAY_IN_SECONDS
		);
		wp_send_json_success( array( 'token' => $token ) );
	}

	public static function ajax_partial_load() {
		$token = isset( $_GET['token'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['token'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $token === '' ) {
			$token = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['token'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		}
		$bag = get_transient( self::TRANSIENT_PREFIX . $token );
		if ( ! is_array( $bag ) ) {
			wp_send_json_error( array( 'message' => 'Not found' ), 404 );
		}
		wp_send_json_success( $bag );
	}

	/**
	 * @param int $form_id Form ID.
	 */
	private static function clear_partial( $form_id ) {
		$token = isset( $_COOKIE[ 'thimbleform_resume_' . (int) $form_id ] ) ? sanitize_text_field( wp_unslash( (string) $_COOKIE[ 'thimbleform_resume_' . (int) $form_id ] ) ) : '';
		if ( $token !== '' ) {
			delete_transient( self::TRANSIENT_PREFIX . $token );
		}
	}

	public static function ajax_shared_result() {
		$key = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $key === '' ) {
			status_header( 404 );
			wp_die( esc_html__( 'Result not found.', 'thimbleform-pro' ) );
		}
		$q = new WP_Query(
			array(
				'post_type'      => Thimbleform_Submissions::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_key'       => self::META_SHARE,
				'meta_value'     => $key,
			)
		);
		if ( empty( $q->posts ) ) {
			status_header( 404 );
			wp_die( esc_html__( 'Result not found.', 'thimbleform-pro' ) );
		}
		$entry_id = (int) $q->posts[0];
		$meta     = get_post_meta( $entry_id, self::META_QUIZ, true );
		if ( ! is_array( $meta ) ) {
			status_header( 404 );
			wp_die( esc_html__( 'Result not found.', 'thimbleform-pro' ) );
		}
		$title   = isset( $meta['title'] ) ? (string) $meta['title'] : __( 'Results', 'thimbleform-pro' );
		$percent = isset( $meta['percent'] ) ? (int) $meta['percent'] : 0;
		$score   = isset( $meta['score'] ) ? $meta['score'] : '';
		$max     = isset( $meta['max'] ) ? $meta['max'] : '';
		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		echo '<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . esc_html( $title ) . '</title>';
		echo '<style>body{margin:0;font-family:system-ui,sans-serif;background:#f5f5f7;color:#01123e}.card{max-width:420px;margin:48px auto;padding:32px;background:#fff;border:1px solid #e8e8ec;border-radius:8px;text-align:center}.pct{font-size:48px;font-weight:700;letter-spacing:-.03em}.sub{color:#64748b;margin-top:8px}</style></head><body>';
		echo '<div class="card"><div class="pct">' . esc_html( (string) $percent ) . '%</div>';
		echo '<h1 style="font-size:1.25rem;margin:16px 0 0">' . esc_html( $title ) . '</h1>';
		if ( $score !== '' && $max !== '' ) {
			echo '<p class="sub">' . esc_html( sprintf( /* translators: 1: score 2: max */ __( 'Score %1$s / %2$s', 'thimbleform-pro' ), $score, $max ) ) . '</p>';
		}
		echo '</div></body></html>';
		exit;
	}
}
