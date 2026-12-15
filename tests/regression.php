<?php
/**
 * Standalone contract tests. Run with php tests/regression.php (GD + WebP).
 * Minimal Core doubles isolate the plugin. These tests do not emulate HTTP,
 * WordPress attachment generation or the final Core file type decision.
 */
if ( 'cli' !== PHP_SAPI || defined( 'ABSPATH' ) ) {
	exit( 1 );
}
define( 'ABSPATH', __DIR__ . '/' );
define( 'MB_IN_BYTES', 1048576 );

$settings = array( 'suffix_enabled' => 0, 'png_mode' => 'ask' );
$allowed  = array( 'jpg|jpeg|jpe' => 'image/jpeg', 'webp' => 'image/webp', 'png' => 'image/png', 'gif' => 'image/gif' );
$can_upload = true;
$failures   = array();
$meta       = array();
$paths      = array();

function add_action() {}
function add_filter() {}
function register_activation_hook() {}
function plugin_basename( $file ) { return basename( $file ); }
function __( $message ) { return $message; }
function wp_parse_args( $args, $defaults ) { return array_merge( $defaults, $args ); }
function get_option( $key, $default ) { return 'mqio_settings' === $key ? $GLOBALS['settings'] : $default; }
function current_user_can( $cap ) { return 'upload_files' === $cap && $GLOBALS['can_upload']; }
function get_allowed_mime_types() { return $GLOBALS['allowed']; }
function wp_check_filetype( $file, $mimes = null ) {
	foreach ( $mimes ?? get_allowed_mime_types() as $extensions => $mime ) {
		if ( preg_match( '/\.(' . $extensions . ')$/i', $file, $matches ) ) {
			return array( 'ext' => $matches[1], 'type' => $mime );
		}
	}
	return array( 'ext' => false, 'type' => false );
}
function wp_getimagesize( $file ) { return getimagesize( $file ); }
function wp_get_image_mime( $file ) { return @getimagesize( $file )['mime'] ?? false; }
function wp_filesize( $file ) { return filesize( $file ); }
function wp_unslash( $value ) { return stripslashes( $value ); }
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_-]/', '', strtolower( $value ) ); }
function sanitize_title( $value ) { return sanitize_key( str_replace( ' ', '-', $value ) ); }
function sanitize_text_field( $value ) { return trim( strip_tags( $value ) ); }
function sanitize_file_name( $name ) { return basename( $name ); }
function wp_basename( $file ) { return basename( $file ); }
function absint( $value ) { return abs( (int) $value ); }
function wp_attachment_is_image() { return true; }
function get_attached_file( $id ) { return $GLOBALS['paths'][ $id ]; }
function get_post_meta( $id, $key ) { return $GLOBALS['meta'][ $id ][ $key ] ?? ''; }
function update_post_meta( $id, $key, $value ) { $GLOBALS['meta'][ $id ][ $key ] = $value; }

require dirname( __DIR__ ) . '/miraqlum-image-optimizer.php';
$plugin = MiraQlum_Image_Optimizer::instance();

function check_case( $pass, $label ) {
	if ( ! $pass ) {
		$GLOBALS['failures'][] = $label;
	}
	echo ( $pass ? 'PASS ' : 'FAIL ' ) . $label . "\n";
}

function generated_image( $format ) {
	$image = imagecreatetruecolor( 32, 24 );
	imagefill( $image, 0, 0, imagecolorallocate( $image, 0, 115, 170 ) );
	ob_start();
	$encoder = 'image' . $format;
	$encoder( $image );
	return ob_get_clean();
}

function prefilter( $name, $bytes, $overrides = array() ) {
	$tmp = tempnam( sys_get_temp_dir(), 'mqio-' );
	try {
		if ( strlen( $bytes ) !== file_put_contents( $tmp, $bytes ) ) {
			throw new RuntimeException( 'Fixture write failed' );
		}
		$file = $overrides + array(
			'name' => $name, 'tmp_name' => $tmp, 'size' => strlen( $bytes ),
			'error' => UPLOAD_ERR_OK, 'type' => 'application/octet-stream',
		);
		return $GLOBALS['plugin']->prefilter_upload( $file );
	} finally {
		unlink( $tmp );
	}
}

$jpeg = generated_image( 'jpeg' );
$webp = generated_image( 'webp' );
$png  = generated_image( 'png' );
foreach ( array(
	array( 'bay.jpg', $webp, 'bay.webp' ),
	array( 'bay.png', $jpeg, 'bay.jpg' ),
	array( 'bay.png', $png, 'bay.png' ),
	array( 'bay.jpg', $jpeg, 'bay.jpg' ),
	array( 'bay.webp', $webp, 'bay.webp' ),
	array( 'bay.gif', generated_image( 'gif' ), 'bay.gif' ),
) as list( $name, $bytes, $expected ) ) {
	$result = prefilter( $name, $bytes );
	check_case( empty( $result['error'] ) && $expected === $result['name'] && wp_check_filetype( $expected )['type'] === $result['type'], "$name -> $expected" );
}

foreach ( array(
	'wrong extension with trailing data' => array( 'tail.jpg', $webp . 'tail' ),
	'plain text' => array( 'fake.jpg', 'This is not a photo.' ),
	'truncated JPEG' => array( 'cut.jpg', substr( $jpeg, 0, -2 ) ),
	'truncated PNG' => array( 'cut.png', substr( $png, 0, -8 ) ),
	'truncated WebP' => array( 'cut.webp', substr( $webp, 0, -4 ) ),
	'RIFF trailing data' => array( 'tail.webp', $webp . 'tail' ),
	'out-of-bounds WebP chunk' => array( 'bad.webp', substr_replace( $webp, pack( 'V', 0x7fffffff ), 16, 4 ) ),
	'oversized RIFF declaration' => array( 'bad.webp', substr_replace( $webp, pack( 'V', 0x7fffffff ), 4, 4 ) ),
) as $label => list( $name, $bytes ) ) {
	check_case( ! empty( prefilter( $name, $bytes )['error'] ), $label );
}

check_case( UPLOAD_ERR_PARTIAL === prefilter( 'cut.jpg', '', array( 'error' => UPLOAD_ERR_PARTIAL ) )['error'], 'preserve PHP upload error' );
check_case( empty( prefilter( 'notes.txt', 'hello' )['error'] ), 'leave non-images to Core' );
$settings['enabled'] = 0;
check_case( 'bay.jpg' === prefilter( 'bay.jpg', $webp )['name'], 'disabled optimizer leaves filename untouched' );
$settings['enabled'] = 1;
$can_upload = false;
check_case( ! empty( prefilter( 'bay.jpg', $jpeg )['error'] ), 'upload_files required' );
$can_upload = true;
unset( $allowed['webp'] );
check_case( ! empty( prefilter( 'bay.jpg', $webp )['error'] ), 'correction respects disabled WebP' );
check_case( ! empty( prefilter( 'bay.webp', $webp )['error'] ), 'matching extension respects disabled WebP' );
$allowed['webp'] = 'image/webp';
$settings['max_pixels'] = 767;
check_case( ! empty( prefilter( 'bay.png', $png )['error'] ), 'pixel limit' );
unset( $settings['max_pixels'] );
$settings['max_input_mb'] = 1;
check_case( ! empty( prefilter( 'bay.jpg', $jpeg, array( 'size' => MB_IN_BYTES + 1 ) )['error'] ), 'byte limit' );
$settings['suffix_enabled'] = 1;
$settings['suffix'] = 'site';
check_case( 'bay-site.webp' === prefilter( 'bay-site.jpg', $webp )['name'], 'suffix applied once during correction' );
check_case( 'bay-site.jpg' === prefilter( 'bay.jpg', $jpeg )['name'], 'normal suffix' );
foreach ( array( 'ask' => 'keep', 'keep' => 'keep', 'webp' => 'webp' ) as $old => $new ) {
	check_case( $new === $plugin->sanitize_settings( array( 'png_mode' => $old ) )['png_mode'], "PNG setting $old -> $new" );
}

$paths = array( 1 => 'blue-bay-site.jpg', 2 => 'blue-bay-site.jpg', 3 => 'IMG_1234-site.jpg' );
$alt = '_wp_attachment_image_alt';
$meta[1][ $alt ] = 'A hand-written description';
foreach ( array_keys( $paths ) as $id ) {
	$plugin->save_pending_report( $id );
}
check_case( 'A hand-written description' === get_post_meta( 1, $alt ), 'preserve existing ALT' );
check_case( 'blue bay' === get_post_meta( 2, $alt ), 'ALT excludes suffix' );
check_case( '' === get_post_meta( 3, $alt ), 'leave camera name ALT empty' );

exit( empty( $failures ) ? 0 : 1 );
