<?php
/**
 * Entries hub kind filter: All / Forms / Jobs.
 *
 * @package Thimbleform_Pro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Thimbleform_Pro_HR_Entries_Filter {

	public static function init() {
		add_filter( 'thimbleform_entries_kind_filters', array( __CLASS__, 'kind_filters' ) );
		add_filter( 'thimbleform_entries_hub_query_args', array( __CLASS__, 'hub_query_args' ), 10, 2 );
	}

	/**
	 * @param array<string, string> $filters Filters.
	 * @return array<string, string>
	 */
	public static function kind_filters( $filters ) {
		if ( ! class_exists( 'Thimbleform_Features' ) || ! Thimbleform_Features::can( Thimbleform_Features::RECRUITING ) ) {
			return $filters;
		}
		if ( Thimbleform_Pro_HR_Access::is_recruiter_scoped() ) {
			return $filters;
		}

		return array(
			''      => __( 'All', 'thimbleform-pro' ),
			'forms' => __( 'Forms', 'thimbleform-pro' ),
			'jobs'  => __( 'Jobs', 'thimbleform-pro' ),
		);
	}

	/**
	 * @param array<string, mixed> $args Query args.
	 * @param array{kind?:string}  $ctx  Context.
	 * @return array<string, mixed>
	 */
	public static function hub_query_args( $args, $ctx ) {
		if ( ! class_exists( 'Thimbleform_Features' ) || ! Thimbleform_Features::can( Thimbleform_Features::RECRUITING ) ) {
			return $args;
		}
		if ( Thimbleform_Pro_HR_Access::is_recruiter_scoped() ) {
			return $args;
		}

		$kind = isset( $ctx['kind'] ) ? sanitize_key( (string) $ctx['kind'] ) : '';
		if ( 'jobs' === $kind ) {
			$args['form_ids'] = Thimbleform_Pro_HR_Access::hr_form_ids();
		} elseif ( 'forms' === $kind ) {
			$args['exclude_form_ids'] = Thimbleform_Pro_HR_Access::hr_form_ids();
		}

		return $args;
	}
}
