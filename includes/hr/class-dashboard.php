<?php
/**
 * Recruiter dashboard — vacancies, funnel charts, recent candidates.
 *
 * @package Thimbleform_Pro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Thimbleform_Pro_HR_Dashboard {

	const PAGE_SLUG = 'thimbleform-recruiting';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 65 );
		add_filter( 'thimbleform_app_nav_items', array( __CLASS__, 'nav_item' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'thimbleform_hub_form_badges', array( __CLASS__, 'hub_badges' ), 10, 2 );
		add_filter( 'thimbleform_hub_entries_action_label', array( __CLASS__, 'hub_entries_label' ), 10, 2 );
	}

	/**
	 * @param string $hook Hook.
	 */
	public static function assets( $hook ) {
		unset( $hook );
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen ) {
			return;
		}
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$load = self::PAGE_SLUG === $page
			|| ( class_exists( 'Thimbleform_Post_Type' ) && Thimbleform_Post_Type::PAGE_SLUG === $page )
			|| ( class_exists( 'Thimbleform_Submissions' ) && Thimbleform_Submissions::PAGE_SLUG === $page )
			|| ( Thimbleform_Post_Type::POST_TYPE === $screen->post_type && in_array( $screen->base, array( 'post', 'post-new' ), true ) )
			|| Thimbleform_Submissions::POST_TYPE === $screen->post_type;
		if ( ! $load ) {
			return;
		}
		if ( function_exists( 'thimbleform_admin_css_url' ) && function_exists( 'thimbleform_admin_css_path' ) ) {
			$ver = (string) filemtime( thimbleform_admin_css_path() );
			wp_enqueue_style(
				'thimbleform-admin',
				thimbleform_admin_css_url(),
				function_exists( 'thimbleform_admin_style_deps' ) ? thimbleform_admin_style_deps() : array( 'dashicons' ),
				$ver ? $ver : ( defined( 'THIMBLEFORM_VERSION' ) ? THIMBLEFORM_VERSION : THIMBLEFORM_PRO_VERSION )
			);
		}
		$css = THIMBLEFORM_PRO_PATH . 'assets/admin-hr.css';
		$ver = is_readable( $css ) ? (string) filemtime( $css ) : THIMBLEFORM_PRO_VERSION;
		wp_enqueue_style(
			'thimbleform-hr-admin',
			THIMBLEFORM_PRO_URL . 'assets/admin-hr.css',
			array( 'thimbleform-admin' ),
			$ver ? $ver : THIMBLEFORM_PRO_VERSION
		);

		if ( self::PAGE_SLUG === $page && defined( 'THIMBLEFORM_URL' ) && defined( 'THIMBLEFORM_PATH' ) ) {
			$chart = THIMBLEFORM_PATH . 'assets/vendor/chart.umd.min.js';
			if ( is_readable( $chart ) ) {
				wp_enqueue_script(
					'thimbleform-chartjs',
					THIMBLEFORM_URL . 'assets/vendor/chart.umd.min.js',
					array(),
					(string) filemtime( $chart ),
					true
				);
				$hr_js = THIMBLEFORM_PRO_PATH . 'assets/admin-hr-charts.js';
				wp_enqueue_script(
					'thimbleform-hr-charts',
					THIMBLEFORM_PRO_URL . 'assets/admin-hr-charts.js',
					array( 'thimbleform-chartjs' ),
					is_readable( $hr_js ) ? (string) filemtime( $hr_js ) : THIMBLEFORM_PRO_VERSION,
					true
				);
			}
		}
	}

	/**
	 * @param array<int, array{label:string,url?:string,mod?:string}> $badges Badges.
	 * @param WP_Post                                                   $form   Form.
	 * @return array<int, array{label:string,url?:string,mod?:string}>
	 */
	public static function hub_badges( $badges, $form ) {
		if ( ! $form || ! Thimbleform_Pro_HR_Access::is_hr_form( (int) $form->ID ) ) {
			return $badges;
		}
		$candidates = class_exists( 'Thimbleform_Submissions' )
			? Thimbleform_Submissions::list_url( (int) $form->ID )
			: self::url();
		$badges[]   = array(
			'label' => __( 'Job', 'thimbleform-pro' ),
			'url'   => $candidates ? $candidates : self::url(),
			'mod'   => 'job',
		);
		return $badges;
	}

	/**
	 * @param string  $label Default label.
	 * @param WP_Post $form  Form.
	 * @return string
	 */
	public static function hub_entries_label( $label, $form ) {
		if ( $form && Thimbleform_Pro_HR_Access::is_hr_form( (int) $form->ID ) ) {
			return __( 'Candidates', 'thimbleform-pro' );
		}
		return $label;
	}

	/**
	 * @param array<int, array<string, mixed>> $items   Nav items.
	 * @param string                           $current Current view.
	 * @return array<int, array<string, mixed>>
	 */
	public static function nav_item( $items, $current ) {
		unset( $current );
		if ( ! current_user_can( 'edit_posts' ) ) {
			return $items;
		}

		$recruiting = array(
			'id'    => 'recruiting',
			'label' => __( 'Recruiting', 'thimbleform-pro' ),
			'url'   => self::url(),
			'icon'  => 'recruiting',
			'group' => 'primary',
		);

		$scoped = Thimbleform_Pro_HR_Access::is_recruiter_scoped();
		$hide   = $scoped ? array( 'dashboard', 'developers', 'import', 'pro' ) : array();
		$out    = array();
		$done   = false;

		foreach ( $items as $item ) {
			$id = isset( $item['id'] ) ? (string) $item['id'] : '';
			if ( in_array( $id, $hide, true ) || 'recruiting' === $id ) {
				continue;
			}
			$out[] = $item;
			if ( ! $done && 'entries' === $id ) {
				$out[] = $recruiting;
				$done  = true;
			}
		}
		if ( ! $done ) {
			$out[] = $recruiting;
		}
		return $out;
	}

	/**
	 * @return string
	 */
	public static function url() {
		return add_query_arg(
			array(
				'post_type' => Thimbleform_Post_Type::POST_TYPE,
				'page'      => self::PAGE_SLUG,
			),
			admin_url( 'edit.php' )
		);
	}

	public static function menu() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return;
		}
		add_submenu_page(
			'edit.php?post_type=' . Thimbleform_Post_Type::POST_TYPE,
			__( 'Recruiting', 'thimbleform-pro' ),
			__( 'Recruiting', 'thimbleform-pro' ),
			'edit_posts',
			self::PAGE_SLUG,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * @return array<int, WP_Post>
	 */
	private static function my_vacancies() {
		$args = array(
			'post_type'              => Thimbleform_Post_Type::POST_TYPE,
			'post_status'            => array( 'publish', 'draft', 'private', 'pending' ),
			'posts_per_page'         => 100,
			'orderby'                => 'title',
			'order'                  => 'ASC',
			'meta_key'               => Thimbleform_Pro_HR_Access::META_ENABLED,
			'meta_value'             => '1',
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
		);

		if ( ! current_user_can( 'manage_options' ) ) {
			$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				'relation' => 'AND',
				array(
					'key'   => Thimbleform_Pro_HR_Access::META_ENABLED,
					'value' => '1',
				),
				array(
					'key'   => Thimbleform_Pro_HR_Access::META_ASSIGNEE,
					'value' => (string) get_current_user_id(),
				),
			);
			unset( $args['meta_key'], $args['meta_value'] );
		}

		$posts = get_posts( $args );
		return is_array( $posts ) ? $posts : array();
	}

	/**
	 * @param array<int, int> $form_ids Form IDs.
	 * @return array<string, int>
	 */
	private static function stage_counts( array $form_ids ) {
		$counts = array_fill_keys( array_keys( Thimbleform_Pro_HR_Pipeline::stage_labels() ), 0 );
		if ( array() === $form_ids ) {
			return $counts;
		}

		$query = new WP_Query(
			array(
				'post_type'              => Thimbleform_Submissions::POST_TYPE,
				'post_status'            => 'publish',
				'posts_per_page'         => 500,
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_meta_cache' => true,
				'update_post_term_cache' => false,
				'meta_query'             => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'     => Thimbleform_Submissions::META_FORM,
						'value'   => $form_ids,
						'compare' => 'IN',
					),
				),
			)
		);

		foreach ( (array) $query->posts as $entry_id ) {
			$stage = Thimbleform_Pro_HR_Pipeline::get_stage( (int) $entry_id );
			if ( isset( $counts[ $stage ] ) ) {
				++$counts[ $stage ];
			}
		}

		return $counts;
	}

	/**
	 * @param array<int, int> $form_ids Form IDs.
	 * @param int             $days     Days.
	 * @return array{labels:array<int,string>,values:array<int,int>,total:int,avg:float}
	 */
	private static function applications_series( array $form_ids, $days = 30 ) {
		$days  = max( 7, min( 90, (int) $days ) );
		$after = wp_date( 'Y-m-d', strtotime( '-' . ( $days - 1 ) . ' days' ) ) . ' 00:00:00';
		$before = wp_date( 'Y-m-d' ) . ' 23:59:59';

		$merged = array();
		try {
			$cursor = new DateTimeImmutable( substr( $after, 0, 10 ) . ' 00:00:00' );
			$last   = new DateTimeImmutable( substr( $before, 0, 10 ) . ' 00:00:00' );
			while ( $cursor <= $last ) {
				$merged[ $cursor->format( 'Y-m-d' ) ] = 0;
				$cursor = $cursor->modify( '+1 day' );
			}
		} catch ( Exception $e ) {
			$merged = array();
		}

		if ( array() !== $form_ids && class_exists( 'Thimbleform_Submissions' ) ) {
			foreach ( $form_ids as $fid ) {
				$daily = Thimbleform_Submissions::daily_counts(
					$after,
					$before,
					(int) $fid,
					array( 'exclude_spam' => true )
				);
				foreach ( (array) $daily as $day => $n ) {
					if ( isset( $merged[ $day ] ) ) {
						$merged[ $day ] += (int) $n;
					}
				}
			}
		}

		$labels = array_keys( $merged );
		$values = array_values( $merged );
		$total  = array_sum( $values );
		$avg    = $days > 0 ? round( $total / $days, 1 ) : 0;

		return array(
			'labels' => $labels,
			'values' => $values,
			'total'  => (int) $total,
			'avg'    => (float) $avg,
		);
	}

	/**
	 * @param array<int, int> $form_ids Form IDs.
	 * @param int             $limit    Limit.
	 * @return array<int, WP_Post>
	 */
	private static function recent_candidates( array $form_ids, $limit = 12 ) {
		if ( array() === $form_ids ) {
			return array();
		}
		$posts = get_posts(
			array(
				'post_type'              => Thimbleform_Submissions::POST_TYPE,
				'post_status'            => 'publish',
				'posts_per_page'         => (int) $limit,
				'orderby'                => 'date',
				'order'                  => 'DESC',
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
				'meta_query'             => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'     => Thimbleform_Submissions::META_FORM,
						'value'   => $form_ids,
						'compare' => 'IN',
					),
				),
			)
		);
		return is_array( $posts ) ? $posts : array();
	}

	public static function render() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'Forbidden', 'thimbleform-pro' ) );
		}

		$vacancies = self::my_vacancies();
		$form_ids  = array_map(
			static function ( $p ) {
				return (int) $p->ID;
			},
			$vacancies
		);
		$stages    = self::stage_counts( $form_ids );
		$recent    = self::recent_candidates( $form_ids );
		$labels    = Thimbleform_Pro_HR_Pipeline::stage_labels();
		$total     = array_sum( $stages );
		$series    = self::applications_series( $form_ids, 30 );
		$stage_new = isset( $stages['new'] ) ? (int) $stages['new'] : 0;
		$open_n    = count( $vacancies );

		$unread_n = 0;
		if ( array() !== $form_ids && class_exists( 'Thimbleform_Submissions' ) ) {
			foreach ( $form_ids as $fid ) {
				$unread_n += Thimbleform_Submissions::count_entries(
					array(
						'form_id' => (int) $fid,
						'status'  => Thimbleform_Submissions::STATUS_NEW,
					)
				);
			}
		}

		$line_payload = array(
			'label'  => __( 'Applications', 'thimbleform-pro' ),
			'labels' => $series['labels'],
			'values' => $series['values'],
		);

		$flow_keys = array( 'new', 'screening', 'interview', 'offer', 'hired', 'rejected' );
		$max_stage = 0;
		foreach ( $stages as $n ) {
			$max_stage = max( $max_stage, (int) $n );
		}

		$candidates_url = Thimbleform_Submissions::hub_url();
		$inbox_url      = $candidates_url;
		if ( 1 === count( $form_ids ) ) {
			$inbox_url      = Thimbleform_Submissions::list_url( (int) $form_ids[0] );
			$candidates_url = $inbox_url;
		}

		$description = Thimbleform_Pro_HR_Access::is_recruiter_scoped()
			? __( 'Your vacancies and candidates. Forms and Entries show only jobs assigned to you.', 'thimbleform-pro' )
			: __( 'Track vacancies, pipeline stages, and recent candidates.', 'thimbleform-pro' );

		?>
		<div class="wrap thimbleform-hr-dash" data-thimbleform-hr-charts>
			<?php
			if ( function_exists( 'thimbleform_render_page_head' ) ) {
				thimbleform_render_page_head(
					array(
						'title'       => __( 'Recruiting', 'thimbleform-pro' ),
						'description' => $description,
						'icon'        => 'recruiting',
					)
				);
			} else {
				echo '<h1>' . esc_html__( 'Recruiting', 'thimbleform-pro' ) . '</h1>';
			}
			?>

			<div class="thimbleform-hr-dash__kpis" role="list">
				<a class="thimbleform-hr-dash__kpi" role="listitem" href="#thimbleform-hr-vacancies">
					<span class="thimbleform-hr-dash__kpi-value"><?php echo esc_html( number_format_i18n( $open_n ) ); ?></span>
					<span class="thimbleform-hr-dash__kpi-label"><?php esc_html_e( 'Vacancies', 'thimbleform-pro' ); ?></span>
				</a>
				<a class="thimbleform-hr-dash__kpi" role="listitem" href="<?php echo esc_url( $candidates_url ); ?>">
					<span class="thimbleform-hr-dash__kpi-value"><?php echo esc_html( number_format_i18n( $total ) ); ?></span>
					<span class="thimbleform-hr-dash__kpi-label"><?php esc_html_e( 'Candidates', 'thimbleform-pro' ); ?></span>
				</a>
				<a class="thimbleform-hr-dash__kpi thimbleform-hr-dash__kpi--accent" role="listitem" href="#thimbleform-hr-recent">
					<span class="thimbleform-hr-dash__kpi-value"><?php echo esc_html( number_format_i18n( $stage_new ) ); ?></span>
					<span class="thimbleform-hr-dash__kpi-label"><?php esc_html_e( 'Stage New', 'thimbleform-pro' ); ?></span>
				</a>
				<div class="thimbleform-hr-dash__kpi" role="listitem">
					<span class="thimbleform-hr-dash__kpi-value"><?php echo esc_html( number_format_i18n( $series['avg'] ) ); ?></span>
					<span class="thimbleform-hr-dash__kpi-label"><?php esc_html_e( 'Avg / day (30d)', 'thimbleform-pro' ); ?></span>
				</div>
			</div>

			<div class="thimbleform-hr-dash__charts">
				<section class="thimbleform-hr-dash__panel thimbleform-hr-dash__panel--chart">
					<div class="thimbleform-hr-dash__panel-head">
						<h2 class="thimbleform-hr-dash__panel-title"><?php esc_html_e( 'Applications - 30 days', 'thimbleform-pro' ); ?></h2>
						<span class="thimbleform-hr-dash__panel-hint">
							<?php
							echo esc_html(
								sprintf(
									/* translators: %s: total applications */
									__( '%s total', 'thimbleform-pro' ),
									number_format_i18n( (int) $series['total'] )
								)
							);
							?>
						</span>
					</div>
					<div class="thimbleform-hr-dash__chart-plot">
						<canvas data-thimbleform-hr-line-canvas aria-label="<?php esc_attr_e( 'Applications chart', 'thimbleform-pro' ); ?>"></canvas>
					</div>
					<script type="application/json" data-thimbleform-hr-line><?php echo wp_json_encode( $line_payload ); ?></script>
				</section>

				<section class="thimbleform-hr-dash__panel thimbleform-hr-dash__panel--pipeline">
					<div class="thimbleform-hr-dash__panel-head">
						<h2 class="thimbleform-hr-dash__panel-title"><?php esc_html_e( 'Pipeline', 'thimbleform-pro' ); ?></h2>
						<span class="thimbleform-hr-dash__panel-hint">
							<?php
							echo esc_html(
								sprintf(
									/* translators: 1: unread inbox count */
									__( '%s unread', 'thimbleform-pro' ),
									number_format_i18n( $unread_n )
								)
							);
							?>
						</span>
					</div>

					<?php if ( $total <= 0 ) : ?>
						<p class="thimbleform-hr-dash__empty"><?php esc_html_e( 'No candidates in the pipeline yet.', 'thimbleform-pro' ); ?></p>
					<?php else : ?>
						<ul class="thimbleform-hr-dash__rank" aria-label="<?php esc_attr_e( 'Hiring pipeline', 'thimbleform-pro' ); ?>">
							<?php foreach ( $flow_keys as $key ) : ?>
								<?php
								$count = (int) $stages[ $key ];
								$pct   = $max_stage > 0 ? round( ( $count / $max_stage ) * 100 ) : 0;
								?>
								<li class="thimbleform-hr-dash__rank-item thimbleform-hr-dash__rank-item--<?php echo esc_attr( $key ); ?><?php echo $count > 0 ? ' thimbleform-hr-dash__rank-item--active' : ''; ?>">
									<div class="thimbleform-hr-dash__rank-row">
										<span class="thimbleform-hr-stage-pill thimbleform-hr-stage-pill--<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $labels[ $key ] ); ?></span>
										<span class="thimbleform-hr-dash__rank-count"><?php echo esc_html( number_format_i18n( $count ) ); ?></span>
									</div>
									<div class="thimbleform-hr-dash__rank-track" aria-hidden="true">
										<span class="thimbleform-hr-dash__rank-fill" style="width: <?php echo esc_attr( (string) $pct ); ?>%;"></span>
									</div>
								</li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
				</section>
			</div>

			<div class="thimbleform-hr-dash__grid">
				<section class="thimbleform-hr-dash__panel" id="thimbleform-hr-vacancies">
					<h2 class="thimbleform-hr-dash__panel-title"><?php esc_html_e( 'My vacancies', 'thimbleform-pro' ); ?></h2>
					<?php if ( array() === $vacancies ) : ?>
						<p class="thimbleform-hr-dash__empty">
							<?php esc_html_e( 'No job forms yet. Open a form, enable Recruiting (HR) in the sidebar, assign a recruiter, or start from the Job application template.', 'thimbleform-pro' ); ?>
						</p>
					<?php else : ?>
						<ul class="thimbleform-hr-dash__vacancy-list">
							<?php foreach ( $vacancies as $form ) : ?>
								<?php
								$fid   = (int) $form->ID;
								$inbox = Thimbleform_Submissions::list_url( $fid );
								$edit  = get_edit_post_link( $fid );
								$count = Thimbleform_Submissions::count_entries(
									array(
										'form_id' => $fid,
									)
								);
								$unread_count = Thimbleform_Submissions::count_entries(
									array(
										'form_id' => $fid,
										'status'  => Thimbleform_Submissions::STATUS_NEW,
									)
								);
								?>
								<li class="thimbleform-hr-dash__vacancy">
									<div class="thimbleform-hr-dash__vacancy-main">
										<strong class="thimbleform-hr-dash__vacancy-title"><?php echo esc_html( get_the_title( $form ) ); ?></strong>
										<span class="thimbleform-hr-dash__vacancy-meta">
											<?php
											echo esc_html(
												sprintf(
													/* translators: 1: total applications, 2: unread inbox count */
													__( '%1$s applications · %2$s unread', 'thimbleform-pro' ),
													number_format_i18n( (int) $count ),
													number_format_i18n( (int) $unread_count )
												)
											);
											?>
										</span>
									</div>
									<div class="thimbleform-hr-dash__vacancy-actions">
										<?php if ( $inbox ) : ?>
											<a class="thimbleform-btn thimbleform-btn--outline thimbleform-btn--sm" href="<?php echo esc_url( $inbox ); ?>"><?php esc_html_e( 'Candidates', 'thimbleform-pro' ); ?></a>
										<?php endif; ?>
										<?php if ( $edit ) : ?>
											<a class="thimbleform-btn thimbleform-btn--ghost thimbleform-btn--sm" href="<?php echo esc_url( $edit ); ?>"><?php esc_html_e( 'Edit form', 'thimbleform-pro' ); ?></a>
										<?php endif; ?>
									</div>
								</li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
				</section>

				<section class="thimbleform-hr-dash__panel" id="thimbleform-hr-recent">
					<div class="thimbleform-hr-dash__panel-head">
						<h2 class="thimbleform-hr-dash__panel-title"><?php esc_html_e( 'Recent candidates', 'thimbleform-pro' ); ?></h2>
						<?php if ( $inbox_url && array() !== $recent ) : ?>
							<a class="thimbleform-hr-dash__panel-link" href="<?php echo esc_url( $inbox_url ); ?>"><?php esc_html_e( 'View all', 'thimbleform-pro' ); ?></a>
						<?php endif; ?>
					</div>
					<?php if ( array() === $recent ) : ?>
						<p class="thimbleform-hr-dash__empty"><?php esc_html_e( 'No applications yet.', 'thimbleform-pro' ); ?></p>
					<?php else : ?>
						<ul class="thimbleform-hr-dash__candidate-list">
							<?php foreach ( $recent as $entry ) : ?>
								<?php
								$eid   = (int) $entry->ID;
								$fid   = (int) get_post_meta( $eid, Thimbleform_Submissions::META_FORM, true );
								$stage = Thimbleform_Pro_HR_Pipeline::get_stage( $eid );
								$link  = get_edit_post_link( $eid );
								$when  = class_exists( 'Thimbleform_Settings' )
									? Thimbleform_Settings::format_entry_datetime( $entry )
									: get_the_date( 'Y-m-d H:i', $entry );
								$payload   = get_post_meta( $eid, Thimbleform_Submissions::META_DATA, true );
								$payload   = is_array( $payload ) ? $payload : array();
								$job_title = $fid > 0 ? get_the_title( $fid ) : '';
								$name      = class_exists( 'Thimbleform_Submissions' )
									? Thimbleform_Submissions::payload_name( $payload, (string) get_the_title( $entry ), $job_title, $fid )
									: get_the_title( $entry );
								?>
								<li class="thimbleform-hr-dash__candidate">
									<div class="thimbleform-hr-dash__candidate-main">
										<?php if ( $link ) : ?>
											<a class="thimbleform-hr-dash__candidate-title" href="<?php echo esc_url( $link ); ?>"><?php echo esc_html( $name ); ?></a>
										<?php else : ?>
											<span class="thimbleform-hr-dash__candidate-title"><?php echo esc_html( $name ); ?></span>
										<?php endif; ?>
										<span class="thimbleform-hr-dash__candidate-meta">
											<?php
											if ( $job_title !== '' ) {
												echo esc_html( $job_title ) . ' · ';
											}
											echo esc_html( $when );
											?>
										</span>
									</div>
									<?php if ( $link ) : ?>
										<a class="thimbleform-hr-stage-pill thimbleform-hr-stage-pill--<?php echo esc_attr( $stage ); ?> thimbleform-hr-stage-pill--link" href="<?php echo esc_url( $link ); ?>">
											<?php echo esc_html( $labels[ $stage ] ?? $stage ); ?>
										</a>
									<?php else : ?>
										<span class="thimbleform-hr-stage-pill thimbleform-hr-stage-pill--<?php echo esc_attr( $stage ); ?>">
											<?php echo esc_html( $labels[ $stage ] ?? $stage ); ?>
										</span>
									<?php endif; ?>
								</li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
				</section>
			</div>
		</div>
		<?php
	}
}
