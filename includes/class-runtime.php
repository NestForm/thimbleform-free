<?php
/**
 * Thimbleform Pro runtime: multi-step, repeaters, calculated fields, branch rules.
 *
 * @package Thimbleform_Pro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Thimbleform_Pro_Runtime {

	public static function init() {
		add_filter( 'thimbleform_render_field', array( __CLASS__, 'render_field' ), 5, 4 );
		add_filter( 'thimbleform_pre_validate_field', array( __CLASS__, 'validate_field' ), 5, 5 );
		add_filter( 'thimbleform_apply_calculated_fields', array( __CLASS__, 'apply_calculated_fields' ), 10, 2 );
		add_filter( 'thimbleform_parse_branch_rules', array( __CLASS__, 'parse_branch_rules' ), 10, 2 );
		add_filter( 'thimbleform_resolve_active_steps', array( __CLASS__, 'resolve_active_steps' ), 10, 4 );
		add_filter( 'thimbleform_form_class', array( __CLASS__, 'form_class' ), 10, 3 );
		add_filter( 'thimbleform_form_html_attrs', array( __CLASS__, 'form_step_attrs' ), 10, 3 );
		add_filter( 'thimbleform_form_hidden_inputs', array( __CLASS__, 'form_hidden_inputs' ), 10, 4 );
		add_filter( 'thimbleform_form_progress_html', array( __CLASS__, 'form_progress_html' ), 10, 4 );
		add_filter( 'thimbleform_form_fields_html', array( __CLASS__, 'form_fields_html' ), 10, 4 );
		add_filter( 'thimbleform_form_actions_html', array( __CLASS__, 'form_actions_html' ), 10, 3 );
		add_filter( 'thimbleform_captcha_starts_hidden', array( __CLASS__, 'captcha_starts_hidden' ), 10, 3 );
		add_filter( 'thimbleform_form_quiz_inputs', array( __CLASS__, 'quiz_inputs' ), 10, 3 );
		add_filter( 'thimbleform_settings_from_request', array( __CLASS__, 'settings_from_request' ), 10, 3 );
		add_action( 'thimbleform_render_steps_editor', array( __CLASS__, 'render_steps_editor' ), 10, 2 );
		add_action( 'thimbleform_enqueue_front', array( __CLASS__, 'enqueue_front' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin' ), 20 );
	}

	/**
	 * @param string|null          $html         Existing HTML.
	 * @param array<string, mixed> $field        Field.
	 * @param string               $uid          Form uid.
	 * @param bool                 $start_hidden Hidden.
	 * @return string|null
	 */
	public static function render_field( $html, $field, $uid, $start_hidden ) {
		if ( null !== $html || ! is_array( $field ) ) {
			return $html;
		}
		$type = (string) ( $field['type'] ?? '' );
		if ( 'calculated' === $type ) {
			if ( ! class_exists( 'Thimbleform_Features' ) || ! Thimbleform_Features::can( Thimbleform_Features::CALCULATED_FIELDS ) ) {
				return '';
			}
			return self::render_calculated_field( $field, $uid, (bool) $start_hidden );
		}
		if ( 'repeater' === $type ) {
			if ( ! class_exists( 'Thimbleform_Features' ) || ! Thimbleform_Features::can( Thimbleform_Features::REPEATERS ) ) {
				return '';
			}
			return self::render_repeater_field( $field, $uid, (bool) $start_hidden );
		}
		return $html;
	}

	/**
	 * @param array|null            $result   Result.
	 * @param array<string, mixed>  $field    Field.
	 * @param mixed                 $raw      Raw POST.
	 * @param array<string, string> $messages Messages.
	 * @param bool                  $required Required.
	 * @return array|null
	 */
	public static function validate_field( $result, $field, $raw, $messages, $required ) {
		unset( $required );
		if ( null !== $result || ! is_array( $field ) ) {
			return $result;
		}
		if ( 'repeater' !== (string) ( $field['type'] ?? '' ) ) {
			return $result;
		}
		if ( ! class_exists( 'Thimbleform_Features' ) || ! Thimbleform_Features::can( Thimbleform_Features::REPEATERS ) ) {
			return array( 'handled' => true, 'value' => array() );
		}
		$rows = self::validate_repeater_inner( $field, $raw, $messages );
		if ( is_wp_error( $rows ) ) {
			return array( 'handled' => true, 'error' => $rows->get_error_message() );
		}
		return array( 'handled' => true, 'value' => $rows );
	}

	/**
	 * @param array<string, mixed>             $data   Data.
	 * @param array<int, array<string, mixed>> $fields Fields.
	 * @return array<string, mixed>
	 */
	public static function apply_calculated_fields( $data, $fields ) {
		if ( ! is_array( $data ) || ! is_array( $fields ) ) {
			return is_array( $data ) ? $data : array();
		}
		if ( ! class_exists( 'Thimbleform_Features' ) || ! Thimbleform_Features::can( Thimbleform_Features::CALCULATED_FIELDS ) ) {
			return $data;
		}
		if ( ! class_exists( 'Thimbleform_Formula' ) ) {
			return $data;
		}
		for ( $pass = 0; $pass < 2; $pass++ ) {
			foreach ( $fields as $field ) {
				if ( ! is_array( $field ) || 'calculated' !== ( $field['type'] ?? '' ) ) {
					continue;
				}
				$name = (string) ( $field['name'] ?? '' );
				if ( '' === $name ) {
					continue;
				}
				$data[ $name ] = Thimbleform_Formula::evaluate( (string) ( $field['options'] ?? '' ), $data );
			}
		}
		return $data;
	}

	/**
	 * @param array<int, array<string, mixed>> $rules Ignored default.
	 * @param string                           $raw   Raw rules.
	 * @return array<int, array<string, mixed>>
	 */
	public static function parse_branch_rules( $rules, $raw ) {
		unset( $rules );
		if ( ! class_exists( 'Thimbleform_Features' ) || ! Thimbleform_Features::can( Thimbleform_Features::MULTI_STEP ) ) {
			return array();
		}
		return self::parse_branch_rules_inner( $raw );
	}

	/**
	 * @param array<int, int>                  $steps    Default.
	 * @param array<int, array<string, mixed>> $fields   Fields.
	 * @param array<string, string>            $settings Settings.
	 * @param array<string, mixed>             $raw_map  Values.
	 * @return array<int, int>
	 */
	public static function resolve_active_steps( $steps, $fields, $settings, $raw_map ) {
		unset( $steps );
		if ( ! class_exists( 'Thimbleform_Features' ) || ! Thimbleform_Features::can( Thimbleform_Features::MULTI_STEP ) ) {
			return array();
		}
		return self::resolve_active_steps_inner( $fields, $settings, $raw_map );
	}

	/**
	 * @param array<string, string>            $settings Settings.
	 * @param array<int, array<string, mixed>> $fields   Fields.
	 * @return bool
	 */
	private static function steps_active( $settings, $fields ) {
		if ( ! class_exists( 'Thimbleform_Features' ) || ! Thimbleform_Features::can( Thimbleform_Features::MULTI_STEP ) ) {
			return false;
		}
		if ( '1' !== (string) ( $settings['enable_steps'] ?? '0' ) ) {
			return false;
		}
		if ( ! class_exists( 'Thimbleform_Form_Config' ) ) {
			return false;
		}
		return count( Thimbleform_Form_Config::collect_steps( $fields ) ) > 1;
	}

	/**
	 * @param string                           $class    Class.
	 * @param array<string, string>            $settings Settings.
	 * @param array<int, array<string, mixed>> $fields   Fields.
	 * @return string
	 */
	public static function form_class( $class, $settings, $fields ) {
		if ( self::steps_active( $settings, $fields ) ) {
			$class .= ' thimbleform--steps';
		}
		return $class;
	}

	/**
	 * @param array<string, string>            $attrs    Attrs.
	 * @param int                              $form_id  Form ID.
	 * @param array<string, mixed>             $context  Context.
	 * @return array<string, string>
	 */
	public static function form_step_attrs( $attrs, $form_id, $context ) {
		unset( $form_id );
		$settings = isset( $context['settings'] ) && is_array( $context['settings'] ) ? $context['settings'] : array();
		$fields   = isset( $context['fields'] ) && is_array( $context['fields'] ) ? $context['fields'] : array();
		if ( ! self::steps_active( $settings, $fields ) ) {
			return $attrs;
		}
		$steps = Thimbleform_Form_Config::collect_steps( $fields );
		$attrs['data-thimbleform-steps'] = '1';
		$attrs['data-steps']           = wp_json_encode( array_values( $steps ) );
		$attrs['data-step-index']      = '0';
		$attrs['data-branch-rules']    = wp_json_encode( Thimbleform_Form_Config::parse_branch_rules( (string) ( $settings['branch_rules'] ?? '' ) ) );
		return $attrs;
	}

	/**
	 * @param string                           $html     HTML.
	 * @param int                              $form_id  Form ID.
	 * @param array<string, string>            $settings Settings.
	 * @param array<int, array<string, mixed>> $fields   Fields.
	 * @return string
	 */
	public static function form_hidden_inputs( $html, $form_id, $settings, $fields ) {
		unset( $form_id );
		if ( ! self::steps_active( $settings, $fields ) && '1' !== (string) ( $settings['enable_steps'] ?? '0' ) ) {
			return $html;
		}
		if ( ! class_exists( 'Thimbleform_Features' ) || ! Thimbleform_Features::can( Thimbleform_Features::MULTI_STEP ) ) {
			return $html;
		}
		if ( '1' !== (string) ( $settings['enable_steps'] ?? '0' ) ) {
			return $html;
		}
		return $html . '<input type="hidden" name="thimbleform_visited_steps" value="1" data-thimbleform-visited-steps />';
	}

	/**
	 * @param string                           $html     HTML.
	 * @param int                              $form_id  Form ID.
	 * @param array<string, string>            $settings Settings.
	 * @param array<int, array<string, mixed>> $fields   Fields.
	 * @return string
	 */
	public static function form_progress_html( $html, $form_id, $settings, $fields ) {
		unset( $form_id );
		if ( ! self::steps_active( $settings, $fields ) ) {
			return $html;
		}
		$steps  = Thimbleform_Form_Config::collect_steps( $fields );
		$labels = Thimbleform_Form_Config::parse_step_labels( (string) ( $settings['step_labels'] ?? '' ) );
		$count  = count( $steps );
		$out    = '<div class="thimbleform__progress" data-thimbleform-progress role="navigation" aria-label="' . esc_attr__( 'Form steps', 'thimbleform-pro' ) . '">';
		$out   .= '<div class="thimbleform__progress-bar" aria-hidden="true"><span class="thimbleform__progress-fill" data-thimbleform-progress-fill style="width:' . esc_attr( (string) ( 100 / max( 1, $count ) ) ) . '%"></span></div>';
		$out   .= '<ol class="thimbleform__progress-steps">';
		foreach ( $steps as $i => $step_num ) {
			$label = isset( $labels[ $i + 1 ] ) ? $labels[ $i + 1 ] : sprintf(
				/* translators: %d: step number */
				__( 'Step %d', 'thimbleform-pro' ),
				$i + 1
			);
			$out .= '<li class="thimbleform__progress-step' . ( 0 === $i ? ' is-active' : '' ) . '" data-thimbleform-progress-step data-step="' . esc_attr( (string) $step_num ) . '">';
			$out .= '<span class="thimbleform__progress-index">' . esc_html( (string) ( $i + 1 ) ) . '</span>';
			$out .= '<span class="thimbleform__progress-label">' . esc_html( $label ) . '</span></li>';
		}
		$out .= '</ol></div>';
		return $out;
	}

	/**
	 * @param string|null                      $html     HTML.
	 * @param array<int, array<string, mixed>> $fields   Fields.
	 * @param string                           $uid      Form uid.
	 * @param array<string, string>            $settings Settings.
	 * @return string|null
	 */
	public static function form_fields_html( $html, $fields, $uid, $settings ) {
		if ( null !== $html || ! self::steps_active( $settings, $fields ) || ! class_exists( 'Thimbleform_Renderer' ) ) {
			return $html;
		}
		$steps  = Thimbleform_Form_Config::collect_steps( $fields );
		$labels = Thimbleform_Form_Config::parse_step_labels( (string) ( $settings['step_labels'] ?? '' ) );
		$out    = '';
		foreach ( $steps as $i => $step_num ) {
			$label = isset( $labels[ $i + 1 ] ) ? $labels[ $i + 1 ] : sprintf(
				/* translators: %d: step number */
				__( 'Step %d', 'thimbleform-pro' ),
				$i + 1
			);
			$out .= '<div class="thimbleform__step' . ( 0 === $i ? ' is-active' : '' ) . '" data-thimbleform-step-panel data-step="' . esc_attr( (string) $step_num ) . '"' . ( 0 === $i ? '' : ' hidden' ) . '>';
			$out .= '<p class="thimbleform__step-title">' . esc_html( $label ) . '</p><div class="thimbleform__step-fields">';
			foreach ( $fields as $field ) {
				$field_step = isset( $field['step'] ) ? (int) $field['step'] : 1;
				if ( $field_step !== (int) $step_num ) {
					continue;
				}
				$out .= Thimbleform_Renderer::render_field( $field, $uid, false );
			}
			$out .= '</div></div>';
		}
		return $out;
	}

	/**
	 * @param string|null                      $html     HTML.
	 * @param array<string, string>            $settings Settings.
	 * @param array<int, array<string, mixed>> $fields   Fields.
	 * @return string|null
	 */
	public static function form_actions_html( $html, $settings, $fields ) {
		if ( null !== $html || ! self::steps_active( $settings, $fields ) ) {
			return $html;
		}
		$prev = (string) ( $settings['prev_label'] ?? '' );
		$next = (string) ( $settings['next_label'] ?? '' );
		if ( '' === $prev ) {
			$prev = __( 'Back', 'thimbleform-pro' );
		}
		if ( '' === $next ) {
			$next = __( 'Continue', 'thimbleform-pro' );
		}
		$submit = (string) ( $settings['submit_label'] ?? '' );
		return '<button type="button" class="button button--outline thimbleform__prev" data-thimbleform-prev hidden>' . esc_html( $prev ) . '</button>'
			. '<button type="button" class="button button--primary thimbleform__next" data-thimbleform-next>' . esc_html( $next ) . '</button>'
			. '<button type="submit" class="button button--primary thimbleform__submit" data-thimbleform-submit hidden><span class="thimbleform__submit-spinner" aria-hidden="true"></span><span class="thimbleform__submit-label">' . esc_html( $submit ) . '</span></button>';
	}

	/**
	 * @param bool                             $hidden   Hidden.
	 * @param array<string, string>            $settings Settings.
	 * @param array<int, array<string, mixed>> $fields   Fields.
	 * @return bool
	 */
	public static function captcha_starts_hidden( $hidden, $settings, $fields ) {
		return $hidden || self::steps_active( $settings, $fields );
	}

	/**
	 * @param string                $html     HTML.
	 * @param int                   $form_id  Form ID.
	 * @param array<string, string> $settings Settings.
	 * @return string
	 */
	public static function quiz_inputs( $html, $form_id, $settings ) {
		unset( $form_id );
		if ( ! class_exists( 'Thimbleform_Features' ) || ! Thimbleform_Features::can( Thimbleform_Features::QUIZ_SURVEY ) ) {
			return $html;
		}
		if ( empty( $settings['quiz_timer_seconds'] ) || (int) $settings['quiz_timer_seconds'] <= 0 ) {
			return $html;
		}
		return $html . '<input type="hidden" name="thimbleform_quiz_started_at" value="' . esc_attr( (string) time() ) . '" data-thimbleform-quiz-started />';
	}

	/**
	 * @param array<string, string> $settings Settings.
	 * @param array<string, mixed>  $config   Request config.
	 * @param int                   $form_id  Form ID.
	 * @return array<string, string>
	 */
	public static function settings_from_request( $settings, $config, $form_id ) {
		unset( $form_id );
		if ( ! class_exists( 'Thimbleform_Features' ) || ! Thimbleform_Features::can( Thimbleform_Features::MULTI_STEP ) ) {
			return $settings;
		}
		$raw = isset( $config['settings'] ) && is_array( $config['settings'] ) ? $config['settings'] : array();
		if ( ! array_key_exists( 'enable_steps', $raw ) ) {
			return $settings;
		}
		$settings['enable_steps'] = ! empty( $raw['enable_steps'] ) ? '1' : '0';
		if ( isset( $raw['step_labels'] ) ) {
			$settings['step_labels'] = sanitize_textarea_field( (string) $raw['step_labels'] );
		}
		if ( isset( $raw['next_label'] ) ) {
			$settings['next_label'] = sanitize_text_field( (string) $raw['next_label'] );
		}
		if ( isset( $raw['prev_label'] ) ) {
			$settings['prev_label'] = sanitize_text_field( (string) $raw['prev_label'] );
		}
		if ( isset( $raw['branch_rules'] ) ) {
			$settings['branch_rules'] = sanitize_textarea_field( (string) $raw['branch_rules'] );
		}
		return $settings;
	}

	/**
	 * @param int                   $form_id  Form ID.
	 * @param array<string, string> $settings Settings.
	 */
	public static function render_steps_editor( $form_id, $settings ) {
		unset( $form_id );
		if ( ! class_exists( 'Thimbleform_Features' ) || ! Thimbleform_Features::can( Thimbleform_Features::MULTI_STEP ) ) {
			return;
		}
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}
		$steps_enabled = ( '1' === (string) ( $settings['enable_steps'] ?? '0' ) );
		?>
		<div class="thimbleform-admin__surface thimbleform-steps-setup<?php echo $steps_enabled ? ' is-on' : ''; ?>" data-thimbleform-steps-setup data-thimbleform-can-multi-step="1">
			<div class="thimbleform-steps-setup__bar">
				<label
					class="thimbleform-steps-setup__toggle<?php echo $steps_enabled ? ' is-on' : ''; ?>"
					title="<?php esc_attr_e( 'Split into wizard steps.', 'thimbleform-pro' ); ?>"
				>
					<input type="hidden" name="thimbleform[settings][enable_steps]" value="0" />
					<input type="checkbox" name="thimbleform[settings][enable_steps]" value="1" <?php checked( $steps_enabled ); ?> data-thimbleform-enable-steps />
					<span class="thimbleform-switch" aria-hidden="true"></span>
					<span class="thimbleform-steps-setup__toggle-copy">
						<span class="thimbleform-steps-setup__toggle-title"><?php esc_html_e( 'Multi-step form', 'thimbleform-pro' ); ?></span>
						<span class="thimbleform-steps-setup__toggle-desc"><?php esc_html_e( 'Split into wizard steps.', 'thimbleform-pro' ); ?></span>
					</span>
				</label>

				<div class="thimbleform-steps-setup__tools" data-thimbleform-steps-extra <?php echo $steps_enabled ? '' : 'hidden'; ?>>
					<label class="thimbleform-steps-setup__tool">
						<span class="thimbleform-admin__label"><?php esc_html_e( 'Next', 'thimbleform-pro' ); ?></span>
						<input type="text" class="thimbleform-admin__input thimbleform-steps-setup__input" name="thimbleform[settings][next_label]" value="<?php echo esc_attr( (string) ( $settings['next_label'] ?? '' ) ); ?>" placeholder="<?php esc_attr_e( 'Next', 'thimbleform-pro' ); ?>" />
					</label>
					<label class="thimbleform-steps-setup__tool">
						<span class="thimbleform-admin__label"><?php esc_html_e( 'Back', 'thimbleform-pro' ); ?></span>
						<input type="text" class="thimbleform-admin__input thimbleform-steps-setup__input" name="thimbleform[settings][prev_label]" value="<?php echo esc_attr( (string) ( $settings['prev_label'] ?? '' ) ); ?>" placeholder="<?php esc_attr_e( 'Back', 'thimbleform-pro' ); ?>" />
					</label>
					<button type="button" class="thimbleform-admin__chip thimbleform-steps-setup__add-step" data-thimbleform-add-step>
						<?php
						if ( function_exists( 'thimbleform_admin_icon' ) ) {
							thimbleform_admin_icon( 'plus' );
						}
						?>
						<?php esc_html_e( 'Add step', 'thimbleform-pro' ); ?>
					</button>
				</div>
			</div>

			<details class="thimbleform-steps-setup__branch" data-thimbleform-steps-branch <?php echo $steps_enabled ? '' : 'hidden'; ?>>
				<summary class="thimbleform-steps-setup__branch-summary">
					<span class="thimbleform-steps-setup__branch-title"><?php esc_html_e( 'Branch rules', 'thimbleform-pro' ); ?></span>
					<span class="thimbleform-steps-setup__branch-hint"><?php esc_html_e( 'Jump to another step when a field matches.', 'thimbleform-pro' ); ?></span>
				</summary>
				<textarea class="thimbleform-admin__input thimbleform-admin__textarea" rows="3" name="thimbleform[settings][branch_rules]" data-thimbleform-branch-rules hidden><?php echo esc_textarea( (string) ( $settings['branch_rules'] ?? '' ) ); ?></textarea>
				<div class="thimbleform-branch" data-thimbleform-branch-ui>
					<ul class="thimbleform-branch__list" data-thimbleform-branch-list></ul>
					<div class="thimbleform-branch__add">
						<label class="thimbleform-admin__field-control">
							<span class="thimbleform-admin__label"><?php esc_html_e( 'From step', 'thimbleform-pro' ); ?></span>
							<select class="thimbleform-admin__input" data-thimbleform-branch-from></select>
						</label>
						<label class="thimbleform-admin__field-control">
							<span class="thimbleform-admin__label"><?php esc_html_e( 'Field', 'thimbleform-pro' ); ?></span>
							<select class="thimbleform-admin__input" data-thimbleform-branch-field></select>
						</label>
						<label class="thimbleform-admin__field-control">
							<span class="thimbleform-admin__label"><?php esc_html_e( 'Operator', 'thimbleform-pro' ); ?></span>
							<select class="thimbleform-admin__input" data-thimbleform-branch-op>
								<?php
								if ( class_exists( 'Thimbleform_Form_Config' ) ) :
									foreach ( Thimbleform_Form_Config::condition_operators() as $op_key => $op_label ) :
										?>
										<option value="<?php echo esc_attr( $op_key ); ?>"><?php echo esc_html( $op_label ); ?></option>
										<?php
									endforeach;
								endif;
								?>
							</select>
						</label>
						<label class="thimbleform-admin__field-control">
							<span class="thimbleform-admin__label"><?php esc_html_e( 'Value', 'thimbleform-pro' ); ?></span>
							<input type="text" class="thimbleform-admin__input" data-thimbleform-branch-value placeholder="<?php esc_attr_e( 'Value', 'thimbleform-pro' ); ?>" />
						</label>
						<label class="thimbleform-admin__field-control">
							<span class="thimbleform-admin__label"><?php esc_html_e( 'To step', 'thimbleform-pro' ); ?></span>
							<select class="thimbleform-admin__input" data-thimbleform-branch-to></select>
						</label>
						<div class="thimbleform-branch__add-action">
							<span class="thimbleform-admin__label" aria-hidden="true">&nbsp;</span>
							<button type="button" class="thimbleform-btn thimbleform-btn--outline" data-thimbleform-branch-add>
								<?php
								if ( function_exists( 'thimbleform_admin_icon' ) ) {
									thimbleform_admin_icon( 'plus' );
								}
								?>
								<?php esc_html_e( 'Add rule', 'thimbleform-pro' ); ?>
							</button>
						</div>
					</div>
					<p class="thimbleform-branch__hint" data-thimbleform-branch-hint hidden></p>
				</div>
			</details>
			<textarea class="thimbleform-admin__input" hidden name="thimbleform[settings][step_labels]" data-thimbleform-step-labels><?php echo esc_textarea( (string) ( $settings['step_labels'] ?? '' ) ); ?></textarea>
		</div>
		<?php
	}

	public static function enqueue_front() {
		$css = THIMBLEFORM_PRO_PATH . 'assets/front-pro.css';
		if ( is_readable( $css ) ) {
			wp_enqueue_style(
				'thimbleform-pro-front',
				THIMBLEFORM_PRO_URL . 'assets/front-pro.css',
				array( 'thimbleform-front' ),
				(string) filemtime( $css ) ?: THIMBLEFORM_PRO_VERSION
			);
		}

		$path = THIMBLEFORM_PRO_PATH . 'assets/front-pro.js';
		if ( ! is_readable( $path ) ) {
			return;
		}
		wp_enqueue_script(
			'thimbleform-pro-front',
			THIMBLEFORM_PRO_URL . 'assets/front-pro.js',
			array( 'thimbleform-front' ),
			(string) filemtime( $path ) ?: THIMBLEFORM_PRO_VERSION,
			true
		);
	}

	public static function enqueue_admin() {
		if ( ! class_exists( 'Thimbleform_Features' ) || ! Thimbleform_Features::can( Thimbleform_Features::EMAIL_DESIGNER ) ) {
			return;
		}
		if ( '' === ( function_exists( 'thimbleform_admin_current_view' ) ? thimbleform_admin_current_view() : '' ) ) {
			return;
		}
		$path = THIMBLEFORM_PRO_PATH . 'assets/mail-preview.js';
		if ( ! is_readable( $path ) ) {
			return;
		}
		wp_enqueue_script(
			'thimbleform-mail-preview',
			THIMBLEFORM_PRO_URL . 'assets/mail-preview.js',
			array( 'thimbleform-admin', 'jquery' ),
			(string) filemtime( $path ) ?: THIMBLEFORM_PRO_VERSION,
			true
		);
	}

	/**
	 * @param array<string, mixed> $field        Field.
	 * @param string               $uid          Form uid.
	 * @param bool                 $start_hidden Hidden.
	 * @return string
	 */
	public static function render_calculated_field( array $field, $uid, $start_hidden = false ) {
		$name    = (string) ( $field['name'] ?? '' );
		$id      = $uid . '-' . $name;
		$formula = (string) ( $field['options'] ?? '' );
		$width   = ( $field['width'] ?? '' ) === 'half' ? 'half' : 'full';
		$req     = ! empty( $field['required'] );
		$label   = (string) ( $field['label'] ?? '' );
		$desc    = (string) ( $field['description'] ?? '' );
		$extra   = sanitize_html_class( (string) ( $field['css_class'] ?? '' ) );
		$step    = isset( $field['step'] ) ? max( 1, (int) $field['step'] ) : 1;
		$classes = array( 'field', 'thimbleform__field', 'thimbleform__field--calculated', 'thimbleform__field--' . $width );
		if ( $req ) {
			$classes[] = 'thimbleform__field--required';
		}
		if ( $extra !== '' ) {
			$classes[] = $extra;
		}
		ob_start();
		echo '<div class="' . esc_attr( implode( ' ', $classes ) ) . '" data-field-name="' . esc_attr( $name ) . '" data-field-step="' . esc_attr( (string) $step ) . '"' . ( $start_hidden ? ' hidden' : '' ) . '>';
		if ( $label !== '' ) {
			echo '<label class="label thimbleform__label" for="' . esc_attr( $id ) . '">' . esc_html( $label );
			if ( $req ) {
				echo ' <span class="thimbleform__req" aria-hidden="true">*</span>';
			}
			echo '</label>';
		}
		printf(
			'<input type="text" class="input thimbleform__input thimbleform__input--calculated" name="%1$s" id="%2$s" value="" readonly tabindex="-1" data-thimbleform-calculated data-thimbleform-formula="%3$s" />',
			esc_attr( $name ),
			esc_attr( $id ),
			esc_attr( $formula )
		);
		if ( $desc !== '' ) {
			echo '<p class="field__hint thimbleform__help">' . esc_html( $desc ) . '</p>';
		}
		echo '<p class="field__error thimbleform__error" id="' . esc_attr( $id . '-error' ) . '" data-thimbleform-error role="alert" hidden></p>';
		echo '</div>';
		return (string) ob_get_clean();
	}

	/**
	 * @param array<string, mixed> $field        Field.
	 * @param string               $uid          Form uid.
	 * @param bool                 $start_hidden Hidden.
	 * @return string
	 */
	public static function render_repeater_field( array $field, $uid, $start_hidden = false ) {
		$name  = (string) ( $field['name'] ?? '' );
		$id    = $uid . '-' . $name;
		$width = ( $field['width'] ?? '' ) === 'half' ? 'half' : 'full';
		$req   = ! empty( $field['required'] );
		$label = (string) ( $field['label'] ?? '' );
		$desc  = (string) ( $field['description'] ?? '' );
		$extra = sanitize_html_class( (string) ( $field['css_class'] ?? '' ) );
		$step  = isset( $field['step'] ) ? max( 1, (int) $field['step'] ) : 1;
		$classes = array( 'field', 'thimbleform__field', 'thimbleform__field--repeater', 'thimbleform__field--' . $width );
		if ( $req ) {
			$classes[] = 'thimbleform__field--required';
		}
		if ( $extra !== '' ) {
			$classes[] = $extra;
		}
		ob_start();
		echo '<div class="' . esc_attr( implode( ' ', $classes ) ) . '" data-field-name="' . esc_attr( $name ) . '" data-field-step="' . esc_attr( (string) $step ) . '"' . ( $start_hidden ? ' hidden' : '' ) . '>';
		if ( $label !== '' ) {
			echo '<label class="label thimbleform__label" for="' . esc_attr( $id ) . '">' . esc_html( $label );
			if ( $req ) {
				echo ' <span class="thimbleform__req" aria-hidden="true">*</span>';
			}
			echo '</label>';
		}
		self::render_repeater_field_inner( $field, $uid, $id, $name, $req );
		if ( $desc !== '' ) {
			echo '<p class="field__hint thimbleform__help">' . esc_html( $desc ) . '</p>';
		}
		echo '<p class="field__error thimbleform__error" id="' . esc_attr( $id . '-error' ) . '" data-thimbleform-error role="alert" hidden></p>';
		echo '</div>';
		return (string) ob_get_clean();
	}


private static function render_repeater_field_inner( array $field, $uid, $id, $name, $req ) {
		$subfields = isset( $field['subfields'] ) && is_array( $field['subfields'] ) ? $field['subfields'] : array();
		echo '<div class="thimbleform__repeater" data-thimbleform-repeater data-thimbleform-repeater-name="' . esc_attr( $name ) . '"' . ( $req ? ' data-thimbleform-repeater-required="1"' : '' ) . '>';
		echo '<div class="thimbleform__repeater-rows" data-thimbleform-repeater-rows>';
		self::render_repeater_row_inner( $subfields, $name, 0, $uid );
		echo '</div>';
		echo '<template data-thimbleform-repeater-template>';
		self::render_repeater_row_inner( $subfields, $name, '__INDEX__', $uid );
		echo '</template>';
		echo '<button type="button" class="button button--outline thimbleform__repeater-add" data-thimbleform-repeater-add>' . esc_html__( 'Add row', 'thimbleform-pro' ) . '</button>';
		echo '</div>';
	}
private static function render_repeater_row_inner( array $subfields, $base_name, $index, $uid ) {
		echo '<div class="thimbleform__repeater-row" data-thimbleform-repeater-row>';
		echo '<div class="thimbleform__repeater-row-fields">';
		foreach ( $subfields as $sub ) {
			if ( ! is_array( $sub ) ) {
				continue;
			}
			$sub_name = (string) ( $sub['name'] ?? '' );
			$sub_type = (string) ( $sub['type'] ?? 'text' );
			if ( '' === $sub_name ) {
				continue;
			}
			$input_name = $base_name . '[' . $index . '][' . $sub_name . ']';
			$input_id   = $uid . '-' . sanitize_html_class( $base_name . '-' . $index . '-' . $sub_name );
			$label      = (string) ( $sub['label'] ?? $sub_name );
			$ph         = (string) ( $sub['placeholder'] ?? '' );
			$def        = (string) ( $sub['default'] ?? '' );
			$sub_req    = ! empty( $sub['required'] );

			echo '<div class="thimbleform__repeater-subfield thimbleform__field thimbleform__field--' . esc_attr( $sub_type ) . '" data-field-name="' . esc_attr( $sub_name ) . '">';
			if ( 'calculated' === $sub_type ) {
				if ( $label !== '' ) {
					echo '<label class="label thimbleform__label" for="' . esc_attr( $input_id ) . '">' . esc_html( $label ) . '</label>';
				}
				printf(
					'<input type="text" class="input thimbleform__input thimbleform__input--calculated" name="%1$s" id="%2$s" value="" readonly tabindex="-1" data-thimbleform-calculated data-thimbleform-formula="%3$s" />',
					esc_attr( $input_name ),
					esc_attr( $input_id ),
					esc_attr( (string) ( $sub['options'] ?? '' ) )
				);
			} elseif ( 'textarea' === $sub_type ) {
				if ( $label !== '' ) {
					echo '<label class="label thimbleform__label" for="' . esc_attr( $input_id ) . '">' . esc_html( $label ) . '</label>';
				}
				printf(
					'<textarea class="input thimbleform__input" name="%1$s" id="%2$s" rows="3" placeholder="%3$s"%4$s>%5$s</textarea>',
					esc_attr( $input_name ),
					esc_attr( $input_id ),
					esc_attr( $ph ),
					$sub_req ? ' required' : '',
					esc_textarea( $def )
				);
			} elseif ( in_array( $sub_type, array( 'select', 'radio', 'checkboxes' ), true ) ) {
				if ( $label !== '' ) {
					echo '<span class="label thimbleform__label" id="' . esc_attr( $input_id . '-legend' ) . '">' . esc_html( $label );
					if ( $sub_req ) {
						echo ' <span class="thimbleform__req" aria-hidden="true">*</span>';
					}
					echo '</span>';
				}
				$choices = Thimbleform_Form_Config::parse_choice_lines( (string) ( $sub['options'] ?? '' ) );
				if ( 'select' === $sub_type ) {
					echo '<select class="input thimbleform__input" name="' . esc_attr( $input_name ) . '" id="' . esc_attr( $input_id ) . '"' . ( $sub_req ? ' required' : '' ) . '>';
					echo '<option value="">' . esc_html( $ph !== '' ? $ph : __( 'Select…', 'thimbleform-pro' ) ) . '</option>';
					foreach ( $choices as $choice ) {
						$val = (string) ( $choice['value'] ?? '' );
						$lab = (string) ( $choice['label'] ?? $val );
						echo '<option value="' . esc_attr( $val ) . '"' . selected( $def, $val, false ) . '>' . esc_html( $lab ) . '</option>';
					}
					echo '</select>';
				} elseif ( 'radio' === $sub_type || 'checkboxes' === $sub_type ) {
					$group_role = 'radio' === $sub_type ? 'radiogroup' : 'group';
					echo '<div class="thimbleform__choices thimbleform__choices--' . esc_attr( $sub_type ) . '" role="' . esc_attr( $group_role ) . '"' . ( $label !== '' ? ' aria-labelledby="' . esc_attr( $input_id . '-legend' ) . '"' : '' ) . ( $sub_req ? ' data-required="1"' : '' ) . '>';
					foreach ( $choices as $i => $choice ) {
						$val    = (string) ( $choice['value'] ?? '' );
						$lab    = (string) ( $choice['label'] ?? $val );
						$cid    = $input_id . '-' . (int) $i;
						$checked = ( 'radio' === $sub_type && $def === $val );
						if ( 'radio' === $sub_type ) {
							echo '<label class="radio-field thimbleform__choice" for="' . esc_attr( $cid ) . '">';
							printf(
								'<input type="radio" class="radio thimbleform__radio" name="%1$s" id="%2$s" value="%3$s"%4$s%5$s />',
								esc_attr( $input_name ),
								esc_attr( $cid ),
								esc_attr( $val ),
								$checked ? ' checked' : '',
								( $sub_req && 0 === (int) $i ) ? ' required' : ''
							);
							echo '<span class="thimbleform__choice-label">' . esc_html( $lab ) . '</span></label>';
						} else {
							echo '<label class="checkbox-field thimbleform__choice" for="' . esc_attr( $cid ) . '">';
							printf(
								'<input type="checkbox" class="checkbox thimbleform__checkbox" name="%1$s[]" id="%2$s" value="%3$s" />',
								esc_attr( $input_name ),
								esc_attr( $cid ),
								esc_attr( $val )
							);
							echo '<span class="thimbleform__choice-label">' . esc_html( $lab ) . '</span></label>';
						}
					}
					echo '</div>';
				}
			} elseif ( in_array( $sub_type, array( 'checkbox', 'acceptance' ), true ) ) {
				$check_label_class = 'checkbox-field thimbleform__check';
				if ( $sub_req ) {
					$check_label_class .= ' label--required';
				}
				echo '<label class="' . esc_attr( $check_label_class ) . '" for="' . esc_attr( $input_id ) . '">';
				printf(
					'<input type="checkbox" class="checkbox thimbleform__checkbox" name="%1$s" id="%2$s" value="1"%3$s />',
					esc_attr( $input_name ),
					esc_attr( $input_id ),
					$sub_req ? ' required' : ''
				);
				echo '<span class="thimbleform__choice-label">' . esc_html( $label !== '' ? $label : $sub_name ) . '</span></label>';
			} else {
				if ( $label !== '' ) {
					echo '<label class="label thimbleform__label" for="' . esc_attr( $input_id ) . '">' . esc_html( $label ) . '</label>';
				}
				$input_type = Thimbleform_Form_Config::html_input_type( $sub_type );
				printf(
					'<input type="%1$s" class="input thimbleform__input" name="%2$s" id="%3$s" placeholder="%4$s" value="%5$s"%6$s />',
					esc_attr( $input_type ),
					esc_attr( $input_name ),
					esc_attr( $input_id ),
					esc_attr( $ph ),
					esc_attr( $def ),
					$sub_req ? ' required' : ''
				);
			}
			echo '</div>';
		}
		echo '</div>';
		printf(
			'<button type="button" class="button button--outline thimbleform__repeater-remove" data-thimbleform-repeater-remove aria-label="%1$s" hidden>%2$s</button>',
			esc_attr__( 'Remove row', 'thimbleform-pro' ),
			esc_html__( 'Remove', 'thimbleform-pro' )
		);
		echo '</div>';
	}
private static function validate_repeater_inner( array $field, $raw, array $messages ) {
		$subfields = isset( $field['subfields'] ) && is_array( $field['subfields'] ) ? $field['subfields'] : array();
		$req       = ! empty( $field['required'] );
		if ( ! is_array( $raw ) ) {
			if ( $req ) {
				return new WP_Error( 'required', $messages['required'] );
			}
			return array();
		}

		$rows = array();
		foreach ( $raw as $row_raw ) {
			if ( ! is_array( $row_raw ) ) {
				continue;
			}
			$row_data = array();
			$row_empty = true;
			foreach ( $subfields as $sub ) {
				if ( ! is_array( $sub ) ) {
					continue;
				}
				$sub_name = (string) ( $sub['name'] ?? '' );
				$sub_type = (string) ( $sub['type'] ?? 'text' );
				if ( '' === $sub_name ) {
					continue;
				}
				$sub_raw = array_key_exists( $sub_name, $row_raw ) ? $row_raw[ $sub_name ] : null;

				if ( 'repeater' === $sub_type ) {
					$nested = self::validate_repeater_inner( $sub, $sub_raw, $messages );
					if ( is_wp_error( $nested ) ) {
						return $nested;
					}
					if ( array() !== $nested ) {
						$row_empty = false;
					}
					$row_data[ $sub_name ] = $nested;
					continue;
				}

				if ( in_array( $sub_type, array( 'checkbox', 'acceptance' ), true ) ) {
					$checked = ! empty( $sub_raw );
					if ( $checked ) {
						$row_empty = false;
					}
					if ( ! empty( $sub['required'] ) && ! $checked ) {
						return new WP_Error( 'required', $messages['required'] );
					}
					$row_data[ $sub_name ] = $checked;
					continue;
				}

				if ( 'checkboxes' === $sub_type ) {
					$options = Thimbleform_Form_Config::parse_choice_values( (string) ( $sub['options'] ?? '' ) );
					$picked  = array();
					if ( is_array( $sub_raw ) ) {
						foreach ( $sub_raw as $item ) {
							if ( is_string( $item ) && in_array( trim( $item ), $options, true ) ) {
								$picked[] = sanitize_text_field( trim( $item ) );
							}
						}
					}
					$picked = array_values( array_unique( $picked ) );
					if ( array() !== $picked ) {
						$row_empty = false;
					}
					if ( ! empty( $sub['required'] ) && array() === $picked ) {
						return new WP_Error( 'required', $messages['required'] );
					}
					$row_data[ $sub_name ] = $picked;
					continue;
				}

				if ( 'calculated' === $sub_type ) {
					$row_data[ $sub_name ] = '';
					continue;
				}

				$value = is_string( $sub_raw ) ? trim( $sub_raw ) : '';
				if ( '' !== $value ) {
					$row_empty = false;
				}
				if ( ! empty( $sub['required'] ) && '' === $value ) {
					return new WP_Error( 'required', $messages['required'] );
				}
				if ( 'email' === $sub_type && '' !== $value ) {
					$email = sanitize_email( $value );
					if ( ! is_email( $email ) ) {
						return new WP_Error( 'invalid_email', $messages['invalid_email'] );
					}
					$row_data[ $sub_name ] = $email;
					continue;
				}
				if ( ( 'number' === $sub_type || 'range' === $sub_type ) && '' !== $value ) {
					if ( ! is_numeric( $value ) ) {
						return new WP_Error( 'invalid_number', $messages['invalid_number'] ?? $messages['error_generic'] );
					}
					$row_data[ $sub_name ] = sanitize_text_field( $value );
					continue;
				}
				if ( 'textarea' === $sub_type ) {
					$row_data[ $sub_name ] = sanitize_textarea_field( $value );
				} else {
					$row_data[ $sub_name ] = sanitize_text_field( $value );
				}
			}

			// Apply calculated subfields within the row.
			if ( class_exists( 'Thimbleform_Formula' ) ) {
				foreach ( $subfields as $sub ) {
					if ( ! is_array( $sub ) || 'calculated' !== ( $sub['type'] ?? '' ) ) {
						continue;
					}
					$sn = (string) ( $sub['name'] ?? '' );
					if ( '' === $sn ) {
						continue;
					}
					$row_data[ $sn ] = Thimbleform_Formula::evaluate( (string) ( $sub['options'] ?? '' ), $row_data );
					if ( '' !== (string) $row_data[ $sn ] ) {
						$row_empty = false;
					}
				}
			}

			if ( $row_empty ) {
				continue;
			}
			$rows[] = $row_data;
			if ( count( $rows ) >= 50 ) {
				break;
			}
		}

		if ( $req && array() === $rows ) {
			return new WP_Error( 'required', $messages['required'] );
		}
		return $rows;
	}

	public static function parse_branch_rules_inner( $raw ) {
		$lines = preg_split( '/\r\n|\r|\n/', (string) $raw );
		if ( ! is_array( $lines ) ) {
			return array();
		}
		$ops = Thimbleform_Form_Config::condition_operators();
		$out = array();
		foreach ( $lines as $line ) {
			$line = trim( (string) $line );
			if ( $line === '' || 0 === strpos( $line, '#' ) ) {
				continue;
			}
			$parts = array_map( 'trim', explode( '|', $line ) );
			if ( count( $parts ) < 5 ) {
				continue;
			}
			$from  = max( 1, (int) $parts[0] );
			$field = sanitize_key( str_replace( '-', '_', $parts[1] ) );
			$op    = sanitize_key( $parts[2] );
			$value = sanitize_text_field( $parts[3] );
			$to    = max( 1, (int) $parts[4] );
			if ( $field === '' || ! isset( $ops[ $op ] ) ) {
				continue;
			}
			$out[] = array(
				'from'  => $from,
				'field' => $field,
				'op'    => $op,
				'value' => $value,
				'to'    => $to,
			);
		}
		return $out;
	}
public static function resolve_active_steps_inner( array $fields, array $settings, array $raw_map ) {
		$settings = Thimbleform_Form_Config::apply_feature_gates( $settings );
		if ( empty( $settings['enable_steps'] ) || '1' !== (string) $settings['enable_steps'] ) {
			return array();
		}

		$max = 1;
		foreach ( $fields as $field ) {
			if ( Thimbleform_Form_Config::is_layout_field( (string) ( $field['type'] ?? '' ) ) ) {
				continue;
			}
			$max = max( $max, max( 1, (int) ( $field['step'] ?? 1 ) ) );
		}

		$rules = self::parse_branch_rules_inner( (string) ( $settings['branch_rules'] ?? '' ) );
		if ( array() === $rules ) {
			return range( 1, $max );
		}

		$path    = array();
		$current = 1;
		$guard   = 0;
		while ( $guard++ < 100 ) {
			if ( in_array( $current, $path, true ) ) {
				break;
			}
			$path[] = $current;
			$jumped = null;
			foreach ( $rules as $rule ) {
				if ( (int) $rule['from'] !== $current ) {
					continue;
				}
				$field_key = (string) $rule['field'];
				$raw       = array_key_exists( $field_key, $raw_map ) ? $raw_map[ $field_key ] : null;
				if ( Thimbleform_Form_Config::match_condition( (string) $rule['op'], (string) $rule['value'], $raw ) ) {
					$jumped = (int) $rule['to'];
					break;
				}
			}
			if ( null !== $jumped ) {
				if ( $jumped === $current ) {
					break;
				}
				$current = max( 1, $jumped );
				continue;
			}
			if ( $current >= $max ) {
				break;
			}
			++$current;
		}

		return array_values( array_unique( array_map( 'intval', $path ) ) );
	}
}
