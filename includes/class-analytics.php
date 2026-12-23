<?php
/**
 * Form view tracking + conversion analytics.
 *
 * @package Thimbleform_Pro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Thimbleform_Pro_Analytics {

	const TABLE_VERSION = '1.0.0';
	const TABLE_OPT     = 'thimbleform_pro_views_db_version';
	const ACTION        = 'thimbleform_track_view';
	const COOKIE_PREFIX = 'nf_view_';

	public static function init() {
		self::maybe_install_table();
		add_action( 'wp_ajax_' . self::ACTION, array( __CLASS__, 'ajax_track' ) );
		add_action( 'wp_ajax_nopriv_' . self::ACTION, array( __CLASS__, 'ajax_track' ) );
		add_action( 'thimbleform_enqueue_front', array( __CLASS__, 'enqueue_tracker' ) );
		add_filter( 'thimbleform_dashboard_conversion_kpi', array( __CLASS__, 'conversion_kpi' ), 10, 2 );
		add_filter( 'thimbleform_dashboard_chart_metrics', array( __CLASS__, 'chart_metrics' ), 10, 2 );
		add_filter( 'thimbleform_dashboard_chart_data', array( __CLASS__, 'chart_data' ), 10, 2 );
		add_filter( 'thimbleform_dashboard_chart_empty', array( __CLASS__, 'chart_empty' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin' ) );
	}

	/**
	 * @return string
	 */
	public static function table_name() {
		global $wpdb;
		return $wpdb->prefix . 'thimbleform_form_views';
	}

	public static function maybe_install_table() {
		if ( self::TABLE_VERSION === get_option( self::TABLE_OPT ) ) {
			return;
		}
		global $wpdb;
		$table   = self::table_name();
		$charset = $wpdb->get_charset_collate();
		$sql     = "CREATE TABLE {$table} (
			form_id bigint(20) unsigned NOT NULL,
			view_date date NOT NULL,
			views bigint(20) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (form_id, view_date),
			KEY view_date (view_date)
		) {$charset};";
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
		update_option( self::TABLE_OPT, self::TABLE_VERSION, false );
	}

	public static function enqueue_tracker() {
		wp_enqueue_script(
			'thimbleform-pro-analytics',
			THIMBLEFORM_PRO_URL . 'assets/front-analytics.js',
			array( 'thimbleform-front' ),
			THIMBLEFORM_PRO_VERSION,
			true
		);
		wp_localize_script(
			'thimbleform-pro-analytics',
			'thimbleformProAnalytics',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'action'  => self::ACTION,
				'nonce'   => wp_create_nonce( self::ACTION ),
			)
		);
	}

	/**
	 * @param string $hook Hook.
	 */
	public static function enqueue_admin( $hook ) {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'thimbleform-dashboard' !== $page && false === strpos( (string) $hook, 'thimbleform-dashboard' ) ) {
			return;
		}
		wp_enqueue_script(
			'thimbleform-pro-dashboard',
			THIMBLEFORM_PRO_URL . 'assets/admin-dashboard.js',
			array( 'thimbleform-dashboard-chart' ),
			(string) filemtime( THIMBLEFORM_PRO_PATH . 'assets/admin-dashboard.js' ) ?: THIMBLEFORM_PRO_VERSION,
			true
		);
	}

	public static function ajax_track() {
		check_ajax_referer( self::ACTION, 'nonce' );

		// Admin form preview must never inflate conversion views.
		if ( ! empty( $_POST['preview'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked above.
			wp_send_json_success( array( 'skipped' => 'preview' ) );
		}
		$ref = isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( wp_unslash( (string) $_SERVER['HTTP_REFERER'] ) ) : '';
		if ( $ref && false !== strpos( $ref, 'action=thimbleform_preview' ) ) {
			wp_send_json_success( array( 'skipped' => 'preview' ) );
		}

		$form_id = isset( $_POST['form_id'] ) ? (int) $_POST['form_id'] : 0;
		if ( $form_id <= 0 || ! class_exists( 'Thimbleform_Post_Type' ) || Thimbleform_Post_Type::POST_TYPE !== get_post_type( $form_id ) ) {
			wp_send_json_error( array( 'message' => 'invalid' ), 400 );
		}

		$cookie = self::COOKIE_PREFIX . $form_id;
		if ( ! empty( $_COOKIE[ $cookie ] ) ) {
			wp_send_json_success( array( 'deduped' => true ) );
		}

		self::increment_view( $form_id );
		$expires = time() + DAY_IN_SECONDS;
		if ( ! headers_sent() ) {
			setcookie( $cookie, '1', $expires, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN, is_ssl(), true );
		}
		$_COOKIE[ $cookie ] = '1';

		wp_send_json_success( array( 'tracked' => true ) );
	}

	/**
	 * @param int $form_id Form ID.
	 */
	public static function increment_view( $form_id ) {
		global $wpdb;
		$form_id = (int) $form_id;
		$day     = gmdate( 'Y-m-d', current_time( 'timestamp' ) );
		$table   = self::table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb->prefix.
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$table} (form_id, view_date, views) VALUES (%d, %s, 1)
				ON DUPLICATE KEY UPDATE views = views + 1",
				$form_id,
				$day
			)
		);
	}

	/**
	 * Normalize to Y-m-d (dashboard may pass datetime).
	 *
	 * @param string $raw Date or datetime.
	 * @return string
	 */
	public static function normalize_date( $raw ) {
		$raw = trim( (string) $raw );
		if ( '' === $raw ) {
			return '';
		}
		return substr( $raw, 0, 10 );
	}

	/**
	 * @param string $after   Y-m-d or datetime (empty = no day skeleton).
	 * @param string $before  Y-m-d or datetime.
	 * @param int    $form_id Form ID (0 = all accessible).
	 * @return array<string, int>
	 */
	public static function daily_views( $after, $before, $form_id = 0 ) {
		global $wpdb;
		$table   = self::table_name();
		$form_id = (int) $form_id;
		$after   = self::normalize_date( $after );
		$before  = self::normalize_date( $before );
		if ( '' === $before ) {
			$before = gmdate( 'Y-m-d' );
		}

		$days = array();
		if ( '' !== $after ) {
			$cursor = strtotime( $after . ' 12:00:00' );
			$end    = strtotime( $before . ' 12:00:00' );
			while ( $cursor && $end && $cursor <= $end ) {
				$days[ gmdate( 'Y-m-d', $cursor ) ] = 0;
				$cursor += DAY_IN_SECONDS;
			}
		}

		$sql_after  = '' !== $after ? $after : '1970-01-01';
		$sql_before = $before;

		if ( $form_id > 0 ) {
			if (
				is_admin()
				&& class_exists( 'Thimbleform_Submissions' )
				&& ! Thimbleform_Submissions::user_can_manage_form_entries( $form_id )
			) {
				return $days;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb->prefix.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT view_date, views FROM {$table} WHERE form_id = %d AND view_date >= %s AND view_date <= %s",
					$form_id,
					$sql_after,
					$sql_before
				),
				ARRAY_A
			);
		} else {
			$form_ids = null;
			if ( is_admin() && class_exists( 'Thimbleform_Submissions' ) ) {
				$form_ids = Thimbleform_Submissions::accessible_form_ids();
			}
			if ( is_array( $form_ids ) ) {
				if ( array() === $form_ids ) {
					return $days;
				}
				$placeholders = implode( ',', array_fill( 0, count( $form_ids ), '%d' ) );
				$params       = array_merge( array_map( 'intval', $form_ids ), array( $sql_after, $sql_before ) );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- dynamic IN() list; table from prefix.
				$rows = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT view_date, SUM(views) AS views FROM {$table} WHERE form_id IN ({$placeholders}) AND view_date >= %s AND view_date <= %s GROUP BY view_date",
						...$params
					),
					ARRAY_A
				);
			} else {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb->prefix.
				$rows = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT view_date, SUM(views) AS views FROM {$table} WHERE view_date >= %s AND view_date <= %s GROUP BY view_date",
						$sql_after,
						$sql_before
					),
					ARRAY_A
				);
			}
		}

		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$d = isset( $row['view_date'] ) ? self::normalize_date( (string) $row['view_date'] ) : '';
				if ( '' === $d ) {
					continue;
				}
				if ( ! isset( $days[ $d ] ) && '' !== $after ) {
					continue;
				}
				$days[ $d ] = (int) $row['views'];
			}
		}
		ksort( $days );
		return $days;
	}

	/**
	 * Non-spam submissions for conversion math (aligned with views ACL).
	 *
	 * @param string $after   After.
	 * @param string $before  Before.
	 * @param int    $form_id Form ID.
	 * @return int
	 */
	private static function conversion_submissions( $after, $before, $form_id = 0 ) {
		if ( ! class_exists( 'Thimbleform_Submissions' ) ) {
			return 0;
		}
		$args = array(
			'after'        => (string) $after,
			'before'       => (string) $before,
			'exclude_spam' => true,
		);
		$form_id = (int) $form_id;
		if ( $form_id > 0 ) {
			$args['form_id'] = $form_id;
		}
		return (int) Thimbleform_Submissions::count_entries( $args );
	}

	/**
	 * @param array<string, int> $daily Daily map.
	 * @return int
	 */
	public static function sum_daily( array $daily ) {
		$sum = 0;
		foreach ( $daily as $value ) {
			if ( null === $value ) {
				continue;
			}
			$sum += (int) $value;
		}
		return $sum;
	}

	/**
	 * Period conversion from days where views are complete (subs ≤ views).
	 *
	 * @param array<string, int> $subs  Daily non-spam submissions.
	 * @param array<string, int> $views Daily views.
	 * @return array{rate:float|null,subs:int,views:int,days:int}
	 */
	private static function reliable_period_rate( array $subs, array $views ) {
		$sum_subs  = 0;
		$sum_views = 0;
		$days      = 0;
		foreach ( $views as $day => $view_n ) {
			$view_n = (int) $view_n;
			$sub_n  = isset( $subs[ $day ] ) ? (int) $subs[ $day ] : 0;
			if ( $view_n <= 0 || $sub_n > $view_n ) {
				continue;
			}
			$sum_subs  += $sub_n;
			$sum_views += $view_n;
			++$days;
		}
		return array(
			'rate'  => $sum_views > 0 ? round( ( $sum_subs / $sum_views ) * 100, 1 ) : null,
			'subs'  => $sum_subs,
			'views' => $sum_views,
			'days'  => $days,
		);
	}

	/**
	 * @param string $html KPI HTML.
	 * @param array  $ctx  Context.
	 * @return string
	 */
	public static function conversion_kpi( $html, $ctx ) {
		$after   = isset( $ctx['after'] ) ? (string) $ctx['after'] : '';
		$before  = isset( $ctx['before'] ) ? (string) $ctx['before'] : gmdate( 'Y-m-d' );
		$form_id = isset( $ctx['form_id'] ) ? (int) $ctx['form_id'] : 0;
		$days    = isset( $ctx['days'] ) ? (int) $ctx['days'] : 0;
		$range   = isset( $ctx['range'] ) ? (string) $ctx['range'] : '30';

		$total       = self::conversion_submissions( $after, $before, $form_id );
		$views_daily = self::daily_views( $after, $before, $form_id );
		$views       = self::sum_daily( $views_daily );
		$subs_daily  = array();
		if ( class_exists( 'Thimbleform_Submissions' ) ) {
			$subs_daily = Thimbleform_Submissions::daily_counts(
				$after,
				$before,
				$form_id,
				array( 'exclude_spam' => true )
			);
		}

		$overall_ok = $views > 0 && $total <= $views;
		$rate       = null;
		$meta       = '';
		$tip        = __( 'Conversion = non-spam submissions ÷ form views (unique per visitor per day).', 'thimbleform-pro' );

		if ( $overall_ok ) {
			$rate = round( ( $total / $views ) * 100, 1 );
			$meta = sprintf(
				/* translators: 1: submissions, 2: views */
				__( '%1$s submissions · %2$s views', 'thimbleform-pro' ),
				number_format_i18n( $total ),
				number_format_i18n( $views )
			);
		} else {
			// Historical submissions before view tracking — use only complete days (matches chart).
			$partial = self::reliable_period_rate( $subs_daily, $views_daily );
			if ( null !== $partial['rate'] ) {
				$rate = $partial['rate'];
				$meta = sprintf(
					/* translators: 1: submissions, 2: views, 3: day count */
					__( '%1$s / %2$s on %3$s tracked days', 'thimbleform-pro' ),
					number_format_i18n( $partial['subs'] ),
					number_format_i18n( $partial['views'] ),
					number_format_i18n( $partial['days'] )
				);
				$tip .= ' ' . __( 'Older submissions without matching views are excluded.', 'thimbleform-pro' );
			}
		}

		// Without a reliable rate the card would only say "n/a".
		if ( null === $rate ) {
			return (string) $html;
		}

		$prev_after  = '';
		$prev_before = '';
		$after_day   = self::normalize_date( $after );
		if ( $days > 0 && '' !== $after_day ) {
			$prev_before = gmdate( 'Y-m-d', strtotime( $after_day . ' 12:00:00' ) - DAY_IN_SECONDS );
			$prev_after  = gmdate( 'Y-m-d', strtotime( $prev_before . ' 12:00:00' ) - ( ( $days - 1 ) * DAY_IN_SECONDS ) );
		}
		$prev_rate = null;
		if ( $prev_after && $prev_before ) {
			$prev_views_daily = self::daily_views( $prev_after, $prev_before, $form_id );
			$prev_subs_daily  = class_exists( 'Thimbleform_Submissions' )
				? Thimbleform_Submissions::daily_counts(
					$prev_after . ' 00:00:00',
					$prev_before . ' 23:59:59',
					$form_id,
					array( 'exclude_spam' => true )
				)
				: array();
			$prev_views = self::sum_daily( $prev_views_daily );
			$prev_subs  = self::conversion_submissions( $prev_after . ' 00:00:00', $prev_before . ' 23:59:59', $form_id );
			if ( $prev_views > 0 && $prev_subs <= $prev_views ) {
				$prev_rate = round( ( $prev_subs / $prev_views ) * 100, 1 );
			} else {
				$prev_partial = self::reliable_period_rate( $prev_subs_daily, $prev_views_daily );
				$prev_rate    = $prev_partial['rate'];
			}
		}

		$delta_html = '';
		if ( null !== $rate && null !== $prev_rate && 'all' !== $range ) {
			$diff       = round( $rate - $prev_rate, 1 );
			$class      = $diff > 0 ? 'thimbleform-dash__kpi-meta--up' : ( $diff < 0 ? 'thimbleform-dash__kpi-meta--down' : '' );
			$delta_html = '<span class="thimbleform-dash__kpi-meta ' . esc_attr( $class ) . '">'
				. esc_html( ( $diff > 0 ? '+' : '' ) . number_format_i18n( $diff, 1 ) . ' pp' )
				. ' <span>' . esc_html__( 'vs previous period', 'thimbleform-pro' ) . '</span></span>';
		}

		$kpi_class = 'thimbleform-dash__kpi';
		if ( ! $overall_ok ) {
			$kpi_class .= ' thimbleform-dash__kpi--partial';
		}

		$value_html = esc_html( number_format_i18n( $rate, 1 ) . '%' );

		ob_start();
		?>
		<article class="<?php echo esc_attr( $kpi_class ); ?>" title="<?php echo esc_attr( $tip ); ?>">
			<span class="thimbleform-dash__kpi-label"><?php esc_html_e( 'Conversion', 'thimbleform-pro' ); ?></span>
			<span class="thimbleform-dash__kpi-value"><?php echo $value_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above ?></span>
			<span class="thimbleform-dash__kpi-meta"><?php echo esc_html( $meta ); ?></span>
			<?php echo $delta_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		</article>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * @param string $html Metrics nav.
	 * @param array  $ctx  Context.
	 * @return string
	 */
	public static function chart_metrics( $html, $ctx ) {
		ob_start();
		?>
		<nav class="thimbleform-dash__metrics" aria-label="<?php esc_attr_e( 'Chart metric', 'thimbleform-pro' ); ?>" data-thimbleform-pro-metrics>
			<button type="button" class="thimbleform-dash__metric is-active" data-thimbleform-pro-metric="submissions"><?php esc_html_e( 'Submissions', 'thimbleform-pro' ); ?></button>
			<button type="button" class="thimbleform-dash__metric" data-thimbleform-pro-metric="views"><?php esc_html_e( 'Views', 'thimbleform-pro' ); ?></button>
			<button type="button" class="thimbleform-dash__metric" data-thimbleform-pro-metric="conversion"><?php esc_html_e( 'Conversion', 'thimbleform-pro' ); ?></button>
		</nav>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * @param bool  $empty Empty.
	 * @param array $ctx   Context.
	 * @return bool
	 */
	public static function chart_empty( $empty, $ctx ) {
		if ( ! $empty ) {
			return false;
		}
		$after   = isset( $ctx['after'] ) ? (string) $ctx['after'] : '';
		$before  = isset( $ctx['before'] ) ? (string) $ctx['before'] : gmdate( 'Y-m-d' );
		$form_id = isset( $ctx['form_id'] ) ? (int) $ctx['form_id'] : 0;
		$views   = self::sum_daily( self::daily_views( $after, $before, $form_id ) );
		return 0 === $views;
	}

	/**
	 * @param string $html Extra HTML.
	 * @param array  $ctx  Context.
	 * @return string
	 */
	public static function chart_data( $html, $ctx ) {
		$after   = isset( $ctx['after'] ) ? (string) $ctx['after'] : '';
		$before  = isset( $ctx['before'] ) ? (string) $ctx['before'] : gmdate( 'Y-m-d' );
		$form_id = isset( $ctx['form_id'] ) ? (int) $ctx['form_id'] : 0;
		$subs    = isset( $ctx['daily'] ) && is_array( $ctx['daily'] ) ? $ctx['daily'] : array();

		// Conversion numerator excludes spam; keep activity series from dashboard ctx.
		$conv_subs = $subs;
		if ( class_exists( 'Thimbleform_Submissions' ) ) {
			$conv_subs = Thimbleform_Submissions::daily_counts(
				$after,
				$before,
				$form_id,
				array( 'exclude_spam' => true )
			);
		}

		$views = self::daily_views( $after, $before, $form_id );

		// Align view days to submission series keys when present.
		$align_to = array() !== $subs ? $subs : $conv_subs;
		if ( array() !== $align_to ) {
			$aligned = array();
			foreach ( $align_to as $day => $_ ) {
				$aligned[ $day ] = isset( $views[ $day ] ) ? (int) $views[ $day ] : 0;
			}
			$views = $aligned;
			if ( array() === $subs ) {
				$subs = $aligned;
				foreach ( $subs as $day => $_ ) {
					$subs[ $day ] = isset( $conv_subs[ $day ] ) ? (int) $conv_subs[ $day ] : 0;
				}
			}
		}

		$conv = array();
		foreach ( $views as $day => $v ) {
			$v     = (int) $v;
			$count = isset( $conv_subs[ $day ] ) ? (int) $conv_subs[ $day ] : 0;
			// Unreliable days stay null so avg/peak ignore them (never force 0%).
			$conv[ $day ] = ( $v > 0 && $count <= $v ) ? round( ( $count / $v ) * 100, 1 ) : null;
		}

		$series = array(
			'submissions' => self::series_payload( $subs, __( 'Submissions', 'thimbleform-pro' ) ),
			'views'       => self::series_payload( $views, __( 'Views', 'thimbleform-pro' ) ),
			'conversion'  => self::series_payload( $conv, __( 'Conversion %', 'thimbleform-pro' ), true ),
		);

		return '<script type="application/json" data-thimbleform-pro-chart>' . wp_json_encode( $series ) . '</script>';
	}

	/**
	 * @param array<string, float|int|null> $daily Daily.
	 * @param string                        $label Label.
	 * @param bool                          $pct   Percent series.
	 * @return array<string, mixed>
	 */
	private static function series_payload( array $daily, $label, $pct = false ) {
		$peak     = null;
		$peak_day = '';
		$sum      = 0.0;
		$n        = 0;
		$values   = array();
		foreach ( $daily as $day => $value ) {
			if ( null === $value ) {
				$values[] = null;
				continue;
			}
			$value    = (float) $value;
			$values[] = $value;
			$sum     += $value;
			++$n;
			if ( null === $peak || $value >= $peak ) {
				$peak     = $value;
				$peak_day = (string) $day;
			}
		}
		$avg    = $n > 0 ? $sum / $n : null;
		$labels = array_keys( $daily );
		return array(
			'label'    => $label,
			'unit'     => $pct ? 'percent' : 'count',
			'labels'   => $labels,
			'values'   => $values,
			'peak'     => null === $peak
				? null
				: ( $pct ? number_format_i18n( $peak, 1 ) . '%' : number_format_i18n( (int) $peak ) ),
			'peak_day' => $peak_day,
			'avg'      => null === $avg
				? null
				: ( $pct ? number_format_i18n( $avg, 1 ) . '%' : number_format_i18n( $avg, 1 ) ),
			'total'    => $pct ? null : (int) $sum,
		);
	}
}
