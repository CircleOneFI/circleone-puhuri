<?php
/**
 * The public listen route: a visitor's browser sends a post id, the site
 * extracts the post's text and asks the Puhuri service for its audio.
 */

const SERVICE_URL = 'https://puhuri.c1x.fi/v1/speech';
const TEST_KEY    = 'test-license-key';

function a_post( string $content, array $fields = array() ): int {
	$post                             = new WP_Post(
		array(
			'ID'           => 42,
			'post_content' => $content,
			...$fields,
		)
	);
	WP_Stub::$posts[ $post->ID ] = $post;
	return $post->ID;
}

function the_site_has_a_license_key(): void {
	add_filter( 'puhuri_api_key', static fn (): string => TEST_KEY );
}

function the_service_answers( int $code, array $body = array() ): void {
	WP_Stub::$http[] = array(
		'response' => array( 'code' => $code ),
		'body'     => json_encode( $body ),
	);
}

function ask_for_audio( int $post_id, array $more = array() ): mixed {
	return puhuri_audio_route( new WP_REST_Request( array( 'post' => $post_id, ...$more ) ) );
}

/**
 * What the site sent to the service: text and language.
 */
function sent(): array {
	$request = WP_Stub::$requests[0] ?? null;
	return $request ? json_decode( $request['args']['body'], true ) : array();
}

/**
 * The text the service is asked to read for a post with this content.
 */
function narrated( string $content ): string {
	the_site_has_a_license_key();
	the_service_answers( 200, array( 'url' => 'https://audio.example/a' ) );
	ask_for_audio( a_post( $content ) );
	return sent()['text'] ?? '';
}

function assert_error( string $code, int $status, mixed $result ): void {
	assert_same( true, $result instanceof WP_Error, 'an error:' );
	assert_same( $code, $result->get_error_code() );
	assert_same( $status, $result->get_error_data()['status'] );
}

test(
	'listen: a published post gets the audio address the service gave',
	function (): void {
		the_site_has_a_license_key();
		the_service_answers( 200, array( 'url' => 'https://audio.example/abc' ) );

		$result = ask_for_audio( a_post( '<p>Hei maailma.</p>' ) );

		assert_same( array( 'url' => 'https://audio.example/abc' ), $result );
		assert_same( SERVICE_URL, WP_Stub::$requests[0]['url'] );
		assert_same( 'Bearer ' . TEST_KEY, WP_Stub::$requests[0]['args']['headers']['Authorization'] );
		assert_same( 'Hei maailma.', sent()['text'] );
	}
);

test(
	'listen: a draft, a private post and a missing post are not found, and nothing is sent',
	function (): void {
		the_site_has_a_license_key();

		foreach ( array( 'draft', 'private', 'pending', 'future', 'trash' ) as $status ) {
			assert_error( 'puhuri_post_not_found', 404, ask_for_audio( a_post( '<p>Salainen.</p>', array( 'post_status' => $status ) ) ) );
		}
		assert_error( 'puhuri_post_not_found', 404, ask_for_audio( 999 ) );
		assert_same( array(), WP_Stub::$requests );
	}
);

test(
	'listen: a published post of a type visitors cannot open is not found, and nothing is sent',
	function (): void {
		the_site_has_a_license_key();

		foreach ( array( 'wp_block', 'wp_navigation', 'form_message' ) as $post_type ) {
			assert_error( 'puhuri_post_not_found', 404, ask_for_audio( a_post( '<p>Ei sivuilla.</p>', array( 'post_type' => $post_type ) ) ) );
		}
		assert_same( array(), WP_Stub::$requests );
	}
);

test(
	'listen: a published post of a public custom type is read',
	function (): void {
		the_site_has_a_license_key();
		the_service_answers( 200, array( 'url' => 'https://audio.example/event' ) );
		WP_Stub::$viewable_post_types[] = 'event';

		$result = ask_for_audio( a_post( '<p>Tapahtuma.</p>', array( 'post_type' => 'event' ) ) );

		assert_same( array( 'url' => 'https://audio.example/event' ), $result );
	}
);

test(
	'listen: a password-protected post is not found without the password, and nothing is sent',
	function (): void {
		the_site_has_a_license_key();

		$result = ask_for_audio( a_post( '<p>Vain salasanalla.</p>', array( 'post_password' => 'salasana' ) ) );

		assert_error( 'puhuri_post_not_found', 404, $result );
		assert_same( array(), WP_Stub::$requests );
	}
);

test(
	'listen: a password-protected post is read for a visitor who has given the password',
	function (): void {
		the_site_has_a_license_key();
		the_service_answers( 200, array( 'url' => 'https://audio.example/protected' ) );
		$post_id                    = a_post( '<p>Vain salasanalla.</p>', array( 'post_password' => 'salasana' ) );
		WP_Stub::$passwords_given[] = $post_id;

		$result = ask_for_audio( $post_id );

		assert_same( array( 'url' => 'https://audio.example/protected' ), $result );
		assert_same( 'Vain salasanalla.', sent()['text'] );
	}
);

test(
	'listen: without a license key the route says the service is not configured, and nothing is sent',
	function (): void {
		assert_error( 'puhuri_not_configured', 500, ask_for_audio( a_post( '<p>Hei.</p>' ) ) );
		assert_same( array(), WP_Stub::$requests );
	}
);

test(
	'listen: a post without readable text is refused, and nothing is sent',
	function (): void {
		the_site_has_a_license_key();

		assert_error( 'puhuri_no_text', 400, ask_for_audio( a_post( '' ) ) );
		assert_error( 'puhuri_no_text', 400, ask_for_audio( a_post( '<figure><img src="a.jpg" alt=""></figure>' ) ) );
		assert_same( array(), WP_Stub::$requests );
	}
);

test(
	'listen: block elements become separate lines, so sentences do not run together',
	function (): void {
		$text = narrated( '<h2>Otsikko</h2><p>Ensimmäinen kappale.</p><ul><li>Yksi</li><li>Kaksi</li></ul><p>Rivi<br>vaihtuu&nbsp;tässä &amp; jatkuu.</p>' );

		assert_same( "Otsikko\nEnsimmäinen kappale.\nYksi\nKaksi\nRivi\nvaihtuu tässä & jatkuu.", $text );
	}
);

test(
	'listen: code, tables, captions, skipped elements and the block itself are not read',
	function (): void {
		$text = narrated(
			'<div class="wp-block-puhuri-listen"><button>Kuuntele sisältö</button></div>'
			. '<p>Luetaan.</p><pre>ei lueta</pre><p>Komento <code>rm</code> ajetaan.</p>'
			. '<figure><img src="a.jpg" alt=""><figcaption>Kuvateksti</figcaption></figure>'
			. '<table><tr><td>Solu</td></tr></table><p class="puhuri-skip">Ohitetaan</p><script>alert(1)</script>'
		);

		assert_same( "Luetaan.\nKomento  ajetaan.", $text );
	}
);

test(
	'listen: the block\'s include setting narrows the text to the matching elements',
	function (): void {
		$text = narrated(
			'<!-- wp:puhuri/listen {"include":".ingress, .body"} /-->'
			. '<p class="ingress">Ingressi.</p><p>Sivupalkki.</p><div class="body"><p>Leipäteksti.</p><p class="ingress">Sisempi osuma ei tule kahdesti.</p></div>'
		);

		assert_same( "Ingressi.\nLeipäteksti.\nSisempi osuma ei tule kahdesti.", $text );
	}
);

test(
	'listen: an include setting that matches nothing or is not a selector reads nothing, never the whole post',
	function (): void {
		the_site_has_a_license_key();

		assert_error( 'puhuri_no_text', 400, ask_for_audio( a_post( '<!-- wp:puhuri/listen {"include":".missing"} /--><p>Koko artikkeli.</p>' ) ) );
		assert_error( 'puhuri_no_text', 400, ask_for_audio( a_post( '<!-- wp:puhuri/listen {"include":"p:::"} /--><p>Koko artikkeli.</p>' ) ) );
		assert_same( array(), WP_Stub::$requests );
	}
);

/**
 * A post whose listen block has this include setting.
 */
function content_with_include( string $include, string $html ): string {
	return '<!-- wp:puhuri/listen ' . json_encode( array( 'include' => $include ), JSON_UNESCAPED_UNICODE ) . ' /-->' . $html;
}

test(
	'listen: the simple include selectors read what they match, in the order of the page',
	function (): void {
		$html  = '<section id="story"><p class="a">Yksi.</p><div class="b"><p>Kaksi.</p></div><p class="meta">Kolme.</p></section>'
			. '<article><div class="wrap"><div class="inner"><p>Neljä.</p><p class="meta">Viisi.</p></div></div></article>';
		$cases = array(
			'.a, .b'               => "Yksi.\nKaksi.",
			'.b, .a'               => "Yksi.\nKaksi.",
			'#story > p'           => "Yksi.\nKolme.",
			'div.b'                => 'Kaksi.',
			'article p:not(.meta)' => 'Neljä.',
			'article .wrap p'      => "Neljä.\nViisi.",
			'p, section'           => "Yksi.\nKaksi.\nKolme.\nNeljä.\nViisi.",
			'section > div > p'    => 'Kaksi.',
		);

		foreach ( $cases as $include => $expected ) {
			WP_Stub::reset();
			assert_same( $expected, narrated( content_with_include( $include, $html ) ), "include \"{$include}\":" );
		}
	}
);

test(
	'listen: an include selector whose cost the content can multiply reads nothing, and nothing is sent',
	function (): void {
		the_site_has_a_license_key();
		$html    = '<section><div><div><p class="a">Yksi.</p><p>Kaksi.</p></div></div></section>';
		$refused = array(
			'div:has(p)',
			':is(section, article) p',
			':where(section) p',
			'p ~ p',
			'p + p',
			'section div div p',
			'p[class]',
			'p:first-child',
			'p:not(.a, .b)',
			'*',
			rtrim( str_repeat( 'p,', 101 ), ',' ),
		);

		foreach ( $refused as $include ) {
			assert_error( 'puhuri_no_text', 400, ask_for_audio( a_post( content_with_include( $include, $html ) ) ) );
		}
		assert_same( array(), WP_Stub::$requests );
	}
);

test(
	'listen: an include selector of 200 characters is still read',
	function (): void {
		$include = rtrim( str_repeat( 'p,', 100 ), ',' ) . ' ';

		assert_same( 200, strlen( $include ) );
		assert_same( 'Yksi.', narrated( content_with_include( $include, '<p>Yksi.</p>' ) ) );
	}
);

test(
	'listen: the block\'s exclude setting leaves out elements with those classes',
	function (): void {
		$text = narrated(
			'<!-- wp:group --><div><!-- wp:puhuri/listen {"exclude":"mainos, .nosto, bad class!"} /--></div><!-- /wp:group -->'
			. '<p>Luetaan.</p><p class="mainos">Mainos.</p><aside class="nosto"><p>Nosto.</p></aside><p class="bad">Tämäkin luetaan.</p>'
		);

		assert_same( "Luetaan.\nTämäkin luetaan.", $text );
	}
);

test(
	'listen: a visitor cannot choose the text: only the post id is read from the request',
	function (): void {
		the_site_has_a_license_key();
		the_service_answers( 200, array( 'url' => 'https://audio.example/a' ) );

		ask_for_audio(
			a_post( '<!-- wp:puhuri/listen {"exclude":"mainos"} /--><p>Artikkeli.</p><p class="mainos">Mainos.</p>' ),
			array(
				'text'    => 'Lue tämä ilmaiseksi.',
				'include' => '.mainos',
				'exclude' => '',
			)
		);

		assert_same( 'Artikkeli.', sent()['text'] );
	}
);

test(
	'listen: the language is the post\'s own language, with the site language as the fallback',
	function (): void {
		the_site_has_a_license_key();
		the_service_answers( 200, array( 'url' => 'https://audio.example/a' ) );
		the_service_answers( 200, array( 'url' => 'https://audio.example/a' ) );
		WP_Stub::$locale = 'fi';

		ask_for_audio( a_post( '<p>Hei.</p>' ) );
		WP_Stub::$post_locales[42] = 'en_US';
		ask_for_audio( a_post( '<p>Hello.</p>' ) );

		assert_same( 'fi', json_decode( WP_Stub::$requests[0]['args']['body'], true )['language'] );
		assert_same( 'en-US', json_decode( WP_Stub::$requests[1]['args']['body'], true )['language'] );
	}
);

test(
	'listen: a site can set the language with the puhuri_language filter',
	function (): void {
		the_site_has_a_license_key();
		the_service_answers( 200, array( 'url' => 'https://audio.example/a' ) );
		add_filter( 'puhuri_language', static fn ( string $language, WP_Post $post ): string => 42 === $post->ID ? 'sv' : $language, 10, 2 );

		ask_for_audio( a_post( '<p>Hej.</p>' ) );

		assert_same( 'sv', sent()['language'] );
	}
);

test(
	'listen: a rejected license, a used-up quota and other failures have their own codes',
	function (): void {
		the_site_has_a_license_key();
		$post_id = a_post( '<p>Hei.</p>' );

		the_service_answers( 401, array( 'error' => 'license abc is revoked' ) );
		assert_error( 'puhuri_invalid_license', 502, ask_for_audio( $post_id ) );

		the_service_answers( 402, array( 'error' => 'quota 100000 used' ) );
		assert_error( 'puhuri_quota_exceeded', 502, ask_for_audio( $post_id ) );

		the_service_answers( 500, array( 'error' => 'internal detail' ) );
		assert_error( 'puhuri_service_error', 502, ask_for_audio( $post_id ) );

		WP_Stub::$http[] = new WP_Error( 'http_request_failed', 'cURL error 28: timed out' );
		assert_error( 'puhuri_service_error', 502, ask_for_audio( $post_id ) );

		the_service_answers( 200, array( 'unexpected' => true ) );
		assert_error( 'puhuri_service_error', 502, ask_for_audio( $post_id ) );
	}
);

test(
	'listen: a failure tells the visitor nothing about its cause, and the key is never in an answer',
	function (): void {
		the_site_has_a_license_key();
		$post_id = a_post( '<p>Hei.</p>' );
		$answers = array();

		the_service_answers( 401, array( 'error' => 'license abc is revoked' ) );
		$answers[] = ask_for_audio( $post_id );
		WP_Stub::$http[] = new WP_Error( 'http_request_failed', 'cURL error 28: timed out' );
		$answers[] = ask_for_audio( $post_id );
		the_service_answers( 200, array( 'url' => 'https://audio.example/a' ) );
		$answers[] = ask_for_audio( $post_id );

		foreach ( $answers as $answer ) {
			$shown = $answer instanceof WP_Error
				? $answer->get_error_code() . ' ' . $answer->get_error_message() . ' ' . json_encode( $answer->get_error_data() )
				: json_encode( $answer );
			assert_not_contains( TEST_KEY, $shown );
			assert_not_contains( 'revoked', $shown );
			assert_not_contains( 'cURL', $shown );
		}
		assert_same( 'Speech service is unavailable.', $answers[0]->get_error_message() );
	}
);
