<?php
/**
 * Lead insights from real entry payloads.
 *
 * @package Thimbleform_Pro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Thimbleform_Pro_Lead_Insights {

	public static function init() {
		add_filter( 'thimbleform_entries_lead_insights', array( __CLASS__, 'render' ), 10, 2 );
		add_filter( 'thimbleform_dashboard_lead_insights', array( __CLASS__, 'render_dashboard' ), 10, 2 );
		add_filter( 'thimbleform_dashboard_work_pulse_extra', array( __CLASS__, 'render_work_pulse' ), 10, 2 );
		add_action( 'save_post_thimbleform_entry', array( __CLASS__, 'bust_cache' ) );
	}

	public static function bust_cache() {
		delete_transient( 'thimbleform_pro_lead_insights' );
		delete_transient( 'thimbleform_pro_lead_insights_v2' );
		delete_transient( 'thimbleform_pro_lead_insights_v3' );
		$ver = (int) get_option( 'thimbleform_pro_lead_insights_ver', 1 );
		update_option( 'thimbleform_pro_lead_insights_ver', $ver + 1, false );
	}

	/**
	 * @param string $html Empty.
	 * @param array  $ctx  Counts.
	 * @return string
	 */
	public static function render( $html, $ctx ) {
		$stats = self::compute(
			array(
				'form_id' => isset( $ctx['form_id'] ) ? (int) $ctx['form_id'] : 0,
				'after'   => isset( $ctx['after'] ) ? (string) $ctx['after'] : '',
				'before'  => isset( $ctx['before'] ) ? (string) $ctx['before'] : '',
				'range'   => isset( $ctx['range'] ) ? sanitize_key( (string) $ctx['range'] ) : '',
			)
		);
		$all   = isset( $ctx['all'] ) ? (int) $ctx['all'] : 0;
		$spam  = isset( $ctx['spam'] ) ? (int) $ctx['spam'] : 0;
		$legit = max( 0, $all - $spam );
		$spam_pct = $all > 0 ? round( ( $spam / $all ) * 100, 1 ) : 0;

		ob_start();
		?>
		<div class="thimbleform-entries-insights" data-thimbleform-lead-insights>
			<span class="thimbleform-entries-insights__domain"><?php echo esc_html( $stats['top_domain'] !== '' ? $stats['top_domain'] : '—' ); ?></span>
			<span class="thimbleform-entries-insights__label"><?php esc_html_e( 'Top email domain', 'thimbleform-pro' ); ?></span>
			<span class="thimbleform-entries-insights__extra">
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: avg filled fields, 2: peak hour, 3: spam percent */
						__( 'Avg filled %1$s · Peak %2$s · Spam %3$s%%', 'thimbleform-pro' ),
						number_format_i18n( $stats['avg_filled'], 1 ),
						$stats['peak_hour'],
						number_format_i18n( $spam_pct, 1 )
					)
				);
				?>
			</span>
			<span class="screen-reader-text">
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: legit, 2: spam */
						__( 'Legit %1$d, spam %2$d', 'thimbleform-pro' ),
						$legit,
						$spam
					)
				);
				?>
			</span>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Hot chip for the Free dashboard work pulse.
	 *
	 * @param string $html Empty.
	 * @param array  $ctx  Dashboard context.
	 * @return string
	 */
	public static function render_work_pulse( $html, $ctx ) {
		if ( ! class_exists( 'Thimbleform_Features' ) || ! Thimbleform_Features::can( Thimbleform_Features::LEAD_INSIGHTS ) ) {
			return (string) $html;
		}
		// The single-form view shows the full Lead insights panel instead.
		if ( ! empty( $ctx['form_id'] ) ) {
			return (string) $html;
		}

		$stats = self::compute(
			array(
				'form_id' => isset( $ctx['form_id'] ) ? (int) $ctx['form_id'] : 0,
				'after'   => isset( $ctx['after'] ) ? (string) $ctx['after'] : '',
				'before'  => isset( $ctx['before'] ) ? (string) $ctx['before'] : '',
				'range'   => isset( $ctx['range'] ) ? sanitize_key( (string) $ctx['range'] ) : '',
			)
		);
		$hot = isset( $stats['hot'] ) ? (int) $stats['hot'] : 0;
		if ( $hot <= 0 || ! class_exists( 'Thimbleform_Submissions' ) ) {
			return (string) $html;
		}

		$url = Thimbleform_Submissions::hub_url( array( 'thimbleform_status' => Thimbleform_Submissions::STATUS_NEW ) );

		ob_start();
		?>
		<a class="thimbleform-dash__pulse-item thimbleform-dash__pulse-item--hot" href="<?php echo esc_url( $url ); ?>" title="<?php esc_attr_e( 'Hot leads filled at least 80% of visible fields.', 'thimbleform-pro' ); ?>">
			<span class="thimbleform-dash__pulse-label"><?php esc_html_e( 'Hot leads', 'thimbleform-pro' ); ?></span>
			<span class="thimbleform-dash__pulse-value"><?php echo esc_html( number_format_i18n( $hot ) ); ?></span>
			<span class="thimbleform-dash__pulse-meta"><?php esc_html_e( 'Filled 80% of fields or more', 'thimbleform-pro' ); ?></span>
		</a>
		<?php
		return (string) $html . (string) ob_get_clean();
	}

	/**
	 * Dashboard Lead Insights card.
	 *
	 * @param string $html Empty.
	 * @param array  $ctx  Dashboard context.
	 * @return string
	 */
	public static function render_dashboard( $html, $ctx ) {
		$stats = self::compute(
			array(
				'form_id' => isset( $ctx['form_id'] ) ? (int) $ctx['form_id'] : 0,
				'after'   => isset( $ctx['after'] ) ? (string) $ctx['after'] : '',
				'before'  => isset( $ctx['before'] ) ? (string) $ctx['before'] : '',
				'range'   => isset( $ctx['range'] ) ? sanitize_key( (string) $ctx['range'] ) : '',
			)
		);
		$total = (int) ( $stats['hot'] + $stats['warm'] + $stats['cold'] );

		$form_id   = isset( $ctx['form_id'] ) ? (int) $ctx['form_id'] : 0;
		$inbox_url = class_exists( 'Thimbleform_Submissions' )
			? ( $form_id > 0 ? Thimbleform_Submissions::list_url( $form_id ) : Thimbleform_Submissions::hub_url() )
			: '';

		$domain_sum = array() !== $stats['domains'] ? array_sum( $stats['domains'] ) : 0;
		$mail_free  = isset( $stats['mail_free'] ) ? (int) $stats['mail_free'] : 0;
		$mail_work  = isset( $stats['mail_work'] ) ? (int) $stats['mail_work'] : 0;
		$mail_total = $mail_free + $mail_work;
		$mail_work_pct = $mail_total > 0 ? (int) round( ( $mail_work / $mail_total ) * 100 ) : 0;
		$weekdays   = isset( $stats['weekdays'] ) && is_array( $stats['weekdays'] ) ? $stats['weekdays'] : array_fill( 1, 7, 0 );
		$weekday_max = 0;
		foreach ( $weekdays as $c ) {
			$weekday_max = max( $weekday_max, (int) $c );
		}
		// Peak 4h window for the sources footer (Insights already shows peak hour).
		$slots     = array( 0, 4, 8, 12, 16, 20 );
		$best_slot = 0;
		$best_n    = -1;
		foreach ( $slots as $h ) {
			$bucket = 0;
			for ( $j = 0; $j < 4; $j++ ) {
				$bucket += isset( $stats['hours'][ $h + $j ] ) ? (int) $stats['hours'][ $h + $j ] : 0;
			}
			if ( $bucket > $best_n ) {
				$best_n    = $bucket;
				$best_slot = $h;
			}
		}

		$hot_pct  = $total > 0 ? (int) round( ( $stats['hot'] / $total ) * 100 ) : 0;
		$warm_pct = $total > 0 ? (int) round( ( $stats['warm'] / $total ) * 100 ) : 0;
		$cold_pct = $total > 0 ? max( 0, 100 - $hot_pct - $warm_pct ) : 0;
		$new_url  = class_exists( 'Thimbleform_Submissions' )
			? ( $form_id > 0
				? Thimbleform_Submissions::list_url( $form_id, Thimbleform_Submissions::STATUS_NEW )
				: Thimbleform_Submissions::hub_url( array( 'thimbleform_status' => Thimbleform_Submissions::STATUS_NEW ) ) )
			: $inbox_url;

		$has_sources = ( $mail_total > 0 ) || ( array() !== $stats['domains'] ) || ( $weekday_max > 0 );

		ob_start();
		?>
		<div class="thimbleform-dash__leads">
		<section class="thimbleform-dash__panel thimbleform-dash__panel--insights">
			<div class="thimbleform-dash__panel-head">
				<h2 class="thimbleform-dash__panel-title"><?php esc_html_e( 'Lead insights', 'thimbleform-pro' ); ?></h2>
				<span class="thimbleform-dash__panel-hint"><?php esc_html_e( 'Fill quality', 'thimbleform-pro' ); ?></span>
			</div>
			<div class="thimbleform-dash__insights">
				<div class="thimbleform-dash__insights-summary">
					<div class="thimbleform-dash__insights-stat thimbleform-dash__insights-stat--primary" title="<?php esc_attr_e( 'Hot leads filled at least 80% of visible fields.', 'thimbleform-pro' ); ?>">
						<span class="thimbleform-dash__insights-stat-value"><?php echo esc_html( number_format_i18n( $hot_pct ) . '%' ); ?></span>
						<span class="thimbleform-dash__insights-stat-label"><?php esc_html_e( 'Hot rate', 'thimbleform-pro' ); ?></span>
					</div>
					<div class="thimbleform-dash__insights-stat">
						<span class="thimbleform-dash__insights-stat-value"><?php echo esc_html( number_format_i18n( $stats['avg_filled'], 1 ) ); ?></span>
						<span class="thimbleform-dash__insights-stat-label"><?php esc_html_e( 'Avg fields filled', 'thimbleform-pro' ); ?></span>
					</div>
				</div>

				<?php if ( $total > 0 ) : ?>
					<div class="thimbleform-dash__insights-distribution">
						<div class="thimbleform-dash__insights-mix-bar" role="img" aria-label="<?php esc_attr_e( 'Lead quality distribution', 'thimbleform-pro' ); ?>">
							<?php if ( $hot_pct > 0 ) : ?>
								<span class="thimbleform-dash__insights-mix-seg thimbleform-dash__insights-mix-seg--hot" style="width: <?php echo esc_attr( (string) $hot_pct ); ?>%"></span>
							<?php endif; ?>
							<?php if ( $warm_pct > 0 ) : ?>
								<span class="thimbleform-dash__insights-mix-seg thimbleform-dash__insights-mix-seg--warm" style="width: <?php echo esc_attr( (string) $warm_pct ); ?>%"></span>
							<?php endif; ?>
							<?php if ( $cold_pct > 0 ) : ?>
								<span class="thimbleform-dash__insights-mix-seg thimbleform-dash__insights-mix-seg--cold" style="width: <?php echo esc_attr( (string) $cold_pct ); ?>%"></span>
							<?php endif; ?>
						</div>
						<ul class="thimbleform-dash__insights-breakdown">
							<li class="thimbleform-dash__insights-breakdown-row thimbleform-dash__insights-breakdown-row--hot">
								<span class="thimbleform-dash__insights-breakdown-icon" aria-hidden="true"><?php echo self::tier_icon( 'hot' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG ?></span>
								<span class="thimbleform-dash__insights-breakdown-label"><?php esc_html_e( 'Hot', 'thimbleform-pro' ); ?></span>
								<span class="thimbleform-dash__insights-breakdown-count"><?php echo esc_html( number_format_i18n( $stats['hot'] ) ); ?></span>
								<span class="thimbleform-dash__insights-breakdown-track" aria-hidden="true">
									<span class="thimbleform-dash__insights-breakdown-fill" style="width: <?php echo esc_attr( (string) max( 4, $hot_pct ) ); ?>%"></span>
								</span>
								<span class="thimbleform-dash__insights-breakdown-pct"><?php echo esc_html( number_format_i18n( $hot_pct ) . '%' ); ?></span>
							</li>
							<li class="thimbleform-dash__insights-breakdown-row thimbleform-dash__insights-breakdown-row--warm">
								<span class="thimbleform-dash__insights-breakdown-icon" aria-hidden="true"><?php echo self::tier_icon( 'warm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG ?></span>
								<span class="thimbleform-dash__insights-breakdown-label"><?php esc_html_e( 'Warm', 'thimbleform-pro' ); ?></span>
								<span class="thimbleform-dash__insights-breakdown-count"><?php echo esc_html( number_format_i18n( $stats['warm'] ) ); ?></span>
								<span class="thimbleform-dash__insights-breakdown-track" aria-hidden="true">
									<span class="thimbleform-dash__insights-breakdown-fill" style="width: <?php echo esc_attr( (string) max( 4, $warm_pct ) ); ?>%"></span>
								</span>
								<span class="thimbleform-dash__insights-breakdown-pct"><?php echo esc_html( number_format_i18n( $warm_pct ) . '%' ); ?></span>
							</li>
							<li class="thimbleform-dash__insights-breakdown-row thimbleform-dash__insights-breakdown-row--cold">
								<span class="thimbleform-dash__insights-breakdown-icon" aria-hidden="true"><?php echo self::tier_icon( 'cold' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG ?></span>
								<span class="thimbleform-dash__insights-breakdown-label"><?php esc_html_e( 'Cold', 'thimbleform-pro' ); ?></span>
								<span class="thimbleform-dash__insights-breakdown-count"><?php echo esc_html( number_format_i18n( $stats['cold'] ) ); ?></span>
								<span class="thimbleform-dash__insights-breakdown-track" aria-hidden="true">
									<span class="thimbleform-dash__insights-breakdown-fill" style="width: <?php echo esc_attr( (string) max( 4, $cold_pct ) ); ?>%"></span>
								</span>
								<span class="thimbleform-dash__insights-breakdown-pct"><?php echo esc_html( number_format_i18n( $cold_pct ) . '%' ); ?></span>
							</li>
						</ul>
					</div>
				<?php else : ?>
					<p class="thimbleform-dash__insights-empty"><?php esc_html_e( 'No leads in this range yet.', 'thimbleform-pro' ); ?></p>
				<?php endif; ?>

				<div class="thimbleform-dash__insights-foot">
					<ul class="thimbleform-dash__insights-meta">
						<li class="thimbleform-dash__insights-meta-item thimbleform-dash__insights-meta-item--peak">
							<?php
							echo esc_html(
								sprintf(
									/* translators: %s: peak hour */
									__( 'Peak %s', 'thimbleform-pro' ),
									$stats['peak_hour']
								)
							);
							?>
						</li>
						<li class="thimbleform-dash__insights-meta-item thimbleform-dash__insights-meta-item--rule"><?php esc_html_e( 'Hot = 80%+ filled', 'thimbleform-pro' ); ?></li>
						<?php if ( ! empty( $stats['capped'] ) ) : ?>
							<li class="thimbleform-dash__insights-meta-item thimbleform-dash__insights-meta-item--muted">
								<?php
								echo esc_html(
									sprintf(
										/* translators: %s: scanned entry count */
										__( 'Sampled %s latest', 'thimbleform-pro' ),
										number_format_i18n( (int) $stats['scanned'] )
									)
								);
								?>
							</li>
						<?php elseif ( ! empty( $stats['scanned'] ) ) : ?>
							<li class="thimbleform-dash__insights-meta-item thimbleform-dash__insights-meta-item--muted">
								<?php
								echo esc_html(
									sprintf(
										/* translators: %s: scanned entry count */
										_n( '%s lead', '%s leads', (int) $stats['scanned'], 'thimbleform-pro' ),
										number_format_i18n( (int) $stats['scanned'] )
									)
								);
								?>
							</li>
						<?php endif; ?>
					</ul>
					<?php if ( $stats['hot'] > 0 && $new_url !== '' ) : ?>
						<a class="thimbleform-btn thimbleform-btn--outline thimbleform-dash__insights-cta" href="<?php echo esc_url( $new_url ); ?>">
							<?php
							echo esc_html(
								sprintf(
									/* translators: %s: hot lead count */
									_n( 'Review %s hot lead', 'Review %s hot leads', (int) $stats['hot'], 'thimbleform-pro' ),
									number_format_i18n( (int) $stats['hot'] )
								)
							);
							?>
						</a>
					<?php elseif ( $inbox_url !== '' ) : ?>
						<a class="thimbleform-btn thimbleform-btn--outline thimbleform-dash__insights-cta" href="<?php echo esc_url( $inbox_url ); ?>">
							<?php esc_html_e( 'Open inbox', 'thimbleform-pro' ); ?>
						</a>
					<?php endif; ?>
				</div>
			</div>
		</section>

		<?php if ( $has_sources ) : ?>
		<section class="thimbleform-dash__panel thimbleform-dash__panel--sources">
			<div class="thimbleform-dash__panel-head">
				<h2 class="thimbleform-dash__panel-title"><?php esc_html_e( 'Lead sources', 'thimbleform-pro' ); ?></h2>
				<?php if ( $best_n > 0 ) : ?>
					<span class="thimbleform-dash__panel-hint">
						<?php
						echo esc_html(
							sprintf(
								/* translators: 1: time window, 2: lead count label */
								__( 'Best window %1$s · %2$s', 'thimbleform-pro' ),
								sprintf( '%02d:00–%02d:00', $best_slot, ( $best_slot + 4 ) % 24 ),
								sprintf(
									/* translators: %s: lead count */
									_n( '%s lead', '%s leads', $best_n, 'thimbleform-pro' ),
									number_format_i18n( $best_n )
								)
							)
						);
						?>
					</span>
				<?php else : ?>
					<span class="thimbleform-dash__panel-hint"><?php esc_html_e( 'Domains · weekdays', 'thimbleform-pro' ); ?></span>
				<?php endif; ?>
			</div>
			<div class="thimbleform-dash__sources thimbleform-dash__sources--strip">
				<?php if ( $mail_total > 0 ) : ?>
					<div class="thimbleform-dash__sources-block thimbleform-dash__sources-block--mix">
						<span class="thimbleform-dash__sources-label"><?php esc_html_e( 'Email mix', 'thimbleform-pro' ); ?></span>
						<div class="thimbleform-dash__mail-mix" role="img" aria-label="<?php esc_attr_e( 'Personal vs work email share', 'thimbleform-pro' ); ?>">
							<div class="thimbleform-dash__mail-mix-metrics">
								<div class="thimbleform-dash__mail-mix-metric thimbleform-dash__mail-mix-metric--work">
									<span class="thimbleform-dash__mail-mix-value"><?php echo esc_html( number_format_i18n( $mail_work_pct ) ); ?>%</span>
									<span class="thimbleform-dash__mail-mix-caption"><?php esc_html_e( 'Work', 'thimbleform-pro' ); ?></span>
								</div>
								<div class="thimbleform-dash__mail-mix-metric thimbleform-dash__mail-mix-metric--personal">
									<span class="thimbleform-dash__mail-mix-value"><?php echo esc_html( number_format_i18n( max( 0, 100 - $mail_work_pct ) ) ); ?>%</span>
									<span class="thimbleform-dash__mail-mix-caption"><?php esc_html_e( 'Personal', 'thimbleform-pro' ); ?></span>
								</div>
							</div>
							<span class="thimbleform-dash__mail-mix-track" aria-hidden="true">
								<span class="thimbleform-dash__mail-mix-seg thimbleform-dash__mail-mix-seg--work" style="width: <?php echo esc_attr( (string) $mail_work_pct ); ?>%"></span>
								<span class="thimbleform-dash__mail-mix-seg thimbleform-dash__mail-mix-seg--personal" style="width: <?php echo esc_attr( (string) max( 0, 100 - $mail_work_pct ) ); ?>%"></span>
							</span>
						</div>
					</div>
				<?php endif; ?>

				<?php if ( array() !== $stats['domains'] ) : ?>
					<div class="thimbleform-dash__sources-block thimbleform-dash__sources-block--domains">
						<span class="thimbleform-dash__sources-label"><?php esc_html_e( 'Top domains', 'thimbleform-pro' ); ?></span>
						<ol class="thimbleform-dash__domains">
							<?php
							$i          = 0;
							$domain_max = 0;
							foreach ( $stats['domains'] as $count ) {
								$domain_max = max( $domain_max, (int) $count );
							}
							foreach ( $stats['domains'] as $domain => $count ) :
								if ( $i >= 4 ) {
									break;
								}
								++$i;
								$count = (int) $count;
								$pct   = $domain_sum > 0 ? (int) round( ( $count / $domain_sum ) * 100 ) : 0;
								$bar   = $domain_max > 0 ? (int) round( ( $count / $domain_max ) * 100 ) : 0;
								if ( $count > 0 && $bar < 12 ) {
									$bar = 12;
								}
								?>
								<li class="thimbleform-dash__domains-item<?php echo 1 === $i ? ' is-lead' : ''; ?>">
									<span class="thimbleform-dash__domains-rank"><?php echo esc_html( (string) $i ); ?></span>
									<span class="thimbleform-dash__domains-name"><?php echo esc_html( (string) $domain ); ?></span>
									<span class="thimbleform-dash__domains-track" aria-hidden="true">
										<span class="thimbleform-dash__domains-fill" style="width: <?php echo esc_attr( (string) $bar ); ?>%"></span>
									</span>
									<span class="thimbleform-dash__domains-pct"><?php echo esc_html( number_format_i18n( $pct ) . '%' ); ?></span>
								</li>
							<?php endforeach; ?>
						</ol>
					</div>
				<?php endif; ?>

				<?php if ( $weekday_max > 0 ) : ?>
					<div class="thimbleform-dash__sources-block thimbleform-dash__sources-block--week">
						<span class="thimbleform-dash__sources-label"><?php esc_html_e( 'By weekday', 'thimbleform-pro' ); ?></span>
						<ul class="thimbleform-dash__weekdays">
							<?php
							$day_labels = array(
								1 => __( 'Mon', 'thimbleform-pro' ),
								2 => __( 'Tue', 'thimbleform-pro' ),
								3 => __( 'Wed', 'thimbleform-pro' ),
								4 => __( 'Thu', 'thimbleform-pro' ),
								5 => __( 'Fri', 'thimbleform-pro' ),
								6 => __( 'Sat', 'thimbleform-pro' ),
								7 => __( 'Sun', 'thimbleform-pro' ),
							);
							foreach ( $day_labels as $dow => $label ) :
								$n       = isset( $weekdays[ $dow ] ) ? (int) $weekdays[ $dow ] : 0;
								$pct     = $weekday_max > 0 ? (int) round( ( $n / $weekday_max ) * 100 ) : 0;
								$is_peak = ( $n > 0 && $n === $weekday_max );
								?>
								<li class="thimbleform-dash__weekdays-item<?php echo $is_peak ? ' is-peak' : ''; ?>" title="<?php echo esc_attr( number_format_i18n( $n ) ); ?>">
									<span class="thimbleform-dash__weekdays-bar" aria-hidden="true">
										<span class="thimbleform-dash__weekdays-fill" style="height: <?php echo esc_attr( (string) max( $n > 0 ? 14 : 0, $pct ) ); ?>%"></span>
									</span>
									<span class="thimbleform-dash__weekdays-label"><?php echo esc_html( $label ); ?></span>
								</li>
							<?php endforeach; ?>
						</ul>
					</div>
				<?php endif; ?>
			</div>
		</section>
		<?php endif; ?>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Hot / warm / cold tier icons.
	 *
	 * @param string $tier hot|warm|cold.
	 * @return string
	 */
	private static function tier_icon( $tier ) {
		$tier  = sanitize_key( (string) $tier );
		$attrs = 'width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"';
		if ( 'hot' === $tier ) {
			return '<svg ' . $attrs . '><path d="M8.5 14.5A2.5 2.5 0 0 0 11 12c0-1.38-.5-2-1-3-1.072-2.143-.224-4.054 2-6 .5 2.5 2 4.9 4 6.5 2 1.6 3 3.5 3 5.5a7 7 0 1 1-14 0c0-1.153.433-2.294 1-3a2.5 2.5 0 0 0 2.5 2.5z"/></svg>';
		}
		if ( 'warm' === $tier ) {
			return '<svg ' . $attrs . '><circle cx="12" cy="12" r="4"/><path d="M12 2v2"/><path d="M12 20v2"/><path d="m4.93 4.93 1.41 1.41"/><path d="m17.66 17.66 1.41 1.41"/><path d="M2 12h2"/><path d="M20 12h2"/><path d="m6.34 17.66-1.41 1.41"/><path d="m19.07 4.93-1.41 1.41"/></svg>';
		}
		// Cold — asterisk snowflake (reads clean on the blue badge).
		return '<svg ' . $attrs . '><path d="M12 3v18"/><path d="M3 12h18"/><path d="m5.6 5.6 12.8 12.8"/><path d="M18.4 5.6 5.6 18.4"/></svg>';
	}

	/**
	 * @param array{form_id?:int,after?:string,before?:string,range?:string} $args Scope filters.
	 * @return array{top_domain:string,avg_filled:float,peak_hour:string,hot:int,warm:int,cold:int,domains:array<string,int>,hours:array<int,int>,scanned:int,capped:bool}
	 */
	public static function compute( array $args = array() ) {
		$form_id = isset( $args['form_id'] ) ? (int) $args['form_id'] : 0;
		$after   = isset( $args['after'] ) ? (string) $args['after'] : '';
		$before  = isset( $args['before'] ) ? (string) $args['before'] : '';
		$range   = isset( $args['range'] ) ? sanitize_key( (string) $args['range'] ) : '';

		$ver       = (int) get_option( 'thimbleform_pro_lead_insights_ver', 1 );
		$cache_key = 'thimbleform_pro_li_' . $ver . '_' . md5(
			wp_json_encode(
				array(
					'f' => $form_id,
					'a' => $after,
					'b' => $before,
					'r' => $range,
					'v' => 5,
				)
			)
		);
		$cached = get_transient( $cache_key );
		if ( is_array( $cached ) && isset( $cached['hot'], $cached['domains'], $cached['hours'], $cached['scanned'], $cached['weekdays'], $cached['mail_free'] ) ) {
			return $cached;
		}

		$per_page = 200;
		$max_scan = (int) apply_filters( 'thimbleform_pro_lead_insights_max_scan', 5000 );
		$max_scan = max( $per_page, min( 20000, $max_scan ) );

		$query_args = array(
			'post_type'              => class_exists( 'Thimbleform_Submissions' ) ? Thimbleform_Submissions::POST_TYPE : 'thimbleform_entry',
			'post_status'            => 'publish',
			'posts_per_page'         => $per_page,
			'orderby'                => 'date',
			'order'                  => 'DESC',
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'update_post_meta_cache' => true,
			'update_post_term_cache' => false,
		);

		if ( $form_id > 0 && class_exists( 'Thimbleform_Submissions' ) ) {
			$query_args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				array(
					'key'   => Thimbleform_Submissions::META_FORM,
					'value' => $form_id,
				),
			);
		}

		$date_query = array();
		if ( $after !== '' && 'all' !== $range ) {
			$date_query['after'] = $after;
		}
		if ( $before !== '' && 'all' !== $range ) {
			$date_query['before'] = $before;
		}
		if ( array() !== $date_query ) {
			$date_query['inclusive']  = true;
			$query_args['date_query'] = array( $date_query );
		}

		$domains   = array();
		$filled_n  = array();
		$hot       = 0;
		$warm      = 0;
		$cold      = 0;
		$hours     = array_fill( 0, 24, 0 );
		$weekdays  = array_fill( 1, 7, 0 );
		$mail_free = 0;
		$mail_work = 0;
		$scanned   = 0;
		$capped    = false;
		$meta_data = class_exists( 'Thimbleform_Submissions' ) ? Thimbleform_Submissions::META_DATA : '_thimbleform_payload';
		$page      = 1;

		while ( $scanned < $max_scan ) {
			$query_args['paged'] = $page;
			$query               = new WP_Query( $query_args );
			$ids                 = is_array( $query->posts ) ? $query->posts : array();
			if ( array() === $ids ) {
				break;
			}

			foreach ( $ids as $entry_id ) {
				$entry_id = (int) $entry_id;
				++$scanned;
				if ( $scanned > $max_scan ) {
					$capped = true;
					break 2;
				}
				if ( class_exists( 'Thimbleform_Submissions' ) && Thimbleform_Submissions::STATUS_SPAM === Thimbleform_Submissions::get_status( $entry_id ) ) {
					continue;
				}
				$data = get_post_meta( $entry_id, $meta_data, true );
				if ( ! is_array( $data ) ) {
					$data = array();
				}
				$filled = 0;
				$total  = 0;
				foreach ( $data as $value ) {
					++$total;
					if ( self::is_filled( $value ) ) {
						++$filled;
						if ( is_string( $value ) && is_email( $value ) ) {
							$parts = explode( '@', strtolower( $value ) );
							if ( isset( $parts[1] ) && $parts[1] !== '' ) {
								$dom             = $parts[1];
								$domains[ $dom ] = isset( $domains[ $dom ] ) ? $domains[ $dom ] + 1 : 1;
								if ( self::is_free_mail_domain( $dom ) ) {
									++$mail_free;
								} else {
									++$mail_work;
								}
							}
						}
					}
				}
				if ( $total > 0 ) {
					$ratio      = $filled / $total;
					$filled_n[] = $filled;
					if ( $ratio >= 0.8 ) {
						++$hot;
					} elseif ( $ratio >= 0.5 ) {
						++$warm;
					} else {
						++$cold;
					}
				}
				$ts = get_post_time( 'U', true, $entry_id );
				if ( $ts ) {
					$h = (int) wp_date( 'G', $ts );
					if ( isset( $hours[ $h ] ) ) {
						++$hours[ $h ];
					}
					$dow = (int) wp_date( 'N', $ts ); // 1 Mon … 7 Sun.
					if ( $dow >= 1 && $dow <= 7 ) {
						++$weekdays[ $dow ];
					}
				}
			}

			if ( count( $ids ) < $per_page ) {
				break;
			}
			++$page;
			// Soft stop if we hit the scan budget mid-batch.
			if ( $scanned >= $max_scan ) {
				$capped = true;
				break;
			}
		}

		arsort( $domains );
		$top_domain = '';
		if ( array() !== $domains ) {
			$keys       = array_keys( $domains );
			$top_domain = (string) $keys[0];
			// Keep top domains only for the sources panel.
			$domains = array_slice( $domains, 0, 12, true );
		}
		$avg_filled = array() !== $filled_n ? array_sum( $filled_n ) / count( $filled_n ) : 0.0;
		$peak_h     = 0;
		$peak_c     = -1;
		foreach ( $hours as $h => $c ) {
			if ( $c > $peak_c ) {
				$peak_c = $c;
				$peak_h = $h;
			}
		}
		$peak_label = $peak_c > 0
			? sprintf(
				/* translators: %d: hour 0-23 */
				__( '%02d:00', 'thimbleform-pro' ),
				$peak_h
			)
			: '—';

		$out = array(
			'top_domain' => $top_domain,
			'avg_filled' => round( $avg_filled, 1 ),
			'peak_hour'  => $peak_label,
			'hot'        => $hot,
			'warm'       => $warm,
			'cold'       => $cold,
			'domains'    => $domains,
			'hours'      => $hours,
			'weekdays'   => $weekdays,
			'mail_free'  => $mail_free,
			'mail_work'  => $mail_work,
			'scanned'    => $scanned,
			'capped'     => $capped,
		);
		set_transient( $cache_key, $out, 10 * MINUTE_IN_SECONDS );
		return $out;
	}

	/**
	 * Common consumer inbox domains (personal vs work signal).
	 *
	 * @param string $domain Email domain.
	 * @return bool
	 */
	private static function is_free_mail_domain( $domain ) {
		$domain = strtolower( (string) $domain );
		$free   = array(
			'gmail.com',
			'googlemail.com',
			'yahoo.com',
			'yahoo.co.uk',
			'hotmail.com',
			'outlook.com',
			'live.com',
			'msn.com',
			'icloud.com',
			'me.com',
			'mac.com',
			'aol.com',
			'proton.me',
			'protonmail.com',
			'gmx.com',
			'gmx.net',
			'mail.ru',
			'yandex.ru',
			'yandex.com',
			'bk.ru',
			'inbox.ru',
			'list.ru',
		);
		return in_array( $domain, $free, true );
	}

	/**
	 * @param mixed $value Value.
	 * @return bool
	 */
	private static function is_filled( $value ) {
		if ( is_bool( $value ) ) {
			return $value;
		}
		if ( is_array( $value ) ) {
			return array() !== $value;
		}
		return '' !== trim( (string) $value );
	}
}
