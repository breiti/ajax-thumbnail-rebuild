<?php
/**
 * The copies are offered whichever way the theme writes an image's address,
 * and never in front of the image WooCommerce swaps per variation.
 *
 *     tests/run.sh serving-copies
 *
 * @package ajax-thumbnail-rebuild
 */

require __DIR__ . '/bootstrap.php';

atr_settings( array( 'webp_enabled' => true ) );

$id       = atr_attach( atr_fixture_jpeg( 800, 600 ) );
$absolute = wp_get_attachment_url( $id );
$path     = wp_parse_url( $absolute, PHP_URL_PATH );
$host     = substr( $absolute, 0, -strlen( $path ) );

// The theme may already filter the address down to its path.
if ( '' === $host ) {
	$host     = untrailingslashit( preg_replace( '#^(https?://[^/]+).*$#', '$1', wp_get_upload_dir()['baseurl'] ) );
	$absolute = $host . $path;
}

echo "The address of a copy\n";

atr_check( 'is found for a full address', $absolute . '.webp' === ATR_Webp::copy_url( $absolute ), ATR_Webp::copy_url( $absolute ) );
atr_check( 'and for a root-relative one, staying relative', $path . '.webp' === ATR_Webp::copy_url( $path ), ATR_Webp::copy_url( $path ) );
atr_check( 'with a query string too', $path . '.webp' === ATR_Webp::copy_url( $path . '?ver=1' ) );
atr_check( 'not for another host', '' === ATR_Webp::copy_url( 'https://example.org' . $path ) );
atr_check( 'nor for another host without a scheme', '' === ATR_Webp::copy_url( '//example.org' . $path ) );
atr_check( 'nor for a file outside uploads', '' === ATR_Webp::copy_url( '/wp-includes/images/blank.gif' ) );
atr_check( 'nor for a file with no copy', '' === ATR_Webp::copy_url( $path . '-missing.jpg' ) );

echo "An image tag\n";

$plain   = '<img src="' . $path . '" srcset="' . $path . ' 800w" sizes="100vw" alt="">';
$wrapped = ATR_Copies::filter_img_tag( $plain );

atr_check( 'with a relative address is wrapped', false !== strpos( $wrapped, '<source type="image/webp" srcset="' . $path . '.webp 800w" sizes="100vw"' ), $wrapped );

// A full address, which has a copy to offer: only the attribute keeps it bare.
$gallery = '<img src="' . $absolute . '" data-large_image="' . $absolute . '" alt="">';

atr_check( 'of the main product image is left alone', $gallery === ATR_Copies::filter_img_tag( $gallery ) );

atr_report();
