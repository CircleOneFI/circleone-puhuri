<?php
/**
 * What ships with the plugin: one version number everywhere and translations
 * that cover every text an administrator or a visitor can see.
 */

const SLUG = 'circleone-puhuri';

function plugin_file( string $path ): string {
	return (string) file_get_contents( dirname( __DIR__ ) . '/' . $path );
}

function plugin_header( string $field ): string {
	preg_match( '/^ \* ' . preg_quote( $field, '/' ) . ':\s+(.+)$/m', plugin_file( SLUG . '.php' ), $found );
	return trim( $found[1] ?? '' );
}

/**
 * The msgid => msgstr pairs of a .po file. Entries with a context are keyed
 * "context|msgid".
 */
function po_entries( string $path ): array {
	$entries = array();
	foreach ( preg_split( '/\n\n+/', plugin_file( $path ) ) as $entry ) {
		$part = static function ( string $keyword ) use ( $entry ): ?string {
			if ( ! preg_match( '/^' . $keyword . ' ((?:"[^\n]*"\n?)+)/m', $entry . "\n", $found ) ) {
				return null;
			}
			preg_match_all( '/"(.*)"/', $found[1], $lines );
			return stripcslashes( implode( '', $lines[1] ) );
		};
		$msgid = $part( 'msgid' );
		if ( null === $msgid || '' === $msgid ) {
			continue;
		}
		$context                                    = $part( 'msgctxt' );
		$entries[ ( $context ? $context . '|' : '' ) . $msgid ] = (string) $part( 'msgstr' );
	}
	return $entries;
}

/**
 * The msgid => msgstr pairs of a compiled .mo file, keyed like po_entries().
 */
function mo_entries( string $path ): array {
	$data   = plugin_file( $path );
	$header = unpack( 'Vmagic/Vrevision/Vcount/Voriginals/Vtranslations', $data );
	$read   = static function ( int $table, int $index ) use ( $data ): string {
		$entry = unpack( 'Vlength/Voffset', $data, $table + 8 * $index );
		return substr( $data, $entry['offset'], $entry['length'] );
	};

	$entries = array();
	for ( $i = 0; $i < $header['count']; $i++ ) {
		$entries[ str_replace( "\x04", '|', $read( $header['originals'], $i ) ) ] = $read( $header['translations'], $i );
	}
	unset( $entries[''] );
	return $entries;
}

test(
	'package: the plugin header, readme.txt, package.json and the block have the same version',
	function (): void {
		$version = plugin_header( 'Version' );
		preg_match( '/^Stable tag:\s+(.+)$/m', plugin_file( 'readme.txt' ), $stable );

		assert_same( 1, preg_match( '/^\d+\.\d+\.\d+$/', $version ), 'a version number:' );
		assert_same( $version, trim( $stable[1] ?? '' ), 'readme.txt stable tag' );
		assert_same( $version, json_decode( plugin_file( 'package.json' ), true )['version'], 'package.json' );
		assert_same( $version, json_decode( plugin_file( 'src/listen/block.json' ), true )['version'], 'block.json' );
		assert_contains( "= {$version} =", plugin_file( 'readme.txt' ) );
	}
);

test(
	'package: the text domain is the plugin\'s slug everywhere',
	function (): void {
		assert_same( SLUG, plugin_header( 'Text Domain' ) );
		assert_same( '/languages', plugin_header( 'Domain Path' ) );
		assert_same( SLUG, json_decode( plugin_file( 'src/listen/block.json' ), true )['textdomain'] );
		foreach ( array( SLUG . '.php', 'src/listen/render.php', 'src/listen/edit.js', 'src/listen/view.js' ) as $path ) {
			preg_match_all( '/(?:__|_e|esc_html__|esc_html_e|esc_attr__)\(\s*(?:\'(?:[^\'\\\\]|\\\\.)*\'|"[^"]*")\s*,\s*\'([^\']+)\'/s', plugin_file( $path ), $found );
			assert_same( true, count( $found[1] ) > 0, "{$path} has texts:" );
			assert_same( array( SLUG ), array_values( array_unique( $found[1] ) ), $path );
		}
	}
);

test(
	'package: a Finnish administrator sees the plugin as CircleOne Puhuri with a Finnish description',
	function (): void {
		$finnish = mo_entries( 'languages/' . SLUG . '-fi.mo' );

		assert_same( 'CircleOne Puhuri Text to Speech', plugin_header( 'Plugin Name' ) );
		assert_same( 'CircleOne Puhuri', $finnish[ plugin_header( 'Plugin Name' ) ] ?? '' );
		assert_contains( 'Puhuri-palvelun', $finnish[ plugin_header( 'Description' ) ] ?? '' );
	}
);

test(
	'package: every text has a Finnish translation, and the other languages cover the visitor\'s texts',
	function (): void {
		$template = po_entries( 'languages/' . SLUG . '.pot' );
		$untranslated = array( plugin_header( 'Plugin URI' ), plugin_header( 'Author' ), plugin_header( 'Author URI' ) );
		assert_same( true, count( $template ) >= 20, 'texts in the template:' );

		foreach ( array( 'fi', 'de_DE', 'uk' ) as $language ) {
			$po = po_entries( 'languages/' . SLUG . "-{$language}.po" );
			assert_same( array(), array_values( array_diff( array_keys( $template ), array_keys( $po ) ) ), "{$language}: texts missing from the .po file" );
			$optional = 'fi' === $language ? $untranslated : array( ...$untranslated, plugin_header( 'Plugin Name' ) );
			foreach ( $po as $text => $translation ) {
				if ( ! in_array( $text, $optional, true ) ) {
					assert_same( true, '' !== $translation, "{$language}: a translation for '{$text}'" );
				}
			}
		}
	}
);

test(
	'package: the compiled translation files are in step with the .po files',
	function (): void {
		foreach ( array( 'fi', 'de_DE', 'uk' ) as $language ) {
			$po = array_filter( po_entries( 'languages/' . SLUG . "-{$language}.po" ), 'strlen' );
			$mo = mo_entries( 'languages/' . SLUG . "-{$language}.mo" );
			ksort( $po );
			ksort( $mo );
			assert_same( $po, $mo, $language );

			// WordPress finds a script's translations by the md5 of its path in the plugin.
			foreach ( array( 'build/listen/index.js', 'build/listen/view.js' ) as $script ) {
				$json = json_decode( plugin_file( 'languages/' . SLUG . "-{$language}-" . md5( $script ) . '.json' ), true );
				foreach ( $json['locale_data']['messages'] as $text => $translation ) {
					if ( '' !== $text ) {
						assert_same( $po[ $text ] ?? null, $translation[0], "{$language} {$script}: '{$text}'" );
					}
				}
				assert_same( true, count( $json['locale_data']['messages'] ) > 1, "{$language} {$script} has texts:" );
			}
		}
	}
);

test(
	'package: the player\'s icons are Phosphor icons and ship with their license',
	function (): void {
		preg_match_all( '/(--puhuri-icon-[a-z]+): url\(\s*\.\/icons\/([a-z-]+\.svg)\s*\)/', plugin_file( 'src/listen/style.scss' ), $found );
		$used = array_combine( $found[1], $found[2] );

		assert_same(
			array( '--puhuri-icon-back', '--puhuri-icon-forward', '--puhuri-icon-loading', '--puhuri-icon-muted', '--puhuri-icon-pause', '--puhuri-icon-play', '--puhuri-icon-volume' ),
			array_map( null, ( static function ( array $names ): array {
				sort( $names );
				return $names;
			} )( array_keys( $used ) ) )
		);

		$shipped = array_map( 'basename', glob( dirname( __DIR__ ) . '/src/listen/icons/*' ) );
		$wanted  = array( 'LICENSE-phosphor.txt', ...array_values( $used ) );
		sort( $shipped );
		sort( $wanted );
		assert_same( $wanted, $shipped, 'the icon folder holds exactly the icons in use:' );

		foreach ( $used as $file ) {
			// Phosphor draws on a 256 unit canvas and colours with currentColor.
			assert_contains( 'viewBox="0 0 256 256"', plugin_file( 'src/listen/icons/' . $file ) );
		}
		assert_contains( 'MIT License', plugin_file( 'src/listen/icons/LICENSE-phosphor.txt' ) );
		assert_contains( 'Phosphor Icons', plugin_file( 'src/listen/icons/LICENSE-phosphor.txt' ) );
		assert_not_contains( 'lucide', strtolower( plugin_file( 'package.json' ) . plugin_file( 'src/listen/style.scss' ) . plugin_file( 'src/listen/view.js' ) ) );
	}
);

test(
	'package: the README and readme.txt say first that the service is paid and link to its presentation',
	function (): void {
		$readme = plugin_file( 'README.md' );
		$link   = 'https://circleone.fi/docs/puhuri-esittely.html';

		assert_contains( $link, $readme );
		assert_contains( $link, plugin_file( 'readme.txt' ) );
		assert_same( true, strpos( $readme, 'paid' ) < strpos( $readme, '## Requirements' ), 'the notice comes before everything else:' );
		assert_same( true, strpos( $readme, $link ) < strpos( $readme, '## Requirements' ), 'the link comes with the notice:' );
	}
);

test(
	'package: public texts say nothing about how the service works inside and have no em dashes',
	function (): void {
		$root  = dirname( __DIR__ );
		$files = array_merge(
			array( 'README.md', 'readme.txt', SLUG . '.php' ),
			array_map( static fn( string $path ): string => substr( $path, strlen( $root ) + 1 ), glob( $root . '/{docs/*.md,src/listen/*.*,languages/*.po,languages/*.pot}', GLOB_BRACE ) )
		);

		assert_same( true, count( $files ) > 12, 'the files were found:' );
		foreach ( $files as $file ) {
			$text = plugin_file( $file );
			foreach ( array( 'proxy', 'cache', "\u{2014}", 'github.com/teemujonkkari' ) as $unwanted ) {
				assert_same( false, stripos( $text, $unwanted ), $file . ' contains "' . $unwanted . '":' );
			}
		}
	}
);
