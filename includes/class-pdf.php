<?php
/**
 * PDF export for Thimbleform entries (Pro).
 *
 * Uses Dompdf when available; otherwise falls back to a printable HTML download.
 *
 * @package Thimbleform_Pro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Thimbleform_Pro_Pdf {

	public static function init() {
		if ( ! class_exists( 'Thimbleform_Features' ) || ! Thimbleform_Features::can( Thimbleform_Features::PDF_EXPORT ) ) {
			return;
		}

		$autoload = THIMBLEFORM_PRO_PATH . 'vendor/autoload.php';
		if ( is_readable( $autoload ) ) {
			require_once $autoload;
		}

		add_filter( 'thimbleform_mail_attachments', array( __CLASS__, 'attach_to_mail' ), 10, 4 );
		add_action( 'admin_post_thimbleform_download_pdf', array( __CLASS__, 'download_pdf' ) );
		add_action( 'post_submitbox_misc_actions', array( __CLASS__, 'entry_download_button' ) );
	}

	/**
	 * @param WP_Post|null $post Post.
	 */
	public static function entry_download_button( $post = null ) {
		if ( ! $post || ! class_exists( 'Thimbleform_Submissions' ) || Thimbleform_Submissions::POST_TYPE !== $post->post_type ) {
			return;
		}
		$url = wp_nonce_url(
			admin_url( 'admin-post.php?action=thimbleform_download_pdf&entry_id=' . (int) $post->ID ),
			'thimbleform_download_pdf_' . (int) $post->ID
		);
		echo '<div class="misc-pub-section">';
		echo '<a class="button" href="' . esc_url( $url ) . '">' . esc_html__( 'Download PDF', 'thimbleform-pro' ) . '</a>';
		echo '</div>';
	}

	public static function download_pdf() {
		$entry_id = isset( $_GET['entry_id'] ) ? (int) $_GET['entry_id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		check_admin_referer( 'thimbleform_download_pdf_' . $entry_id );
		if ( $entry_id <= 0 || ! current_user_can( 'edit_post', $entry_id ) ) {
			wp_die( esc_html__( 'Forbidden.', 'thimbleform-pro' ), 403 );
		}
		if ( ! class_exists( 'Thimbleform_Submissions' ) || Thimbleform_Submissions::POST_TYPE !== get_post_type( $entry_id ) ) {
			wp_die( esc_html__( 'Invalid entry.', 'thimbleform-pro' ), 400 );
		}

		$form_id = (int) get_post_meta( $entry_id, Thimbleform_Submissions::META_FORM, true );
		$data    = get_post_meta( $entry_id, Thimbleform_Submissions::META_DATA, true );
		$data    = is_array( $data ) ? $data : array();
		$html    = self::build_html( $form_id, $data, $entry_id );
		$binary  = self::html_to_pdf( $html );

		if ( is_array( $binary ) && ! empty( $binary['pdf'] ) ) {
			nocache_headers();
			header( 'Content-Type: application/pdf' );
			header( 'Content-Disposition: attachment; filename="thimbleform-entry-' . $entry_id . '.pdf"' );
			echo $binary['pdf']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			exit;
		}

		nocache_headers();
		header( 'Content-Type: text/html; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="thimbleform-entry-' . $entry_id . '.html"' );
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with escaped values.
		exit;
	}

	/**
	 * @param array                $attachments Attachments.
	 * @param int                  $form_id     Form ID.
	 * @param array<string, mixed> $data        Data.
	 * @param array                $mail        Mail config.
	 * @return array
	 */
	public static function attach_to_mail( $attachments, $form_id, $data, $mail ) {
		if ( empty( $mail['pdf_attach'] ) || '1' !== (string) $mail['pdf_attach'] ) {
			return $attachments;
		}
		$html   = self::build_html( (int) $form_id, (array) $data, 0 );
		$binary = self::html_to_pdf( $html );
		if ( ! is_array( $binary ) || empty( $binary['path'] ) ) {
			return $attachments;
		}
		$attachments[] = $binary['path'];
		return $attachments;
	}

	/**
	 * @param int                  $form_id  Form ID.
	 * @param array<string, mixed> $data     Data.
	 * @param int                  $entry_id Entry ID.
	 * @return string
	 */
	public static function build_html( $form_id, array $data, $entry_id = 0 ) {
		$title = $form_id > 0 ? get_the_title( $form_id ) : __( 'Form submission', 'thimbleform-pro' );
		$mail  = $form_id > 0 && class_exists( 'Thimbleform_Form_Config' )
			? Thimbleform_Form_Config::get_mail( $form_id )
			: array();

		$body = '';
		if ( ! empty( $mail['body_template'] ) && class_exists( 'Thimbleform_Mail_Html' ) ) {
			$is_html = Thimbleform_Mail_Html::is_html_mail( (string) $mail['body_template'], $mail );
			$body    = Thimbleform_Mail_Html::expand_loops( (string) $mail['body_template'], $data, true );
			$body    = Thimbleform_Mail_Html::replace_simple_tokens( $body, $data, true );
			$all     = Thimbleform_Mail_Html::format_all_fields( $data, true );
			$body    = str_replace(
				array( '{all_fields}', '{form_title}', '{form_id}' ),
				array( $all, esc_html( (string) $title ), (string) (int) $form_id ),
				$body
			);
			if ( ! $is_html ) {
				$body = '<pre style="font-family:DejaVu Sans,Arial,sans-serif;white-space:pre-wrap">' . esc_html( wp_strip_all_tags( $body ) ) . '</pre>';
			} elseif ( class_exists( 'Thimbleform_Form_Config' ) ) {
				$body = wp_kses( $body, Thimbleform_Form_Config::html_allowed_tags() );
			}
		} else {
			$all  = class_exists( 'Thimbleform_Mail_Html' )
				? Thimbleform_Mail_Html::format_all_fields( $data, true )
				: esc_html( wp_json_encode( $data ) );
			$body = '<h1 style="font-size:18px;margin:0 0 16px">' . esc_html( (string) $title ) . '</h1>' . $all;
		}

		$meta = '';
		if ( $entry_id > 0 ) {
			$meta = '<p style="color:#6b7280;font-size:12px">Entry #' . (int) $entry_id . '</p>';
		}

		return '<!DOCTYPE html><html><head><meta charset="utf-8"><style>
			body{font-family:DejaVu Sans,Arial,Helvetica,sans-serif;font-size:12px;color:#111827;line-height:1.5}
			table{width:100%;border-collapse:collapse}
			td,th{padding:6px 8px;border-bottom:1px solid #e5e7eb;vertical-align:top;text-align:left}
			img{max-width:100%;height:auto}
		</style></head><body>' . $meta . $body . '</body></html>';
	}

	/**
	 * @param string $html HTML.
	 * @return array{pdf?:string,path?:string}|null
	 */
	public static function html_to_pdf( $html ) {
		if ( class_exists( '\Dompdf\Dompdf' ) ) {
			try {
				$options = new \Dompdf\Options();
				$options->set( 'isRemoteEnabled', false );
				$options->set( 'defaultFont', 'DejaVu Sans' );
				$dompdf = new \Dompdf\Dompdf( $options );
				$dompdf->loadHtml( $html, 'UTF-8' );
				$dompdf->setPaper( 'A4', 'portrait' );
				$dompdf->render();
				$pdf = $dompdf->output();
				if ( is_string( $pdf ) && '' !== $pdf ) {
					return self::store_pdf( $pdf );
				}
			} catch ( Exception $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
				// Fall through to built-in writer.
			}
		}

		$text = wp_strip_all_tags( str_replace( array( '<br>', '<br/>', '<br />', '</p>', '</tr>', '</div>' ), "\n", $html ) );
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = preg_replace( "/[ \t]+/", ' ', $text );
		$text = preg_replace( "/\n{3,}/", "\n\n", (string) $text );
		$pdf  = self::simple_text_pdf( (string) $text );
		if ( '' === $pdf ) {
			return null;
		}
		return self::store_pdf( $pdf );
	}

	/**
	 * @param string $pdf Binary PDF.
	 * @return array{pdf:string,path?:string}
	 */
	private static function store_pdf( $pdf ) {
		$uploads = wp_upload_dir();
		$dir     = trailingslashit( $uploads['basedir'] ) . 'thimbleform-pdf';
		if ( class_exists( 'Thimbleform_Security' ) ) {
			Thimbleform_Security::ensure_private_dir( $uploads['basedir'] );
			$dir = trailingslashit( $uploads['basedir'] ) . Thimbleform_Security::UPLOAD_DIR . '/pdf';
		}
		$out = array( 'pdf' => $pdf );
		if ( ! wp_mkdir_p( $dir ) ) {
			return $out;
		}
		$path = trailingslashit( $dir ) . 'entry-' . wp_generate_password( 8, false ) . '-' . time() . '.pdf';
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		file_put_contents( $path, $pdf );
		self::cleanup_temp( $dir );
		$out['path'] = $path;
		return $out;
	}

	/**
	 * Minimal PDF writer (no external deps). Uses Helvetica + transliteration.
	 *
	 * @param string $text Plain text.
	 * @return string
	 */
	private static function simple_text_pdf( $text ) {
		$lines = preg_split( '/\r\n|\r|\n/', $text );
		if ( ! is_array( $lines ) ) {
			$lines = array( $text );
		}
		$max     = 55;
		$wrapped = array();
		foreach ( $lines as $line ) {
			$line = (string) $line;
			if ( function_exists( 'mb_strlen' ) ) {
				while ( mb_strlen( $line, 'UTF-8' ) > $max ) {
					$wrapped[] = mb_substr( $line, 0, $max, 'UTF-8' );
					$line      = mb_substr( $line, $max, null, 'UTF-8' );
				}
			} else {
				while ( strlen( $line ) > $max ) {
					$wrapped[] = substr( $line, 0, $max );
					$line      = substr( $line, $max );
				}
			}
			$wrapped[] = $line;
		}
		return self::simple_ansi_pdf( array_slice( $wrapped, 0, 80 ) );
	}

	/**
	 * @param array<int, string> $lines Lines.
	 * @return string
	 */
	private static function simple_ansi_pdf( array $lines ) {
		$content = "BT /F1 11 Tf 50 780 Td 14 TL\n";
		foreach ( $lines as $i => $line ) {
			$safe     = self::pdf_escape( self::to_pdf_latin( $line ) );
			$content .= ( 0 === $i ? '' : "T*\n" ) . '(' . $safe . ") Tj\n";
		}
		$content .= 'ET';

		$objs = array(
			'<< /Type /Catalog /Pages 2 0 R >>',
			'<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
			'<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
			'<< /Length ' . strlen( $content ) . " >>\nstream\n" . $content . "\nendstream",
			'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
		);

		$pdf  = "%PDF-1.4\n";
		$offs = array( 0 );
		foreach ( $objs as $i => $obj ) {
			$offs[] = strlen( $pdf );
			$pdf   .= ( $i + 1 ) . " 0 obj\n" . $obj . "\nendobj\n";
		}
		$xref = strlen( $pdf );
		$pdf .= 'xref' . "\n0 " . ( count( $objs ) + 1 ) . "\n";
		$pdf .= "0000000000 65535 f \n";
		for ( $i = 1; $i <= count( $objs ); $i++ ) {
			$pdf .= sprintf( "%010d 00000 n \n", $offs[ $i ] );
		}
		$pdf .= 'trailer << /Size ' . ( count( $objs ) + 1 ) . ' /Root 1 0 R >>' . "\n";
		$pdf .= 'startxref' . "\n" . $xref . "\n%%EOF";
		return $pdf;
	}

	/**
	 * @param string $text Text.
	 * @return string
	 */
	private static function to_pdf_latin( $text ) {
		if ( function_exists( 'iconv' ) ) {
			$converted = @iconv( 'UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( is_string( $converted ) ) {
				return $converted;
			}
		}
		return preg_replace( '/[^\x20-\x7E]/', '?', $text );
	}

	/**
	 * @param string $text Text.
	 * @return string
	 */
	private static function pdf_escape( $text ) {
		return str_replace( array( '\\', '(', ')' ), array( '\\\\', '\\(', '\\)' ), $text );
	}

	/**
	 * @param string $dir Directory.
	 */
	private static function cleanup_temp( $dir ) {
		$files = glob( trailingslashit( $dir ) . 'entry-*.pdf' );
		if ( ! is_array( $files ) ) {
			return;
		}
		$cutoff = time() - DAY_IN_SECONDS;
		foreach ( $files as $file ) {
			if ( is_string( $file ) && filemtime( $file ) < $cutoff ) {
				wp_delete_file( $file );
			}
		}
	}
}
