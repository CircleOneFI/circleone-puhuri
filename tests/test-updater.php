<?php

use CircleOne\Puhuri\GitHub_Updater;

const TEST_REPO        = 'CircleOneFI/circleone-puhuri';
const TEST_PLUGIN_BASE = 'circleone-puhuri/circleone-puhuri.php';
const TEST_PACKAGE     = 'https://github.com/CircleOneFI/circleone-puhuri/releases/download/v0.2.0/circleone-puhuri.zip';
/** The package as the update check offers it: only this plugin's download filter can fetch it. */
const TEST_OFFERED     = 'circleone-signed:' . TEST_PACKAGE;

/** A file of tests/fixtures/signature: bytes signed with ssh-keygen -Y sign and a throwaway key. */
function signature_fixture( string $name ): string {
	return (string) file_get_contents( __DIR__ . '/fixtures/signature/' . $name );
}

/** An updater that trusts the throwaway key of the fixtures. */
function updater(): GitHub_Updater {
	return new GitHub_Updater( TEST_PLUGIN_FILE, TEST_REPO, array( signature_fixture( 'release.pub' ) ) );
}

/**
 * A response like the one GitHub gives for releases/latest.
 */
function release_response( array $release = array(), int $code = 200 ): array {
	$tag      = $release['tag_name'] ?? 'v0.2.0';
	$release += array(
		'tag_name'     => $tag,
		'body'         => 'Fixed the <player>.',
		'published_at' => '2026-12-18T10:00:00Z',
		'assets'       => array(
			array(
				'name'                 => 'circleone-puhuri.zip',
				'browser_download_url' => 'https://github.com/' . TEST_REPO . '/releases/download/' . $tag . '/circleone-puhuri.zip',
			),
			array(
				'name'                 => 'circleone-puhuri.zip.sig',
				'browser_download_url' => 'https://github.com/' . TEST_REPO . '/releases/download/' . $tag . '/circleone-puhuri.zip.sig',
			),
		),
	);
	return array(
		'response' => array( 'code' => $code ),
		'body'     => json_encode( $release ),
	);
}

test(
	'updater: offers the latest release with the zip the release workflow built',
	function (): void {
		WP_Stub::$http = array( release_response() );

		$update = updater()->check( false, array(), TEST_PLUGIN_BASE );

		assert_same( '0.2.0', $update['version'] );
		assert_same( TEST_OFFERED, $update['package'] );
		assert_same( 'circleone-puhuri', $update['slug'] );
		assert_same( 'https://github.com/CircleOneFI/circleone-puhuri', $update['url'] );
		assert_same( array( 'https://api.github.com/repos/CircleOneFI/circleone-puhuri/releases/latest' ), array_column( WP_Stub::$requests, 'url' ) );
	}
);

/**
 * The plugin as it is installed on a site: its main file's path, with the
 * readme.txt of the zip beside it. The headers are what WordPress has read
 * from the main file and hands to the update check.
 */
function an_installed_plugin( string $readme ): string {
	$folder = sys_get_temp_dir() . '/puhuri-test-' . getmypid() . '/circleone-puhuri';
	if ( ! is_dir( $folder ) ) {
		mkdir( $folder, 0700, true );
		register_shutdown_function(
			static function () use ( $folder ): void {
				unlink( $folder . '/readme.txt' );
				rmdir( $folder );
				rmdir( dirname( $folder ) );
			}
		);
	}
	file_put_contents( $folder . '/readme.txt', $readme );
	return $folder . '/circleone-puhuri.php';
}

const INSTALLED_HEADERS = array(
	'RequiresWP'  => '7.2',
	'RequiresPHP' => '8.4',
);

test(
	'updater: the offer says which WordPress and PHP the plugin needs and which WordPress it is tested with',
	function (): void {
		WP_Stub::$http = array( release_response() );
		$plugin        = an_installed_plugin( "=== Plugin ===\nRequires at least: 7.2\nTested up to:      7.2\nStable tag: 0.2.0\n" );

		$update = ( new GitHub_Updater( $plugin, TEST_REPO ) )->check( false, INSTALLED_HEADERS, TEST_PLUGIN_BASE );

		assert_same( '7.2', $update['requires'] );
		assert_same( '8.4', $update['requires_php'] );
		assert_same( '7.2', $update['tested'] );
	}
);

test(
	'updater: "Tested up to 7.2" covers the patch releases of 7.2 and nothing newer',
	function (): void {
		$plugin = an_installed_plugin( "=== Plugin ===\nTested up to: 7.2\n" );
		$tested = static function ( string $running ) use ( $plugin ): string {
			WP_Stub::$transients = array();
			WP_Stub::$http       = array( release_response() );
			WP_Stub::$wp_version = $running;
			return ( new GitHub_Updater( $plugin, TEST_REPO ) )->check( false, INSTALLED_HEADERS, TEST_PLUGIN_BASE )['tested'];
		};

		// WordPress compares the two numbers as they are, so 7.2 alone would count as untested on 7.2.1.
		assert_same( '7.2.1', $tested( '7.2.1' ) );
		assert_same( '7.2.1', $tested( '7.2.1-RC1' ) );
		assert_same( '7.2', $tested( '7.2' ) );
		assert_same( '7.2', $tested( '7.3' ) );
		assert_same( '7.2', $tested( '7.20' ) );
	}
);

test(
	'updater: an installed plugin without a readme.txt or version headers gets an offer without them',
	function (): void {
		WP_Stub::$http = array( release_response() );

		$update = updater()->check( false, array(), TEST_PLUGIN_BASE );

		assert_same( array( 'slug', 'version', 'url', 'package' ), array_keys( $update ) );
	}
);

test(
	'updater: leaves other plugins hosted on GitHub alone',
	function (): void {
		WP_Stub::$http = array( release_response() );

		assert_same( false, updater()->check( false, array(), 'other-plugin/other-plugin.php' ) );
		assert_same( array(), WP_Stub::$requests );
	}
);

test(
	'updater: asks GitHub once and then answers from the cache',
	function (): void {
		WP_Stub::$http = array( release_response() );

		updater()->check( false, array(), TEST_PLUGIN_BASE );
		$second = updater()->check( false, array(), TEST_PLUGIN_BASE );

		assert_same( '0.2.0', $second['version'] );
		assert_same( 1, count( WP_Stub::$requests ) );
	}
);

test(
	'updater: a failed request gives no update and is not repeated on the next check',
	function (): void {
		WP_Stub::$http = array( release_response( array(), 403 ), release_response() );

		assert_same( false, updater()->check( false, array(), TEST_PLUGIN_BASE ) );
		assert_same( false, updater()->check( false, array(), TEST_PLUGIN_BASE ) );
		assert_same( 1, count( WP_Stub::$requests ) );
	}
);

test(
	'updater: "Check again" asks GitHub again',
	function (): void {
		WP_Stub::$http = array( release_response(), release_response( array( 'tag_name' => 'v0.3.0' ) ) );

		updater()->check( false, array(), TEST_PLUGIN_BASE );
		updater()->forget();
		$update = updater()->check( false, array(), TEST_PLUGIN_BASE );

		assert_same( '0.3.0', $update['version'] );
	}
);

test(
	'updater: a connection error gives no update',
	function (): void {
		assert_same( false, updater()->check( false, array(), TEST_PLUGIN_BASE ) );
	}
);

test(
	'updater: a release without the plugin zip is ignored',
	function (): void {
		WP_Stub::$http = array(
			release_response(
				array(
					'assets' => array(
						array(
							'name'                 => 'notes.txt',
							'browser_download_url' => 'https://github.com/CircleOneFI/circleone-puhuri/releases/download/v0.2.0/notes.txt',
						),
					),
				)
			),
		);

		assert_same( false, updater()->check( false, array(), TEST_PLUGIN_BASE ) );
	}
);

test(
	'updater: a zip that is not served from github.com is ignored',
	function (): void {
		WP_Stub::$http = array(
			release_response(
				array(
					'assets' => array(
						array(
							'name'                 => 'circleone-puhuri.zip',
							'browser_download_url' => 'https://example.test/circleone-puhuri.zip',
						),
					),
				)
			),
		);

		assert_same( false, updater()->check( false, array(), TEST_PLUGIN_BASE ) );
	}
);

test(
	'updater: a zip from another repository on github.com is ignored',
	function (): void {
		WP_Stub::$http = array(
			release_response(
				array(
					'assets' => array(
						array(
							'name'                 => 'circleone-puhuri.zip',
							'browser_download_url' => 'https://github.com/someone-else/circleone-puhuri/releases/download/v0.2.0/circleone-puhuri.zip',
						),
					),
				)
			),
		);

		assert_same( false, updater()->check( false, array(), TEST_PLUGIN_BASE ) );
	}
);

test(
	'updater: a zip from another release than the latest is ignored',
	function (): void {
		WP_Stub::$http = array(
			release_response(
				array(
					'tag_name' => 'v0.3.0',
					'assets'   => array(
						array(
							'name'                 => 'circleone-puhuri.zip',
							'browser_download_url' => TEST_PACKAGE,
						),
					),
				)
			),
		);

		assert_same( false, updater()->check( false, array(), TEST_PLUGIN_BASE ) );
	}
);

test(
	'updater: the owner and repository names are compared without regard to case',
	function (): void {
		$package       = 'https://github.com/circleonefi/circleone-puhuri/releases/download/v0.2.0/circleone-puhuri.zip';
		WP_Stub::$http = array(
			release_response(
				array(
					'assets' => array(
						array(
							'name'                 => 'circleone-puhuri.zip',
							'browser_download_url' => $package,
						),
						array(
							'name'                 => 'circleone-puhuri.zip.sig',
							'browser_download_url' => $package . '.sig',
						),
					),
				)
			),
		);

		assert_same( 'circleone-signed:' . $package, updater()->check( false, array(), TEST_PLUGIN_BASE )['package'] );
	}
);

test(
	'updater: a tag that is not a version number is ignored',
	function (): void {
		WP_Stub::$http = array( release_response( array( 'tag_name' => 'nightly' ) ) );

		assert_same( false, updater()->check( false, array(), TEST_PLUGIN_BASE ) );
	}
);

test(
	'updater: a body that is not JSON is ignored',
	function (): void {
		WP_Stub::$http = array(
			array(
				'response' => array( 'code' => 200 ),
				'body'     => '<html>',
			),
		);

		assert_same( false, updater()->check( false, array(), TEST_PLUGIN_BASE ) );
	}
);

test(
	'details: the "View details" window gets the release and its notes as escaped text',
	function (): void {
		WP_Stub::$http = array( release_response() );

		$info = updater()->details( false, 'plugin_information', (object) array( 'slug' => 'circleone-puhuri' ) );

		assert_same( 'CircleOne Puhuri Text to Speech', $info->name );
		assert_same( '0.2.0', $info->version );
		assert_same( TEST_OFFERED, $info->download_link );
		assert_same( '8.4', $info->requires_php );
		assert_same( '7.2', $info->requires );
		assert_same( '<p>Fixed the &lt;player&gt;.</p>', $info->sections['changelog'] );
		assert_same( '<p>Adds a &lt;Listen&gt; button.</p>', $info->sections['description'] );
	}
);

test(
	'details: the "View details" window says which WordPress the plugin is tested with',
	function (): void {
		WP_Stub::$http = array( release_response() );
		$plugin        = an_installed_plugin( "=== Plugin ===\nTested up to: 7.2\n" );

		$info = ( new GitHub_Updater( $plugin, TEST_REPO ) )->details( false, 'plugin_information', (object) array( 'slug' => 'circleone-puhuri' ) );

		assert_same( '7.2', $info->tested );
		assert_same( '8.4', $info->requires_php );
	}
);

test(
	'details: other plugins and other questions are passed through',
	function (): void {
		WP_Stub::$http = array( release_response() );

		assert_same( false, updater()->details( false, 'plugin_information', (object) array( 'slug' => 'akismet' ) ) );
		assert_same( false, updater()->details( false, 'query_plugins', (object) array( 'slug' => 'circleone-puhuri' ) ) );
		assert_same( array(), WP_Stub::$requests );
	}
);

test(
	'updater: registers for update checks, the details window, the download of an update and "Check again"',
	function (): void {
		$hooks = array_keys( WP_Stub::$hooks );
		assert_same( true, in_array( 'update_plugins_github.com', $hooks, true ) );
		assert_same( true, in_array( 'plugins_api', $hooks, true ) );
		assert_same( true, in_array( 'upgrader_pre_download', $hooks, true ) );
		assert_same( true, in_array( 'delete_site_transient_update_plugins', $hooks, true ) );
	}
);

test(
	'updater: a release without the maintainer\'s signature, or with one from another release, is not offered',
	function (): void {
		$zip = array(
			'name'                 => 'circleone-puhuri.zip',
			'browser_download_url' => TEST_PACKAGE,
		);
		foreach ( array(
			array( $zip ),
			array(
				$zip,
				array(
					'name'                 => 'circleone-puhuri.zip.sig',
					'browser_download_url' => 'https://github.com/CircleOneFI/circleone-puhuri/releases/download/v0.1.0/circleone-puhuri.zip.sig',
				),
			),
			array(
				$zip,
				array(
					'name'                 => 'circleone-puhuri.zip.sig',
					'browser_download_url' => 'https://github.com/CircleOneFI/circleone-datahub/releases/download/v0.2.0/circleone-puhuri.zip.sig',
				),
			),
		) as $assets ) {
			WP_Stub::$transients = array();
			WP_Stub::$http       = array( release_response( array( 'assets' => $assets ) ) );
			assert_same( false, updater()->check( false, array(), TEST_PLUGIN_BASE ) );
		}
	}
);

test(
	'signature: one ssh-keygen made with the release key over these bytes for this release of this plugin is valid',
	function (): void {
		$file = __DIR__ . '/fixtures/signature/circleone-puhuri.zip';
		$keys = array( signature_fixture( 'release.pub' ) );

		assert_same( true, GitHub_Updater::verify_signature( $file, signature_fixture( 'release.sig' ), $keys, 'v0.2.0' ) );
		assert_same( false, GitHub_Updater::verify_signature( $file, signature_fixture( 'release.sig' ), $keys, 'v0.3.0' ), 'the zip of v0.2.0 attached to another release:' );
		assert_same( false, GitHub_Updater::verify_signature( $file, signature_fixture( 'other-release.sig' ), $keys, 'v0.2.0' ), 'signed for another release:' );
		assert_same( false, GitHub_Updater::verify_signature( $file, signature_fixture( 'other-key.sig' ), $keys, 'v0.2.0' ), 'another key:' );
		assert_same( false, GitHub_Updater::verify_signature( $file, signature_fixture( 'wrong-namespace.sig' ), $keys, 'v0.2.0' ), 'signed for another plugin:' );
		assert_same( false, GitHub_Updater::verify_signature( $file, '', $keys, 'v0.2.0' ), 'no signature:' );
		assert_same( false, GitHub_Updater::verify_signature( $file, "-----BEGIN SSH SIGNATURE-----\nU1NIU0lH\n-----END SSH SIGNATURE-----", $keys, 'v0.2.0' ), 'a broken signature:' );
		assert_same( false, GitHub_Updater::verify_signature( $file, signature_fixture( 'release.sig' ), array(), 'v0.2.0' ), 'no trusted key:' );

		$changed = tempnam( sys_get_temp_dir(), 'puhuri' );
		file_put_contents( $changed, file_get_contents( $file ) . 'x' );
		$result = GitHub_Updater::verify_signature( $changed, signature_fixture( 'release.sig' ), $keys, 'v0.2.0' );
		unlink( $changed );
		assert_same( false, $result, 'changed bytes:' );
	}
);

test(
	'signature: the plugin trusts at least one Ed25519 release key, and signatures name this plugin',
	function (): void {
		assert_same( true, count( GitHub_Updater::RELEASE_KEYS ) > 0 );
		foreach ( GitHub_Updater::RELEASE_KEYS as $key ) {
			$blob = base64_decode( explode( ' ', $key )[1] ?? '', true );
			assert_same( true, str_starts_with( $key, 'ssh-ed25519 ' ) && is_string( $blob ) && 51 === strlen( $blob ) && str_starts_with( $blob, "\0\0\0\x0bssh-ed25519\0\0\0\x20" ), $key );
		}
		assert_same( 'circleone-puhuri-release', GitHub_Updater::SIGNATURE_NAMESPACE );
	}
);

/**
 * WordPress downloads the package of an update through upgrader_pre_download
 * first. GitHub serves the fixture zip at $package and $signature, or a 404
 * when it is null, at $package.sig.
 */
function update_download( string $package, ?string $signature = null, array $hook_extra = array() ): mixed {
	WP_Stub::$downloads = array( (string) preg_replace( '#^circleone-signed:#', '', $package ) => signature_fixture( 'circleone-puhuri.zip' ) );
	WP_Stub::$http      = array(
		array(
			'response' => array( 'code' => null === $signature ? 404 : 200 ),
			'body'     => $signature ?? 'Not Found',
		),
	);
	return updater()->verify_download( false, $package, null, $hook_extra );
}

test(
	'signature: an update is installed only when its zip carries the maintainer\'s signature for its release',
	function (): void {
		foreach ( array( TEST_OFFERED, TEST_PACKAGE ) as $package ) {
			WP_Stub::$downloaded = array();
			WP_Stub::$requests   = array();
			$file                = update_download( $package, signature_fixture( 'release.sig' ) );

			assert_same( true, is_string( $file ), $package . ': the downloaded zip is installed:' );
			assert_same( signature_fixture( 'circleone-puhuri.zip' ), file_get_contents( $file ) );
			assert_same( array( TEST_PACKAGE ), WP_Stub::$downloaded );
			assert_same( array( TEST_PACKAGE . '.sig' ), array_column( WP_Stub::$requests, 'url' ) );
			unlink( $file );
		}
	}
);

test(
	'signature: a zip with a missing or wrong signature is refused and its download deleted',
	function (): void {
		foreach ( array( 'other-key.sig', 'other-release.sig', 'wrong-namespace.sig', null ) as $sig ) {
			WP_Stub::$downloaded = array();
			$result              = update_download( TEST_PACKAGE, null === $sig ? null : signature_fixture( $sig ) );

			assert_same( true, is_wp_error( $result ), (string) $sig );
			assert_same( 'puhuri_package_signature', $result->get_error_code(), (string) $sig );
			assert_same( 1, count( WP_Stub::$downloaded ), 'downloaded:' );
			assert_same( array(), WP_Stub::$saved_downloads, 'the refused zip is deleted:' );
		}
	}
);

test(
	'signature: the signed zip of one release is refused under another release\'s address',
	function (): void {
		$result = update_download( 'https://github.com/CircleOneFI/circleone-puhuri/releases/download/v0.9.0/circleone-puhuri.zip', signature_fixture( 'release.sig' ) );

		assert_same( true, is_wp_error( $result ) );
		assert_same( array(), WP_Stub::$saved_downloads, 'the refused zip is deleted:' );
	}
);

test(
	'signature: a package of this plugin from anywhere but its releases is refused without downloading it',
	function (): void {
		foreach ( array(
			array( 'https://example.test/circleone-puhuri.zip', array( 'plugin' => TEST_PLUGIN_BASE ) ),
			array( 'https://github.com/CircleOneFI/circleone-puhuri/archive/refs/tags/v0.2.0.zip', array( 'plugin' => TEST_PLUGIN_BASE ) ),
			array( 'https://github.com/CircleOneFI/circleone-puhuri/releases/download/v0.2.0/other.zip', array() ),
			array( 'https://github.com/CircleOneFI/circleone-puhuri/releases/download/v0.2.0/sub/circleone-puhuri.zip', array() ),
		) as list( $package, $extra ) ) {
			WP_Stub::$downloaded = array();
			WP_Stub::$requests   = array();
			$result              = update_download( $package, signature_fixture( 'release.sig' ), $extra );

			assert_same( true, is_wp_error( $result ), $package );
			assert_same( array(), WP_Stub::$downloaded, $package . ' is not downloaded:' );
			assert_same( array(), WP_Stub::$requests, $package . ' asks nothing:' );
		}
	}
);

test(
	'signature: the packages of other plugins are left to WordPress',
	function (): void {
		assert_same( false, update_download( 'https://downloads.wordpress.org/plugin/akismet.zip', null, array( 'plugin' => 'akismet/akismet.php' ) ) );
		assert_same( 'earlier', updater()->verify_download( 'earlier', TEST_PACKAGE, null, array( 'plugin' => TEST_PLUGIN_BASE ) ) );
		assert_same( array(), WP_Stub::$downloaded );
		assert_same( array(), WP_Stub::$requests );
	}
);

/**
 * A signature in ssh-keygen's format, made here with a fresh key so that each
 * part can be chosen. Returns the trusted key line and the armored signature.
 */
function crafted_signature( string $file, string $algorithm = 'sha512', string $key_type = 'ssh-ed25519', string $tail = '' ): array {
	$pair    = sodium_crypto_sign_keypair();
	$string  = static fn( string $value ): string => pack( 'N', strlen( $value ) ) . $value;
	$public  = $string( $key_type ) . $string( sodium_crypto_sign_publickey( $pair ) );
	$space   = GitHub_Updater::SIGNATURE_NAMESPACE . '-v0.2.0';
	$hash    = hash_file( $algorithm, $file, true );
	$signed  = 'SSHSIG' . $string( $space ) . $string( '' ) . $string( $algorithm ) . $string( $hash );
	$sig     = $string( $key_type ) . $string( sodium_crypto_sign_detached( $signed, sodium_crypto_sign_secretkey( $pair ) ) );
	$blob    = "SSHSIG\0\0\0\1" . $string( $public ) . $string( $space ) . $string( '' ) . $string( $algorithm ) . $string( $sig ) . $tail;
	$armored = "-----BEGIN SSH SIGNATURE-----\n" . chunk_split( base64_encode( $blob ), 70, "\n" ) . "-----END SSH SIGNATURE-----\n";
	return array( $key_type . ' ' . base64_encode( $public ), $armored );
}

test(
	'signature: only a well-formed Ed25519 signature over a sha256 or sha512 hash is accepted',
	function (): void {
		$file  = __DIR__ . '/fixtures/signature/circleone-puhuri.zip';
		$valid = static function ( array $made ) use ( $file ): bool {
			return GitHub_Updater::verify_signature( $file, $made[1], array( $made[0] ), 'v0.2.0' );
		};

		assert_same( true, $valid( crafted_signature( $file, 'sha512' ) ), 'sha512:' );
		assert_same( true, $valid( crafted_signature( $file, 'sha256' ) ), 'sha256:' );
		assert_same( false, $valid( crafted_signature( $file, 'sha1' ) ), 'sha1:' );
		assert_same( false, $valid( crafted_signature( $file, 'sha512', 'ssh-rsa' ) ), 'a key that is not Ed25519:' );
		assert_same( false, $valid( crafted_signature( $file, 'sha512', 'ssh-ed25519', 'x' ) ), 'bytes after the signature:' );
	}
);

test(
	'signature: without this plugin\'s download filter WordPress cannot fetch the offered package',
	function (): void {
		WP_Stub::$http = array( release_response() );
		$package       = updater()->check( false, array(), TEST_PLUGIN_BASE )['package'];

		// A deactivated plugin, a site of a network where it is not network active, wp --skip-plugins:
		// WordPress then downloads the package itself, and download_url() takes only web addresses.
		WP_Stub::$downloads = array(
			TEST_PACKAGE => signature_fixture( 'circleone-puhuri.zip' ),
			$package     => signature_fixture( 'circleone-puhuri.zip' ),
		);
		assert_same( true, is_wp_error( download_url( $package ) ), 'download_url() refuses it:' );
		assert_same( array(), WP_Stub::$saved_downloads, 'nothing was saved:' );
		assert_same( false, file_exists( $package ), 'nor is it a local file:' );
	}
);
