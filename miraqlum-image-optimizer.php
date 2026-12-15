<?php
/**
 * Plugin Name: MiraQlum Image Optimizer
 * Description: Verification-first image preparation for new uploads: conversion, resizing, privacy metadata cleanup, sRGB normalization and output checks.
 * Version: 0.6.5
 * Requires at least: 6.7
 * Requires PHP: 7.4
 * Author: Márkus Péter
 * Author URI: https://miraqlum.com
 * License: GPL-2.0-or-later
 * Text Domain: miraqlum-image-optimizer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class MiraQlum_Image_Optimizer {
	const VERSION    = '0.6.5';
	const OPTION_KEY = 'mqio_settings';
	const META_REPORT = '_mqio_process_report';

	private static $instance = null;
	private $pending_report = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		register_activation_hook( __FILE__, array( __CLASS__, 'activate' ) );

		add_action( 'admin_menu', array( $this, 'admin_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'admin_assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), array( $this, 'plugin_action_links' ) );
		add_filter( 'plugin_row_meta', array( $this, 'plugin_row_meta' ), 10, 2 );

		add_filter( 'upload_mimes', array( $this, 'upload_mimes' ), 20, 2 );
		add_filter( 'wp_handle_upload_prefilter', array( $this, 'prefilter_upload' ), 20 );
		add_filter( 'wp_handle_sideload_prefilter', array( $this, 'prefilter_upload' ), 20 );
		add_filter( 'wp_handle_upload', array( $this, 'process_uploaded_file' ), 20, 2 );
		add_filter( 'wp_generate_attachment_metadata', array( $this, 'cleanup_companion_source' ), 999, 3 );
		add_filter( 'wp_prepare_attachment_for_js', array( $this, 'attachment_js_data' ), 20, 3 );
		add_filter( 'attachment_fields_to_edit', array( $this, 'attachment_fields' ), 20, 2 );
		add_action( 'add_attachment', array( $this, 'save_pending_report' ), 90 );
	}

	public static function activate() {
		if ( false === get_option( self::OPTION_KEY, false ) ) {
			add_option( self::OPTION_KEY, self::defaults(), '', false );
		}
	}

	private static function site_default_suffix() {
		$host = function_exists( 'home_url' ) ? wp_parse_url( home_url( '/' ), PHP_URL_HOST ) : '';
		$host = strtolower( preg_replace( '/^www\./i', '', (string) $host ) );
		if ( '' === $host ) {
			return 'site';
		}

		$parts = array_values( array_filter( explode( '.', $host ) ) );
		$count = count( $parts );
		$base = $host;

		if ( $count >= 2 ) {
			$base = $parts[ $count - 2 ];
			// Common two-level public suffixes, e.g. example.co.uk.
			$two_level = array( 'co', 'com', 'org', 'net', 'gov', 'ac' );
			if ( $count >= 3 && 2 === strlen( $parts[ $count - 1 ] ) && in_array( $parts[ $count - 2 ], $two_level, true ) ) {
				$base = $parts[ $count - 3 ];
			}
		}

		$base = sanitize_title( $base );
		return '' !== $base ? $base : 'site';
	}

	private static function defaults() {
		return array(
			'enabled'         => 1,
			'quality'         => 82,
			'max_dimension'   => 1920,
			'suffix_enabled'  => 1,
			'suffix'          => self::site_default_suffix(),
			'alt_from_filename' => 1,
			'jpeg_webp'       => 1,
			'jfif_webp'       => 1,
			'heic_webp'       => 1,
			'tiff_webp'       => 1,
			'png_mode'        => 'ask',
			'privacy_cleanup' => 1,
			'max_pixels'      => 120000000,
			'max_input_mb'    => 50,
			'remove_heic_source' => 1,
		);
	}

	private function settings() {
		$saved = get_option( self::OPTION_KEY, array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
	}

	private function is_enabled() {
		$s = $this->settings();
		return ! empty( $s['enabled'] );
	}

	public function register_settings() {
		register_setting(
			'mqio_settings_group',
			self::OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
				'default'           => self::defaults(),
			)
		);
	}

	public function sanitize_settings( $input ) {
		$defaults = self::defaults();
		$input = is_array( $input ) ? $input : array();
		$out = $defaults;

		foreach ( array( 'enabled', 'suffix_enabled', 'alt_from_filename', 'jpeg_webp', 'jfif_webp', 'heic_webp', 'tiff_webp', 'privacy_cleanup', 'remove_heic_source' ) as $key ) {
			$out[ $key ] = empty( $input[ $key ] ) ? 0 : 1;
		}

		$out['quality'] = min( 100, max( 60, absint( $input['quality'] ?? $defaults['quality'] ) ) );
		$out['max_dimension'] = min( 8192, max( 800, absint( $input['max_dimension'] ?? $defaults['max_dimension'] ) ) );
		$out['max_pixels'] = min( 250000000, max( 20000000, absint( $input['max_pixels'] ?? $defaults['max_pixels'] ) ) );
		$out['max_input_mb'] = min( 200, max( 5, absint( $input['max_input_mb'] ?? $defaults['max_input_mb'] ) ) );

		$suffix = sanitize_title( wp_unslash( (string) ( $input['suffix'] ?? '' ) ) );
		$out['suffix'] = substr( $suffix, 0, 64 );

		$allowed_png_modes = array( 'ask', 'keep', 'webp' );
		$png_mode = sanitize_key( (string) ( $input['png_mode'] ?? 'ask' ) );
		$out['png_mode'] = in_array( $png_mode, $allowed_png_modes, true ) ? $png_mode : 'ask';

		return $out;
	}

	public function admin_menu() {
		add_options_page(
			__( 'MiraQlum Image Optimizer', 'miraqlum-image-optimizer' ),
			__( 'MiraQlum Image Optimizer', 'miraqlum-image-optimizer' ),
			'manage_options',
			'miraqlum-image-optimizer',
			array( $this, 'settings_page' )
		);
	}

	public function admin_assets( $hook ) {
		if ( ! is_admin() ) {
			return;
		}

		wp_enqueue_script(
			'mqio-admin',
			plugins_url( 'assets/admin.js', __FILE__ ),
			array( 'jquery', 'plupload' ),
			self::VERSION,
			true
		);

		$s = $this->settings();
		wp_localize_script(
			'mqio-admin',
			'MQIO',
			array(
				'enabled'   => ! empty( $s['enabled'] ),
				'pngMode'   => $s['png_mode'],
				'suffix'    => $s['suffix'],
				'askSingle' => __( 'PNG image selected. OK: Convert to WebP. Cancel: Keep PNG.', 'miraqlum-image-optimizer' ),
				/* translators: %d: number of PNG images selected for upload. */
				'askBatch'  => __( 'You are uploading %d PNG images. OK: Convert all to WebP. Cancel: Keep all as PNG.', 'miraqlum-image-optimizer' ),
			)
		);

		if ( 'settings_page_miraqlum-image-optimizer' === $hook ) {
			wp_enqueue_style(
				'mqio-admin',
				plugins_url( 'assets/admin.css', __FILE__ ),
				array(),
				self::VERSION
			);
		}
	}

	public function settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$s = $this->settings();
		$webp = wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) );
		$heic = wp_image_editor_supports( array( 'mime_type' => 'image/heic' ) );
		$tiff = wp_image_editor_supports( array( 'mime_type' => 'image/tiff' ) );
		$lcms = $this->imagick_lcms_available();
		$available = __( 'available', 'miraqlum-image-optimizer' );
		$unavailable = __( 'not available', 'miraqlum-image-optimizer' );
		?>
		<div class="wrap mqio-wrap">
			<div class="mqio-brand">
				<a href="https://miraqlum.com" target="_blank" rel="noopener noreferrer" class="mqio-brand-logo-link">
					<img src="<?php echo esc_url( plugins_url( 'assets/miraqlum-logo.png', __FILE__ ) ); ?>" class="mqio-brand-logo" alt="<?php echo esc_attr__( 'MiraQlum', 'miraqlum-image-optimizer' ); ?>">
				</a>
				<div class="mqio-brand-copy">
					<h1><?php esc_html_e( 'MiraQlum Image Optimizer', 'miraqlum-image-optimizer' ); ?></h1>
					<p class="mqio-brand-meta">
						<?php
						/* translators: %s: plugin version number. */
						echo esc_html( sprintf( __( 'Version: %s', 'miraqlum-image-optimizer' ), self::VERSION ) );
						?> ·
						<?php
						/* translators: %s: plugin author name. */
						echo esc_html( sprintf( __( 'Author: %s', 'miraqlum-image-optimizer' ), 'Márkus Péter' ) );
						?> ·
						<a href="https://miraqlum.com" target="_blank" rel="noopener noreferrer">miraqlum.com</a>
					</p>
				</div>
			</div>
			<p class="description"><?php esc_html_e( 'Processes only newly uploaded images. It does not modify the existing Media Library.', 'miraqlum-image-optimizer' ); ?></p>

			<div class="mqio-status">
				<strong><?php esc_html_e( 'Environment:', 'miraqlum-image-optimizer' ); ?></strong>
				<?php esc_html_e( 'WebP writing:', 'miraqlum-image-optimizer' ); ?> <?php echo $webp ? '<span class="mqio-ok">' . esc_html( $available ) . '</span>' : '<span class="mqio-bad">' . esc_html( $unavailable ) . '</span>'; ?> ·
				<?php esc_html_e( 'Server-side HEIC/HEIF/HIF reading:', 'miraqlum-image-optimizer' ); ?> <?php echo $heic ? '<span class="mqio-ok">' . esc_html( $available ) . '</span>' : '<span class="mqio-note">' . esc_html__( 'not available / browser-based WordPress 7.1 fallback required', 'miraqlum-image-optimizer' ) . '</span>'; ?> ·
				<?php esc_html_e( 'TIFF reading:', 'miraqlum-image-optimizer' ); ?> <?php echo $tiff ? '<span class="mqio-ok">' . esc_html( $available ) . '</span>' : '<span class="mqio-note">' . esc_html( $unavailable ) . '</span>'; ?> ·
				<?php esc_html_e( 'Imagick:', 'miraqlum-image-optimizer' ); ?> <?php echo class_exists( 'Imagick' ) ? '<span class="mqio-ok">' . esc_html( $available ) . '</span>' : '<span class="mqio-note">' . esc_html__( 'not available (GD fallback)', 'miraqlum-image-optimizer' ) . '</span>'; ?> ·
				<?php esc_html_e( 'LCMS color profile conversion:', 'miraqlum-image-optimizer' ); ?> <?php echo true === $lcms ? '<span class="mqio-ok">' . esc_html( $available ) . '</span>' : ( false === $lcms ? '<span class="mqio-note">' . esc_html( $unavailable ) . '</span>' : '<span class="mqio-note">' . esc_html__( 'not detectable', 'miraqlum-image-optimizer' ) . '</span>' ); ?>
			</div>

			<form method="post" action="options.php">
				<?php settings_fields( 'mqio_settings_group' ); ?>
				<table class="form-table" role="presentation">
					<tr><th scope="row"><?php esc_html_e( 'Optimization', 'miraqlum-image-optimizer' ); ?></th><td><label><input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[enabled]" value="1" <?php checked( $s['enabled'], 1 ); ?>> <?php esc_html_e( 'Enabled', 'miraqlum-image-optimizer' ); ?></label></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'WebP quality', 'miraqlum-image-optimizer' ); ?></th><td><input type="number" min="60" max="100" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[quality]" value="<?php echo esc_attr( $s['quality'] ); ?>"> <span class="description"><strong><?php esc_html_e( 'Scale:', 'miraqlum-image-optimizer' ); ?></strong> <?php esc_html_e( '0 = very low quality / very strong compression, 100 = maximum image quality / minimal compression. The plugin allows values from 60 to 100.', 'miraqlum-image-optimizer' ); ?> <strong><?php esc_html_e( 'Recommended: 82.', 'miraqlum-image-optimizer' ); ?></strong></span></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Maximum long edge', 'miraqlum-image-optimizer' ); ?></th><td><input type="number" min="800" max="8192" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[max_dimension]" value="<?php echo esc_attr( $s['max_dimension'] ); ?>"> px</td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Filename suffix', 'miraqlum-image-optimizer' ); ?></th><td><label><input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[suffix_enabled]" value="1" <?php checked( $s['suffix_enabled'], 1 ); ?>> <?php esc_html_e( 'use', 'miraqlum-image-optimizer' ); ?></label><br><input type="text" class="regular-text" id="mqio-suffix" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[suffix]" value="<?php echo esc_attr( $s['suffix'] ); ?>" maxlength="64"><p class="description"><?php esc_html_e( 'Example:', 'miraqlum-image-optimizer' ); ?> <code>etterem.jpg → etterem-<span id="mqio-suffix-preview"><?php echo esc_html( $s['suffix'] ); ?></span>.webp</code><br><?php
						/* translators: %s: suggested filename suffix derived from the current site domain. */
						echo esc_html( sprintf( __( 'On a new installation, the default value is generated automatically from the site domain (current suggestion: %s).', 'miraqlum-image-optimizer' ), self::site_default_suffix() ) );
					?></p></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Prefill ALT from filename', 'miraqlum-image-optimizer' ); ?></th><td><label><input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[alt_from_filename]" value="1" <?php checked( $s['alt_from_filename'], 1 ); ?>> <?php esc_html_e( 'automatically, only when ALT is empty', 'miraqlum-image-optimizer' ); ?></label><p class="description"><?php echo wp_kses_post( __( 'Creates a readable ALT prefill from the final normalized filename. It omits the extension, the configured filename suffix and any WordPress uniqueness number after the suffix (for example <code>-1</code>). It does not generate ALT text for generic camera names such as <code>IMG_1234</code>, <code>DSC_9876</code>, <code>MG_2456</code> or plain screenshot sequence names. The result can be edited manually later.', 'miraqlum-image-optimizer' ) ); ?></p></td></tr>
					<tr><th scope="row">JPG / JPEG</th><td><label><input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[jpeg_webp]" value="1" <?php checked( $s['jpeg_webp'], 1 ); ?>> <?php esc_html_e( 'automatic WebP', 'miraqlum-image-optimizer' ); ?></label></td></tr>
					<tr><th scope="row">JFIF</th><td><label><input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[jfif_webp]" value="1" <?php checked( $s['jfif_webp'], 1 ); ?>> <?php esc_html_e( 'allow + automatic WebP', 'miraqlum-image-optimizer' ); ?></label></td></tr>
					<tr><th scope="row">HEIC / HEIF / Canon HIF</th><td><label><input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[heic_webp]" value="1" <?php checked( $s['heic_webp'], 1 ); ?>> <?php esc_html_e( 'automatic WebP', 'miraqlum-image-optimizer' ); ?></label><br><label><input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[remove_heic_source]" value="1" <?php checked( $s['remove_heic_source'], 1 ); ?>> <?php esc_html_e( 'Delete the original HEIC/HEIF companion file retained by WordPress 7.1', 'miraqlum-image-optimizer' ); ?></label></td></tr>
					<tr><th scope="row">TIFF / TIF</th><td><label><input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[tiff_webp]" value="1" <?php checked( $s['tiff_webp'], 1 ); ?>> <?php esc_html_e( 'automatic WebP', 'miraqlum-image-optimizer' ); ?></label><p class="description"><?php esc_html_e( 'For TIFF images received from photographers and designers. RAW (CR2/CR3) processing is still not part of the plugin v1 branch.', 'miraqlum-image-optimizer' ); ?></p></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'PNG handling', 'miraqlum-image-optimizer' ); ?></th><td><select name="<?php echo esc_attr( self::OPTION_KEY ); ?>[png_mode]"><option value="ask" <?php selected( $s['png_mode'], 'ask' ); ?>><?php esc_html_e( 'Ask during upload', 'miraqlum-image-optimizer' ); ?></option><option value="keep" <?php selected( $s['png_mode'], 'keep' ); ?>><?php esc_html_e( 'Always keep PNG', 'miraqlum-image-optimizer' ); ?></option><option value="webp" <?php selected( $s['png_mode'], 'webp' ); ?>><?php esc_html_e( 'Always WebP', 'miraqlum-image-optimizer' ); ?></option></select><p class="description"><?php esc_html_e( 'In “Ask during upload” mode, the classic WordPress media uploader shows a simple choice. On other upload paths the safe fallback is to keep PNG.', 'miraqlum-image-optimizer' ); ?></p></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Privacy metadata cleanup', 'miraqlum-image-optimizer' ); ?></th><td><label><input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[privacy_cleanup]" value="1" <?php checked( $s['privacy_cleanup'], 1 ); ?>> <?php esc_html_e( 'Remove EXIF/GPS/IPTC/XMP and other personal metadata + verify the output', 'miraqlum-image-optimizer' ); ?></label></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Color management', 'miraqlum-image-optimizer' ); ?></th><td><strong><?php esc_html_e( 'Automatic sRGB normalization: always active.', 'miraqlum-image-optimizer' ); ?></strong><p class="description"><?php esc_html_e( 'With Imagick, the plugin normalizes output using the bundled standard sRGB ICC profile and then restores only this safe color profile. In GD-only environments it automatically accepts only sRGB/ICC-free input; with an unknown non-sRGB ICC profile it fails closed to prevent color shifts.', 'miraqlum-image-optimizer' ); ?></p></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Security pixel limit', 'miraqlum-image-optimizer' ); ?></th><td><input type="number" min="20000000" max="250000000" step="1000000" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[max_pixels]" value="<?php echo esc_attr( $s['max_pixels'] ); ?>"> pixel <span class="description"><?php esc_html_e( 'Default: 120 MP', 'miraqlum-image-optimizer' ); ?></span></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Security input file-size limit', 'miraqlum-image-optimizer' ); ?></th><td><input type="number" min="5" max="200" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[max_input_mb]" value="<?php echo esc_attr( $s['max_input_mb'] ); ?>"> MB</td></tr>
				</table>
				<?php submit_button(); ?>
			</form>

			<div class="mqio-legal">
				<h2><?php esc_html_e( 'Legal and liability notice', 'miraqlum-image-optimizer' ); ?></h2>
				<p><?php esc_html_e( 'The plugin automates image processing. Regular backups are recommended before use. The software is provided “as is”, without any express or implied warranty.', 'miraqlum-image-optimizer' ); ?></p>
				<p><?php esc_html_e( 'To the fullest extent permitted by applicable law, MiraQlum and the author are not liable for data loss, file corruption, lost profits, downtime, or indirect/consequential damages. This does not limit rights or liabilities that cannot be excluded or limited under applicable law.', 'miraqlum-image-optimizer' ); ?></p>
				<p><?php esc_html_e( 'The user is solely responsible for the lawful use of uploaded, converted or published images and for having the necessary copyright, license and personality/publicity rights. By installing, activating or using the plugin, the user acknowledges this notice.', 'miraqlum-image-optimizer' ); ?></p>
			</div>
		</div>
		<?php
	}

	public function plugin_action_links( $links ) {
		$settings_link = '<a href="' . esc_url( admin_url( 'options-general.php?page=miraqlum-image-optimizer' ) ) . '">' . esc_html__( 'Settings', 'miraqlum-image-optimizer' ) . '</a>';
		array_unshift( $links, $settings_link );
		return $links;
	}

	public function plugin_row_meta( $links, $file ) {
		if ( plugin_basename( __FILE__ ) !== $file ) {
			return $links;
		}
		$links[] = '<a href="https://miraqlum.com" target="_blank" rel="noopener noreferrer">MiraQlum.com</a>';
		return $links;
	}

	public function upload_mimes( $mimes, $user = null ) {
		if ( ! $this->is_enabled() ) {
			return $mimes;
		}
		$s = $this->settings();
		if ( ! empty( $s['jfif_webp'] ) ) {
			$mimes['jfif'] = 'image/jpeg';
		}
		if ( ! empty( $s['heic_webp'] ) ) {
			$mimes['heic'] = 'image/heic';
			$mimes['heif'] = 'image/heif';
			$mimes['hif']  = 'image/heif'; // Canon HEIF still-image extension.
		}
		if ( ! empty( $s['tiff_webp'] ) ) {
			$mimes['tif|tiff'] = 'image/tiff';
		}
		return $mimes;
	}

	private function request_image_size() {
		if ( ! isset( $_REQUEST['image_size'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return '';
		}
		$value = wp_unslash( $_REQUEST['image_size'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Normalized below, then sanitize_key() before use and strict allowlist comparison.
		if ( is_array( $value ) ) {
			$value = reset( $value );
		}
		return sanitize_key( (string) $value );
	}

	private function is_companion_upload() {
		return in_array( $this->request_image_size(), array( 'source_original', 'animated_video', 'animated_video_poster' ), true );
	}

	public function prefilter_upload( $file ) {
		if ( ! $this->is_enabled() || $this->is_companion_upload() ) {
			return $file;
		}

		if ( ! current_user_can( 'upload_files' ) ) {
			$file['error'] = __( 'You do not have permission to upload files.', 'miraqlum-image-optimizer' );
			return $file;
		}

		$s = $this->settings();
		$name = isset( $file['name'] ) ? (string) $file['name'] : '';
		$tmp  = isset( $file['tmp_name'] ) ? (string) $file['tmp_name'] : '';
		$size = isset( $file['size'] ) ? (int) $file['size'] : 0;
		$ext  = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );

		$allowed_ext = array( 'jpg', 'jpeg', 'jfif', 'png', 'webp', 'gif', 'heic', 'heif', 'hif', 'tif', 'tiff' );
		if ( ! in_array( $ext, $allowed_ext, true ) ) {
			return $file; // This plugin only handles its own allowlist; WordPress handles everything else.
		}

		if ( $size > (int) $s['max_input_mb'] * MB_IN_BYTES ) {
			/* translators: %d: maximum allowed input file size in megabytes. */
			$file['error'] = sprintf( __( 'The image is larger than the MiraQlum security limit (%d MB).', 'miraqlum-image-optimizer' ), (int) $s['max_input_mb'] );
			return $file;
		}

		$detected = $this->detect_mime( $tmp );
		if ( ! $this->mime_matches_extension( $detected, $ext ) ) {
			$file['error'] = __( 'The file extension does not match the actual image type, so the upload was stopped for security reasons.', 'miraqlum-image-optimizer' );
			return $file;
		}

		$dimensions = @wp_getimagesize( $tmp );
		$dimension_required = in_array( $ext, array( 'jpg', 'jpeg', 'jfif', 'png', 'webp', 'gif', 'tif', 'tiff' ), true );
		if ( $dimension_required && ( ! is_array( $dimensions ) || empty( $dimensions[0] ) || empty( $dimensions[1] ) ) ) {
			$file['error'] = __( 'The file cannot be decoded as an image, so the upload was stopped for security reasons.', 'miraqlum-image-optimizer' );
			return $file;
		}
		if ( is_array( $dimensions ) && ! empty( $dimensions[0] ) && ! empty( $dimensions[1] ) ) {
			$width  = (int) $dimensions[0];
			$height = (int) $dimensions[1];
			$pixels = $width * $height;
			if ( $width > 30000 || $height > 30000 || $pixels > (int) $s['max_pixels'] ) {
				$file['error'] = __( 'The image dimensions/pixel count are too large for safe processing.', 'miraqlum-image-optimizer' );
				return $file;
			}
		}

		// Client-side sub-size uploads keep the names WordPress generated.
		if ( '' === $this->request_image_size() && ! empty( $s['suffix_enabled'] ) ) {
			$file['name'] = $this->sanitized_suffixed_name( $name, $s['suffix'] );
		}

		return $file;
	}

	private function detect_mime( $file ) {
		if ( ! $file || ! is_readable( $file ) ) {
			return '';
		}

		if ( function_exists( 'wp_get_image_mime' ) ) {
			$mime = wp_get_image_mime( $file );
			if ( is_string( $mime ) && '' !== $mime ) {
				return strtolower( $mime );
			}
		}

		if ( class_exists( 'finfo' ) ) {
			$finfo = new finfo( FILEINFO_MIME_TYPE );
			$mime = $finfo->file( $file );
			if ( is_string( $mime ) ) {
				return strtolower( trim( $mime ) );
			}
		}

		return '';
	}

	private function mime_matches_extension( $mime, $ext ) {
		$map = array(
			'jpg'  => array( 'image/jpeg' ),
			'jpeg' => array( 'image/jpeg' ),
			'jfif' => array( 'image/jpeg' ),
			'png'  => array( 'image/png' ),
			'webp' => array( 'image/webp' ),
			'gif'  => array( 'image/gif' ),
			'heic' => array( 'image/heic', 'image/heif', 'image/heic-sequence', 'image/heif-sequence' ),
			'heif' => array( 'image/heic', 'image/heif', 'image/heic-sequence', 'image/heif-sequence' ),
			'hif'  => array( 'image/heic', 'image/heif', 'image/heic-sequence', 'image/heif-sequence' ),
			'tif'  => array( 'image/tiff', 'image/x-tiff' ),
			'tiff' => array( 'image/tiff', 'image/x-tiff' ),
		);
		return isset( $map[ $ext ] ) && in_array( $mime, $map[ $ext ], true );
	}

	private function sanitized_suffixed_name( $name, $suffix ) {
		$ext = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
		$base = pathinfo( $name, PATHINFO_FILENAME );
		$base = sanitize_title( $base );
		$base = $base ? $base : 'image';
		$suffix = sanitize_title( (string) $suffix );

		if ( $suffix && ! preg_match( '/(?:^|-)'. preg_quote( $suffix, '/' ) .'$/i', $base ) ) {
			$base .= '-' . $suffix;
		}

		return sanitize_file_name( $base . ( $ext ? '.' . $ext : '' ) );
	}


	private function requested_png_mode() {
		$s = $this->settings();
		if ( 'ask' !== $s['png_mode'] ) {
			return $s['png_mode'];
		}
		if ( isset( $_REQUEST['mqio_png_mode'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$mode = sanitize_key( wp_unslash( $_REQUEST['mqio_png_mode'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( in_array( $mode, array( 'keep', 'webp' ), true ) ) {
				return $mode;
			}
		}
		return 'keep';
	}

	public function process_uploaded_file( $upload, $context ) {
		if ( ! $this->is_enabled() || $this->is_companion_upload() || empty( $upload['file'] ) || ! empty( $upload['error'] ) ) {
			return $upload;
		}

		$file = (string) $upload['file'];
		if ( ! is_file( $file ) || ! is_readable( $file ) ) {
			return $upload;
		}

		$mime = $this->detect_mime( $file );
		$handled = array( 'image/jpeg', 'image/png', 'image/webp', 'image/heic', 'image/heif', 'image/heic-sequence', 'image/heif-sequence', 'image/gif', 'image/tiff', 'image/x-tiff' );
		if ( ! in_array( $mime, $handled, true ) ) {
			return $upload;
		}

		if ( 'image/gif' === $mime && $this->is_animated_gif( $file ) ) {
			// Animated GIF is deliberately left untouched so animation cannot be lost.
			return $upload;
		}

		$s = $this->settings();
		$target_mime = $mime;
		$png_requested_webp = false;
		if ( 'image/jpeg' === $mime && ! empty( $s['jpeg_webp'] ) ) {
			$target_mime = 'image/webp';
		} elseif ( in_array( $mime, array( 'image/heic', 'image/heif', 'image/heic-sequence', 'image/heif-sequence' ), true ) && ! empty( $s['heic_webp'] ) ) {
			$target_mime = 'image/webp';
		} elseif ( 'image/png' === $mime && 'webp' === $this->requested_png_mode() ) {
			$target_mime = 'image/webp';
			$png_requested_webp = true;
		} elseif ( 'image/gif' === $mime ) {
			$target_mime = 'image/webp';
		} elseif ( in_array( $mime, array( 'image/tiff', 'image/x-tiff' ), true ) && ! empty( $s['tiff_webp'] ) ) {
			$target_mime = 'image/webp';
		} elseif ( in_array( $mime, array( 'image/tiff', 'image/x-tiff' ), true ) ) {
			return $upload;
		}

		$original_bytes = (int) wp_filesize( $file );
		$source_color = $this->inspect_source_color_profile( $file, $mime );
		$render = $this->render_output_file( $file, $mime, $target_mime, $s );
		if ( is_wp_error( $render ) ) {
			wp_delete_file( $file );
			return array( 'error' => $render->get_error_message() );
		}

		$final_path = $render['path'];
		$final_mime = $target_mime;
		$size_guard_triggered = false;

		// PNG -> WebP is optional. If WebP would not save bytes, keep a freshly re-encoded PNG instead.
		if ( $png_requested_webp && (int) wp_filesize( $final_path ) >= $original_bytes ) {
			wp_delete_file( $final_path );
			$fallback = $this->render_output_file( $file, $mime, 'image/png', $s );
			if ( is_wp_error( $fallback ) ) {
				wp_delete_file( $file );
				return array( 'error' => __( 'PNG to WebP conversion did not reduce file size, and the safe PNG fallback also failed.', 'miraqlum-image-optimizer' ) );
			}
			$render = $fallback;
			$final_path = $fallback['path'];
			$final_mime = 'image/png';
			$size_guard_triggered = true;
		}

		$finalize = $this->finalize_color_and_privacy( $final_path, $final_mime, $source_color, $s );
		if ( is_wp_error( $finalize ) ) {
			wp_delete_file( $final_path );
			if ( is_file( $file ) ) {
				wp_delete_file( $file );
			}
			return array( 'error' => $finalize->get_error_message() );
		}

		$verification = $this->verify_output_metadata( $final_path, $final_mime );
		if ( ! empty( $s['privacy_cleanup'] ) && empty( $verification['clean'] ) ) {
			wp_delete_file( $final_path );
			if ( is_file( $file ) ) {
				wp_delete_file( $file );
			}
			return array( 'error' => __( 'The image was created, but privacy metadata cleanup could not be verified. For security reasons the file was not added to the Media Library.', 'miraqlum-image-optimizer' ) );
		}
		if ( empty( $finalize['srgb_verified'] ) ) {
			wp_delete_file( $final_path );
			if ( is_file( $file ) ) {
				wp_delete_file( $file );
			}
			return array( 'error' => __( 'Safe sRGB normalization of the image color space could not be verified. The file was not added to the Media Library.', 'miraqlum-image-optimizer' ) );
		}

		$validated_mime = $this->detect_mime( $final_path );
		if ( $validated_mime !== $final_mime || wp_filesize( $final_path ) <= 0 ) {
			wp_delete_file( $final_path );
			if ( is_file( $file ) ) {
				wp_delete_file( $file );
			}
			return array( 'error' => __( 'Final file-type verification of the generated image failed.', 'miraqlum-image-optimizer' ) );
		}

		// Delete source only after the new file is written, privacy-checked and MIME-validated.
		if ( wp_normalize_path( $final_path ) !== wp_normalize_path( $file ) && is_file( $file ) ) {
			wp_delete_file( $file );
		}

		// Same-format re-encoding (PNG->PNG, WebP->WebP, etc.) uses a temporary sibling,
		// then restores the clean output to the intended original filename.
		if ( ! empty( $render['replace_source'] ) && ! empty( $render['desired_path'] ) ) {
			$desired_path = (string) $render['desired_path'];
			if ( ! is_file( $desired_path ) && @rename( $final_path, $desired_path ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.rename_rename -- Atomic same-directory rename; validated fallback path remains usable if rename fails.
				$final_path = $desired_path;
			}
		}

		$upload_dir = wp_get_upload_dir();
		$relative = ltrim( str_replace( wp_normalize_path( $upload_dir['basedir'] ), '', wp_normalize_path( $final_path ) ), '/' );
		$final_url = trailingslashit( $upload_dir['baseurl'] ) . str_replace( '%2F', '/', rawurlencode( $relative ) );

		$this->pending_report = array(
			'original_bytes'       => $original_bytes,
			'final_bytes'          => (int) wp_filesize( $final_path ),
			'input_mime'           => $mime,
			'output_mime'          => $final_mime,
			'privacy_requested'    => ! empty( $s['privacy_cleanup'] ),
			'privacy_strip_ok'     => ! empty( $finalize['privacy_ok'] ),
			'privacy_verified'     => ! empty( $s['privacy_cleanup'] ) ? ! empty( $verification['clean'] ) : false,
			'metadata_exif'        => ! empty( $verification['exif'] ),
			'metadata_xmp'         => ! empty( $verification['xmp'] ),
			'metadata_iptc'        => ! empty( $verification['iptc'] ),
			'metadata_comments'    => ! empty( $verification['comments'] ),
			'icc_present'          => ! empty( $verification['icc'] ),
			'srgb_verified'        => ! empty( $finalize['srgb_verified'] ),
			'standard_srgb_icc'    => ! empty( $verification['standard_srgb_icc'] ),
			'color_profile'        => isset( $finalize['color_profile'] ) ? sanitize_text_field( $finalize['color_profile'] ) : ( isset( $verification['color_profile'] ) ? sanitize_text_field( $verification['color_profile'] ) : 'ismeretlen' ),
			'size_guard_triggered' => $size_guard_triggered,
			'processed_at'         => current_time( 'mysql' ),
		);

		$upload['file'] = $final_path;
		$upload['url']  = $final_url;
		$upload['type'] = $final_mime;
		return $upload;
	}

	private function render_output_file( $source_file, $source_mime, $target_mime, $settings ) {
		$editor = wp_get_image_editor( $source_file );
		if ( is_wp_error( $editor ) ) {
			if ( in_array( $source_mime, array( 'image/heic', 'image/heif', 'image/heic-sequence', 'image/heif-sequence' ), true ) ) {
				return new WP_Error( 'mqio_heic_decode', __( 'The HEIC/HEIF/HIF image cannot be decoded through this processing path. The file was not added to the Media Library.', 'miraqlum-image-optimizer' ) );
			}
			if ( in_array( $source_mime, array( 'image/tiff', 'image/x-tiff' ), true ) ) {
				return new WP_Error( 'mqio_tiff_decode', __( 'The TIFF image cannot be decoded on this server. The file was not added to the Media Library.', 'miraqlum-image-optimizer' ) );
			}
			return new WP_Error( 'mqio_decode', __( 'The image cannot be decoded safely on this server, so it was not added to the Media Library.', 'miraqlum-image-optimizer' ) );
		}

		if ( 'image/jpeg' === $source_mime ) {
			$rotated = $editor->maybe_exif_rotate();
			if ( is_wp_error( $rotated ) ) {
				return new WP_Error( 'mqio_rotate', __( 'Applying the image EXIF orientation failed.', 'miraqlum-image-optimizer' ) );
			}
		}

		$current_size = $editor->get_size();
		if ( is_array( $current_size ) && ! empty( $current_size['width'] ) && ! empty( $current_size['height'] ) ) {
			$max = (int) $settings['max_dimension'];
			if ( max( $current_size['width'], $current_size['height'] ) > $max ) {
				if ( $current_size['width'] >= $current_size['height'] ) {
					$new_w = $max;
					$new_h = max( 1, (int) round( $current_size['height'] * $max / $current_size['width'] ) );
				} else {
					$new_h = $max;
					$new_w = max( 1, (int) round( $current_size['width'] * $max / $current_size['height'] ) );
				}
				$resized = $editor->resize( $new_w, $new_h, false );
				if ( is_wp_error( $resized ) ) {
					return new WP_Error( 'mqio_resize', __( 'Safe image resizing failed.', 'miraqlum-image-optimizer' ) );
				}
			}
		}

		if ( 'image/webp' === $target_mime ) {
			$quality_result = $editor->set_quality( (int) $settings['quality'] );
			if ( is_wp_error( $quality_result ) ) {
				return new WP_Error( 'mqio_quality', __( 'Setting WebP quality failed.', 'miraqlum-image-optimizer' ) );
			}
		}

		$ext_map = array(
			'image/webp' => 'webp',
			'image/png'  => 'png',
			'image/jpeg' => 'jpg',
			'image/gif'  => 'gif',
		);
		$target_ext = isset( $ext_map[ $target_mime ] ) ? $ext_map[ $target_mime ] : strtolower( pathinfo( $source_file, PATHINFO_EXTENSION ) );
		$dir = dirname( $source_file );
		$stem = pathinfo( wp_basename( $source_file ), PATHINFO_FILENAME );
		$source_ext = strtolower( pathinfo( $source_file, PATHINFO_EXTENSION ) );
		$replace_source = ( $source_ext === $target_ext );
		$desired_path = trailingslashit( $dir ) . sanitize_file_name( $stem . '.' . $target_ext );
		if ( $replace_source ) {
			$target_name = wp_unique_filename( $dir, sanitize_file_name( $stem . '-mqio-temp.' . $target_ext ) );
		} else {
			$target_name = wp_unique_filename( $dir, sanitize_file_name( $stem . '.' . $target_ext ) );
		}
		$target_path = trailingslashit( $dir ) . $target_name;

		$saved = $editor->save( $target_path, $target_mime );
		if ( is_wp_error( $saved ) || empty( $saved['path'] ) || ! is_file( $saved['path'] ) ) {
			if ( is_file( $target_path ) ) {
				wp_delete_file( $target_path );
			}
			return new WP_Error( 'mqio_save', __( 'Creating the optimized image failed.', 'miraqlum-image-optimizer' ) );
		}
		return array(
			'path' => $saved['path'],
			'replace_source' => $replace_source,
			'desired_path' => $desired_path,
		);
	}


	private function srgb_profile_path() {
		return plugin_dir_path( __FILE__ ) . 'assets/srgb.icc';
	}

	private function srgb_profile_bytes() {
		$path = $this->srgb_profile_path();
		if ( ! is_readable( $path ) ) {
			return '';
		}
		$data = file_get_contents( $path );
		return is_string( $data ) ? $data : '';
	}

	private function imagick_lcms_available() {
		if ( ! class_exists( 'Imagick' ) ) {
			return false;
		}
		if ( method_exists( 'Imagick', 'getConfigureOptions' ) ) {
			try {
				$options = Imagick::getConfigureOptions( 'DELEGATES' );
				if ( is_array( $options ) ) {
					foreach ( $options as $value ) {
						if ( false !== stripos( (string) $value, 'lcms' ) ) {
							return true;
						}
					}
					return false;
				}
			} catch ( Exception $e ) {
				return null;
			}
		}
		return null;
	}

	private function inspect_source_color_profile( $file, $mime ) {
		$result = array(
			'classification' => 'none',
			'icc'            => '',
			'label'          => __( 'no embedded ICC; web sRGB assumption', 'miraqlum-image-optimizer' ),
		);

		$icc = $this->extract_icc_profile( $file, $mime );
		if ( $icc ) {
			$result['icc'] = $icc;
			$result['classification'] = $this->classify_icc_profile( $icc );
			$result['label'] = __( 'embedded ICC profile', 'miraqlum-image-optimizer' );
		}

		if ( class_exists( 'Imagick' ) ) {
			try {
				$image = new Imagick( $file );
				$colorspace = method_exists( $image, 'getImageColorspace' ) ? (int) $image->getImageColorspace() : null;
				if ( ! $icc && null !== $colorspace && defined( 'Imagick::COLORSPACE_SRGB' ) ) {
					if ( Imagick::COLORSPACE_SRGB === $colorspace ) {
						$result['classification'] = 'srgb';
						$result['label'] = __( 'sRGB color space', 'miraqlum-image-optimizer' );
					} elseif ( ! defined( 'Imagick::COLORSPACE_UNDEFINED' ) || Imagick::COLORSPACE_UNDEFINED !== $colorspace ) {
						$result['classification'] = 'non_srgb_or_unknown';
						$result['label'] = __( 'non-sRGB or color space requiring conversion', 'miraqlum-image-optimizer' );
					}
				}
				$image->clear();
				$image->destroy();
			} catch ( Exception $e ) {
				// Binary inspection remains available as fallback.
			}
		}

		return $result;
	}

	private function classify_icc_profile( $icc ) {
		if ( ! is_string( $icc ) || strlen( $icc ) < 20 ) {
			return 'unknown';
		}
		$lower = strtolower( $icc );
		if ( false !== strpos( $lower, 'srgb' ) ) {
			return 'srgb';
		}
		$space = substr( $icc, 16, 4 );
		if ( 'CMYK' === $space || 'GRAY' === $space || 'RGB ' === $space ) {
			return 'non_srgb_or_unknown';
		}
		return 'unknown';
	}

	// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fopen,WordPress.WP.AlternativeFunctions.file_system_operations_fread,WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Bounded binary container parsers require seekable streaming handles; WP_Filesystem does not provide equivalent bounded/seek semantics.
	private function bounded_read( $fh, $size, $max_bytes = 8388608 ) {
		$size = (int) $size;
		$max_bytes = (int) $max_bytes;
		if ( ! is_resource( $fh ) || $size < 0 || $size > $max_bytes ) {
			return false;
		}
		$position = ftell( $fh );
		$stat = fstat( $fh );
		if ( false === $position || ! is_array( $stat ) || ! isset( $stat['size'] ) ) {
			return false;
		}
		$remaining = (int) $stat['size'] - (int) $position;
		if ( $remaining < 0 || $size > $remaining ) {
			return false;
		}
		if ( 0 === $size ) {
			return '';
		}
		$data = fread( $fh, $size );
		return is_string( $data ) && strlen( $data ) === $size ? $data : false;
	}

	private function bounded_skip( $fh, $size ) {
		$size = (int) $size;
		if ( ! is_resource( $fh ) || $size < 0 ) {
			return false;
		}
		$position = ftell( $fh );
		$stat = fstat( $fh );
		if ( false === $position || ! is_array( $stat ) || ! isset( $stat['size'] ) ) {
			return false;
		}
		$remaining = (int) $stat['size'] - (int) $position;
		if ( $remaining < 0 || $size > $remaining ) {
			return false;
		}
		return 0 === $size || 0 === fseek( $fh, $size, SEEK_CUR );
	}

	private function extract_icc_profile( $file, $mime ) {
		if ( 'image/webp' === $mime ) {
			return $this->extract_webp_icc( $file );
		}
		if ( 'image/png' === $mime ) {
			return $this->extract_png_icc( $file );
		}
		if ( 'image/jpeg' === $mime ) {
			return $this->extract_jpeg_icc( $file );
		}
		if ( class_exists( 'Imagick' ) ) {
			try {
				$image = new Imagick( $file );
				$profiles = method_exists( $image, 'getImageProfiles' ) ? (array) $image->getImageProfiles( 'icc', true ) : array();
				$icc = '';
				if ( $profiles ) {
					$first = reset( $profiles );
					$icc = is_string( $first ) ? $first : '';
				}
				$image->clear();
				$image->destroy();
				return $icc;
			} catch ( Exception $e ) {
				return '';
			}
		}
		return '';
	}

	private function extract_webp_icc( $file ) {
		$fh = @fopen( $file, 'rb' );
		if ( ! $fh ) { return ''; }
		$header = $this->bounded_read( $fh, 12, 12 );
		if ( ! is_string( $header ) || 'RIFF' !== substr( $header, 0, 4 ) || 'WEBP' !== substr( $header, 8, 4 ) ) {
			fclose( $fh );
			return '';
		}
		while ( ! feof( $fh ) ) {
			$chunk_header = $this->bounded_read( $fh, 8, 8 );
			if ( ! is_string( $chunk_header ) ) { break; }
			$type = substr( $chunk_header, 0, 4 );
			$size_arr = unpack( 'Vsize', substr( $chunk_header, 4, 4 ) );
			$size = isset( $size_arr['size'] ) ? (int) $size_arr['size'] : 0;
			if ( 'ICCP' === $type ) {
				$data = $this->bounded_read( $fh, $size );
				fclose( $fh );
				return is_string( $data ) ? $data : '';
			}
			$skip = $size + ( $size % 2 );
			if ( ! $this->bounded_skip( $fh, $skip ) ) { break; }
		}
		fclose( $fh );
		return '';
	}

	private function extract_png_icc( $file ) {
		$fh = @fopen( $file, 'rb' );
		if ( ! $fh ) { return ''; }
		$signature = $this->bounded_read( $fh, 8, 8 );
		if ( "\x89PNG\r\n\x1a\n" !== $signature ) {
			fclose( $fh );
			return '';
		}
		while ( ! feof( $fh ) ) {
			$head = $this->bounded_read( $fh, 8, 8 );
			if ( ! is_string( $head ) ) { break; }
			$len_data = unpack( 'Nlen', substr( $head, 0, 4 ) );
			$len = isset( $len_data['len'] ) ? (int) $len_data['len'] : 0;
			$type = substr( $head, 4, 4 );
			if ( 'iCCP' === $type ) {
				$payload = $this->bounded_read( $fh, $len );
				if ( ! is_string( $payload ) || ! $this->bounded_skip( $fh, 4 ) ) { break; }
				$nul = strpos( $payload, "\x00" );
				if ( false !== $nul && isset( $payload[ $nul + 1 ] ) && 0 === ord( $payload[ $nul + 1 ] ) ) {
					$compressed = substr( $payload, $nul + 2 );
					$decoded = function_exists( 'zlib_decode' ) ? @zlib_decode( $compressed ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
					fclose( $fh );
					return is_string( $decoded ) ? $decoded : '';
				}
			} else {
				if ( ! $this->bounded_skip( $fh, $len + 4 ) ) { break; }
			}
			if ( 'IEND' === $type ) { break; }
		}
		fclose( $fh );
		return '';
	}

	private function extract_jpeg_icc( $file ) {
		$fh = @fopen( $file, 'rb' );
		if ( ! $fh ) { return ''; }
		if ( "\xFF\xD8" !== $this->bounded_read( $fh, 2, 2 ) ) {
			fclose( $fh );
			return '';
		}
		$parts = array();
		$total = 0;
		while ( ! feof( $fh ) ) {
			$byte = $this->bounded_read( $fh, 1, 1 );
			if ( "\xFF" !== $byte ) { continue; }
			do { $marker = $this->bounded_read( $fh, 1, 1 ); } while ( "\xFF" === $marker );
			if ( ! is_string( $marker ) || '' === $marker ) { break; }
			$code = ord( $marker );
			if ( 0xD9 === $code || 0xDA === $code ) { break; }
			if ( 0xD0 <= $code && 0xD7 >= $code ) { continue; }
			$len_bytes = $this->bounded_read( $fh, 2, 2 );
			if ( ! is_string( $len_bytes ) ) { break; }
			$len = unpack( 'nlen', $len_bytes );
			$payload_len = max( 0, (int) $len['len'] - 2 );
			$payload = $this->bounded_read( $fh, $payload_len, 65533 );
			if ( ! is_string( $payload ) ) { break; }
			if ( 0xE2 === $code && 0 === strpos( $payload, "ICC_PROFILE\x00" ) && strlen( $payload ) >= 14 ) {
				$seq = ord( $payload[12] );
				$total = ord( $payload[13] );
				if ( $seq > 0 ) {
					$parts[ $seq ] = substr( $payload, 14 );
				}
			}
		}
		fclose( $fh );
		if ( ! $parts ) { return ''; }
		ksort( $parts, SORT_NUMERIC );
		if ( $total && count( $parts ) !== $total ) { return ''; }
		return implode( '', $parts );
	}

	private function finalize_color_and_privacy( $file, $mime, $source_color, $settings ) {
		$privacy_on = ! empty( $settings['privacy_cleanup'] );
		$srgb_profile = $this->srgb_profile_bytes();

		if ( class_exists( 'Imagick' ) && $srgb_profile ) {
			$class = isset( $source_color['classification'] ) ? $source_color['classification'] : 'unknown';
			$lcms = $this->imagick_lcms_available();
			if ( ! in_array( $class, array( 'none', 'srgb' ), true ) && false === $lcms ) {
				return new WP_Error( 'mqio_lcms', __( 'The image requires non-sRGB color-profile conversion, but ImageMagick LCMS color-management support is unavailable. The file was not added to the Media Library to protect color accuracy.', 'miraqlum-image-optimizer' ) );
			}
			try {
				$image = new Imagick( $file );
				$profiles = method_exists( $image, 'getImageProfiles' ) ? array_map( 'strtolower', (array) $image->getImageProfiles( '*', false ) ) : array();
				$has_icc = in_array( 'icc', $profiles, true ) || in_array( 'icm', $profiles, true );

				// Some WordPress editor paths may drop the source ICC before this final
				// stage. Re-attach the original ICC to the still-unconverted pixel values
				// so the following destination-profile conversion remains color-managed.
				if ( ! $has_icc && ! empty( $source_color['icc'] ) && method_exists( $image, 'profileImage' ) ) {
					$image->profileImage( 'icc', $source_color['icc'] );
					$has_icc = true;
				}

				if ( $has_icc && method_exists( $image, 'profileImage' ) ) {
					$image->profileImage( 'icc', $srgb_profile );
				} elseif ( method_exists( $image, 'transformImageColorspace' ) && defined( 'Imagick::COLORSPACE_SRGB' ) ) {
					$image->transformImageColorspace( Imagick::COLORSPACE_SRGB );
				}
				if ( method_exists( $image, 'setImageColorspace' ) && defined( 'Imagick::COLORSPACE_SRGB' ) ) {
					$image->setImageColorspace( Imagick::COLORSPACE_SRGB );
				}

				if ( $privacy_on && method_exists( $image, 'stripImage' ) ) {
					$image->stripImage();
				}

				if ( method_exists( $image, 'profileImage' ) ) {
					$image->profileImage( 'icc', $srgb_profile );
				}
				if ( method_exists( $image, 'setImageOrientation' ) && defined( 'Imagick::ORIENTATION_TOPLEFT' ) ) {
					$image->setImageOrientation( Imagick::ORIENTATION_TOPLEFT );
				}
				if ( 'image/webp' === $mime && method_exists( $image, 'setImageCompressionQuality' ) ) {
					$image->setImageCompressionQuality( (int) $settings['quality'] );
				}
				$image->writeImage( $file );
				$image->clear();
				$image->destroy();

				return array(
					'privacy_ok'    => true,
					'srgb_verified' => true,
					'color_profile' => __( 'normalized to sRGB ✓ · standard sRGB ICC embedded', 'miraqlum-image-optimizer' ),
				);
			} catch ( Exception $e ) {
				return new WP_Error( 'mqio_color', __( 'Image sRGB normalization or privacy finalization with Imagick failed.', 'miraqlum-image-optimizer' ) );
			}
		}

		$class = isset( $source_color['classification'] ) ? $source_color['classification'] : 'unknown';
		if ( ! in_array( $class, array( 'none', 'srgb' ), true ) ) {
			return new WP_Error( 'mqio_color_profile', __( 'The image contains an unverified sRGB color profile, but Imagick-based color-profile conversion is unavailable on this server. The file was not added to the Media Library to protect color accuracy.', 'miraqlum-image-optimizer' ) );
		}

		return array(
			'privacy_ok'    => true,
			'srgb_verified' => true,
			'color_profile' => __( 'sRGB web output ✓ · without embedded ICC (GD / profile-free or sRGB input)', 'miraqlum-image-optimizer' ),
		);
	}

	private function verify_output_metadata( $file, $mime ) {
		$result = array(
			'clean' => true,
			'parser_ok' => true,
			'exif' => false,
			'xmp' => false,
			'iptc' => false,
			'comments' => false,
			'icc' => false,
			'standard_srgb_icc' => false,
			'color_profile' => __( 'no embedded ICC; browser sRGB default', 'miraqlum-image-optimizer' ),
		);

		if ( 'image/webp' === $mime ) {
			$this->inspect_webp_chunks( $file, $result );
		} elseif ( 'image/png' === $mime ) {
			$this->inspect_png_chunks( $file, $result );
		} elseif ( 'image/jpeg' === $mime ) {
			$this->inspect_jpeg_segments( $file, $result );
		}

		if ( class_exists( 'Imagick' ) ) {
			try {
				$image = new Imagick( $file );
				$profiles = method_exists( $image, 'getImageProfiles' ) ? array_map( 'strtolower', (array) $image->getImageProfiles( '*', false ) ) : array();
				if ( in_array( 'exif', $profiles, true ) ) { $result['exif'] = true; }
				if ( in_array( 'xmp', $profiles, true ) ) { $result['xmp'] = true; }
				if ( in_array( 'iptc', $profiles, true ) || in_array( '8bim', $profiles, true ) ) { $result['iptc'] = true; }
				if ( in_array( 'icc', $profiles, true ) || in_array( 'icm', $profiles, true ) ) {
					$result['icc'] = true;
					if ( __( 'no embedded ICC; browser sRGB default', 'miraqlum-image-optimizer' ) === $result['color_profile'] ) {
						$result['color_profile'] = __( 'ICC profile present', 'miraqlum-image-optimizer' );
					}
				}
				$image->clear();
				$image->destroy();
			} catch ( Exception $e ) {
				// Binary/container checks above remain authoritative for blocked metadata.
			}
		}

		$result['clean'] = ! empty( $result['parser_ok'] ) && ! $result['exif'] && ! $result['xmp'] && ! $result['iptc'] && ! $result['comments'];
		return $result;
	}

	private function inspect_webp_chunks( $file, &$result ) {
		$fh = @fopen( $file, 'rb' );
		if ( ! $fh ) { $result['parser_ok'] = false; return; }
		$header = $this->bounded_read( $fh, 12, 12 );
		if ( ! is_string( $header ) || 'RIFF' !== substr( $header, 0, 4 ) || 'WEBP' !== substr( $header, 8, 4 ) ) { $result['parser_ok'] = false; fclose( $fh ); return; }

		$riff_size_data = unpack( 'Vsize', substr( $header, 4, 4 ) );
		$riff_size = isset( $riff_size_data['size'] ) ? (int) $riff_size_data['size'] : 0;
		$stat = fstat( $fh );
		$expected_file_size = $riff_size + 8;
		if ( $riff_size < 4 || ! is_array( $stat ) || ! isset( $stat['size'] ) || (int) $stat['size'] !== $expected_file_size ) {
			$result['parser_ok'] = false;
			fclose( $fh );
			return;
		}

		while ( true ) {
			$position = ftell( $fh );
			if ( false === $position || $position > $expected_file_size ) {
				$result['parser_ok'] = false;
				break;
			}

			$remaining = $expected_file_size - (int) $position;
			if ( 0 === $remaining ) {
				break;
			}
			if ( $remaining < 8 ) {
				$result['parser_ok'] = false;
				break;
			}

			$chunk_header = $this->bounded_read( $fh, 8, 8 );
			if ( ! is_string( $chunk_header ) ) {
				$result['parser_ok'] = false;
				break;
			}
			$type = substr( $chunk_header, 0, 4 );
			$size_arr = unpack( 'Vsize', substr( $chunk_header, 4, 4 ) );
			$size = isset( $size_arr['size'] ) ? (int) $size_arr['size'] : 0;
			$payload_and_padding = $size + ( $size % 2 );
			$current = ftell( $fh );
			if ( false === $current || $payload_and_padding > $expected_file_size - (int) $current ) {
				$result['parser_ok'] = false;
				break;
			}

			if ( 'EXIF' === $type ) { $result['exif'] = true; }
			if ( 'XMP ' === $type ) { $result['xmp'] = true; }
			if ( 'ICCP' === $type ) {
				$profile = $this->bounded_read( $fh, $size );
				if ( ! is_string( $profile ) ) { $result['parser_ok'] = false; break; }
				$result['icc'] = true;
				$result['standard_srgb_icc'] = $this->is_bundled_srgb_profile( $profile );
				$result['color_profile'] = $result['standard_srgb_icc'] ? __( 'standard sRGB ICC', 'miraqlum-image-optimizer' ) : __( 'ICC profile present', 'miraqlum-image-optimizer' );
				if ( $size % 2 && ! $this->bounded_skip( $fh, 1 ) ) { $result['parser_ok'] = false; break; }
				continue;
			}
			if ( ! $this->bounded_skip( $fh, $payload_and_padding ) ) { $result['parser_ok'] = false; break; }
		}
		fclose( $fh );
	}

	private function inspect_png_chunks( $file, &$result ) {
		$fh = @fopen( $file, 'rb' );
		if ( ! $fh ) { $result['parser_ok'] = false; return; }
		$signature = $this->bounded_read( $fh, 8, 8 );
		if ( "\x89PNG\r\n\x1a\n" !== $signature ) { $result['parser_ok'] = false; fclose( $fh ); return; }
		while ( ! feof( $fh ) ) {
			$head = $this->bounded_read( $fh, 8, 8 );
			if ( ! is_string( $head ) ) {
				if ( ! feof( $fh ) ) { $result['parser_ok'] = false; }
				break;
			}
			$len_data = unpack( 'Nlen', substr( $head, 0, 4 ) );
			$len = isset( $len_data['len'] ) ? (int) $len_data['len'] : 0;
			$type = substr( $head, 4, 4 );
			if ( 'eXIf' === $type ) { $result['exif'] = true; }
			if ( in_array( $type, array( 'tEXt', 'zTXt', 'iTXt', 'tIME' ), true ) ) { $result['comments'] = true; }
			if ( 'iCCP' === $type ) {
				$payload = $this->bounded_read( $fh, $len );
				if ( ! is_string( $payload ) ) { $result['parser_ok'] = false; break; }
				$result['icc'] = true;
				$nul = strpos( $payload, "\x00" );
				$profile = '';
				if ( false !== $nul && isset( $payload[ $nul + 1 ] ) && 0 === ord( $payload[ $nul + 1 ] ) ) {
					$decoded = function_exists( 'zlib_decode' ) ? @zlib_decode( substr( $payload, $nul + 2 ) ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
					$profile = is_string( $decoded ) ? $decoded : '';
				}
				$result['standard_srgb_icc'] = $this->is_bundled_srgb_profile( $profile );
				$result['color_profile'] = $result['standard_srgb_icc'] ? __( 'standard sRGB ICC', 'miraqlum-image-optimizer' ) : __( 'ICC profile present', 'miraqlum-image-optimizer' );
			} else {
				if ( ! $this->bounded_skip( $fh, $len ) ) { $result['parser_ok'] = false; break; }
			}
			if ( 'sRGB' === $type && ! $result['icc'] ) {
				$result['standard_srgb_icc'] = true;
				$result['color_profile'] = __( 'sRGB marker present', 'miraqlum-image-optimizer' );
			}
			if ( ! $this->bounded_skip( $fh, 4 ) ) { $result['parser_ok'] = false; break; }
			if ( 'IEND' === $type ) { break; }
		}
		fclose( $fh );
	}

	private function inspect_jpeg_segments( $file, &$result ) {
		$fh = @fopen( $file, 'rb' );
		if ( ! $fh ) { $result['parser_ok'] = false; return; }
		if ( "\xFF\xD8" !== $this->bounded_read( $fh, 2, 2 ) ) { $result['parser_ok'] = false; fclose( $fh ); return; }
		$icc_parts = array();
		$icc_total = 0;
		while ( ! feof( $fh ) ) {
			$byte = $this->bounded_read( $fh, 1, 1 );
			if ( ! is_string( $byte ) ) { break; }
			if ( "\xFF" !== $byte ) { continue; }
			do { $marker = $this->bounded_read( $fh, 1, 1 ); } while ( "\xFF" === $marker );
			if ( ! is_string( $marker ) || '' === $marker ) { $result['parser_ok'] = false; break; }
			$code = ord( $marker );
			if ( 0xD9 === $code || 0xDA === $code ) { break; }
			if ( 0xD0 <= $code && 0xD7 >= $code ) { continue; }
			$len_bytes = $this->bounded_read( $fh, 2, 2 );
			if ( ! is_string( $len_bytes ) ) { $result['parser_ok'] = false; break; }
			$len = unpack( 'nlen', $len_bytes );
			$payload_len = max( 0, (int) $len['len'] - 2 );
			$payload = $this->bounded_read( $fh, $payload_len, 65533 );
			if ( ! is_string( $payload ) ) { $result['parser_ok'] = false; break; }
			if ( 0xE1 === $code ) {
				if ( 0 === strpos( $payload, "Exif\x00\x00" ) ) { $result['exif'] = true; }
				if ( false !== strpos( $payload, 'http://ns.adobe.com/xap/1.0/' ) ) { $result['xmp'] = true; }
			}
			if ( 0xED === $code ) { $result['iptc'] = true; }
			if ( 0xFE === $code ) { $result['comments'] = true; }
			if ( 0xE2 === $code && 0 === strpos( $payload, "ICC_PROFILE\x00" ) && strlen( $payload ) >= 14 ) {
				$result['icc'] = true;
				$seq = ord( $payload[12] );
				$icc_total = ord( $payload[13] );
				if ( $seq > 0 ) { $icc_parts[ $seq ] = substr( $payload, 14 ); }
			}
		}
		fclose( $fh );

		if ( $icc_parts ) {
			ksort( $icc_parts, SORT_NUMERIC );
			$profile = ( ! $icc_total || count( $icc_parts ) === $icc_total ) ? implode( '', $icc_parts ) : '';
			if ( '' === $profile ) { $result['parser_ok'] = false; }
			$result['standard_srgb_icc'] = $this->is_bundled_srgb_profile( $profile );
			$result['color_profile'] = $result['standard_srgb_icc'] ? __( 'standard sRGB ICC', 'miraqlum-image-optimizer' ) : __( 'ICC profile present', 'miraqlum-image-optimizer' );
		}
	}

	private function is_bundled_srgb_profile( $profile ) {
		$bundled = $this->srgb_profile_bytes();
		return is_string( $profile ) && '' !== $profile && '' !== $bundled && hash_equals( hash( 'sha256', $bundled ), hash( 'sha256', $profile ) );
	}

	private function is_animated_gif( $file ) {
		if ( ! is_readable( $file ) ) {
			return false;
		}
		$fh = fopen( $file, 'rb' );
		if ( ! $fh ) {
			return false;
		}
		$frames = 0;
		$carry = '';
		while ( ! feof( $fh ) && $frames < 2 ) {
			$chunk = fread( $fh, 1024 * 1024 );
			if ( false === $chunk ) {
				break;
			}
			$data = $carry . $chunk;
			$frames += preg_match_all( '/\x00\x21\xF9\x04.{4}\x00[\x2C\x21]/s', $data, $matches );
			$carry = substr( $data, -16 );
		}
		fclose( $fh );
		return $frames > 1;
	}

	// phpcs:enable WordPress.WP.AlternativeFunctions.file_system_operations_fopen,WordPress.WP.AlternativeFunctions.file_system_operations_fread,WordPress.WP.AlternativeFunctions.file_system_operations_fclose

	public function cleanup_companion_source( $metadata, $attachment_id, $context ) {
		if ( ! $this->is_enabled() || ! is_array( $metadata ) || empty( $metadata['source_image'] ) ) {
			return $metadata;
		}
		$report = get_post_meta( $attachment_id, self::META_REPORT, true );
		if ( ! is_array( $report ) || empty( $report['processed_at'] ) ) {
			return $metadata;
		}
		$s = $this->settings();
		if ( empty( $s['remove_heic_source'] ) ) {
			return $metadata;
		}

		$attached = get_attached_file( $attachment_id );
		if ( ! $attached ) {
			return $metadata;
		}
		$dir = dirname( $attached );
		$source_name = wp_basename( (string) $metadata['source_image'] );
		$source_path = trailingslashit( $dir ) . $source_name;

		if ( is_file( $source_path ) && wp_normalize_path( dirname( $source_path ) ) === wp_normalize_path( $dir ) ) {
			wp_delete_file( $source_path );
		}
		unset( $metadata['source_image'] );
		return $metadata;
	}

	public function save_pending_report( $attachment_id ) {
		if ( ! wp_attachment_is_image( $attachment_id ) ) {
			return;
		}

		$alt_result = $this->maybe_prefill_alt_from_filename( $attachment_id );

		if ( ! empty( $this->pending_report ) ) {
			$this->pending_report['alt_prefill_status'] = $alt_result['status'];
			$this->pending_report['alt_prefill_text'] = $alt_result['text'];
			update_post_meta( $attachment_id, self::META_REPORT, $this->pending_report );
			$this->pending_report = null;
		}
	}

	private function maybe_prefill_alt_from_filename( $attachment_id ) {
		$s = $this->settings();
		if ( ! $this->is_enabled() || empty( $s['alt_from_filename'] ) ) {
			return array( 'status' => 'disabled', 'text' => '' );
		}

		$existing = trim( (string) get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ) );
		if ( '' !== $existing ) {
			return array( 'status' => 'existing', 'text' => $existing );
		}

		$file = get_attached_file( $attachment_id );
		if ( ! $file ) {
			return array( 'status' => 'unavailable', 'text' => '' );
		}

		$stem = pathinfo( wp_basename( $file ), PATHINFO_FILENAME );
		$candidate = $this->alt_candidate_from_filename_stem( $stem, $s );
		if ( '' === $candidate ) {
			return array( 'status' => 'generic', 'text' => '' );
		}

		update_post_meta( $attachment_id, '_wp_attachment_image_alt', $candidate );
		return array( 'status' => 'filled', 'text' => $candidate );
	}

	private function alt_candidate_from_filename_stem( $stem, $settings ) {
		$stem = sanitize_title( (string) $stem );
		if ( '' === $stem ) {
			return '';
		}

		$suffix = ! empty( $settings['suffix_enabled'] ) ? sanitize_title( (string) $settings['suffix'] ) : '';
		if ( '' !== $suffix ) {
			$stem = preg_replace( '/-' . preg_quote( $suffix, '/' ) . '(?:-\d+)?$/i', '', $stem );
		}

		$stem = trim( preg_replace( '/-+/', '-', str_replace( '_', '-', $stem ) ), '-' );
		if ( '' === $stem || $this->is_generic_camera_filename_stem( $stem ) ) {
			return '';
		}

		$alt = preg_replace( '/[-_]+/u', ' ', $stem );
		$alt = preg_replace( '/\s+/u', ' ', trim( (string) $alt ) );
		$alt = sanitize_text_field( $alt );

		if ( '' === $alt || ! preg_match( '/[[:alpha:]]{3,}/u', $alt ) ) {
			return '';
		}

		return $alt;
	}

	private function is_generic_camera_filename_stem( $stem ) {
		$stem = strtolower( trim( (string) $stem ) );
		$patterns = array(
			'/^(?:img|image|photo|picture|pic|dsc|dscf|dscn|mg|pxl|dcim|mvimg|wp)(?:-?\d+)+$/i',
			'/^(?:screenshot|screen-shot)(?:-.*)?$/i',
			'/^(?:whatsapp-image|signal|telegram)(?:-\d+)+$/i',
			'/^\d+(?:-\d+)*$/',
		);

		foreach ( $patterns as $pattern ) {
			if ( preg_match( $pattern, $stem ) ) {
				return true;
			}
		}

		return false;
	}

	public function attachment_js_data( $response, $attachment, $meta ) {
		$report = get_post_meta( $attachment->ID, self::META_REPORT, true );
		if ( is_array( $report ) ) {
			$response['mqioReport'] = $report;
		}
		return $response;
	}

	public function attachment_fields( $fields, $post ) {
		$report = get_post_meta( $post->ID, self::META_REPORT, true );
		if ( ! is_array( $report ) || empty( $report['final_bytes'] ) ) {
			return $fields;
		}
		$before = size_format( (int) $report['original_bytes'], 1 );
		$after  = size_format( (int) $report['final_bytes'], 1 );
		$saved_pct = 0;
		if ( ! empty( $report['original_bytes'] ) ) {
			$saved_pct = max( 0, (int) round( ( 1 - ( $report['final_bytes'] / $report['original_bytes'] ) ) * 100 ) );
		}
		$privacy_line = empty( $report['privacy_requested'] )
			? __( 'Metadata cleanup: disabled', 'miraqlum-image-optimizer' )
			: ( ! empty( $report['privacy_verified'] ) ? __( 'Metadata cleanup: verified ✓', 'miraqlum-image-optimizer' ) : __( 'Metadata cleanup: NOT verified', 'miraqlum-image-optimizer' ) );
		$profile = isset( $report['color_profile'] ) ? (string) $report['color_profile'] : __( 'unknown', 'miraqlum-image-optimizer' );
		$srgb_line = ! empty( $report['srgb_verified'] ) ? __( 'sRGB normalization: verified ✓', 'miraqlum-image-optimizer' ) : __( 'sRGB normalization: NOT verified', 'miraqlum-image-optimizer' );
		$icc_line = ! empty( $report['standard_srgb_icc'] ) ? __( 'standard sRGB ICC: yes', 'miraqlum-image-optimizer' ) : ( ! empty( $report['icc_present'] ) ? __( 'ICC: present', 'miraqlum-image-optimizer' ) : __( 'ICC: none; sRGB pixel output', 'miraqlum-image-optimizer' ) );
		$alt_status = isset( $report['alt_prefill_status'] ) ? (string) $report['alt_prefill_status'] : '';
		$alt_text = isset( $report['alt_prefill_text'] ) ? (string) $report['alt_prefill_text'] : '';
		$alt_labels = array(
			'filled' => __( 'ALT prefill: from filename ✓', 'miraqlum-image-optimizer' ) . ( '' !== $alt_text ? ' — ' . $alt_text : '' ),
			'generic' => __( 'ALT prefill: skipped (generic/technical filename)', 'miraqlum-image-optimizer' ),
			'existing' => __( 'ALT prefill: unchanged (ALT already existed)', 'miraqlum-image-optimizer' ),
			'disabled' => __( 'ALT prefill: disabled', 'miraqlum-image-optimizer' ),
			'unavailable' => __( 'ALT prefill: final filename was unavailable', 'miraqlum-image-optimizer' ),
		);
		$alt_line = isset( $alt_labels[ $alt_status ] ) ? $alt_labels[ $alt_status ] : '';
		$guard = ! empty( $report['size_guard_triggered'] ) ? '<br>' . esc_html__( 'PNG size-increase protection: optimized PNG kept instead of WebP', 'miraqlum-image-optimizer' ) : '';
		$metadata_absent = esc_html__( 'none', 'miraqlum-image-optimizer' );
		$metadata_present = esc_html__( 'PRESENT', 'miraqlum-image-optimizer' );
		$fields['mqio_report'] = array(
			'label' => __( 'MiraQlum optimization', 'miraqlum-image-optimizer' ),
			'input' => 'html',
			'html'  => '<p><strong>' . esc_html( $before . ' → ' . $after ) . '</strong> (' . esc_html( $saved_pct ) . '% ' . esc_html__( 'savings', 'miraqlum-image-optimizer' ) . ')<br>' . esc_html( $privacy_line ) . '<br>EXIF/GPS: ' . ( empty( $report['metadata_exif'] ) ? $metadata_absent : $metadata_present ) . ' · XMP: ' . ( empty( $report['metadata_xmp'] ) ? $metadata_absent : $metadata_present ) . ' · IPTC: ' . ( empty( $report['metadata_iptc'] ) ? $metadata_absent : $metadata_present ) . '<br>' . esc_html( $srgb_line ) . ' · ' . esc_html( $icc_line ) . '<br>' . esc_html__( 'Color profile:', 'miraqlum-image-optimizer' ) . ' ' . esc_html( $profile ) . ( '' !== $alt_line ? '<br>' . esc_html( $alt_line ) : '' ) . $guard . '</p>',
		);
		return $fields;
	}

}

MiraQlum_Image_Optimizer::instance();
