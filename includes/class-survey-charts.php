<?php
/**
 * Survey / quiz response breakdown charts for the dashboard.
 *
 * @package Thimbleform_Pro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Thimbleform_Pro_Survey_Charts {

	const MAX_ENTRIES = 500;

	public static function init() {
		$can = class_exists( 'Thimbleform_Features' )
			&& ( Thimbleform_Features::can( Thimbleform_Features::QUIZ_SURVEY ) || Thimbleform_Features::can( Thimbleform_Features::ADVANCED_ANALYTICS ) );
		if ( ! $can ) {
			return;
		}
		add_filter( 'thimbleform_dashboard_responses_panel', array( __CLASS__, 'render_panel' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/**
	 * @param string $hook Hook.
	 */
	public static function assets( $hook ) {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'thimbleform-dashboard' !== $page && false === strpos( (string) $hook, 'thimbleform-dashboard' ) ) {
			return;
		}
		$js = THIMBLEFORM_PRO_PATH . 'assets/admin-survey-charts.js';
		if ( ! file_exists( $js ) ) {
			return;
		}
		wp_enqueue_script(
			'thimbleform-pro-survey-charts',
			THIMBLEFORM_PRO_URL . 'assets/admin-survey-charts.js',
			array( 'thimbleform-chartjs', 'thimbleform-dashboard-chart' ),
			(string) filemtime( $js ) ?: THIMBLEFORM_PRO_VERSION,
			true
		);
	}

	/**
	 * @param string               $html Empty markup.
	 * @param array<string, mixed> $ctx  Dashboard context.
	 * @return string
	 */
	public static function render_panel( $html, $ctx ) {
		$selected_id = isset( $ctx['form_id'] ) ? (int) $ctx['form_id'] : 0;
		$after       = isset( $ctx['after'] ) ? (string) $ctx['after'] : '';
		$before      = isset( $ctx['before'] ) ? (string) $ctx['before'] : '';
		$range       = isset( $ctx['range'] ) ? sanitize_key( (string) $ctx['range'] ) : '30d';
		$scope_all   = ( $selected_id <= 0 );
		$auto_picked = false;
		$form_id     = $selected_id;
		$charts      = array();

		if ( $form_id > 0 ) {
			$charts = self::build_charts( $form_id, $after, $before );
			// Forms without choice, rating, or scale answers have nothing to chart.
			if ( array() === $charts ) {
				return (string) $html;
			}
		} else {
			$picked      = self::resolve_leading_form( $ctx );
			$form_id     = (int) $picked['form_id'];
			$charts      = isset( $picked['charts'] ) && is_array( $picked['charts'] ) ? $picked['charts'] : array();
			$auto_picked = $form_id > 0;
		}

		$form_title = '';
		if ( $form_id > 0 ) {
			$post       = get_post( $form_id );
			$form_title = ( $post && $post->post_title !== '' )
				? $post->post_title
				: sprintf(
					/* translators: %d: form id */
					__( 'Form #%d', 'thimbleform-pro' ),
					$form_id
				);
		}

		// A selected form is already switched from the dashboard header.
		$switch_forms = $scope_all ? self::chartable_form_options( $ctx, $after, $before ) : array();
		$base_url     = admin_url( 'edit.php' );
		$query_base   = array(
			'post_type' => class_exists( 'Thimbleform_Post_Type' ) ? Thimbleform_Post_Type::POST_TYPE : 'thimbleform',
			'page'      => 'thimbleform-dashboard',
			'range'     => $range !== '' ? $range : '30d',
		);

		ob_start();
		?>
		<section id="thimbleform-dash-responses" class="thimbleform-dash__panel thimbleform-dash__panel--responses">
			<div class="thimbleform-dash__panel-head">
				<h2 class="thimbleform-dash__panel-title"><?php esc_html_e( 'Response breakdown', 'thimbleform-pro' ); ?></h2>
				<?php if ( count( $switch_forms ) > 1 ) : ?>
					<label class="thimbleform-dash__responses-switch">
						<span class="screen-reader-text"><?php esc_html_e( 'Form', 'thimbleform-pro' ); ?></span>
						<select class="thimbleform-admin__input thimbleform-dash__responses-select" data-thimbleform-responses-form>
							<?php if ( $scope_all ) : ?>
								<option value="<?php echo esc_url( add_query_arg( $query_base, $base_url ) ); ?>" <?php selected( true, $scope_all && ! $selected_id ); ?>>
									<?php
									echo esc_html(
										$auto_picked && $form_title !== ''
											? sprintf(
												/* translators: %s: form title */
												__( 'Auto · %s', 'thimbleform-pro' ),
												$form_title
											)
											: __( 'Auto · top form', 'thimbleform-pro' )
									);
									?>
								</option>
							<?php endif; ?>
							<?php foreach ( $switch_forms as $opt ) : ?>
								<?php
								$opt_id  = (int) $opt['form_id'];
								$opt_url = add_query_arg( array_merge( $query_base, array( 'form_id' => $opt_id ) ), $base_url );
								?>
								<option value="<?php echo esc_url( $opt_url ); ?>" <?php selected( $selected_id, $opt_id ); ?>>
									<?php echo esc_html( (string) $opt['title'] ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					</label>
				<?php else : ?>
					<span class="thimbleform-dash__panel-hint">
						<?php
						if ( $auto_picked && $form_title !== '' ) {
							echo esc_html(
								sprintf(
									/* translators: %s: form title */
									__( 'Top form · %s', 'thimbleform-pro' ),
									$form_title
								)
							);
						} else {
							esc_html_e( 'Choice · NPS · rating', 'thimbleform-pro' );
						}
						?>
					</span>
				<?php endif; ?>
			</div>
			<?php if ( $form_id <= 0 ) : ?>
				<div class="thimbleform-dash__empty">
					<strong><?php esc_html_e( 'No responses yet', 'thimbleform-pro' ); ?></strong>
					<span><?php esc_html_e( 'When forms start receiving submissions with choice, NPS, or rating fields, a breakdown will appear here.', 'thimbleform-pro' ); ?></span>
				</div>
			<?php elseif ( array() === $charts ) : ?>
				<div class="thimbleform-dash__empty">
					<strong><?php esc_html_e( 'No chartable answers yet', 'thimbleform-pro' ); ?></strong>
					<span>
						<?php
						if ( $scope_all ) {
							esc_html_e( 'No radio, select, checkboxes, NPS, rating, scale, or matrix answers in this period. Pick another form, or collect more submissions.', 'thimbleform-pro' );
						} else {
							esc_html_e( 'Add radio, select, checkboxes, NPS, rating, scale, or matrix fields — then collect submissions.', 'thimbleform-pro' );
						}
						?>
					</span>
				</div>
			<?php else : ?>
				<?php if ( $auto_picked && count( $switch_forms ) > 1 ) : ?>
					<p class="thimbleform-dash__responses-note">
						<?php
						echo esc_html(
							sprintf(
								/* translators: %s: form title */
								__( 'Showing “%s” (most submissions this period). Switch forms above to compare.', 'thimbleform-pro' ),
								$form_title
							)
						);
						?>
					</p>
				<?php endif; ?>
				<script type="application/json" data-thimbleform-survey-charts><?php echo wp_json_encode( array( 'charts' => $charts ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></script>
				<div class="thimbleform-dash__responses" data-thimbleform-survey-charts-root>
					<?php foreach ( $charts as $index => $chart ) : ?>
						<article class="thimbleform-dash__response-card">
							<header class="thimbleform-dash__response-head">
								<h3 class="thimbleform-dash__response-title"><?php echo esc_html( (string) $chart['title'] ); ?></h3>
								<span class="thimbleform-dash__response-meta">
									<?php
									echo esc_html(
										sprintf(
											/* translators: 1: field type, 2: answer count */
											__( '%1$s · %2$s answers', 'thimbleform-pro' ),
											(string) $chart['type_label'],
											number_format_i18n( (int) $chart['total'] )
										)
									);
									?>
								</span>
							</header>
							<?php if ( ! empty( $chart['nps'] ) ) : ?>
								<div class="thimbleform-dash__nps">
									<span class="thimbleform-dash__nps-score"><?php echo esc_html( (string) $chart['nps']['score'] ); ?></span>
									<span class="thimbleform-dash__nps-label"><?php esc_html_e( 'NPS', 'thimbleform-pro' ); ?></span>
									<span class="thimbleform-dash__nps-split">
										<?php
										echo esc_html(
											sprintf(
												/* translators: 1: promoters % 2: passives % 3: detractors % */
												__( '%1$s%% promoters · %2$s%% passives · %3$s%% detractors', 'thimbleform-pro' ),
												(string) $chart['nps']['promoters'],
												(string) $chart['nps']['passives'],
												(string) $chart['nps']['detractors']
											)
										);
										?>
									</span>
								</div>
							<?php endif; ?>
							<?php if ( 'doughnut' === ( $chart['chart'] ?? '' ) ) : ?>
								<?php
								$labels = isset( $chart['labels'] ) && is_array( $chart['labels'] ) ? $chart['labels'] : array();
								$values = isset( $chart['values'] ) && is_array( $chart['values'] ) ? $chart['values'] : array();
								$chart_total = max( 1, (int) $chart['total'] );
								$max_val     = 0;
								$lead_i      = 0;
								$lead_n      = -1;
								foreach ( $values as $vi => $v ) {
									$n = (int) $v;
									$max_val = max( $max_val, $n );
									if ( $n > $lead_n ) {
										$lead_n = $n;
										$lead_i = (int) $vi;
									}
								}
								$lead_label = isset( $labels[ $lead_i ] ) ? (string) $labels[ $lead_i ] : '';
								$lead_pct   = (int) round( ( max( 0, $lead_n ) / $chart_total ) * 100 );
								?>
								<div class="thimbleform-dash__response-viz">
									<div class="thimbleform-dash__response-plot thimbleform-dash__response-plot--doughnut">
										<canvas
											class="thimbleform-dash__response-canvas"
											data-thimbleform-survey-chart
											data-chart-index="<?php echo esc_attr( (string) $index ); ?>"
											role="img"
											aria-label="<?php echo esc_attr( (string) $chart['title'] ); ?>"
										></canvas>
										<div class="thimbleform-dash__response-hub" aria-hidden="true">
											<span class="thimbleform-dash__response-hub-value" data-thimbleform-response-hub-value><?php echo esc_html( $lead_pct . '%' ); ?></span>
											<span class="thimbleform-dash__response-hub-label" data-thimbleform-response-hub-label title="<?php echo esc_attr( $lead_label ); ?>"><?php echo esc_html( $lead_label ); ?></span>
										</div>
									</div>
								</div>
								<?php if ( array() !== $labels ) : ?>
									<ul class="thimbleform-dash__answer-bars">
										<?php
										$shown = 0;
										foreach ( $labels as $li => $ans_label ) :
											if ( $shown >= 5 ) {
												break;
											}
											++$shown;
											$n   = isset( $values[ $li ] ) ? (int) $values[ $li ] : 0;
											$pct = (int) round( ( $n / $chart_total ) * 100 );
											$bar = $max_val > 0 ? (int) round( ( $n / $max_val ) * 100 ) : 0;
											?>
											<li class="thimbleform-dash__answer-bars-item<?php echo (int) $li === $lead_i ? ' is-lead' : ''; ?>">
												<span class="thimbleform-dash__answer-bars-swatch" data-thimbleform-answer-swatch aria-hidden="true"></span>
												<span class="thimbleform-dash__answer-bars-label"><?php echo esc_html( (string) $ans_label ); ?></span>
												<span class="thimbleform-dash__answer-bars-track" aria-hidden="true">
													<span class="thimbleform-dash__answer-bars-fill" data-thimbleform-answer-fill style="width: <?php echo esc_attr( (string) max( $n > 0 ? 6 : 0, $bar ) ); ?>%"></span>
												</span>
												<span class="thimbleform-dash__answer-bars-pct"><?php echo esc_html( $pct . '%' ); ?></span>
											</li>
										<?php endforeach; ?>
									</ul>
								<?php endif; ?>
							<?php else : ?>
								<div class="thimbleform-dash__response-plot">
									<canvas
										class="thimbleform-dash__response-canvas"
										data-thimbleform-survey-chart
										data-chart-index="<?php echo esc_attr( (string) $index ); ?>"
										role="img"
										aria-label="<?php echo esc_attr( (string) $chart['title'] ); ?>"
									></canvas>
								</div>
							<?php endif; ?>
						</article>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</section>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Forms that can power the responses switcher.
	 *
	 * @param array<string, mixed> $ctx    Context.
	 * @param string               $after  After.
	 * @param string               $before Before.
	 * @return array<int, array{form_id:int,title:string}>
	 */
	private static function chartable_form_options( array $ctx, $after, $before ) {
		$top = isset( $ctx['top'] ) && is_array( $ctx['top'] ) ? $ctx['top'] : array();
		if ( array() === $top && class_exists( 'Thimbleform_Submissions' ) ) {
			$top = Thimbleform_Submissions::top_forms( $after, $before, 12 );
		}

		$out = array();
		$seen = array();
		foreach ( $top as $row ) {
			$fid = isset( $row['form_id'] ) ? (int) $row['form_id'] : 0;
			if ( $fid <= 0 || isset( $seen[ $fid ] ) ) {
				continue;
			}
			$charts = self::build_charts( $fid, $after, $before );
			if ( array() === $charts ) {
				continue;
			}
			$seen[ $fid ] = true;
			$post         = get_post( $fid );
			$out[]        = array(
				'form_id' => $fid,
				'title'   => ( $post && $post->post_title !== '' )
					? $post->post_title
					: sprintf(
						/* translators: %d: form id */
						__( 'Form #%d', 'thimbleform-pro' ),
						$fid
					),
			);
		}
		return $out;
	}

	/**
	 * Prefer the form with most submissions that also has chartable answers.
	 *
	 * @param array<string, mixed> $ctx Context.
	 * @return array{form_id:int,charts:array<int, array<string, mixed>>}
	 */
	private static function resolve_leading_form( array $ctx ) {
		$after  = isset( $ctx['after'] ) ? (string) $ctx['after'] : '';
		$before = isset( $ctx['before'] ) ? (string) $ctx['before'] : '';
		$top    = isset( $ctx['top'] ) && is_array( $ctx['top'] ) ? $ctx['top'] : array();

		if ( array() === $top && class_exists( 'Thimbleform_Submissions' ) ) {
			$top = Thimbleform_Submissions::top_forms( $after, $before, 8 );
		}

		$fallback_id = 0;
		foreach ( $top as $row ) {
			$fid = isset( $row['form_id'] ) ? (int) $row['form_id'] : 0;
			if ( $fid <= 0 ) {
				continue;
			}
			if ( 0 === $fallback_id ) {
				$fallback_id = $fid;
			}
			$charts = self::build_charts( $fid, $after, $before );
			if ( array() !== $charts ) {
				return array(
					'form_id' => $fid,
					'charts'  => $charts,
				);
			}
		}

		return array(
			'form_id' => $fallback_id,
			'charts'  => array(),
		);
	}

	/**
	 * @param int    $form_id Form ID.
	 * @param string $after   After datetime.
	 * @param string $before  Before datetime.
	 * @return array<int, array<string, mixed>>
	 */
	public static function build_charts( $form_id, $after, $before ) {
		$form_id = (int) $form_id;
		if ( $form_id <= 0 || ! class_exists( 'Thimbleform_Form_Config' ) ) {
			return array();
		}
		$fields = Thimbleform_Form_Config::get_fields( $form_id );
		$targets = array();
		foreach ( $fields as $field ) {
			$type = isset( $field['type'] ) ? (string) $field['type'] : '';
			$name = isset( $field['name'] ) ? (string) $field['name'] : '';
			if ( $name === '' || ! in_array( $type, array( 'radio', 'select', 'checkboxes', 'nps', 'rating', 'scale', 'matrix', 'ranking' ), true ) ) {
				continue;
			}
			$targets[ $name ] = $field;
		}
		if ( array() === $targets ) {
			return array();
		}

		$ids = self::entry_ids( $form_id, $after, $before );
		if ( array() === $ids ) {
			return array();
		}

		$counts = array();
		foreach ( $targets as $name => $field ) {
			$counts[ $name ] = array(
				'field'  => $field,
				'buckets'=> array(),
				'total'  => 0,
				'nps'    => array(),
			);
		}

		foreach ( $ids as $eid ) {
			$payload = get_post_meta( (int) $eid, Thimbleform_Submissions::META_DATA, true );
			if ( ! is_array( $payload ) ) {
				continue;
			}
			$status = (string) get_post_meta( (int) $eid, Thimbleform_Submissions::META_STATUS, true );
			if ( Thimbleform_Submissions::STATUS_SPAM === $status ) {
				continue;
			}
			foreach ( $targets as $name => $field ) {
				if ( ! array_key_exists( $name, $payload ) ) {
					continue;
				}
				$type = (string) ( $field['type'] ?? '' );
				$raw  = $payload[ $name ];
				if ( 'matrix' === $type && is_array( $raw ) ) {
					foreach ( $raw as $row => $col ) {
						$key = (string) $row . ' → ' . (string) $col;
						self::bump( $counts[ $name ]['buckets'], $key );
						++$counts[ $name ]['total'];
					}
					continue;
				}
				if ( 'ranking' === $type ) {
					$ordered = array();
					if ( is_array( $raw ) ) {
						foreach ( $raw as $item ) {
							if ( is_scalar( $item ) && '' !== trim( (string) $item ) ) {
								$ordered[] = (string) $item;
							}
						}
					} elseif ( is_string( $raw ) && $raw !== '' ) {
						if ( '[' === $raw[0] ) {
							$decoded = json_decode( $raw, true );
							if ( is_array( $decoded ) ) {
								foreach ( $decoded as $item ) {
									if ( is_scalar( $item ) && '' !== trim( (string) $item ) ) {
										$ordered[] = (string) $item;
									}
								}
							}
						} else {
							$parts = preg_split( '/\r\n|\r|\n|,/', $raw );
							if ( is_array( $parts ) ) {
								foreach ( $parts as $item ) {
									$item = trim( (string) $item );
									if ( $item !== '' ) {
										$ordered[] = $item;
									}
								}
							}
						}
					}
					// Chart first-place votes — strongest ranking signal.
					if ( isset( $ordered[0] ) && $ordered[0] !== '' ) {
						self::bump( $counts[ $name ]['buckets'], $ordered[0] );
						++$counts[ $name ]['total'];
					}
					continue;
				}
				if ( 'checkboxes' === $type && is_array( $raw ) ) {
					foreach ( $raw as $item ) {
						self::bump( $counts[ $name ]['buckets'], self::choice_label( $field, (string) $item ) );
						++$counts[ $name ]['total'];
					}
					continue;
				}
				if ( is_array( $raw ) ) {
					continue;
				}
				$val = (string) $raw;
				if ( $val === '' ) {
					continue;
				}
				$bucket = in_array( $type, array( 'radio', 'select' ), true )
					? self::choice_label( $field, $val )
					: $val;
				self::bump( $counts[ $name ]['buckets'], $bucket );
				++$counts[ $name ]['total'];
				if ( 'nps' === $type && is_numeric( $val ) ) {
					$counts[ $name ]['nps'][] = (int) $val;
				}
			}
		}

		$out = array();
		foreach ( $counts as $name => $bag ) {
			if ( (int) $bag['total'] <= 0 || array() === $bag['buckets'] ) {
				continue;
			}
			$field = $bag['field'];
			$type  = (string) ( $field['type'] ?? '' );
			$title = (string) ( $field['label'] ?? $name );
			if ( $title === '' ) {
				$title = $name;
			}
			arsort( $bag['buckets'] );
			$labels = array_keys( $bag['buckets'] );
			$values = array_map( 'intval', array_values( $bag['buckets'] ) );
			// Cap long tails for readability.
			if ( count( $labels ) > 12 ) {
				$labels = array_slice( $labels, 0, 12 );
				$values = array_slice( $values, 0, 12 );
			}
			$chart = array(
				'name'       => $name,
				'title'      => $title,
				'type'       => $type,
				'type_label' => self::type_label( $type ),
				'total'      => (int) $bag['total'],
				'chart'      => ( 'nps' === $type || 'rating' === $type || 'scale' === $type || 'ranking' === $type ) ? 'bar' : 'doughnut',
				'labels'     => $labels,
				'values'     => $values,
			);
			if ( 'nps' === $type && array() !== $bag['nps'] ) {
				$chart['nps'] = self::nps_stats( $bag['nps'] );
				$chart['chart'] = 'bar';
				// Force 0–10 axis for NPS.
				$nps_buckets = array_fill( 0, 11, 0 );
				foreach ( $bag['nps'] as $score ) {
					$s = max( 0, min( 10, (int) $score ) );
					++$nps_buckets[ $s ];
				}
				$chart['labels'] = array_map( 'strval', range( 0, 10 ) );
				$chart['values'] = array_values( $nps_buckets );
			}
			$out[] = $chart;
		}
		return $out;
	}

	/**
	 * Resolve stored choice value to display label when possible.
	 *
	 * @param array<string, mixed> $field Field.
	 * @param string               $value Stored value.
	 * @return string
	 */
	private static function choice_label( array $field, $value ) {
		$value = (string) $value;
		if ( Thimbleform_Form_Config::OTHER_VALUE === $value ) {
			return method_exists( 'Thimbleform_Form_Config', 'other_choice_label' )
				? Thimbleform_Form_Config::other_choice_label( $field )
				: __( 'Other', 'thimbleform-pro' );
		}
		$options = isset( $field['options'] ) ? (string) $field['options'] : '';
		if ( $options !== '' && method_exists( 'Thimbleform_Form_Config', 'parse_choice_lines' ) ) {
			foreach ( Thimbleform_Form_Config::parse_choice_lines( $options ) as $row ) {
				if ( isset( $row['value'] ) && (string) $row['value'] === $value ) {
					return (string) ( $row['label'] !== '' ? $row['label'] : $value );
				}
			}
		}
		return $value;
	}

	/**
	 * @param array<string, int> $buckets Buckets.
	 * @param string             $key     Key.
	 */
	private static function bump( array &$buckets, $key ) {
		$key = trim( (string) $key );
		if ( $key === '' ) {
			$key = '(empty)';
		}
		if ( ! isset( $buckets[ $key ] ) ) {
			$buckets[ $key ] = 0;
		}
		++$buckets[ $key ];
	}

	/**
	 * @param array<int, int> $scores NPS scores.
	 * @return array{score:int,promoters:int,passives:int,detractors:int}
	 */
	private static function nps_stats( array $scores ) {
		$total = count( $scores );
		$prom  = 0;
		$pass  = 0;
		$det   = 0;
		foreach ( $scores as $s ) {
			$s = (int) $s;
			if ( $s >= 9 ) {
				++$prom;
			} elseif ( $s >= 7 ) {
				++$pass;
			} else {
				++$det;
			}
		}
		$score = $total > 0 ? (int) round( ( ( $prom - $det ) / $total ) * 100 ) : 0;
		return array(
			'score'      => $score,
			'promoters'  => $total > 0 ? (int) round( ( $prom / $total ) * 100 ) : 0,
			'passives'   => $total > 0 ? (int) round( ( $pass / $total ) * 100 ) : 0,
			'detractors' => $total > 0 ? (int) round( ( $det / $total ) * 100 ) : 0,
		);
	}

	/**
	 * @param string $type Type.
	 * @return string
	 */
	private static function type_label( $type ) {
		$map = array(
			'radio'      => __( 'Radio', 'thimbleform-pro' ),
			'select'     => __( 'Select', 'thimbleform-pro' ),
			'checkboxes' => __( 'Checkboxes', 'thimbleform-pro' ),
			'nps'        => __( 'NPS', 'thimbleform-pro' ),
			'rating'     => __( 'Rating', 'thimbleform-pro' ),
			'scale'      => __( 'Scale', 'thimbleform-pro' ),
			'matrix'     => __( 'Matrix', 'thimbleform-pro' ),
			'ranking'    => __( 'Ranking (1st place)', 'thimbleform-pro' ),
		);
		return isset( $map[ $type ] ) ? $map[ $type ] : $type;
	}

	/**
	 * @param int    $form_id Form ID.
	 * @param string $after   After.
	 * @param string $before  Before.
	 * @return array<int, int>
	 */
	private static function entry_ids( $form_id, $after, $before ) {
		$query_args = array(
			'post_type'              => Thimbleform_Submissions::POST_TYPE,
			'post_status'            => 'publish',
			'posts_per_page'         => self::MAX_ENTRIES,
			'fields'                 => 'ids',
			'orderby'                => 'date',
			'order'                  => 'DESC',
			'no_found_rows'          => true,
			'update_post_meta_cache' => true,
			'update_post_term_cache' => false,
			'meta_query'             => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				array(
					'key'   => Thimbleform_Submissions::META_FORM,
					'value' => (int) $form_id,
				),
			),
		);
		if ( $after !== '' || $before !== '' ) {
			$dq = array( 'inclusive' => true );
			if ( $after !== '' ) {
				$dq['after'] = $after;
			}
			if ( $before !== '' ) {
				$dq['before'] = $before;
			}
			$query_args['date_query'] = array( $dq );
		}
		$q = new WP_Query( $query_args );
		return is_array( $q->posts ) ? array_map( 'intval', $q->posts ) : array();
	}
}
