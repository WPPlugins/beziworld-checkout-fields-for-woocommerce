<?php
/**
 * Private storage of uploaded files.
 *
 * @package Beziworld\CheckoutFields
 */

namespace Beziworld\CheckoutFields\Files;

use Beziworld\CheckoutFields\Config\Repository;
use Beziworld\CheckoutFields\Config\Schema;
use Beziworld\CheckoutFields\Config\Settings;
use Beziworld\CheckoutFields\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Handles files sent through file fields.
 *
 * Files go to a directory with a random name inside the uploads directory,
 * protected by deny rules for Apache and IIS and stored under random names
 * with a .dat extension. Every file is encrypted at rest with a site key kept
 * in the database, so a server that ignores the deny rules (for example
 * Nginx) only ever exposes ciphertext and never executes or renders the
 * content. The type is checked from the file content, not from the name, and
 * archives (ZIP and the ZIP based office formats) are inspected entry by entry
 * so that no program, script, macro or nested archive is ever stored. Files
 * are first kept as temporary uploads bound to the shopping session; placing
 * the order moves them to the order. They are served only through signed
 * links that expire, or to users who may edit orders.
 */
class Uploads {

	public const NONCE     = 'bwcf_upload';
	public const CRON      = 'bwcf_cleanup_uploads';
	public const DIR_OPT   = 'bwcf_storage_dir';
	public const META_FILE = '_bwcf_file_';
	public const KEY_OPT   = 'bwcf_storage_key';

	/**
	 * Marker at the start of every encrypted file.
	 */
	private const MAGIC = "BWCF\x01";

	/**
	 * Plain text bytes per encrypted chunk.
	 */
	private const CHUNK = 65536;

	/**
	 * Parameters of the libsodium secretstream XChaCha20-Poly1305 construction.
	 * Defined here because the sodium_compat polyfill bundled with WordPress
	 * does not declare every SODIUM_* constant when ext-sodium is missing.
	 */
	private const KEY_BYTES    = 32;
	private const HEADER_BYTES = 24;
	private const A_BYTES      = 17;
	private const TAG_MESSAGE  = 0;
	private const TAG_FINAL    = 3;

	/**
	 * Extensions inspected as ZIP archives.
	 */
	private const ARCHIVES = array( 'zip', 'docx', 'xlsx', 'odt' );

	/**
	 * Extensions never accepted inside an archive: programs, scripts, markup,
	 * macro-enabled office documents and nested archives.
	 */
	private const BLOCKED_ENTRIES = array(
		'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'pht', 'phps', 'phar', 'inc',
		'cgi', 'pl', 'py', 'rb', 'sh', 'bash', 'asp', 'aspx', 'jsp', 'jspx',
		'js', 'mjs', 'vbs', 'vbe', 'wsf', 'wsh', 'hta', 'html', 'htm', 'xhtml', 'shtml', 'svg', 'svgz',
		'exe', 'dll', 'com', 'bat', 'cmd', 'msi', 'scr', 'ps1', 'jar', 'so', 'dylib', 'apk', 'cpl', 'lnk', 'reg',
		'docm', 'dotm', 'xlsm', 'xltm', 'xlsb', 'xlam', 'pptm', 'potm', 'ppsm',
		'zip', 'rar', '7z', 'gz', 'tgz', 'tar', 'bz2', 'xz', 'cab', 'iso', 'war',
	);

	/**
	 * Names never accepted inside an archive.
	 */
	private const BLOCKED_NAMES = array( '.htaccess', '.user.ini', 'web.config', 'vbaproject.bin', 'vbadata.xml' );

	/**
	 * Largest number of entries and total unpacked size of an accepted archive.
	 */
	private const ARCHIVE_MAX_ENTRIES = 2000;
	private const ARCHIVE_MAX_BYTES   = 268435456;

	/**
	 * Configuration.
	 *
	 * @var Repository
	 */
	private $repo;

	/**
	 * Creates the module.
	 *
	 * @param Repository $repo Configuration.
	 */
	public function __construct( Repository $repo ) {
		$this->repo = $repo;
	}

	/**
	 * Hooks into WordPress.
	 */
	public function register(): void {
		add_action( 'wp_ajax_bwcf_upload', array( $this, 'ajax_upload' ) );
		add_action( 'wp_ajax_nopriv_bwcf_upload', array( $this, 'ajax_upload' ) );
		add_action( 'admin_post_bwcf_file', array( $this, 'serve' ) );
		add_action( 'admin_post_nopriv_bwcf_file', array( $this, 'serve' ) );
		add_action( self::CRON, array( $this, 'cleanup' ) );
	}

	/**
	 * Base directory with a trailing slash; created on first use.
	 *
	 * @return string Empty when the uploads directory is not writable.
	 */
	public function base(): string {
		$name = (string) get_option( self::DIR_OPT, '' );
		if ( '' === $name || ! preg_match( '/^bwcf-private-[a-z0-9]{20}$/', $name ) ) {
			$name = 'bwcf-private-' . strtolower( wp_generate_password( 20, false, false ) );
			update_option( self::DIR_OPT, $name, false );
		}
		$uploads = wp_upload_dir( null, false );
		if ( ! empty( $uploads['error'] ) ) {
			return '';
		}
		$dir = trailingslashit( (string) $uploads['basedir'] ) . $name . '/';
		if ( ! is_dir( $dir . 'tmp' ) && ! wp_mkdir_p( $dir . 'tmp' ) ) {
			return '';
		}
		if ( ! is_dir( $dir . 'orders' ) ) {
			wp_mkdir_p( $dir . 'orders' );
		}
		self::protect( $dir );
		return $dir;
	}

	/**
	 * Writes the deny rules and empty index files.
	 *
	 * @param string $dir Directory.
	 */
	public static function protect( string $dir ): void {
		$files = array(
			'.htaccess'  => "# Private uploads of Beziworld - Checkout Fields.\n<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n\tOrder allow,deny\n\tDeny from all\n</IfModule>\nOptions -Indexes\n",
			'web.config' => "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration><system.webServer><authorization><deny users=\"*\" /></authorization></system.webServer></configuration>\n",
			'index.php'  => "<?php\n// Silence is golden.\n",
		);
		foreach ( $files as $name => $content ) {
			if ( ! is_file( $dir . $name ) ) {
				file_put_contents( $dir . $name, $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Small protection file in the private directory.
			}
		}
		foreach ( array( 'tmp', 'orders' ) as $sub ) {
			if ( is_dir( $dir . $sub ) && ! is_file( $dir . $sub . '/index.php' ) ) {
				file_put_contents( $dir . $sub . '/index.php', $files['index.php'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Small protection file in the private directory.
			}
		}
	}

	/**
	 * Owner of temporary uploads: the WooCommerce session or the user.
	 *
	 * @return string
	 */
	public static function owner(): string {
		if ( function_exists( 'WC' ) && WC()->session && method_exists( WC()->session, 'get_customer_id' ) ) {
			$id = (string) WC()->session->get_customer_id();
			if ( '' !== $id ) {
				return 's:' . $id;
			}
		}
		$user = get_current_user_id();
		return $user ? 'u:' . $user : '';
	}

	/**
	 * AJAX: receives one file.
	 */
	public function ajax_upload(): void {
		if ( ! check_ajax_referer( self::NONCE, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Your session has expired. Reload the page and try again.', 'beziworld-checkout-fields-for-woocommerce' ) ), 403 );
		}
		$key = isset( $_POST['field'] ) ? sanitize_key( wp_unslash( $_POST['field'] ) ) : '';
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The upload array is validated in accept().
		$file   = isset( $_FILES['file'] ) && is_array( $_FILES['file'] ) ? $_FILES['file'] : array();
		$result = $this->accept( $key, $file, true );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		}
		wp_send_json_success( $result );
	}

	/**
	 * Validates and stores a temporary upload.
	 *
	 * @param string               $key      Field key.
	 * @param array<string, mixed> $file     Entry of $_FILES.
	 * @param bool                 $uploaded Whether the file must be an HTTP upload (false only in tests and WP-CLI).
	 * @return array<string, mixed>|\WP_Error Token, name and size.
	 */
	public function accept( string $key, array $file, bool $uploaded = true ) {
		$field = $this->repo->field( $key );
		if ( null === $field || 'file' !== $field['type'] || empty( $field['enabled'] ) ) {
			return new \WP_Error( 'bwcf_upload_field', __( 'This field does not accept files.', 'beziworld-checkout-fields-for-woocommerce' ) );
		}
		$owner = self::owner();
		if ( '' === $owner ) {
			return new \WP_Error( 'bwcf_upload_session', __( 'Add a product to the cart before uploading files.', 'beziworld-checkout-fields-for-woocommerce' ) );
		}
		if ( ! $this->rate_ok( $owner ) ) {
			return new \WP_Error( 'bwcf_upload_rate', __( 'Too many files were uploaded. Try again later.', 'beziworld-checkout-fields-for-woocommerce' ) );
		}
		$tmp   = (string) ( $file['tmp_name'] ?? '' );
		$name  = sanitize_file_name( wp_basename( (string) ( $file['name'] ?? '' ) ) );
		$error = (int) ( $file['error'] ?? UPLOAD_ERR_NO_FILE );
		if ( UPLOAD_ERR_OK !== $error || '' === $tmp || ! is_file( $tmp ) || ( $uploaded && ! is_uploaded_file( $tmp ) ) ) {
			return new \WP_Error( 'bwcf_upload_missing', UPLOAD_ERR_INI_SIZE === $error || UPLOAD_ERR_FORM_SIZE === $error ? __( 'The file is larger than the server allows.', 'beziworld-checkout-fields-for-woocommerce' ) : __( 'No file was received.', 'beziworld-checkout-fields-for-woocommerce' ) );
		}
		$check = self::check_file( $tmp, $name, $field );
		if ( is_wp_error( $check ) ) {
			return $check;
		}
		$base = $this->base();
		if ( '' === $base ) {
			return new \WP_Error( 'bwcf_upload_storage', __( 'The file could not be stored. Please contact the store.', 'beziworld-checkout-fields-for-woocommerce' ) );
		}
		$token  = strtolower( wp_generate_password( 32, false, false ) );
		$target = $base . 'tmp/' . $token . '.dat';
		// The source was checked with is_uploaded_file() above; PHP removes it at the end of the request.
		if ( ! self::encrypt( $tmp, $target ) ) {
			return new \WP_Error( 'bwcf_upload_storage', __( 'The file could not be stored. Please contact the store.', 'beziworld-checkout-fields-for-woocommerce' ) );
		}
		$record = array(
			'name'  => $name,
			'mime'  => $check['mime'],
			'size'  => (int) filesize( $tmp ),
			'field' => $key,
			'owner' => $owner,
			'path'  => 'tmp/' . $token . '.dat',
			'time'  => time(),
		);
		set_transient( 'bwcf_up_' . $token, $record, (int) Settings::get( 'temp_hours' ) * HOUR_IN_SECONDS );

		/**
		 * Fires after a temporary upload is stored.
		 *
		 * @param array<string, mixed> $record Upload record.
		 * @param string               $token  Token.
		 */
		do_action( 'bwcf/file_uploaded', $record, $token );

		return array(
			'token' => $token,
			'name'  => $name,
			'size'  => size_format( $record['size'] ),
		);
	}

	/**
	 * Checks size, extension and content of a file.
	 *
	 * @param string               $path  File path.
	 * @param string               $name  Original name.
	 * @param array<string, mixed> $field Field.
	 * @return array{ext: string, mime: string}|\WP_Error
	 */
	public static function check_file( string $path, string $name, array $field ) {
		$max = (float) $field['file']['max_mb'] * MB_IN_BYTES;
		if ( filesize( $path ) > $max || filesize( $path ) <= 0 ) {
			/* translators: %s: maximum size. */
			return new \WP_Error( 'bwcf_upload_size', sprintf( __( 'The file is empty or larger than %s.', 'beziworld-checkout-fields-for-woocommerce' ), size_format( (int) $max ) ) );
		}
		$ext   = strtolower( (string) pathinfo( $name, PATHINFO_EXTENSION ) );
		$ext   = 'jpeg' === $ext || 'jpe' === $ext ? 'jpg' : $ext;
		$known = Schema::file_types();
		$types = array_intersect( (array) $field['file']['types'], array_keys( $known ) );
		if ( '' === $ext || ! in_array( $ext, $types, true ) ) {
			/* translators: %s: list of extensions. */
			return new \WP_Error( 'bwcf_upload_type', sprintf( __( 'This file type is not accepted. Allowed types: %s.', 'beziworld-checkout-fields-for-woocommerce' ), strtoupper( implode( ', ', $types ) ) ) );
		}
		$mime = self::detect_mime( $path );
		if ( '' === $mime || ! in_array( $mime, $known[ $ext ], true ) ) {
			return new \WP_Error( 'bwcf_upload_content', __( 'The file content does not match its type.', 'beziworld-checkout-fields-for-woocommerce' ) );
		}
		if ( in_array( $ext, array( 'jpg', 'png', 'gif', 'webp' ), true ) && false === @getimagesize( $path ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Invalid images are reported below.
			return new \WP_Error( 'bwcf_upload_content', __( 'The file content does not match its type.', 'beziworld-checkout-fields-for-woocommerce' ) );
		}
		$head = (string) file_get_contents( $path, false, null, 0, 2048 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading the first bytes of a local temporary file.
		if ( preg_match( '/<\?php|<script|<html|<svg|<iframe/i', $head ) && ! in_array( $ext, array( 'pdf', 'docx', 'xlsx', 'odt', 'zip', 'doc' ), true ) ) {
			return new \WP_Error( 'bwcf_upload_content', __( 'The file content does not match its type.', 'beziworld-checkout-fields-for-woocommerce' ) );
		}
		if ( in_array( $ext, array( 'txt', 'csv' ), true ) && self::contains( $path, array( '<?php', '<?=' ) ) ) {
			return new \WP_Error( 'bwcf_upload_content', __( 'The file content does not match its type.', 'beziworld-checkout-fields-for-woocommerce' ) );
		}
		if ( in_array( $ext, self::ARCHIVES, true ) ) {
			$archive = self::inspect_archive( $path );
			if ( is_wp_error( $archive ) ) {
				return $archive;
			}
		}
		if ( 'doc' === $ext && self::contains( $path, array( self::utf16( '_VBA_PROJECT' ), self::utf16( 'Macros' ) ) ) ) {
			return self::archive_error();
		}

		/**
		 * Filters the result of the file check; return a WP_Error to reject the file.
		 *
		 * @param array{ext: string, mime: string} $result Result.
		 * @param string                           $path   Temporary path.
		 * @param array<string, mixed>             $field  Field.
		 */
		return apply_filters(
			'bwcf/check_file',
			array(
				'ext'  => $ext,
				'mime' => $mime,
			),
			$path,
			$field
		);
	}

	/**
	 * Inspects every entry of a ZIP based file.
	 *
	 * The file is rejected when it cannot be opened, is too large once
	 * unpacked, holds an entry with an unsafe path, or holds a program,
	 * script, markup file, office macro or nested archive, recognised either
	 * by the entry name or by PHP code at the start of the entry.
	 *
	 * @param string $path File path.
	 * @return true|\WP_Error
	 */
	public static function inspect_archive( string $path ) {
		if ( ! class_exists( 'ZipArchive' ) ) {
			return new \WP_Error( 'bwcf_upload_archive', __( 'Archives cannot be checked on this server, so they are not accepted. Ask the host to enable the PHP zip extension.', 'beziworld-checkout-fields-for-woocommerce' ) );
		}
		$zip = new \ZipArchive();
		if ( true !== $zip->open( $path ) ) {
			return new \WP_Error( 'bwcf_upload_content', __( 'The file content does not match its type.', 'beziworld-checkout-fields-for-woocommerce' ) );
		}
		$result = true;
		$total  = 0;
		$count  = (int) $zip->numFiles; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- ZipArchive property.
		if ( $count > self::ARCHIVE_MAX_ENTRIES ) {
			$result = self::archive_error();
		}
		for ( $i = 0; true === $result && $i < $count; $i++ ) {
			$stat = $zip->statIndex( $i );
			if ( false === $stat ) {
				$result = self::archive_error();
				break;
			}
			$name   = str_replace( '\\', '/', (string) $stat['name'] );
			$total += (int) $stat['size'];
			$base   = strtolower( wp_basename( $name ) );
			$ext    = strtolower( (string) pathinfo( $base, PATHINFO_EXTENSION ) );
			$folder = strtolower( (string) strtok( $name, '/' ) );
			if ( $total > self::ARCHIVE_MAX_BYTES
				|| false !== strpos( $name, '..' )
				|| 0 === strpos( $name, '/' )
				|| preg_match( '/^[a-z]:/i', $name )
				|| in_array( $ext, self::BLOCKED_ENTRIES, true )
				|| in_array( $base, self::BLOCKED_NAMES, true )
				|| ( $name !== $folder && in_array( $folder, array( 'basic', 'scripts' ), true ) )
			) {
				$result = self::archive_error();
				break;
			}
			if ( '/' === substr( $name, -1 ) ) {
				continue;
			}
			$stream = $zip->getStream( $name );
			if ( false === $stream ) {
				$result = self::archive_error();
				break;
			}
			$head = (string) fread( $stream, 1024 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Reading the start of an archive entry.
			fclose( $stream ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closing the archive entry stream.
			if ( preg_match( '/<\?php|<\?=|^#!/i', $head ) ) {
				$result = self::archive_error();
			}
		}
		$zip->close();
		return $result;
	}

	/**
	 * Error for an archive or document that holds code.
	 *
	 * @return \WP_Error
	 */
	private static function archive_error(): \WP_Error {
		return new \WP_Error( 'bwcf_upload_archive', __( 'The file contains programs, scripts, macros or other archives, which are not accepted.', 'beziworld-checkout-fields-for-woocommerce' ) );
	}

	/**
	 * Whether a file contains any of the given byte sequences, case-insensitively.
	 *
	 * @param string   $path    File path.
	 * @param string[] $needles Byte sequences.
	 * @return bool
	 */
	private static function contains( string $path, array $needles ): bool {
		$handle = fopen( $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Scanning a local temporary file.
		if ( false === $handle ) {
			return true;
		}
		$overlap = max( array_map( 'strlen', $needles ) ) - 1;
		$tail    = '';
		$found   = false;
		while ( ! $found && ! feof( $handle ) ) {
			$chunk = $tail . (string) fread( $handle, self::CHUNK ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Scanning a local temporary file.
			foreach ( $needles as $needle ) {
				if ( false !== stripos( $chunk, $needle ) ) {
					$found = true;
					break;
				}
			}
			$tail = $overlap > 0 ? substr( $chunk, -$overlap ) : '';
		}
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closing the scanned file.
		return $found;
	}

	/**
	 * UTF-16LE form of an ASCII name, as used for stream names in legacy office files.
	 *
	 * @param string $text ASCII text.
	 * @return string
	 */
	private static function utf16( string $text ): string {
		return implode( "\0", str_split( $text ) ) . "\0";
	}

	/**
	 * Encryption key of the private storage; created on first use.
	 *
	 * @return string 32 raw bytes.
	 */
	private static function key(): string {
		$stored = (string) get_option( self::KEY_OPT, '' );
		$key    = '' !== $stored ? base64_decode( $stored, true ) : false; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decoding the stored binary key.
		if ( false === $key || self::KEY_BYTES !== strlen( $key ) ) {
			$key = sodium_crypto_secretstream_xchacha20poly1305_keygen();
			update_option( self::KEY_OPT, base64_encode( $key ), false ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Storing the binary key as text.
		}
		return $key;
	}

	/**
	 * Writes an encrypted copy of a file.
	 *
	 * @param string $source Plain file.
	 * @param string $target Encrypted file inside the private directory.
	 * @return bool
	 */
	public static function encrypt( string $source, string $target ): bool {
		// phpcs:disable WordPress.WP.AlternativeFunctions -- Streaming encryption between local files inside the private directory.
		$in  = fopen( $source, 'rb' );
		$out = false === $in ? false : fopen( $target, 'wb' );
		if ( false === $in || false === $out ) {
			if ( false !== $in ) {
				fclose( $in );
			}
			return false;
		}
		list( $state, $header ) = sodium_crypto_secretstream_xchacha20poly1305_init_push( self::key() );
		$ok   = false !== fwrite( $out, self::MAGIC . $header );
		$next = (string) fread( $in, self::CHUNK );
		while ( $ok ) {
			$chunk = $next;
			$next  = feof( $in ) ? '' : (string) fread( $in, self::CHUNK );
			$last  = '' === $next && feof( $in );
			$tag   = $last ? self::TAG_FINAL : self::TAG_MESSAGE;
			$ok    = false !== fwrite( $out, sodium_crypto_secretstream_xchacha20poly1305_push( $state, $chunk, '', $tag ) );
			if ( $last ) {
				break;
			}
		}
		fclose( $in );
		fclose( $out );
		// phpcs:enable WordPress.WP.AlternativeFunctions
		if ( ! $ok ) {
			wp_delete_file( $target );
		}
		return $ok;
	}

	/**
	 * Sends the decrypted content of a stored file to the output.
	 *
	 * Files written before encryption was introduced have no marker and are
	 * sent as they are.
	 *
	 * @param string $path Stored file.
	 * @return bool False when the file is damaged or was encrypted with another key.
	 */
	public static function output( string $path ): bool {
		// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput.OutputNotEscaped -- Streaming a private binary file to the browser.
		$in = fopen( $path, 'rb' );
		if ( false === $in ) {
			return false;
		}
		$magic = (string) fread( $in, strlen( self::MAGIC ) );
		if ( self::MAGIC !== $magic ) {
			echo $magic;
			fpassthru( $in );
			fclose( $in );
			return true;
		}
		$header = (string) fread( $in, self::HEADER_BYTES );
		try {
			$state = sodium_crypto_secretstream_xchacha20poly1305_init_pull( $header, self::key() );
		} catch ( \Throwable $e ) {
			fclose( $in );
			return false;
		}
		$size = self::CHUNK + self::A_BYTES;
		$ok   = false;
		while ( ! feof( $in ) ) {
			$cipher = (string) fread( $in, $size );
			if ( '' === $cipher ) {
				break;
			}
			$result = sodium_crypto_secretstream_xchacha20poly1305_pull( $state, $cipher );
			if ( false === $result ) {
				break;
			}
			echo $result[0];
			if ( self::TAG_FINAL === (int) $result[1] ) {
				$ok = true;
				break;
			}
		}
		fclose( $in );
		// phpcs:enable
		return $ok;
	}

	/**
	 * MIME type detected from the content.
	 *
	 * @param string $path Path.
	 * @return string
	 */
	public static function detect_mime( string $path ): string {
		if ( function_exists( 'finfo_open' ) ) {
			$finfo = finfo_open( FILEINFO_MIME_TYPE );
			if ( false !== $finfo ) {
				$mime = (string) finfo_file( $finfo, $path );
				if ( PHP_VERSION_ID < 80100 ) {
					finfo_close( $finfo ); // phpcs:ignore PHPCompatibility.FunctionUse.RemovedFunctions.finfo_closeDeprecated -- Needed before PHP 8.1 only.
				}
				return $mime;
			}
		}
		if ( function_exists( 'mime_content_type' ) ) {
			return (string) mime_content_type( $path );
		}
		$info = wp_get_image_mime( $path );
		return false === $info ? '' : (string) $info;
	}

	/**
	 * Limits uploads to 30 per hour and session.
	 *
	 * @param string $owner Owner.
	 * @return bool
	 */
	private function rate_ok( string $owner ): bool {
		$key   = 'bwcf_rate_' . md5( $owner );
		$count = (int) get_transient( $key );

		/**
		 * Filters the number of files one session may upload per hour.
		 *
		 * @param int $limit Limit.
		 */
		if ( $count >= (int) apply_filters( 'bwcf/upload_rate_limit', 30 ) ) {
			return false;
		}
		set_transient( $key, $count + 1, HOUR_IN_SECONDS );
		return true;
	}

	/**
	 * Temporary upload owned by the current session.
	 *
	 * @param string $token Token.
	 * @param string $key   Field key.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function claim( string $token, string $key ) {
		$token  = strtolower( (string) preg_replace( '/[^a-z0-9]/i', '', $token ) );
		$record = 32 === strlen( $token ) ? get_transient( 'bwcf_up_' . $token ) : false;
		if ( ! is_array( $record ) || $record['field'] !== $key || $record['owner'] !== self::owner() ) {
			return new \WP_Error( 'bwcf_file_token', __( 'The uploaded file has expired. Please upload it again.', 'beziworld-checkout-fields-for-woocommerce' ) );
		}
		$record['token'] = $token;
		return $record;
	}

	/**
	 * Moves a claimed upload to the order and stores its record.
	 *
	 * @param \WC_Order            $order  Order (saved later by the caller).
	 * @param array<string, mixed> $field  Field.
	 * @param array<string, mixed> $record Claimed record.
	 * @return bool
	 */
	public function attach( \WC_Order $order, array $field, array $record ): bool {
		$base = $this->base();
		if ( '' === $base || ! is_file( $base . $record['path'] ) ) {
			return false;
		}
		$folder = 'orders/' . gmdate( 'Y/m' ) . '/';
		wp_mkdir_p( $base . $folder );
		$target = $folder . strtolower( wp_generate_password( 24, false, false ) ) . '.dat';
		if ( ! rename( $base . $record['path'], $base . $target ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Moving a file inside the private directory.
			return false;
		}
		delete_transient( 'bwcf_up_' . $record['token'] );
		$stored = array(
			'name' => $record['name'],
			'mime' => $record['mime'],
			'size' => $record['size'],
			'path' => $target,
		);
		$order->update_meta_data( self::META_FILE . $field['key'], $stored );
		$order->update_meta_data( '_' . $field['key'], $record['name'] );
		return true;
	}

	/**
	 * Stored file record of an order field.
	 *
	 * @param \WC_Order $order Order.
	 * @param string    $key   Field key.
	 * @return array<string, mixed>|null
	 */
	public static function record( \WC_Order $order, string $key ): ?array {
		$record = $order->get_meta( self::META_FILE . $key, true );
		return is_array( $record ) && ! empty( $record['path'] ) ? $record : null;
	}

	/**
	 * Signed download link.
	 *
	 * @param int    $order_id Order id.
	 * @param string $key      Field key.
	 * @param int    $days     Validity in days, 0 for the setting.
	 * @return string
	 */
	public static function url( int $order_id, string $key, int $days = 0 ): string {
		$days    = $days > 0 ? $days : (int) Settings::get( 'link_days' );
		$expires = time() + $days * DAY_IN_SECONDS;
		return add_query_arg(
			array(
				'action' => 'bwcf_file',
				'order'  => $order_id,
				'field'  => $key,
				'exp'    => $expires,
				'sig'    => self::sign( $order_id, $key, $expires ),
			),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * Signature of a link.
	 *
	 * @param int    $order_id Order id.
	 * @param string $key      Field key.
	 * @param int    $expires  Expiry timestamp.
	 * @return string
	 */
	public static function sign( int $order_id, string $key, int $expires ): string {
		return hash_hmac( 'sha256', $order_id . '|' . $key . '|' . $expires, wp_salt( 'auth' ) . 'bwcf-file' );
	}

	/**
	 * Whether a link is valid.
	 *
	 * @param int    $order_id Order id.
	 * @param string $key      Field key.
	 * @param int    $expires  Expiry.
	 * @param string $sig      Signature.
	 * @return bool
	 */
	public static function verify( int $order_id, string $key, int $expires, string $sig ): bool {
		return $expires >= time() && hash_equals( self::sign( $order_id, $key, $expires ), $sig );
	}

	/**
	 * Streams a file for a valid link or an order manager.
	 */
	public function serve(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Access is controlled by the HMAC signature or the capability.
		$order_id = isset( $_GET['order'] ) ? absint( $_GET['order'] ) : 0;
		$key      = isset( $_GET['field'] ) ? sanitize_key( wp_unslash( $_GET['field'] ) ) : '';
		$expires  = isset( $_GET['exp'] ) ? absint( $_GET['exp'] ) : 0;
		$sig      = isset( $_GET['sig'] ) ? sanitize_text_field( wp_unslash( $_GET['sig'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$allowed = self::verify( $order_id, $key, $expires, $sig ) || current_user_can( 'edit_shop_order', $order_id ) || current_user_can( Plugin::capability() );
		$order   = $order_id ? wc_get_order( $order_id ) : false;
		$record  = $order instanceof \WC_Order ? self::record( $order, $key ) : null;
		$base    = $this->base();
		if ( ! $allowed || null === $record || '' === $base || ! is_file( $base . $record['path'] ) || false !== strpos( (string) $record['path'], '..' ) ) {
			wp_die( esc_html__( 'The file is not available or the link has expired.', 'beziworld-checkout-fields-for-woocommerce' ), '', array( 'response' => 403 ) );
		}
		$path = $base . $record['path'];
		nocache_headers();
		header( 'Content-Type: ' . ( preg_match( '#^[a-z0-9.+-]+/[a-z0-9.+-]+$#i', (string) $record['mime'] ) ? $record['mime'] : 'application/octet-stream' ) );
		header( 'Content-Disposition: attachment; filename="' . str_replace( array( '"', "\r", "\n" ), '', sanitize_file_name( (string) $record['name'] ) ) . '"' );
		header( 'Content-Length: ' . (int) $record['size'] );
		header( 'X-Content-Type-Options: nosniff' );
		header( "Content-Security-Policy: default-src 'none'; sandbox" );
		self::output( $path );
		exit;
	}

	/**
	 * Removes expired temporary uploads.
	 *
	 * @return int Removed files.
	 */
	public function cleanup(): int {
		$base = $this->base();
		if ( '' === $base ) {
			return 0;
		}
		$limit   = time() - (int) Settings::get( 'temp_hours' ) * HOUR_IN_SECONDS;
		$removed = 0;
		foreach ( (array) glob( $base . 'tmp/*.dat' ) as $file ) {
			if ( is_string( $file ) && filemtime( $file ) < $limit ) {
				wp_delete_file( $file );
				++$removed;
			}
		}
		return $removed;
	}

	/**
	 * Deletes the files of an order (privacy eraser, order deletion).
	 *
	 * @param \WC_Order $order Order.
	 * @return int Deleted files.
	 */
	public function delete_for_order( \WC_Order $order ): int {
		$base    = $this->base();
		$deleted = 0;
		foreach ( $order->get_meta_data() as $meta ) {
			$data = $meta->get_data();
			if ( 0 !== strpos( (string) $data['key'], self::META_FILE ) || ! is_array( $data['value'] ) ) {
				continue;
			}
			$path = (string) ( $data['value']['path'] ?? '' );
			if ( '' !== $base && '' !== $path && false === strpos( $path, '..' ) && is_file( $base . $path ) ) {
				wp_delete_file( $base . $path );
				++$deleted;
			}
			$order->delete_meta_data( (string) $data['key'] );
		}
		return $deleted;
	}
}
