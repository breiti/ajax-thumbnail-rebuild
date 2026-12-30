<?php
/**
 * A copy is written at the quality the settings ask for, and an AVIF is kept
 * only where it beats the WebP the browser would otherwise get.
 *
 * WordPress puts an editor's quality back to its own default the moment the
 * output format differs from the input, so a quality set on the editor never
 * reached a WebP or AVIF written from a JPEG: every AVIF came out at 82 and
 * every WebP at 86, whatever the settings said, and the AVIFs were often the
 * heavier of the two.
 *
 *     tests/run.sh copy-sizes
 *
 * @package ajax-thumbnail-rebuild
 */

require __DIR__ . '/bootstrap.php';

if ( ! ATR_Copies::supported( 'image/avif' ) || ! ATR_Copies::supported( 'image/webp' ) ) {
	echo "This server's image library cannot write both WebP and AVIF; nothing to test here.\n";
	atr_report();
	return;
}

$size_at = static function ( string $format, int $quality, string $source ): int {
	$path = atr_temp_path( 'jpg' );
	copy( $source, $path );
	$GLOBALS['atr_test_files'][] = $path . $format::SUFFIX;

	atr_settings( array( $format::setting_enabled() => true, $format::setting_quality() => $quality ) );
	$format::convert( $path );
	clearstatcache();

	return file_exists( $path . $format::SUFFIX ) ? (int) filesize( $path . $format::SUFFIX ) : 0;
};

$source = atr_fixture_jpeg( 800, 600 );

echo "The quality setting\n";

foreach ( array( ATR_Webp::class, ATR_Avif::class ) as $format ) {
	$low  = $size_at( $format, 30, $source );
	$high = $size_at( $format, 90, $source );

	atr_check( 'decides how big a ' . $format::FORMAT . ' copy is', $low > 0 && $low < $high, "q30 $low bytes, q90 $high bytes" );
}

/**
 * A fresh copy of the fixture, with both formats on at these qualities.
 */
$both = static function ( int $avif, int $webp ) use ( $source ): string {
	$path = atr_temp_path( 'jpg' );
	copy( $source, $path );
	$GLOBALS['atr_test_files'][] = $path . '.avif';
	$GLOBALS['atr_test_files'][] = $path . '.webp';

	atr_settings(
		array(
			'avif_enabled' => true,
			'avif_quality' => $avif,
			'webp_enabled' => true,
			'webp_quality' => $webp,
		)
	);

	return $path;
};

echo "An AVIF heavier than the WebP\n";

$path = $both( 90, 30 );
ATR_Copies::convert_all( $path );

atr_check( 'the WebP is written', file_exists( $path . '.webp' ) );
atr_check( 'the AVIF is not kept', ! file_exists( $path . '.avif' ), file_exists( $path . '.avif' ) ? filesize( $path . '.avif' ) . ' >= ' . filesize( $path . '.webp' ) : '' );

echo "An AVIF lighter than the WebP\n";

$path = $both( 30, 90 );
ATR_Copies::convert_all( $path );

atr_check( 'both are kept', file_exists( $path . '.webp' ) && file_exists( $path . '.avif' ) );

echo "A heavy AVIF already on disk\n";

$path = $both( 90, 30 );
atr_settings( array( 'avif_enabled' => true, 'avif_quality' => 90 ) );
ATR_Copies::convert_all( $path );

atr_check( 'is kept while WebP is off - it only answers to the original', file_exists( $path . '.avif' ) );

// The same file, with WebP switched on.
atr_settings( array( 'avif_enabled' => true, 'avif_quality' => 90, 'webp_enabled' => true, 'webp_quality' => 30 ) );
ATR_Copies::convert_all( $path );
clearstatcache();

atr_check( 'goes once a lighter WebP is written beside it', file_exists( $path . '.webp' ) && ! file_exists( $path . '.avif' ) );

echo "The copies recorded for an attachment\n";

$id = atr_attach( atr_fixture_jpeg( 1200, 900 ) );
atr_settings( array( 'avif_enabled' => true, 'avif_quality' => 90, 'webp_enabled' => true, 'webp_quality' => 30 ) );
$metadata = ATR_Copies::generate_for_attachment( wp_get_attachment_metadata( $id, true ), $id );

atr_check( 'list the WebPs', ! empty( $metadata[ ATR_Webp::METADATA_KEY ] ) );
atr_check( 'and no AVIF', empty( $metadata[ ATR_Avif::METADATA_KEY ] ), wp_json_encode( $metadata[ ATR_Avif::METADATA_KEY ] ?? null ) );

echo "An image tag whose sizes have only some AVIFs\n";

$id       = atr_attach( atr_fixture_jpeg( 1200, 900 ) );
$file     = get_attached_file( $id );
$metadata = wp_get_attachment_metadata( $id, true );
$size     = reset( $metadata['sizes'] );
$sized    = trailingslashit( dirname( $file ) ) . $size['file'];

foreach ( array( $file . '.webp', $sized . '.webp', $file . '.avif' ) as $copy ) {
	file_put_contents( $copy, 'x' );
	$GLOBALS['atr_test_files'][] = $copy;
}

atr_settings( array( 'avif_enabled' => true, 'webp_enabled' => true ) );

$url  = wp_get_attachment_url( $id );
$html = sprintf(
	'<img src="%1$s" srcset="%1$s %2$dw, %3$s %4$dw" sizes="100vw" alt="">',
	$url,
	$metadata['width'],
	trailingslashit( dirname( $url ) ) . $size['file'],
	$size['width']
);
$tag  = ATR_Copies::filter_img_tag( $html );

atr_check( 'offers no AVIF, which would be the full file in every slot', false === strpos( $tag, 'image/avif' ), $tag );
atr_check( 'and the WebPs in full', false !== strpos( $tag, '<source type="image/webp" srcset="' . $url . '.webp ' ), $tag );

atr_report();
