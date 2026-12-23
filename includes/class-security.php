<?php
/**
 * Security helpers: rate limits, redirects, private uploads.
 *
 * @package Thimbleform
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Thimbleform_Security {

	const UPLOAD_DIR      = 'thimbleform-private';
	const META_PRIVATE    = '_thimbleform_private';
	const META_FORM       = '_thimbleform_upload_form';
	const META_ORIG_NAME  = '_thimbleform_original_name';
	const HARDEN_OPTION   = 'thimbleform_private_upload_harden';
	const HARDEN_VERSION  = 1;
	const PROTECT_VERSION = '2';

	/** @var int Form ID for the current upload batch. */
	private static $upload_form_id = 0;

	public static function init() {
		add_action( 'admin_post_thimbleform_file', array( __CLASS__, 'serve_file' ) );
		add_action( 'admin_post_nopriv_thimbleform_file', array( __CLASS__, 'serve_file' ) );
		add_filter( 'ajax_query_attachments_args', array( __CLASS__, 'hide_private_from_media' ) );
		add_filter( 'wp_get_attachment_url', array( __CLASS__, 'filter_attachment_url' ), 10, 2 );
		add_filter( 'wp_get_attachment_image_src', array( __CLASS__, 'filter_attachment_image_src' ), 10, 2 );
		add_filter( 'rest_prepare_attachment', array( __CLASS__, 'rest_prepare_attachment' ), 10, 2 );
		add_action( 'template_redirect', array( __CLASS__, 'block_private_attachment_page' ), 1 );
		add_action( 'init', array( __CLASS__, 'maybe_protect_uploads' ), 20 );
		add_action( 'admin_init', array( __CLASS__, 'maybe_obscure_existing_files' ) );
	}

	/**
	 * @param int $form_id Form ID.
	 */
	public static function set_upload_form_id( $form_id ) {
		self::$upload_form_id = max( 0, (int) $form_id );
	}

	/**
	 * Soft IP rate limit. Returns true when the bucket is exhausted.
	 *
	 * @param string $bucket Bucket key (no PII beyond hashed IP).
	 * @param int    $max    Max hits per window.
	 * @param int    $window Window seconds.
	 * @return bool
	 */
	public static function is_rate_limited( $bucket, $max = 30, $window = MINUTE_IN_SECONDS ) {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['REMOTE_ADDR'] ) ) : '';
		$key = 'thimbleform_sec_rl_' . md5( (string) $bucket . '|' . $ip );
		$count = (int) get_transient( $key );
		if ( $count >= (int) $max ) {
			return true;
		}
		set_transient( $key, $count + 1, max( 10, (int) $window ) );
		return false;
	}

	/**
	 * Sanitize post-submit redirect.
	 * Allows same-site (incl. relative) and public http(s) thank-you URLs.
	 * Blocks javascript:/data:, localhost, and private/metadata hosts.
	 * Filters may only further restrict — never reopen a blocked URL.
	 *
	 * @param string $url Raw URL.
	 * @return string
	 */
	public static function sanitize_redirect_url( $url ) {
		$url = trim( (string) $url );
		if ( $url === '' ) {
			return '';
		}
		$url = esc_url_raw( $url );
		if ( $url === '' ) {
			return '';
		}

		$validated = wp_validate_redirect( $url, '' );
		if ( $validated === '' ) {
			$parts = wp_parse_url( $url );
			if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
				return '';
			}
			$scheme = strtolower( (string) $parts['scheme'] );
			if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
				return '';
			}
			if ( class_exists( 'Thimbleform_Form_Config' ) && ! Thimbleform_Form_Config::is_safe_outbound_url( $url ) ) {
				return '';
			}
			$validated = $url;
		}

		/**
		 * Filter sanitized redirect URL (empty = blocked).
		 * May only further restrict — returning an unsafe URL is ignored.
		 *
		 * @param string $validated Validated URL.
		 * @param string $url       Original sanitized URL.
		 */
		$filtered = (string) apply_filters( 'thimbleform_sanitize_redirect_url', $validated, $url );
		if ( $filtered === '' ) {
			return '';
		}
		if ( $filtered === $validated ) {
			return $validated;
		}
		// Re-run the same rules on the filtered value (no open-redirect via filter).
		$again = wp_validate_redirect( $filtered, '' );
		if ( $again !== '' ) {
			return $again;
		}
		$parts = wp_parse_url( $filtered );
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return '';
		}
		$scheme = strtolower( (string) $parts['scheme'] );
		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
			return '';
		}
		if ( class_exists( 'Thimbleform_Form_Config' ) && ! Thimbleform_Form_Config::is_safe_outbound_url( $filtered ) ) {
			return '';
		}
		return $filtered;
	}

	/**
	 * Sanitize a redirect URL template that may contain {field_name} merge tags.
	 * Validates URL structure with placeholder values; tokens are preserved as stored.
	 *
	 * @param string $url Raw redirect template.
	 * @return string
	 */
	public static function sanitize_redirect_template( $url ) {
		$url = trim( (string) $url );
		if ( $url === '' ) {
			return '';
		}

		$probe = preg_replace( '/\{[a-zA-Z0-9_]+\}/', 'thimbleform', $url );
		if ( ! is_string( $probe ) || self::sanitize_redirect_url( $probe ) === '' ) {
			return '';
		}

		return $url;
	}

	/**
	 * @param array<string, string> $dirs Upload dirs.
	 * @return array<string, string>
	 */
	public static function filter_upload_dir( $dirs ) {
		$subdir           = '/' . self::UPLOAD_DIR . ( isset( $dirs['subdir'] ) ? (string) $dirs['subdir'] : '' );
		$dirs['subdir']   = $subdir;
		$dirs['path']     = $dirs['basedir'] . $subdir;
		$dirs['url']      = $dirs['baseurl'] . $subdir;
		return $dirs;
	}

	/**
	 * Ensure private upload root denies direct HTTP access.
	 *
	 * @param string $basedir Uploads basedir.
	 */
	public static function ensure_private_dir( $basedir ) {
		self::protect_dir( trailingslashit( $basedir ) . self::UPLOAD_DIR, true );
	}

	/**
	 * Current and legacy private upload folder names.
	 *
	 * @return array<int, string>
	 */
	public static function private_dir_names() {
		return array( self::UPLOAD_DIR, 'nestform-private', 'liteforms-private', 'vite-forms-private' );
	}

	/**
	 * Write deny rules for one private directory.
	 *
	 * @param string $root   Absolute directory.
	 * @param bool   $create Create the directory when missing.
	 */
	private static function protect_dir( $root, $create = false ) {
		if ( $create && ! wp_mkdir_p( $root ) ) {
			return;
		}
		if ( ! is_dir( $root ) ) {
			return;
		}

		$marker = $root . '/.thimbleform-protect';
		$need   = ! file_exists( $marker ) || self::PROTECT_VERSION !== (string) file_get_contents( $marker ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

		$htaccess = $root . '/.htaccess';
		if ( $need || ! file_exists( $htaccess ) ) {
			$rules  = "Options -Indexes\n";
			$rules .= "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n";
			$rules .= "<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n";
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			file_put_contents( $htaccess, $rules );
		}

		$web_config = $root . '/web.config';
		if ( $need || ! file_exists( $web_config ) ) {
			$xml  = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n";
			$xml .= "<configuration>\n<system.webServer>\n<authorization>\n";
			$xml .= "<deny users=\"*\" />\n</authorization>\n</system.webServer>\n</configuration>\n";
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			file_put_contents( $web_config, $xml );
		}

		$index = $root . '/index.php';
		if ( ! file_exists( $index ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			file_put_contents( $index, "<?php\n// Silence is golden.\n" );
		}

		if ( $need ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			file_put_contents( $marker, self::PROTECT_VERSION );
		}
	}

	/**
	 * Protect the private directory even when no new upload happens.
	 */
	public static function maybe_protect_uploads() {
		$uploads = wp_upload_dir();
		if ( empty( $uploads['error'] ) && ! empty( $uploads['basedir'] ) ) {
			$basedir = (string) $uploads['basedir'];
			foreach ( self::private_dir_names() as $name ) {
				$root = trailingslashit( $basedir ) . $name;
				if ( is_dir( $root ) ) {
					self::protect_dir( $root, false );
				}
			}
		}
	}

	/**
	 * Run a callback with private upload directory active.
	 *
	 * @param callable $callback Callback.
	 * @return mixed
	 */
	public static function with_private_uploads( $callback ) {
		$uploads = wp_upload_dir();
		if ( empty( $uploads['error'] ) ) {
			self::ensure_private_dir( (string) $uploads['basedir'] );
		}
		add_filter( 'upload_dir', array( __CLASS__, 'filter_upload_dir' ) );
		try {
			return $callback();
		} finally {
			remove_filter( 'upload_dir', array( __CLASS__, 'filter_upload_dir' ) );
		}
	}

	/**
	 * Replace a stored filename with an unguessable token. Keeps the extension.
	 *
	 * @param string $file_path Absolute path.
	 * @return string New path, or the original path when rename fails.
	 */
	public static function obscure_stored_file( $file_path ) {
		$file_path = (string) $file_path;
		if ( $file_path === '' || ! is_file( $file_path ) ) {
			return $file_path;
		}

		$dir  = dirname( $file_path );
		$ext  = strtolower( (string) pathinfo( $file_path, PATHINFO_EXTENSION ) );
		$ext  = preg_replace( '/[^a-z0-9]/', '', $ext );
		$name = wp_generate_password( 32, false, false );
		if ( is_string( $ext ) && $ext !== '' ) {
			$name .= '.' . $ext;
		}
		$dest_name = wp_unique_filename( $dir, $name );
		$dest      = trailingslashit( $dir ) . $dest_name;

		if ( $dest !== $file_path && @rename( $file_path, $dest ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			return $dest;
		}

		return $file_path;
	}

	/**
	 * Whether an attachment belongs to a Thimbleform private upload.
	 *
	 * @param int $attach_id Attachment ID.
	 * @return bool
	 */
	public static function is_private_attachment( $attach_id ) {
		$attach_id = (int) $attach_id;
		return $attach_id > 0 && '1' === (string) get_post_meta( $attach_id, self::META_PRIVATE, true );
	}

	/**
	 * @param int $attach_id Attachment ID.
	 * @param int $form_id   Form ID.
	 * @return string
	 */
	public static function file_signature( $attach_id, $form_id ) {
		return hash_hmac( 'sha256', (int) $attach_id . '|' . (int) $form_id, wp_salt( 'auth' ) );
	}

	/**
	 * Public (gated) URL for a private attachment.
	 *
	 * @param int $attach_id Attachment ID.
	 * @param int $form_id   Form ID.
	 * @return string
	 */
	public static function file_url( $attach_id, $form_id ) {
		$attach_id = (int) $attach_id;
		$form_id   = (int) $form_id;
		if ( $attach_id <= 0 || $form_id <= 0 ) {
			return '';
		}
		return add_query_arg(
			array(
				'action' => 'thimbleform_file',
				'aid'    => $attach_id,
				'fid'    => $form_id,
				'sig'    => self::file_signature( $attach_id, $form_id ),
			),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * Mark attachment private and return gated URL payload fields.
	 *
	 * @param int    $attach_id    Attachment ID.
	 * @param string $file_path    Absolute path.
	 * @param string $mime         MIME.
	 * @param int    $size         Bytes.
	 * @param int    $form_id      Form ID (0 = current batch).
	 * @param string $display_name Original visitor filename.
	 * @return array{id:int,url:string,name:string,size:int,type:string}
	 */
	public static function finalize_private_attachment( $attach_id, $file_path, $mime, $size, $form_id = 0, $display_name = '' ) {
		$attach_id = (int) $attach_id;
		$form_id   = $form_id > 0 ? (int) $form_id : self::$upload_form_id;
		$display_name = sanitize_file_name( (string) $display_name );
		if ( $display_name === '' ) {
			$display_name = basename( (string) $file_path );
		}
		if ( $attach_id > 0 && $form_id > 0 ) {
			update_post_meta( $attach_id, self::META_PRIVATE, '1' );
			update_post_meta( $attach_id, self::META_FORM, $form_id );
			update_post_meta( $attach_id, self::META_ORIG_NAME, $display_name );
		}
		$url = ( $attach_id > 0 && $form_id > 0 )
			? self::file_url( $attach_id, $form_id )
			: '';
		return array(
			'id'   => $attach_id,
			'url'  => $url,
			'name' => $display_name,
			'size' => (int) $size,
			'type' => (string) $mime,
		);
	}

	/**
	 * Serve a private Thimbleform upload.
	 */
	public static function serve_file() {
		$attach_id = isset( $_GET['aid'] ) ? (int) $_GET['aid'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$form_id   = isset( $_GET['fid'] ) ? (int) $_GET['fid'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$sig       = isset( $_GET['sig'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['sig'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( $attach_id <= 0 || $form_id <= 0 || $sig === '' ) {
			status_header( 404 );
			wp_die( esc_html__( 'File not found.', 'thimbleform' ), '', array( 'response' => 404 ) );
		}

		if ( self::is_rate_limited( 'file_' . $attach_id, 60 ) ) {
			status_header( 429 );
			wp_die( esc_html__( 'Too many requests.', 'thimbleform' ), '', array( 'response' => 429 ) );
		}

		$expected = self::file_signature( $attach_id, $form_id );
		if ( ! hash_equals( $expected, $sig ) ) {
			status_header( 403 );
			wp_die( esc_html__( 'Forbidden.', 'thimbleform' ), '', array( 'response' => 403 ) );
		}

		$post = get_post( $attach_id );
		if ( ! $post || 'attachment' !== $post->post_type ) {
			status_header( 404 );
			wp_die( esc_html__( 'File not found.', 'thimbleform' ), '', array( 'response' => 404 ) );
		}

		$meta_form = (int) get_post_meta( $attach_id, self::META_FORM, true );
		$private   = (string) get_post_meta( $attach_id, self::META_PRIVATE, true );
		if ( '1' !== $private || $meta_form !== $form_id ) {
			status_header( 404 );
			wp_die( esc_html__( 'File not found.', 'thimbleform' ), '', array( 'response' => 404 ) );
		}

		$path = get_attached_file( $attach_id );
		if ( ! is_string( $path ) || $path === '' || ! is_readable( $path ) || ! self::is_inside_private_dir( $path ) ) {
			status_header( 404 );
			wp_die( esc_html__( 'File not found.', 'thimbleform' ), '', array( 'response' => 404 ) );
		}

		$filetype = wp_check_filetype( basename( $path ) );
		$mime     = ! empty( $filetype['type'] ) ? (string) $filetype['type'] : 'application/octet-stream';
		$stored   = (string) get_post_meta( $attach_id, self::META_ORIG_NAME, true );
		$download = $stored !== '' ? $stored : basename( $path );
		$download = sanitize_file_name( $download );
		if ( $download === '' ) {
			$download = 'download';
		}

		$inline_ok = in_array( $mime, array( 'image/jpeg', 'image/png', 'image/gif', 'image/webp', 'application/pdf' ), true );
		$disposition = $inline_ok ? 'inline' : 'attachment';

		nocache_headers();
		header( 'Content-Type: ' . $mime );
		header( 'Content-Length: ' . (string) filesize( $path ) );
		header( 'Content-Disposition: ' . $disposition . '; filename="' . rawurlencode( $download ) . '"' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'X-Frame-Options: SAMEORIGIN' );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		readfile( $path );
		exit;
	}

	/**
	 * Hide Thimbleform private attachments from the Media Library picker.
	 *
	 * @param array<string, mixed> $args Query args.
	 * @return array<string, mixed>
	 */
	public static function hide_private_from_media( $args ) {
		$meta_query = isset( $args['meta_query'] ) && is_array( $args['meta_query'] ) ? $args['meta_query'] : array();
		$meta_query[] = array(
			'key'     => self::META_PRIVATE,
			'compare' => 'NOT EXISTS',
		);
		$args['meta_query'] = $meta_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		return $args;
	}

	/**
	 * Never expose the raw uploads URL for a private file.
	 *
	 * @param string $url       Attachment URL.
	 * @param int    $attach_id Attachment ID.
	 * @return string
	 */
	public static function filter_attachment_url( $url, $attach_id ) {
		if ( ! self::is_private_attachment( $attach_id ) ) {
			return $url;
		}
		if ( ! self::current_user_can_view_private_file( $attach_id ) ) {
			return '';
		}
		$form_id = (int) get_post_meta( (int) $attach_id, self::META_FORM, true );
		$gated   = self::file_url( (int) $attach_id, $form_id );
		return $gated !== '' ? $gated : '';
	}

	/**
	 * @param array|false  $image     Image data.
	 * @param int          $attach_id Attachment ID.
	 * @return array|false
	 */
	public static function filter_attachment_image_src( $image, $attach_id ) {
		if ( ! self::is_private_attachment( $attach_id ) || ! is_array( $image ) ) {
			return $image;
		}
		$gated = self::filter_attachment_url( isset( $image[0] ) ? (string) $image[0] : '', $attach_id );
		if ( $gated === '' ) {
			return false;
		}
		$image[0] = $gated;
		return $image;
	}

	/**
	 * Strip private file locations from the REST media response.
	 *
	 * @param WP_REST_Response $response Response.
	 * @param WP_Post          $post     Attachment.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rest_prepare_attachment( $response, $post ) {
		if ( ! $post || ! self::is_private_attachment( $post->ID ) ) {
			return $response;
		}
		if ( ! self::current_user_can_view_private_file( $post->ID ) ) {
			return new WP_Error( 'thimbleform_private_file', __( 'File not found.', 'thimbleform' ), array( 'status' => 404 ) );
		}

		$data = $response->get_data();
		$form_id = (int) get_post_meta( $post->ID, self::META_FORM, true );
		$gated   = self::file_url( (int) $post->ID, $form_id );
		$data['source_url'] = $gated;
		if ( isset( $data['guid'] ) && is_array( $data['guid'] ) ) {
			$data['guid']['rendered'] = $gated;
			$data['guid']['raw']      = $gated;
		}
		if ( isset( $data['media_details'] ) && is_array( $data['media_details'] ) ) {
			unset( $data['media_details']['file'], $data['media_details']['sizes'] );
		}
		$response->set_data( $data );
		return $response;
	}

	/**
	 * Attachment permalinks must not leak private uploads.
	 */
	public static function block_private_attachment_page() {
		if ( ! is_attachment() ) {
			return;
		}
		$attach_id = (int) get_queried_object_id();
		if ( ! self::is_private_attachment( $attach_id ) ) {
			return;
		}
		if ( self::current_user_can_view_private_file( $attach_id ) ) {
			$form_id = (int) get_post_meta( $attach_id, self::META_FORM, true );
			$gated   = self::file_url( $attach_id, $form_id );
			if ( $gated !== '' ) {
				wp_safe_redirect( $gated );
				exit;
			}
		}
		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
		remove_action( 'template_redirect', 'redirect_canonical' );
	}

	/**
	 * Rename existing private files so guessed upload paths stop working.
	 */
	public static function maybe_obscure_existing_files() {
		if ( (int) get_option( self::HARDEN_OPTION, 0 ) >= self::HARDEN_VERSION ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$offset_key = self::HARDEN_OPTION . '_offset';
		$offset     = max( 0, (int) get_option( $offset_key, 0 ) );
		$batch      = 50;

		$ids = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'posts_per_page' => $batch,
				'offset'         => $offset,
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'fields'         => 'ids',
				'meta_key'       => self::META_PRIVATE, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'     => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);

		foreach ( (array) $ids as $attach_id ) {
			$attach_id = (int) $attach_id;
			$path      = get_attached_file( $attach_id );
			if ( ! is_string( $path ) || $path === '' || ! is_file( $path ) ) {
				continue;
			}
			$base = (string) pathinfo( $path, PATHINFO_FILENAME );
			if ( preg_match( '/^[A-Za-z0-9]{32}(?:-\d+)?$/', $base ) ) {
				continue;
			}
			$new = self::obscure_stored_file( $path );
			if ( $new === $path ) {
				return;
			}
			update_attached_file( $attach_id, $new );
			if ( ! function_exists( 'wp_generate_attachment_metadata' ) ) {
				require_once ABSPATH . 'wp-admin/includes/image.php';
			}
			$metadata = wp_generate_attachment_metadata( $attach_id, $new );
			wp_update_attachment_metadata( $attach_id, $metadata );
			if ( '' === (string) get_post_meta( $attach_id, self::META_ORIG_NAME, true ) ) {
				update_post_meta( $attach_id, self::META_ORIG_NAME, sanitize_file_name( basename( $path ) ) );
			}
		}

		if ( count( (array) $ids ) < $batch ) {
			delete_option( $offset_key );
			update_option( self::HARDEN_OPTION, self::HARDEN_VERSION, false );
			return;
		}

		update_option( $offset_key, $offset + $batch, false );
	}

	/**
	 * @param string $path Absolute file path.
	 * @return bool
	 */
	private static function is_inside_private_dir( $path ) {
		$real = realpath( $path );
		if ( ! is_string( $real ) || $real === '' ) {
			return false;
		}
		$uploads = wp_upload_dir();
		if ( ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) ) {
			return false;
		}
		$real = wp_normalize_path( $real );
		foreach ( self::private_dir_names() as $name ) {
			$root = realpath( trailingslashit( (string) $uploads['basedir'] ) . $name );
			if ( ! is_string( $root ) || $root === '' ) {
				continue;
			}
			$root = trailingslashit( wp_normalize_path( $root ) );
			if ( strpos( $real, $root ) === 0 ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @param int $attach_id Attachment ID.
	 * @return bool
	 */
	private static function current_user_can_view_private_file( $attach_id ) {
		$form_id = (int) get_post_meta( (int) $attach_id, self::META_FORM, true );
		if ( $form_id > 0 && current_user_can( 'edit_post', $form_id ) ) {
			return true;
		}
		if ( class_exists( 'Thimbleform_Capabilities' ) && Thimbleform_Capabilities::can_view_entries() ) {
			if ( class_exists( 'Thimbleform_Submissions' ) && $form_id > 0 ) {
				return Thimbleform_Submissions::user_can_manage_form_entries( $form_id );
			}
			return true;
		}
		return current_user_can( 'edit_posts' );
	}
}
