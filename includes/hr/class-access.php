<?php
/**
 * Restrict HR job forms and entries to the assigned recruiter (+ site admins).
 *
 * Recruiters (non-admins assigned to ≥1 job form) only see those vacancies —
 * not mixed with general Thimbleform forms / entries.
 *
 * @package Thimbleform_Pro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Thimbleform_Pro_HR_Access {

	const META_ENABLED  = '_thimbleform_hr_enabled';
	const META_ASSIGNEE = '_thimbleform_hr_assignee';

	public static function init() {
		add_filter( 'thimbleform_accessible_form_ids', array( __CLASS__, 'filter_accessible_form_ids' ), 10, 2 );
		add_filter( 'thimbleform_user_can_manage_form_entries', array( __CLASS__, 'filter_can_manage_entries' ), 10, 3 );
		add_filter( 'map_meta_cap', array( __CLASS__, 'map_meta_cap' ), 10, 4 );
		add_action( 'admin_init', array( __CLASS__, 'maybe_redirect_recruiter' ) );
	}

	/**
	 * @param int $form_id Form ID.
	 * @return bool
	 */
	public static function is_hr_form( $form_id ) {
		$form_id = (int) $form_id;
		if ( $form_id <= 0 ) {
			return false;
		}
		return '1' === (string) get_post_meta( $form_id, self::META_ENABLED, true );
	}

	/**
	 * @param int $form_id Form ID.
	 * @return int
	 */
	public static function get_assignee_id( $form_id ) {
		return (int) get_post_meta( (int) $form_id, self::META_ASSIGNEE, true );
	}

	/**
	 * Non-admin user assigned to at least one job vacancy → HR-only scope.
	 *
	 * @param int $user_id User ID (0 = current).
	 * @return bool
	 */
	public static function is_recruiter_scoped( $user_id = 0 ) {
		$user_id = $user_id > 0 ? (int) $user_id : get_current_user_id();
		if ( $user_id <= 0 || self::user_is_admin( $user_id ) ) {
			return false;
		}
		return array() !== self::assigned_form_ids( $user_id );
	}

	/**
	 * @param int $user_id User ID.
	 * @return bool
	 */
	private static function user_is_admin( $user_id ) {
		$user = get_userdata( (int) $user_id );
		return $user && ! empty( $user->allcaps['manage_options'] );
	}

	/**
	 * All job vacancy form IDs (HR-enabled).
	 *
	 * @return array<int, int>
	 */
	public static function hr_form_ids() {
		static $cache = null;
		if ( null !== $cache ) {
			return $cache;
		}

		$forms = get_posts(
			array(
				'post_type'              => Thimbleform_Post_Type::POST_TYPE,
				'post_status'            => array( 'publish', 'draft', 'private', 'pending' ),
				'posts_per_page'         => 200,
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				'meta_query'             => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'   => self::META_ENABLED,
						'value' => '1',
					),
				),
			)
		);

		$cache = is_array( $forms ) ? array_values( array_map( 'intval', $forms ) ) : array();
		return $cache;
	}

	/**
	 * Job form IDs assigned to a recruiter.
	 *
	 * @param int $user_id User ID.
	 * @return array<int, int>
	 */
	public static function assigned_form_ids( $user_id ) {
		$user_id = (int) $user_id;
		if ( $user_id <= 0 ) {
			return array();
		}

		static $cache = array();
		if ( isset( $cache[ $user_id ] ) ) {
			return $cache[ $user_id ];
		}

		$forms = get_posts(
			array(
				'post_type'              => Thimbleform_Post_Type::POST_TYPE,
				'post_status'            => array( 'publish', 'draft', 'private', 'pending' ),
				'posts_per_page'         => 200,
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				'meta_query'             => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					'relation' => 'AND',
					array(
						'key'   => self::META_ENABLED,
						'value' => '1',
					),
					array(
						'key'   => self::META_ASSIGNEE,
						'value' => (string) $user_id,
					),
				),
			)
		);

		$cache[ $user_id ] = is_array( $forms ) ? array_values( array_map( 'intval', $forms ) ) : array();
		return $cache[ $user_id ];
	}

	/**
	 * @param int $form_id Form ID.
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public static function user_owns_form( $form_id, $user_id ) {
		$user_id = (int) $user_id;
		$form_id = (int) $form_id;
		if ( $user_id <= 0 || $form_id <= 0 ) {
			return false;
		}
		if ( self::user_is_admin( $user_id ) ) {
			return true;
		}

		if ( self::is_recruiter_scoped( $user_id ) ) {
			return self::is_hr_form( $form_id ) && self::get_assignee_id( $form_id ) === $user_id;
		}

		if ( ! self::is_hr_form( $form_id ) ) {
			return true;
		}
		$assignee = self::get_assignee_id( $form_id );
		return $assignee > 0 && $assignee === $user_id;
	}

	/**
	 * @param array<int, int>|null $ids     Form IDs or null (unrestricted).
	 * @param int                  $user_id User ID.
	 * @return array<int, int>|null
	 */
	public static function filter_accessible_form_ids( $ids, $user_id ) {
		$user_id = (int) $user_id;
		if ( $user_id <= 0 || self::user_is_admin( $user_id ) ) {
			return $ids;
		}

		// Always return assigned vacancies — do not intersect with Free's edit_post
		// list (Authors often lack edit_post until map_meta_cap grants it).
		if ( self::is_recruiter_scoped( $user_id ) ) {
			return self::assigned_form_ids( $user_id );
		}

		$candidates = null === $ids ? self::all_form_ids() : array_map( 'intval', (array) $ids );
		$out        = array();
		foreach ( $candidates as $fid ) {
			$fid = (int) $fid;
			if ( $fid <= 0 ) {
				continue;
			}
			if ( self::user_owns_form( $fid, $user_id ) ) {
				$out[] = $fid;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * @param bool $allowed Whether allowed by Free.
	 * @param int  $form_id Form ID.
	 * @param int  $user_id User ID.
	 * @return bool
	 */
	public static function filter_can_manage_entries( $allowed, $form_id, $user_id ) {
		if ( ! $allowed && ! self::is_recruiter_scoped( (int) $user_id ) ) {
			return false;
		}
		if ( self::is_recruiter_scoped( (int) $user_id ) ) {
			return self::user_owns_form( (int) $form_id, (int) $user_id );
		}
		if ( ! $allowed ) {
			return false;
		}
		return self::user_owns_form( (int) $form_id, (int) $user_id );
	}

	/**
	 * Grant assignees edit access to their vacancies; block everything else for scoped recruiters.
	 *
	 * @param array<int, string> $caps    Caps.
	 * @param string             $cap     Cap.
	 * @param int                $user_id User ID.
	 * @param array<int, mixed>  $args    Args.
	 * @return array<int, string>
	 */
	public static function map_meta_cap( $caps, $cap, $user_id, $args ) {
		if ( ! in_array( $cap, array( 'edit_post', 'delete_post', 'read_post', 'publish_post' ), true ) ) {
			return $caps;
		}
		$user_id = (int) $user_id;
		if ( $user_id <= 0 || self::user_is_admin( $user_id ) ) {
			return $caps;
		}
		$post_id = isset( $args[0] ) ? (int) $args[0] : 0;
		if ( $post_id <= 0 ) {
			return $caps;
		}
		$post = get_post( $post_id );
		if ( ! $post || ! class_exists( 'Thimbleform_Post_Type' ) || Thimbleform_Post_Type::POST_TYPE !== $post->post_type ) {
			return $caps;
		}

		if ( self::is_recruiter_scoped( $user_id ) ) {
			if ( self::user_owns_form( $post_id, $user_id ) ) {
				return array( 'edit_posts' );
			}
			return array( 'do_not_allow' );
		}

		if ( self::is_hr_form( $post_id ) && ! self::user_owns_form( $post_id, $user_id ) ) {
			return array( 'do_not_allow' );
		}

		return $caps;
	}

	/**
	 * Soft redirect: only bare Dashboard for recruiters (Forms/Entries stay scoped).
	 */
	public static function maybe_redirect_recruiter() {
		if ( ! is_admin() || ! self::is_recruiter_scoped() || wp_doing_ajax() ) {
			return;
		}
		if ( ! class_exists( 'Thimbleform_Pro_HR_Dashboard' ) || ! class_exists( 'Thimbleform_Dashboard' ) ) {
			return;
		}

		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( Thimbleform_Dashboard::PAGE_SLUG === $page ) {
			wp_safe_redirect( Thimbleform_Pro_HR_Dashboard::url() );
			exit;
		}
	}

	/**
	 * @return array<int, int>
	 */
	private static function all_form_ids() {
		$forms = get_posts(
			array(
				'post_type'              => Thimbleform_Post_Type::POST_TYPE,
				'post_status'            => array( 'publish', 'draft', 'private', 'pending' ),
				'posts_per_page'         => 200,
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);
		return is_array( $forms ) ? array_map( 'intval', $forms ) : array();
	}
}
