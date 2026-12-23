<?php
/**
 * Pro field types: rating, signature, nps, scale, ranking.
 *
 * @package Thimbleform_Pro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Thimbleform_Pro_Fields {

	/** @var bool */
	private static $front_queued = false;

	/** @var array<int, string> */
	private static $needed_types = array();

	public static function init() {
		add_filter( 'thimbleform_input_field_types', array( __CLASS__, 'register_types' ) );
		add_filter( 'thimbleform_sanitize_field_row', array( __CLASS__, 'sanitize_row' ), 10, 2 );
		add_filter( 'thimbleform_render_field', array( __CLASS__, 'render_field' ), 10, 4 );
		add_filter( 'thimbleform_pre_validate_field', array( __CLASS__, 'validate_field' ), 10, 5 );
		add_filter( 'thimbleform_format_entry_value', array( __CLASS__, 'format_entry_value' ), 10, 4 );
		add_filter( 'thimbleform_export_cell_value', array( __CLASS__, 'export_cell_value' ), 10, 2 );
		add_action( 'thimbleform_render_form', array( __CLASS__, 'on_render_form' ), 10, 2 );
		add_action( 'thimbleform_enqueue_front', array( __CLASS__, 'enqueue_front' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin' ) );
	}

	/**
	 * @param array<string, string> $labels Labels.
	 * @return array<string, string>
	 */
	public static function register_types( $labels ) {
		$labels['rating']    = __( 'Rating', 'thimbleform-pro' );
		$labels['signature'] = __( 'Signature', 'thimbleform-pro' );
		$labels['nps']       = __( 'NPS', 'thimbleform-pro' );
		$labels['scale']     = __( 'Scale', 'thimbleform-pro' );
		$labels['ranking']   = __( 'Ranking', 'thimbleform-pro' );
		$labels['matrix']    = __( 'Matrix', 'thimbleform-pro' );
		return $labels;
	}

	/**
	 * @param array $out Sanitized.
	 * @param array $row Raw.
	 * @return array
	 */
	public static function sanitize_row( $out, $row ) {
		if ( ! is_array( $out ) ) {
			return $out;
		}
		$type = isset( $out['type'] ) ? (string) $out['type'] : '';
		if ( 'rating' === $type ) {
			$max = (int) preg_replace( '/\D+/', '', (string) ( $out['options'] ?? '5' ) );
			if ( $max < 2 ) {
				$max = 5;
			}
			if ( $max > 10 ) {
				$max = 10;
			}
			$out['options'] = (string) $max;
			$def            = (int) ( $out['default'] ?? 0 );
			$out['default'] = (string) max( 0, min( $max, $def ) );
		} elseif ( 'nps' === $type ) {
			$out['options'] = '';
			$def            = (string) ( $out['default'] ?? '' );
			$out['default'] = ( '' === $def || ! is_numeric( $def ) ) ? '' : (string) max( 0, min( 10, (int) $def ) );
		} elseif ( 'scale' === $type ) {
			$parsed         = self::parse_scale_options( (string) ( $out['options'] ?? '' ) );
			$out['options'] = $parsed['min'] . "\n" . $parsed['max'] . "\n" . $parsed['low'] . "\n" . $parsed['high'];
			$def            = (int) ( $out['default'] ?? $parsed['min'] );
			$out['default'] = (string) max( $parsed['min'], min( $parsed['max'], $def ) );
		} elseif ( 'ranking' === $type ) {
			$items = self::parse_lines( (string) ( $out['options'] ?? '' ) );
			$out['options'] = implode( "\n", $items );
		} elseif ( 'matrix' === $type ) {
			$raw = (string) ( $out['options'] ?? '' );
			if ( false === strpos( $raw, '---' ) ) {
				$out['options'] = "Row 1\nRow 2\n---\nStrongly disagree\nDisagree\nNeutral\nAgree\nStrongly agree";
			} else {
				$parts = array_map( 'trim', explode( '---', $raw, 2 ) );
				$rows  = self::parse_lines( $parts[0] );
				$cols  = self::parse_lines( isset( $parts[1] ) ? $parts[1] : '' );
				if ( array() === $rows ) {
					$rows = array( 'Row 1', 'Row 2' );
				}
				if ( array() === $cols ) {
					$cols = array( '1', '2', '3', '4', '5' );
				}
				$out['options'] = implode( "\n", $rows ) . "\n---\n" . implode( "\n", $cols );
			}
			$out['default'] = '';
		} elseif ( 'signature' === $type ) {
			$out['options'] = '';
			$out['default'] = '';
		}
		return $out;
	}

	/**
	 * @param int   $form_id Form ID.
	 * @param array $config  Config.
	 */
	public static function on_render_form( $form_id, $config ) {
		$fields = isset( $config['fields'] ) && is_array( $config['fields'] ) ? $config['fields'] : array();
		foreach ( $fields as $field ) {
			$type = isset( $field['type'] ) ? (string) $field['type'] : '';
			if ( in_array( $type, array( 'rating', 'signature', 'nps', 'scale', 'ranking', 'matrix' ), true ) ) {
				self::$needed_types[ $type ] = $type;
			}
		}
	}

	public static function enqueue_front() {
		if ( self::$front_queued || array() === self::$needed_types ) {
			return;
		}
		self::$front_queued = true;
		$ver_css = (string) filemtime( THIMBLEFORM_PRO_PATH . 'assets/front-pro.css' );
		$ver_js  = (string) filemtime( THIMBLEFORM_PRO_PATH . 'assets/front-pro.js' );
		wp_enqueue_style(
			'thimbleform-pro-front',
			THIMBLEFORM_PRO_URL . 'assets/front-pro.css',
			array( 'thimbleform-front' ),
			$ver_css ? $ver_css : THIMBLEFORM_PRO_VERSION
		);
		wp_enqueue_script(
			'thimbleform-pro-front',
			THIMBLEFORM_PRO_URL . 'assets/front-pro.js',
			array( 'thimbleform-front' ),
			$ver_js ? $ver_js : THIMBLEFORM_PRO_VERSION,
			true
		);
		wp_localize_script(
			'thimbleform-pro-front',
			'thimbleformProFront',
			array(
				'i18n' => array(
					'clear'   => __( 'Clear', 'thimbleform-pro' ),
					'sign'    => __( 'Sign here', 'thimbleform-pro' ),
					'dragHint'=> __( 'Drag to reorder', 'thimbleform-pro' ),
				),
			)
		);
	}

	/**
	 * @param string $hook Hook.
	 */
	public static function enqueue_admin( $hook ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || empty( $screen->post_type ) || 'thimbleform' !== $screen->post_type ) {
			return;
		}
		wp_enqueue_script(
			'thimbleform-pro-admin-fields',
			THIMBLEFORM_PRO_URL . 'assets/admin-pro-fields.js',
			array( 'thimbleform-admin' ),
			THIMBLEFORM_PRO_VERSION,
			true
		);
		wp_localize_script(
			'thimbleform-pro-admin-fields',
			'thimbleformProFields',
			array(
				'i18n' => array(
					'ratingOptions'  => __( 'Max stars (2–10). One number in Options.', 'thimbleform-pro' ),
					'scaleOptions'   => __( "Scale options (one per line):\nmin\nmax\nlow label\nhigh label", 'thimbleform-pro' ),
					'rankingOptions' => __( 'Ranking items — one per line.', 'thimbleform-pro' ),
					'matrixOptions'  => __( "Matrix: rows above ---, columns below (one per line).\nExample:\nSupport\nProduct\n---\nPoor\nFair\nGood", 'thimbleform-pro' ),
					'paymentOptions' => __( 'Line 1 = amount (e.g. 9.99). Line 2 = currency (USD, EUR…).', 'thimbleform-pro' ),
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
		if ( null !== $html || ! is_array( $field ) ) {
			return $html;
		}
		$type = isset( $field['type'] ) ? (string) $field['type'] : '';
		if ( ! in_array( $type, array( 'rating', 'signature', 'nps', 'scale', 'ranking', 'matrix' ), true ) ) {
			return $html;
		}

		$name  = (string) $field['name'];
		$id    = $uid . '-' . $name;
		$width = ( isset( $field['width'] ) && 'half' === $field['width'] ) ? 'half' : 'full';
		$req   = ! empty( $field['required'] );
		$label = (string) $field['label'];
		$desc  = (string) ( $field['description'] ?? '' );
		$step  = isset( $field['step'] ) ? max( 1, (int) $field['step'] ) : 1;
		$extra = sanitize_html_class( (string) ( $field['css_class'] ?? '' ) );

		$classes = array(
			'field',
			'thimbleform__field',
			'thimbleform__field--' . $type,
			'thimbleform__field--' . $width,
			'thimbleform-pro__field',
			'thimbleform-pro__field--' . $type,
		);
		if ( $req ) {
			$classes[] = 'thimbleform__field--required';
		}
		if ( $extra !== '' ) {
			$classes[] = $extra;
		}

		$cond = '';
		if ( class_exists( 'Thimbleform_Renderer' ) ) {
			// condition attrs via reflection not available; rebuild lightly.
			$watch = isset( $field['condition_field'] ) ? (string) $field['condition_field'] : '';
			if ( $watch !== '' ) {
				$cond = sprintf(
					' data-condition-field="%1$s" data-condition-op="%2$s" data-condition-value="%3$s"',
					esc_attr( $watch ),
					esc_attr( (string) ( $field['condition_op'] ?? 'equals' ) ),
					esc_attr( (string) ( $field['condition_value'] ?? '' ) )
				);
			}
		}

		ob_start();
		echo '<div class="' . esc_attr( implode( ' ', $classes ) ) . '" data-field-name="' . esc_attr( $name ) . '" data-field-step="' . esc_attr( (string) $step ) . '"' . $cond . ( $start_hidden ? ' hidden' : '' ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $cond is built with esc_attr().
		$label_class = 'thimbleform__label' . ( $req ? ' label--required' : '' );
		echo '<label class="' . esc_attr( $label_class ) . '" for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';

		if ( 'rating' === $type ) {
			self::render_rating( $field, $id, $name, $req );
		} elseif ( 'signature' === $type ) {
			self::render_signature( $id, $name, $req );
		} elseif ( 'nps' === $type ) {
			self::render_nps( $field, $id, $name, $req );
		} elseif ( 'scale' === $type ) {
			self::render_scale( $field, $id, $name, $req );
		} elseif ( 'ranking' === $type ) {
			self::render_ranking( $field, $id, $name, $req );
		} elseif ( 'matrix' === $type ) {
			self::render_matrix( $field, $id, $name, $req );
		}

		if ( $desc !== '' ) {
			echo '<p class="thimbleform__help">' . esc_html( $desc ) . '</p>';
		}
		echo '<p class="thimbleform__error" data-thimbleform-error id="' . esc_attr( $id ) . '-error" hidden></p>';
		echo '</div>';

		return (string) ob_get_clean();
	}

	/**
	 * @param array  $field Field.
	 * @param string $id    Input id.
	 * @param string $name  Name.
	 * @param bool   $req   Required.
	 */
	private static function render_rating( array $field, $id, $name, $req ) {
		$max = max( 2, min( 10, (int) ( $field['options'] ?? 5 ) ) );
		$def = (int) ( $field['default'] ?? 0 );
		echo '<div class="thimbleform-pro__rating" data-thimbleform-pro-rating data-max="' . esc_attr( (string) $max ) . '">';
		printf(
			'<input type="hidden" class="thimbleform__input" name="%1$s" id="%2$s" value="%3$s"%4$s />',
			esc_attr( $name ),
			esc_attr( $id ),
			esc_attr( $def > 0 ? (string) $def : '' ),
			$req ? ' required' : ''
		);
		echo '<div class="thimbleform-pro__stars" role="radiogroup" aria-labelledby="' . esc_attr( $id ) . '">';
		for ( $i = 1; $i <= $max; $i++ ) {
			$active = $def >= $i ? ' is-active' : '';
			printf(
				'<button type="button" class="thimbleform-pro__star%1$s" data-value="%2$s" aria-label="%3$s">★</button>',
				esc_attr( $active ),
				esc_attr( (string) $i ),
				esc_attr(
					sprintf(
						/* translators: %d: star value */
						__( '%d stars', 'thimbleform-pro' ),
						$i
					)
				)
			);
		}
		echo '</div></div>';
	}

	/**
	 * @param string $id   Id.
	 * @param string $name Name.
	 * @param bool   $req  Required.
	 */
	private static function render_signature( $id, $name, $req ) {
		echo '<div class="thimbleform-pro__signature" data-thimbleform-pro-signature>';
		printf(
			'<input type="hidden" class="thimbleform__input" name="%1$s" id="%2$s" value=""%3$s />',
			esc_attr( $name ),
			esc_attr( $id ),
			$req ? ' required' : ''
		);
		echo '<canvas class="thimbleform-pro__canvas" width="600" height="180" aria-label="' . esc_attr__( 'Signature pad', 'thimbleform-pro' ) . '"></canvas>';
		echo '<button type="button" class="thimbleform-pro__clear button button--outline" data-thimbleform-pro-clear>' . esc_html__( 'Clear', 'thimbleform-pro' ) . '</button>';
		echo '</div>';
	}

	/**
	 * @param array  $field Field.
	 * @param string $id    Id.
	 * @param string $name  Name.
	 * @param bool   $req   Required.
	 */
	private static function render_nps( array $field, $id, $name, $req ) {
		$def = (string) ( $field['default'] ?? '' );
		echo '<div class="thimbleform-pro__nps" data-thimbleform-pro-nps role="radiogroup">';
		printf(
			'<input type="hidden" class="thimbleform__input" name="%1$s" id="%2$s" value="%3$s"%4$s />',
			esc_attr( $name ),
			esc_attr( $id ),
			esc_attr( $def ),
			$req ? ' required' : ''
		);
		echo '<div class="thimbleform-pro__nps-scale">';
		for ( $i = 0; $i <= 10; $i++ ) {
			$active = ( $def !== '' && (int) $def === $i ) ? ' is-active' : '';
			printf(
				'<button type="button" class="thimbleform-pro__nps-btn%1$s" data-value="%2$s">%2$s</button>',
				esc_attr( $active ),
				esc_attr( (string) $i )
			);
		}
		echo '</div>';
		echo '<div class="thimbleform-pro__nps-labels"><span>' . esc_html__( 'Not likely', 'thimbleform-pro' ) . '</span><span>' . esc_html__( 'Very likely', 'thimbleform-pro' ) . '</span></div>';
		echo '</div>';
	}

	/**
	 * @param array  $field Field.
	 * @param string $id    Id.
	 * @param string $name  Name.
	 * @param bool   $req   Required.
	 */
	private static function render_scale( array $field, $id, $name, $req ) {
		$parsed = self::parse_scale_options( (string) ( $field['options'] ?? '' ) );
		$def    = (int) ( $field['default'] ?? $parsed['min'] );
		if ( $def < $parsed['min'] || $def > $parsed['max'] ) {
			$def = $parsed['min'];
		}
		echo '<div class="thimbleform-pro__scale" data-thimbleform-pro-scale>';
		printf(
			'<input type="range" class="thimbleform__input thimbleform-pro__scale-input" name="%1$s" id="%2$s" min="%3$s" max="%4$s" step="1" value="%5$s"%6$s />',
			esc_attr( $name ),
			esc_attr( $id ),
			esc_attr( (string) $parsed['min'] ),
			esc_attr( (string) $parsed['max'] ),
			esc_attr( (string) $def ),
			$req ? ' required' : ''
		);
		echo '<div class="thimbleform-pro__scale-meta">';
		echo '<span class="thimbleform-pro__scale-low">' . esc_html( $parsed['low'] ) . '</span>';
		echo '<span class="thimbleform-pro__scale-value" data-thimbleform-pro-scale-value>' . esc_html( (string) $def ) . '</span>';
		echo '<span class="thimbleform-pro__scale-high">' . esc_html( $parsed['high'] ) . '</span>';
		echo '</div></div>';
	}

	/**
	 * @param array  $field Field.
	 * @param string $id    Id.
	 * @param string $name  Name.
	 * @param bool   $req   Required.
	 */
	private static function render_ranking( array $field, $id, $name, $req ) {
		$items = self::ranking_items( $field );
		$json  = wp_json_encode( array_values( $items ) );
		if ( ! is_string( $json ) ) {
			$json = '[]';
		}
		echo '<div class="thimbleform-pro__ranking" data-thimbleform-pro-ranking>';
		printf(
			'<input type="hidden" class="thimbleform__input" name="%1$s" id="%2$s" value="%3$s"%4$s />',
			esc_attr( $name ),
			esc_attr( $id ),
			esc_attr( $json ),
			$req ? ' required' : ''
		);
		if ( array() === $items ) {
			echo '<p class="thimbleform-pro__hint">' . esc_html__( 'Add ranking items in the field options (one per line).', 'thimbleform-pro' ) . '</p>';
			echo '</div>';
			return;
		}
		echo '<ul class="thimbleform-pro__rank-list">';
		foreach ( $items as $item ) {
			echo '<li class="thimbleform-pro__rank-item" draggable="true" data-value="' . esc_attr( $item ) . '">';
			echo '<span class="thimbleform-pro__rank-handle" aria-hidden="true">⋮⋮</span>';
			echo '<span class="thimbleform-pro__rank-label">' . esc_html( $item ) . '</span>';
			echo '</li>';
		}
		echo '</ul>';
		echo '<p class="thimbleform-pro__hint">' . esc_html__( 'Drag to reorder', 'thimbleform-pro' ) . '</p>';
		echo '</div>';
	}

	/**
	 * @param array  $field Field.
	 * @param string $id    Id.
	 * @param string $name  Name.
	 * @param bool   $req   Required.
	 */
	private static function render_matrix( array $field, $id, $name, $req ) {
		$parsed = self::parse_matrix_options( (string) ( $field['options'] ?? '' ) );
		$rows   = $parsed['rows'];
		$cols   = $parsed['cols'];
		echo '<div class="thimbleform-pro__matrix" data-thimbleform-pro-matrix' . ( $req ? ' data-required="1"' : '' ) . '>';
		echo '<table class="thimbleform-pro__matrix-table"><thead><tr><th scope="col"></th>';
		foreach ( $cols as $ci => $col ) {
			echo '<th scope="col">' . esc_html( $col ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $rows as $ri => $row ) {
			$row_id = $id . '-r' . (int) $ri;
			echo '<tr>';
			echo '<th scope="row">' . esc_html( $row ) . '</th>';
			foreach ( $cols as $ci => $col ) {
				$opt_id = $row_id . '-c' . (int) $ci;
				echo '<td>';
				printf(
					'<label class="thimbleform-pro__matrix-cell"><input type="radio" class="thimbleform__radio" name="%1$s[%2$s]" id="%3$s" value="%4$s"%5$s /><span class="screen-reader-text">%6$s</span></label>',
					esc_attr( $name ),
					esc_attr( $row ),
					esc_attr( $opt_id ),
					esc_attr( $col ),
					( $req && 0 === $ci ) ? ' required' : '',
					esc_attr( $row . ' — ' . $col )
				);
				echo '</td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table></div>';
	}

	/**
	 * @param string $raw Options.
	 * @return array{rows:array<int,string>,cols:array<int,string>}
	 */
	private static function parse_matrix_options( $raw ) {
		$parts = array_map( 'trim', explode( '---', (string) $raw, 2 ) );
		$rows  = self::parse_lines( $parts[0] );
		$cols  = self::parse_lines( isset( $parts[1] ) ? $parts[1] : '' );
		if ( array() === $rows ) {
			$rows = array( 'Row 1', 'Row 2' );
		}
		if ( array() === $cols ) {
			$cols = array( '1', '2', '3', '4', '5' );
		}
		return array(
			'rows' => $rows,
			'cols' => $cols,
		);
	}

	/**
	 * @param array|null $result   Early result.
	 * @param array      $field    Field.
	 * @param mixed      $raw      Raw.
	 * @param array      $messages Messages.
	 * @param bool       $req      Required.
	 * @return array|null
	 */
	public static function validate_field( $result, $field, $raw, $messages, $req ) {
		if ( null !== $result || ! is_array( $field ) ) {
			return $result;
		}
		$type = isset( $field['type'] ) ? (string) $field['type'] : '';
		if ( ! in_array( $type, array( 'rating', 'signature', 'nps', 'scale', 'ranking', 'matrix' ), true ) ) {
			return $result;
		}
		$required_msg = isset( $messages['required'] ) ? (string) $messages['required'] : __( 'This field is required.', 'thimbleform-pro' );
		$invalid_msg  = isset( $messages['invalid'] ) ? (string) $messages['invalid'] : __( 'Invalid value.', 'thimbleform-pro' );

		if ( 'matrix' === $type ) {
			$parsed = self::parse_matrix_options( (string) ( $field['options'] ?? '' ) );
			$out    = array();
			$posted = is_array( $raw ) ? $raw : array();
			foreach ( $parsed['rows'] as $row ) {
				$val = isset( $posted[ $row ] ) ? sanitize_text_field( (string) $posted[ $row ] ) : '';
				if ( $val !== '' && ! in_array( $val, $parsed['cols'], true ) ) {
					return array( 'handled' => true, 'error' => $invalid_msg );
				}
				if ( $req && $val === '' ) {
					return array( 'handled' => true, 'error' => $required_msg );
				}
				if ( $val !== '' ) {
					$out[ $row ] = $val;
				}
			}
			return array( 'handled' => true, 'value' => $out );
		}

		if ( 'rating' === $type ) {
			$max = max( 2, min( 10, (int) ( $field['options'] ?? 5 ) ) );
			$val = is_string( $raw ) || is_numeric( $raw ) ? (int) $raw : 0;
			if ( $req && $val < 1 ) {
				return array( 'handled' => true, 'error' => $required_msg );
			}
			if ( 0 === $val ) {
				return array( 'handled' => true, 'value' => '' );
			}
			if ( $val < 1 || $val > $max ) {
				return array( 'handled' => true, 'error' => $invalid_msg );
			}
			return array( 'handled' => true, 'value' => $val );
		}

		if ( 'nps' === $type ) {
			if ( ( null === $raw || '' === $raw ) && $req ) {
				return array( 'handled' => true, 'error' => $required_msg );
			}
			if ( null === $raw || '' === $raw ) {
				return array( 'handled' => true, 'value' => '' );
			}
			if ( ! is_numeric( $raw ) ) {
				return array( 'handled' => true, 'error' => $invalid_msg );
			}
			$val = (int) $raw;
			if ( $val < 0 || $val > 10 ) {
				return array( 'handled' => true, 'error' => $invalid_msg );
			}
			return array( 'handled' => true, 'value' => $val );
		}

		if ( 'scale' === $type ) {
			$parsed = self::parse_scale_options( (string) ( $field['options'] ?? '' ) );
			if ( ( null === $raw || '' === $raw ) && $req ) {
				return array( 'handled' => true, 'error' => $required_msg );
			}
			if ( null === $raw || '' === $raw ) {
				return array( 'handled' => true, 'value' => '' );
			}
			if ( ! is_numeric( $raw ) ) {
				return array( 'handled' => true, 'error' => $invalid_msg );
			}
			$val = (int) $raw;
			if ( $val < $parsed['min'] || $val > $parsed['max'] ) {
				return array( 'handled' => true, 'error' => $invalid_msg );
			}
			return array( 'handled' => true, 'value' => $val );
		}

		if ( 'ranking' === $type ) {
			$allowed = self::ranking_items( $field );
			$picked  = self::parse_ranking_value( $raw );
			$ordered = array();
			foreach ( $picked as $item ) {
				if ( in_array( $item, $allowed, true ) && ! in_array( $item, $ordered, true ) ) {
					$ordered[] = $item;
				}
			}
			foreach ( $allowed as $item ) {
				if ( ! in_array( $item, $ordered, true ) ) {
					$ordered[] = $item;
				}
			}
			if ( $req && array() === $ordered ) {
				return array( 'handled' => true, 'error' => $required_msg );
			}
			return array( 'handled' => true, 'value' => $ordered );
		}

		if ( 'signature' === $type ) {
			$data_url = is_string( $raw ) ? trim( $raw ) : '';
			if ( $req && ( '' === $data_url || 0 !== strpos( $data_url, 'data:image/' ) ) ) {
				return array( 'handled' => true, 'error' => $required_msg );
			}
			if ( '' === $data_url ) {
				return array( 'handled' => true, 'value' => '' );
			}
			$stored = self::store_signature( $data_url );
			if ( is_wp_error( $stored ) ) {
				return array( 'handled' => true, 'error' => $stored->get_error_message() );
			}
			return array( 'handled' => true, 'value' => $stored );
		}

		return $result;
	}

	/**
	 * @param string $data_url PNG data URL.
	 * @return array{id:int,url:string,name:string}|\WP_Error
	 */
	private static function store_signature( $data_url ) {
		if ( ! preg_match( '#^data:image/(png|jpeg|jpg);base64,#i', $data_url, $m ) ) {
			return new WP_Error( 'thimbleform_pro_sig', __( 'Invalid signature data.', 'thimbleform-pro' ) );
		}
		$binary = base64_decode( substr( $data_url, strpos( $data_url, ',' ) + 1 ), true );
		if ( false === $binary || strlen( $binary ) < 32 ) {
			return new WP_Error( 'thimbleform_pro_sig', __( 'Invalid signature data.', 'thimbleform-pro' ) );
		}
		if ( strlen( $binary ) > 2 * MB_IN_BYTES ) {
			return new WP_Error( 'thimbleform_pro_sig', __( 'Signature is too large.', 'thimbleform-pro' ) );
		}

		$info = @getimagesizefromstring( $binary ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( ! is_array( $info ) || empty( $info[2] ) ) {
			return new WP_Error( 'thimbleform_pro_sig', __( 'Invalid signature data.', 'thimbleform-pro' ) );
		}
		$img_type = (int) $info[2];
		if ( ! in_array( $img_type, array( IMAGETYPE_PNG, IMAGETYPE_JPEG ), true ) ) {
			return new WP_Error( 'thimbleform_pro_sig', __( 'Invalid signature data.', 'thimbleform-pro' ) );
		}

		$ext      = ( IMAGETYPE_JPEG === $img_type ) ? 'jpg' : 'png';
		$mime     = ( 'jpg' === $ext ) ? 'image/jpeg' : 'image/png';
		$filename = 'signature-' . wp_generate_password( 8, false, false ) . '-' . gmdate( 'Ymd-His' ) . '.' . $ext;

		$upload = class_exists( 'Thimbleform_Security' )
			? Thimbleform_Security::with_private_uploads(
				static function () use ( $filename, $binary ) {
					return wp_upload_bits( $filename, null, $binary );
				}
			)
			: wp_upload_bits( $filename, null, $binary );

		if ( ! empty( $upload['error'] ) ) {
			return new WP_Error( 'thimbleform_pro_sig', (string) $upload['error'] );
		}

		$attach_id = 0;
		if ( ! function_exists( 'wp_insert_attachment' ) ) {
			require_once ABSPATH . 'wp-admin/includes/image.php';
			require_once ABSPATH . 'wp-admin/includes/media.php';
		}
		$attachment = array(
			'post_mime_type' => $mime,
			'post_title'     => 'signature',
			'post_content'   => '',
			'post_status'    => 'inherit',
		);
		$id = wp_insert_attachment( $attachment, $upload['file'] );
		if ( ! is_wp_error( $id ) && $id ) {
			$attach_id = (int) $id;
			$metadata  = wp_generate_attachment_metadata( $attach_id, $upload['file'] );
			wp_update_attachment_metadata( $attach_id, $metadata );
			if ( class_exists( 'Thimbleform_Security' ) ) {
				return Thimbleform_Security::finalize_private_attachment(
					$attach_id,
					(string) $upload['file'],
					$mime,
					strlen( $binary )
				);
			}
		}

		return array(
			'id'   => $attach_id,
			'url'  => (string) ( $upload['url'] ?? '' ),
			'name' => 'signature.' . $ext,
			'size' => strlen( $binary ),
			'type' => $mime,
		);
	}

	/**
	 * @param string|null $custom   Custom.
	 * @param mixed       $value    Value.
	 * @param bool        $truncate Truncate.
	 * @param string      $type     Type.
	 * @return string|null
	 */
	public static function format_entry_value( $custom, $value, $truncate, $type ) {
		if ( null !== $custom ) {
			return $custom;
		}
		$type = (string) $type;
		if ( 'rating' === $type && is_numeric( $value ) ) {
			$n = (int) $value;
			return str_repeat( '★', max( 0, min( 10, $n ) ) ) . ' (' . $n . ')';
		}
		if ( 'nps' === $type && is_numeric( $value ) ) {
			return sprintf(
				/* translators: %d: NPS score */
				__( 'NPS %d', 'thimbleform-pro' ),
				(int) $value
			);
		}
		if ( 'scale' === $type && is_numeric( $value ) ) {
			return (string) (int) $value;
		}
		if ( 'ranking' === $type ) {
			$flat = array();
			if ( is_array( $value ) ) {
				foreach ( $value as $item ) {
					if ( is_scalar( $item ) && '' !== trim( (string) $item ) ) {
						$flat[] = (string) $item;
					}
				}
			} elseif ( is_string( $value ) && '' !== trim( $value ) ) {
				$flat = self::parse_ranking_value( $value );
				if ( array() === $flat ) {
					return $truncate && strlen( $value ) > 80 ? substr( $value, 0, 77 ) . '…' : $value;
				}
			}
			return implode( ' → ', $flat );
		}
		if ( 'signature' === $type && is_array( $value ) && ! empty( $value['url'] ) ) {
			$url = (string) $value['url'];
			if ( $truncate ) {
				return __( 'Signature', 'thimbleform-pro' );
			}
			return '<img class="thimbleform-pro-sig-preview" src="' . esc_url( $url ) . '" alt="" style="max-width:220px;height:auto;border:1px solid #ddd;background:#fff" />';
		}
		return null;
	}

	/**
	 * @param string|null $custom Custom.
	 * @param mixed       $value  Value.
	 * @return string|null
	 */
	public static function export_cell_value( $custom, $value ) {
		if ( null !== $custom ) {
			return $custom;
		}
		if ( is_array( $value ) && isset( $value[0] ) && is_scalar( $value[0] ) && empty( $value['url'] ) ) {
			$flat = array();
			foreach ( $value as $item ) {
				if ( is_scalar( $item ) ) {
					$flat[] = (string) $item;
				}
			}
			if ( array() !== $flat ) {
				return implode( ' > ', $flat );
			}
		}
		if ( is_string( $value ) && '' !== $value && ( '[' === $value[0] || false !== strpos( $value, "\n" ) ) ) {
			$flat = self::parse_ranking_value( $value );
			if ( array() !== $flat ) {
				return implode( ' > ', $flat );
			}
		}
		return null;
	}

	/**
	 * @param string $raw Options.
	 * @return array{min:int,max:int,low:string,high:string}
	 */
	public static function parse_scale_options( $raw ) {
		$lines = self::parse_lines( $raw );
		$min   = isset( $lines[0] ) && is_numeric( $lines[0] ) ? (int) $lines[0] : 1;
		$max   = isset( $lines[1] ) && is_numeric( $lines[1] ) ? (int) $lines[1] : 10;
		$low   = isset( $lines[2] ) ? $lines[2] : __( 'Low', 'thimbleform-pro' );
		$high  = isset( $lines[3] ) ? $lines[3] : __( 'High', 'thimbleform-pro' );
		if ( $max <= $min ) {
			$max = $min + 1;
		}
		if ( $min < 0 ) {
			$min = 0;
		}
		if ( $max > 100 ) {
			$max = 100;
		}
		return array(
			'min'  => $min,
			'max'  => $max,
			'low'  => $low,
			'high' => $high,
		);
	}

	/**
	 * Ranking choices from field options (no fake placeholders).
	 *
	 * @param array<string, mixed> $field Field.
	 * @return array<int, string>
	 */
	private static function ranking_items( array $field ) {
		return self::parse_lines( (string) ( $field['options'] ?? '' ) );
	}

	/**
	 * @param mixed $raw POST value (JSON array, newline list, or array).
	 * @return array<int, string>
	 */
	private static function parse_ranking_value( $raw ) {
		if ( is_array( $raw ) ) {
			$out = array();
			foreach ( $raw as $item ) {
				if ( is_scalar( $item ) ) {
					$item = trim( (string) $item );
					if ( '' !== $item ) {
						$out[] = $item;
					}
				}
			}
			return $out;
		}
		$str = is_string( $raw ) ? trim( $raw ) : '';
		if ( '' === $str ) {
			return array();
		}
		if ( '[' === $str[0] ) {
			$decoded = json_decode( $str, true );
			if ( is_array( $decoded ) ) {
				return self::parse_ranking_value( $decoded );
			}
		}
		return self::parse_lines( $str );
	}

	/**
	 * @param string $raw Raw text.
	 * @return array<int, string>
	 */
	private static function parse_lines( $raw ) {
		$parts = preg_split( '/\r\n|\r|\n/', (string) $raw );
		if ( ! is_array( $parts ) ) {
			return array();
		}
		$out = array();
		foreach ( $parts as $line ) {
			$line = trim( (string) $line );
			if ( $line !== '' ) {
				$out[] = $line;
			}
		}
		return $out;
	}
}
