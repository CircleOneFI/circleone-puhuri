<?php
/**
 * Stand-ins for the WordPress functions the plugin calls, so the tests run
 * with plain PHP. Each test sets what WordPress "knows" through WP_Stub.
 */

define( 'ABSPATH', __DIR__ . '/' );

/** Where the tests pretend the plugin is installed. */
const TEST_PLUGIN_FILE = '/var/www/wp-content/plugins/circleone-puhuri/circleone-puhuri.php';

final class WP_Stub {
	/** @var array<string, list<array{0: callable, 1: int}>> */
	public static array $hooks = array();
	/** @var array<int, WP_Post> */
	public static array $posts = array();
	/** Post id => locale, as Polylang would answer. */
	public static array $post_locales = array();
	public static string $locale      = 'fi';
	public static array $transients   = array();
	/** Responses wp_remote_get() and wp_remote_post() return, in order. */
	public static array $http = array();
	/** Requests made: address and arguments. */
	public static array $requests = array();
	/** Address => body that download_url() saves to a file. */
	public static array $downloads = array();
	/** Addresses download_url() was asked for. */
	public static array $downloaded = array();
	/** Files download_url() saved that wp_delete_file() has not deleted. */
	public static array $saved_downloads = array();
	/** The WordPress the site runs. */
	public static string $wp_version = '7.2';
	/** Post types a visitor can open on the site. */
	public static array $viewable_post_types = array( 'post', 'page' );
	/** Ids of password-protected posts whose password the visitor has given. */
	public static array $passwords_given = array();

	/**
	 * Clears everything a test may have set. Hooks the plugin file added when
	 * it was loaded are kept.
	 */
	public static function reset(): void {
		static $plugin_hooks = null;
		$plugin_hooks      ??= self::$hooks;
		self::$hooks         = $plugin_hooks;
		self::$posts         = array();
		self::$post_locales  = array();
		self::$locale        = 'fi';
		self::$transients    = array();
		self::$http          = array();
		self::$requests      = array();
		self::$downloads     = array();
		self::$downloaded    = array();
		foreach ( self::$saved_downloads as $file ) {
			if ( is_file( $file ) ) {
				unlink( $file );
			}
		}
		self::$saved_downloads = array();
		self::$viewable_post_types = array( 'post', 'page' );
		self::$passwords_given     = array();
		self::$wp_version          = '7.2';
	}
}

class WP_Error {
	public function __construct( private string $code = '', private string $message = '', private mixed $data = '' ) {}

	public function get_error_code(): string {
		return $this->code;
	}

	public function get_error_message(): string {
		return $this->message;
	}

	public function get_error_data(): mixed {
		return $this->data;
	}
}

class WP_Post {
	public int $ID               = 0;
	public string $post_status   = 'publish';
	public string $post_type     = 'post';
	public string $post_password = '';
	public string $post_content  = '';

	public function __construct( array $fields = array() ) {
		foreach ( $fields as $name => $value ) {
			$this->$name = $value;
		}
	}
}

class WP_REST_Server {
	const CREATABLE = 'POST';
}

class WP_REST_Request implements ArrayAccess {
	public function __construct( private array $params = array() ) {}

	public function offsetExists( mixed $offset ): bool {
		return isset( $this->params[ $offset ] );
	}

	public function offsetGet( mixed $offset ): mixed {
		return $this->params[ $offset ] ?? null;
	}

	public function offsetSet( mixed $offset, mixed $value ): void {
		$this->params[ $offset ] = $value;
	}

	public function offsetUnset( mixed $offset ): void {
		unset( $this->params[ $offset ] );
	}
}

function is_wp_error( mixed $thing ): bool {
	return $thing instanceof WP_Error;
}

function add_filter( string $hook, callable $callback, int $priority = 10, int $accepted_args = 1 ): bool {
	WP_Stub::$hooks[ $hook ][] = array( $callback, $accepted_args );
	return true;
}

function add_action( string $hook, callable $callback, int $priority = 10, int $accepted_args = 1 ): bool {
	return add_filter( $hook, $callback, $priority, $accepted_args );
}

function apply_filters( string $hook, mixed $value, mixed ...$args ): mixed {
	foreach ( WP_Stub::$hooks[ $hook ] ?? array() as $entry ) {
		$value = $entry[0]( ...array_slice( array( $value, ...$args ), 0, $entry[1] ) );
	}
	return $value;
}

function __( string $text, string $domain = 'default' ): string {
	return $text;
}

function esc_html( string $text ): string {
	return htmlspecialchars( $text, ENT_QUOTES );
}

function wpautop( string $text ): string {
	return '<p>' . $text . '</p>';
}

function untrailingslashit( string $value ): string {
	return rtrim( $value, '/\\' );
}

function plugin_basename( string $file ): string {
	return basename( dirname( $file ) ) . '/' . basename( $file );
}

function get_post( mixed $id ): ?WP_Post {
	return WP_Stub::$posts[ (int) $id ] ?? null;
}

function is_post_type_viewable( mixed $post_type ): bool {
	return in_array( $post_type, WP_Stub::$viewable_post_types, true );
}

/**
 * As WordPress: a post with a password needs it until the visitor's browser
 * carries the cookie that giving the password sets.
 */
function post_password_required( WP_Post $post ): bool {
	return '' !== $post->post_password && ! in_array( $post->ID, WP_Stub::$passwords_given, true );
}

function setup_postdata( WP_Post $post ): bool {
	return true;
}

function wp_reset_postdata(): void {}

function get_locale(): string {
	return WP_Stub::$locale;
}

/**
 * Polylang's function. Without Polylang it would not exist: here it answers
 * an empty string for a post without a language, which the plugin treats the
 * same way.
 */
function pll_get_post_language( int $post_id, string $field = 'slug' ): string|false {
	return WP_Stub::$post_locales[ $post_id ] ?? false;
}

function wp_strip_all_tags( string $text ): string {
	$text = preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', $text );
	return trim( strip_tags( $text ) );
}

function wp_json_encode( mixed $value, int $flags = 0 ): string|false {
	return json_encode( $value, $flags );
}

function rest_ensure_response( mixed $response ): mixed {
	return $response;
}

/**
 * Parses block comments the way WordPress does, as far as the plugin needs:
 * block name, attributes and inner blocks.
 */
function parse_blocks( string $content ): array {
	$root  = array( 'innerBlocks' => array() );
	$stack = array( &$root );
	preg_match_all( '/<!--\s+(\/)?wp:([a-z0-9\/-]+)\s+(\{.*?\}\s+)?(\/)?-->/s', $content, $found, PREG_SET_ORDER );
	foreach ( $found as $match ) {
		if ( '/' === $match[1] ) {
			array_pop( $stack );
			continue;
		}
		$block  = array(
			'blockName'   => str_contains( $match[2], '/' ) ? $match[2] : 'core/' . $match[2],
			'attrs'       => json_decode( trim( $match[3] ?? '' ) ?: '{}', true ) ?: array(),
			'innerBlocks' => array(),
		);
		$parent = &$stack[ count( $stack ) - 1 ];
		$parent['innerBlocks'][] = $block;
		if ( '/' !== ( $match[4] ?? '' ) ) {
			$stack[] = &$parent['innerBlocks'][ count( $parent['innerBlocks'] ) - 1 ];
		}
		unset( $parent );
	}
	return $root['innerBlocks'];
}

/**
 * Reads header fields from the top of a file, as WordPress does.
 */
function get_file_data( string $file, array $headers ): array {
	$top  = (string) file_get_contents( $file, false, null, 0, 8192 );
	$data = array();
	foreach ( $headers as $key => $header ) {
		$found        = preg_match( '/^[ \t\/*#@]*' . preg_quote( $header, '/' ) . ':(.*)$/mi', $top, $match );
		$data[ $key ] = $found ? trim( $match[1] ) : '';
	}
	return $data;
}

function get_bloginfo( string $show = '' ): string {
	return 'version' === $show ? WP_Stub::$wp_version : '';
}

function get_plugin_data( string $file, bool $markup = true, bool $translate = true ): array {
	return array(
		'Name'        => 'CircleOne Puhuri Text to Speech',
		'Author'      => 'CircleOne',
		'Description' => 'Adds a <Listen> button.',
		'RequiresWP'  => '7.2',
		'RequiresPHP' => '8.4',
	);
}

function get_site_transient( string $key ): mixed {
	return WP_Stub::$transients[ $key ] ?? false;
}

function set_site_transient( string $key, mixed $value, int $expiration = 0 ): bool {
	WP_Stub::$transients[ $key ] = $value;
	return true;
}

function delete_site_transient( string $key ): bool {
	unset( WP_Stub::$transients[ $key ] );
	return true;
}

function wp_remote_get( string $url, array $args = array() ): array|WP_Error {
	WP_Stub::$requests[] = array(
		'url'  => $url,
		'args' => $args,
	);
	return array_shift( WP_Stub::$http ) ?? new WP_Error( 'http_request_failed' );
}

function wp_remote_post( string $url, array $args = array() ): array|WP_Error {
	return wp_remote_get( $url, $args );
}

/**
 * As WordPress: the body of the address in a temporary file, or a WP_Error.
 */
function download_url( string $url, int $timeout = 300 ): string|WP_Error {
	WP_Stub::$downloaded[] = $url;
	if ( 1 !== preg_match( '#^https?://#i', $url ) ) {
		return new WP_Error( 'http_request_failed', 'A valid URL was not provided.' ); // as wp_safe_remote_get()
	}
	if ( ! isset( WP_Stub::$downloads[ $url ] ) ) {
		return new WP_Error( 'http_404', 'Not Found' );
	}
	$file = (string) tempnam( sys_get_temp_dir(), 'puhuri-download-' );
	file_put_contents( $file, WP_Stub::$downloads[ $url ] );
	WP_Stub::$saved_downloads[] = $file;
	return $file;
}

function wp_delete_file( string $file ): void {
	if ( is_file( $file ) ) {
		unlink( $file );
	}
	WP_Stub::$saved_downloads = array_values( array_diff( WP_Stub::$saved_downloads, array( $file ) ) );
}

function wp_remote_retrieve_response_code( array|WP_Error $response ): int|string {
	return is_array( $response ) ? ( $response['response']['code'] ?? '' ) : '';
}

function wp_remote_retrieve_body( array|WP_Error $response ): string {
	return is_array( $response ) ? ( $response['body'] ?? '' ) : '';
}

require dirname( __DIR__ ) . '/circleone-puhuri.php';
