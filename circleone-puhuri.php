<?php
/**
 * Plugin Name:       CircleOne Puhuri Text to Speech
 * Plugin URI:        https://github.com/CircleOneFI/circleone-puhuri
 * Description:       Adds a Listen button that reads the post aloud with the Puhuri text-to-speech service. Requires a Puhuri license key.
 * Version:           0.3.0
 * Requires at least: 7.2
 * Requires PHP:      8.4
 * Author:            CircleOne
 * Author URI:        https://circleone.fi/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       circleone-puhuri
 * Domain Path:       /languages
 * Update URI:        https://github.com/CircleOneFI/circleone-puhuri
 *
 * Copyright (C) 2026 CircleOne / Teemu Jönkkäri
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * @package CircleOne\Puhuri
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

// New versions come from the releases of the public GitHub repository.
require_once __DIR__ . '/includes/class-github-updater.php';
( new CircleOne\Puhuri\GitHub_Updater( __FILE__, 'CircleOneFI/circleone-puhuri' ) )->register();

/**
 * Registers the block(s) metadata from the `blocks-manifest.php` and registers the block type(s)
 * based on the registered block metadata. Behind the scenes, it registers also all assets so they can be enqueued
 * through the block editor in the corresponding context.
 *
 * @see https://make.wordpress.org/core/2025/03/13/more-efficient-block-type-registration-in-6-8/
 * @see https://make.wordpress.org/core/2024/10/17/new-block-type-registration-apis-to-improve-performance-in-wordpress-6-7/
 */
function puhuri_blocks_init() {
	wp_register_block_types_from_metadata_collection( __DIR__ . '/build', __DIR__ . '/build/blocks-manifest.php' );
}
add_action( 'init', 'puhuri_blocks_init' );

/**
 * Registers the languages/ path for PHP strings. Must run before the block
 * registration (init 10): the textdomain registry keeps the first path it
 * sees, and block registration would claim the plugin root.
 */
function puhuri_load_textdomain() {
	load_plugin_textdomain( 'circleone-puhuri', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
}
add_action( 'init', 'puhuri_load_textdomain', 5 );

/**
 * Points the block's JS at the shipped JSON translations. Runs after the
 * block registration so the script handles exist.
 */
function puhuri_script_translations() {
	$languages_path = plugin_dir_path( __FILE__ ) . 'languages';
	foreach ( array( 'editorScript', 'viewScript' ) as $script ) {
		wp_set_script_translations(
			generate_block_asset_handle( 'puhuri/listen', $script ),
			'circleone-puhuri',
			$languages_path
		);
	}
}
add_action( 'init', 'puhuri_script_translations', 20 );

/**
 * Returns the Puhuri license key.
 *
 * Reads the PUHURI_API_KEY constant from wp-config.php. The `puhuri_api_key`
 * filter exists so tests can simulate a missing/different key at runtime.
 *
 * @return string The key, or '' when not configured.
 */
function puhuri_api_key() {
	return (string) apply_filters( 'puhuri_api_key', defined( 'PUHURI_API_KEY' ) ? PUHURI_API_KEY : '' );
}

/**
 * Registers the public route the front-end button calls. It accepts only a
 * post ID, never text or selectors, so visitors cannot use the site's
 * license as a free TTS API.
 */
function puhuri_register_routes() {
	register_rest_route(
		'puhuri/v1',
		'/audio',
		array(
			'methods'             => WP_REST_Server::CREATABLE,
			'permission_callback' => '__return_true',
			'args'                => array(
				'post' => array(
					'type'     => 'integer',
					'required' => true,
				),
			),
			'callback'            => 'puhuri_audio_route',
		)
	);
}
add_action( 'rest_api_init', 'puhuri_register_routes' );

/**
 * Tells the editor whether the license key is configured, so the block can
 * warn staff when it is not (visitors never see the button in that case).
 */
function puhuri_editor_config() {
	wp_add_inline_script(
		generate_block_asset_handle( 'puhuri/listen', 'editorScript' ),
		'window.puhuriApiKeyConfigured = ' . wp_json_encode( '' !== puhuri_api_key() ) . ';',
		'before'
	);
}
add_action( 'enqueue_block_editor_assets', 'puhuri_editor_config' );

/**
 * Returns the attributes of the first Puhuri block stored in the post.
 *
 * The REST route reads include/exclude from here, never from the client
 * request, so visitors cannot influence what text is narrated.
 *
 * @param WP_Post $post The post.
 * @return array Block attributes (empty if the post has no Puhuri block).
 */
function puhuri_listen_block_attrs( WP_Post $post ) {
	$stack = parse_blocks( $post->post_content );
	while ( $stack ) {
		$block = array_shift( $stack );
		if ( 'puhuri/listen' === $block['blockName'] ) {
			return $block['attrs'];
		}
		if ( ! empty( $block['innerBlocks'] ) ) {
			$stack = array_merge( $block['innerBlocks'], $stack ); // depth-first = document order.
		}
	}
	return array();
}

/**
 * Tells whether an include setting is a list of simple selectors.
 *
 * The setting is evaluated on every listen request, and the cost of a
 * selector depends on its form: each descendant or sibling combinator, and
 * each `:has()`, multiplies the matching work by the nesting depth or the
 * number of siblings of the content. So only forms whose cost stays small
 * whatever the content is are accepted:
 *
 * - at most 200 characters, selectors separated by commas
 * - type, class and id selectors, and `:not()` with one class or id
 * - the child combinator `>`, and at most two descendant combinators (spaces)
 *   in one selector
 *
 * Everything else (`:has()`, `:is()`, `:where()`, attribute selectors,
 * pseudo-classes, `~`, `+`, `*`) is refused, and a refused setting reads
 * nothing, like a selector that is not valid.
 *
 * @param string $include The block's include setting.
 * @return bool
 */
function puhuri_is_simple_include( $include ) {
	if ( mb_strlen( $include, 'UTF-8' ) > 200 ) {
		return false;
	}
	foreach ( explode( ',', $include ) as $selector ) {
		$descendant_combinators = 0;
		foreach ( preg_split( '/\s*>\s*/', trim( $selector ) ) as $step ) {
			$compounds               = preg_split( '/\s+/', $step );
			$descendant_combinators += count( $compounds ) - 1;
			foreach ( $compounds as $compound ) {
				if ( '' === $compound || ! preg_match( '/^[\w-]*(?:[.#][\w-]+|:not\([.#][\w-]+\))*$/u', $compound ) ) {
					return false;
				}
			}
		}
		if ( $descendant_combinators > 2 ) {
			return false;
		}
	}
	return true;
}

/**
 * Extracts the narration text from a post's rendered content.
 *
 * Applies the `the_content` filter (so page-builder output is included),
 * parses the result with the HTML5 parser, drops non-prose elements (`pre`,
 * `code`, `figcaption`, `table`, anything with the `puhuri-skip` class, and
 * the Puhuri block's own markup) and returns plain text with block-level
 * elements separated by newlines so sentence boundaries survive.
 *
 * When `$include` is set (comma-separated simple CSS selectors, see
 * puhuri_is_simple_include()), the scope narrows from the whole content to
 * the matching elements.
 * `$exclude` (comma-separated CSS classes) drops elements inside the scope on
 * top of the built-ins.
 *
 * @param WP_Post $post    The published post.
 * @param string  $include Optional include selectors.
 * @param string  $exclude Optional exclude classes.
 * @return string Narration text.
 */
function puhuri_extract_text( WP_Post $post, $include = '', $exclude = '' ) {
	// Page-builder content filters (e.g. Elementor) resolve their document
	// from the global post, which is not set up in a REST request.
	$previous_post = $GLOBALS['post'] ?? null;
	$GLOBALS['post'] = $post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	setup_postdata( $post );
	$html = apply_filters( 'the_content', $post->post_content );
	wp_reset_postdata();
	$GLOBALS['post'] = $previous_post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

	if ( '' === trim( $html ) ) {
		return '';
	}

	// PHP 8.4+ HTML5 parser: native querySelectorAll, no CSS-to-XPath layer.
	$doc  = Dom\HTMLDocument::createFromString( $html, LIBXML_NOERROR, 'UTF-8' );
	$body = $doc->body;

	// Include: narrow the scope to matching elements only. A non-empty include
	// that matches nothing, is not a valid selector or is not a simple one
	// fails CLOSED: empty result, never the whole article.
	if ( '' !== trim( $include ) && $body ) {
		$matches = array();
		if ( puhuri_is_simple_include( $include ) ) {
			try {
				$matches = iterator_to_array( $doc->querySelectorAll( $include ) );
			} catch ( DOMException $e ) {
				$matches = array();
			}
		}

		$scope = $doc->createElement( 'div' );
		// Matches come in document order, so a match is nested in an earlier
		// one exactly when the last kept match contains it. Nested matches are
		// skipped: moving them would duplicate or reorder the text.
		$outer = null;
		foreach ( $matches as $node ) {
			if ( $outer && $outer->contains( $node ) ) {
				continue;
			}
			$outer = $node;
			// Document containers are not moved, and nothing inside them is.
			if ( in_array( strtolower( $node->nodeName ), array( 'body', 'html' ), true ) ) {
				continue;
			}
			$scope->appendChild( $node );
		}
		while ( $body->firstChild ) {
			$body->removeChild( $body->firstChild );
		}
		$body->appendChild( $scope );
	}

	// Exclude: built-in non-prose elements plus the block's exclude classes.
	$exclude_selectors = array( 'pre', 'code', 'figcaption', 'table', '.puhuri-skip', '.wp-block-puhuri-listen' );
	foreach ( explode( ',', $exclude ) as $exclude_class ) {
		$exclude_class = ltrim( trim( $exclude_class ), '.' );
		if ( preg_match( '/^[\w-]+$/u', $exclude_class ) ) {
			$exclude_selectors[] = '.' . $exclude_class;
		}
	}
	foreach ( iterator_to_array( $doc->querySelectorAll( implode( ', ', $exclude_selectors ) ) ) as $node ) {
		$node->remove();
	}

	$html = $doc->saveHtml( $body );

	// Newline at each block-level boundary keeps sentence boundaries apart.
	$html = preg_replace( '#</?(p|div|h[1-6]|li|ul|ol|blockquote|figure|section|article|header|footer|aside|dt|dd)(\s[^>]*)?>|<br[^>]*>#i', "\n", $html );

	$text  = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	$text  = str_replace( "\xC2\xA0", ' ', $text ); // non-breaking spaces read as words otherwise.
	$lines = array_filter( array_map( 'trim', explode( "\n", $text ) ), 'strlen' );

	return implode( "\n", $lines );
}

/**
 * Language of the post's text, as a BCP 47 tag (e.g. "fi", "en-US").
 *
 * The narrated text is extracted server-side from the stored post, so the
 * language comes from the server too: with Polylang/WPML each translation is
 * its own post and the plugin knows its language; otherwise the site locale.
 * Browser-side page translators never change the extracted text, so the
 * page's <html lang> is deliberately not used.
 *
 * @param WP_Post $post The post.
 * @return string Language tag.
 */
function puhuri_post_language( WP_Post $post ) {
	$language = '';
	if ( function_exists( 'pll_get_post_language' ) ) {
		$language = (string) pll_get_post_language( $post->ID, 'locale' );
	}
	if ( '' === $language ) {
		$wpml     = apply_filters( 'wpml_post_language_details', null, $post->ID );
		$language = is_array( $wpml ) ? (string) ( $wpml['locale'] ?? '' ) : '';
	}
	if ( '' === $language ) {
		$language = get_locale();
	}
	return apply_filters( 'puhuri_language', str_replace( '_', '-', $language ), $post );
}

/**
 * Extracts the post text server-side, exchanges it for an audio URL at the
 * Puhuri service, and returns the URL as the service gave it.
 *
 * @param WP_REST_Request $request Request with a `post` ID.
 * @return WP_REST_Response|WP_Error
 */
function puhuri_audio_route( WP_REST_Request $request ) {
	$post = get_post( $request['post'] );
	// Only what this visitor can open on the site is read: a published post of
	// a viewable type (not patterns, menus and other hidden types), and a
	// password-protected post only once the visitor has given its password.
	// The button's request carries the cookie that giving the password sets.
	$readable = $post
		&& 'publish' === $post->post_status
		&& is_post_type_viewable( $post->post_type )
		&& ! post_password_required( $post );
	if ( ! $readable ) {
		return new WP_Error(
			'puhuri_post_not_found',
			__( 'Post not found.', 'circleone-puhuri' ),
			array( 'status' => 404 )
		);
	}

	$api_key = puhuri_api_key();
	if ( '' === $api_key ) {
		return new WP_Error(
			'puhuri_not_configured',
			__( 'PUHURI_API_KEY is not configured.', 'circleone-puhuri' ),
			array( 'status' => 500 )
		);
	}

	$attrs = puhuri_listen_block_attrs( $post );
	$text  = puhuri_extract_text( $post, $attrs['include'] ?? '', $attrs['exclude'] ?? '' );

	if ( '' === $text ) {
		return new WP_Error(
			'puhuri_no_text',
			__( 'The post has no content to narrate.', 'circleone-puhuri' ),
			array( 'status' => 400 )
		);
	}

	$response = wp_remote_post(
		'https://puhuri.c1x.fi/v1/speech',
		array(
			'headers' => array(
				'Authorization' => 'Bearer ' . $api_key,
				'Content-Type'  => 'application/json',
			),
			'body'    => wp_json_encode(
				array(
					'text'     => $text,
					'language' => puhuri_post_language( $post ),
				)
			),
			'timeout' => 30,
		)
	);

	$status = wp_remote_retrieve_response_code( $response );
	if ( is_wp_error( $response ) || 200 !== $status ) {
		// Distinct codes for diagnostics; one friendly message for visitors.
		$codes = array(
			401 => 'puhuri_invalid_license',
			402 => 'puhuri_quota_exceeded',
		);
		return new WP_Error(
			$codes[ $status ] ?? 'puhuri_service_error',
			__( 'Speech service is unavailable.', 'circleone-puhuri' ),
			array( 'status' => 502 )
		);
	}

	$body = json_decode( wp_remote_retrieve_body( $response ), true );
	if ( empty( $body['url'] ) ) {
		return new WP_Error(
			'puhuri_service_error',
			__( 'Speech service is unavailable.', 'circleone-puhuri' ),
			array( 'status' => 502 )
		);
	}

	return rest_ensure_response( array( 'url' => $body['url'] ) );
}
