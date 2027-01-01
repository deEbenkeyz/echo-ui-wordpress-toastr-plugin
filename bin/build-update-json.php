<?php
/**
 * Build dist/update.json, which installed sites read to learn about a release.
 *
 * Usage, from HEAD or from a tag:
 *
 *   php bin/build-update-json.php
 *   php bin/build-update-json.php v0.5.0
 *
 * @package Echo_UI_Toasts
 */

// phpcs:disable WordPress -- Command-line build script, not loaded by WordPress.

chdir( dirname( __DIR__ ) );

$ref  = $argv[1] ?? 'HEAD';
$read = static function ( $file ) use ( $ref ) {
	return str_replace( "\r\n", "\n", (string) shell_exec( 'git show ' . escapeshellarg( $ref . ':' . $file ) ) );
};
$find = static function ( $pattern, $text, $what ) {
	if ( ! preg_match( $pattern, $text, $match ) ) {
		fwrite( STDERR, "Could not find $what\n" );
		exit( 1 );
	}

	return trim( $match[1] );
};

$plugin  = $read( 'echo-ui-wordpress-toastr-plugin.php' );
$readme  = $read( 'readme.txt' );
$version = $find( '/^ \* Version: *(.+)$/m', $plugin, 'the Version header' );

$data = array(
	'version'      => $version,
	'requires'     => $find( '/^ \* Requires at least: *(.+)$/m', $plugin, 'the Requires at least header' ),
	'requires_php' => $find( '/^ \* Requires PHP: *(.+)$/m', $plugin, 'the Requires PHP header' ),
	'tested'       => $find( '/^Tested up to: *(.+)$/m', $readme, 'Tested up to in readme.txt' ),
	'released'     => gmdate( 'Y-m-d' ),
	'changelog'    => $find( '/^= ' . preg_quote( $version, '/' ) . ' =\n(.+?)(?=\n= |\z)/ms', $readme, "a changelog entry for $version in readme.txt" ),
);

@mkdir( 'dist' );
file_put_contents( 'dist/update.json', json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n" );
echo "dist/update.json\n";
