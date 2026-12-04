<?php
/**
 * Stored markup regression tests for the program catalog block.
 *
 * Authors and contributors do not have unfiltered_html, so WordPress runs
 * their post content through wp_filter_post_kses() before it is stored.
 * These tests save a program block the same way, parse it with the block
 * parser, and render it with bawb\program_callback(). They fail while that
 * callback prints headingTag as an element name or prints linkText as HTML.
 *
 * Run:
 *   php tests/program-block-stored-xss.php
 *
 * WordPress core is not pinned by this plugin. The harness uses WordPress
 * 7.1.5 from WORDPRESS_SRC, or downloads that release into /tmp/wordpress-7.1.5.
 */

declare(strict_types=1);

ini_set( 'error_log', sys_get_temp_dir() . '/bawb-program-xss-test.log' );

const WORDPRESS_VERSION = '7.1.5';
const CATALOG_BASE_URL = 'https://catalog.example.test';
const PLACEHOLDER_API_KEY = 'placeholder-api-key';

$failures = 0;
$wordpressSource = locate_wordpress_source();
bootstrap_wordpress( $wordpressSource );
bootstrap_plugin();

$failures += run_test(
	'test_heading_tag_image_handler_is_not_rendered',
	function (): void {
		$html = render_program_block(
			array(
				'headingTag' => 'img src=x onerror=alert(1)',
				'selectedProgram' => '',
				'linkText' => 'Catalog',
			)
		);
		assert_safe_program_markup( $html, 'p' );
	}
);

$failures += run_test(
	'test_heading_tag_event_handler_falls_back_to_paragraph',
	function (): void {
		$html = render_program_block(
			array(
				'headingTag' => 'h2 onclick=alert(1)',
				'selectedProgram' => '',
				'linkText' => 'Catalog',
			)
		);
		assert_safe_program_markup( $html, 'p' );
	}
);

$failures += run_test(
	'test_heading_tag_svg_handler_is_not_rendered',
	function (): void {
		$html = render_program_block(
			array(
				'headingTag' => 'svg onload=alert(1)',
				'selectedProgram' => '',
				'linkText' => 'Catalog',
			)
		);
		assert_safe_program_markup( $html, 'p' );
	}
);

$failures += run_test(
	'test_uppercase_heading_tag_handler_is_not_rendered',
	function (): void {
		$html = render_program_block(
			array(
				'headingTag' => 'IMG src=x onerror=alert(1)',
				'selectedProgram' => '',
				'linkText' => 'Catalog',
			)
		);
		assert_safe_program_markup( $html, 'p' );
	}
);

$failures += run_test(
	'test_link_text_unicode_markup_is_not_rendered',
	function (): void {
		$html = render_stored_comment(
			'<!-- wp:bawb/program {"headingTag":"h2","selectedProgram":"",'
			. '"linkText":"\u003cimg src=x onerror=alert(1)\u003e"} /-->'
		);
		assert_safe_program_markup( $html, 'h2' );
	}
);

$failures += run_test(
	'test_link_text_anchor_breakout_is_not_rendered',
	function (): void {
		$html = render_stored_comment(
			'<!-- wp:bawb/program {"headingTag":"h2","selectedProgram":"",'
			. '"linkText":"\u003c/a\u003e\u003cimg src=x onerror=alert(1)\u003e"} /-->'
		);
		assert_safe_program_markup( $html, 'h2' );
	}
);

foreach ( array( 'h2', 'h3', 'h4', 'h5', 'h6', 'p' ) as $tag ) {
	$failures += run_test(
		'test_allowed_heading_tag_' . $tag . '_is_rendered',
		function () use ( $tag ): void {
			$html = render_program_block(
				array(
					'headingTag' => $tag,
					'selectedProgram' => '',
					'linkText' => 'Catalog',
				)
			);
			assert_safe_program_markup( $html, $tag );
			assert_link_text( $html, 'Catalog' );
		}
	);
}

if ( 0 !== $failures ) {
	fwrite( STDERR, $failures . " test(s) failed.\n" );
	exit( 1 );
}

fwrite( STDOUT, "All tests passed.\n" );
exit( 0 );

/**
 * Download or reuse the WordPress release this harness executes.
 */
function locate_wordpress_source(): string {
	$fromEnvironment = getenv( 'WORDPRESS_SRC' );
	if ( is_string( $fromEnvironment ) && is_file( $fromEnvironment . '/wp-includes/version.php' ) ) {
		return $fromEnvironment;
	}

	$destination = '/tmp/wordpress-' . WORDPRESS_VERSION;
	if ( ! is_file( $destination . '/wp-includes/version.php' ) ) {
		$archive = $destination . '.zip';
		$url = 'https://downloads.wordpress.org/release/wordpress-' . WORDPRESS_VERSION . '.zip';
		$archiveBytes = file_get_contents( $url );
		if ( false === $archiveBytes ) {
			fwrite( STDERR, "Could not download WordPress " . WORDPRESS_VERSION . ".\n" );
			exit( 2 );
		}
		file_put_contents( $archive, $archiveBytes );
		$zip = new ZipArchive();
		if ( true !== $zip->open( $archive ) ) {
			fwrite( STDERR, "Could not open the WordPress archive.\n" );
			exit( 2 );
		}
		$zip->extractTo( '/tmp' );
		$zip->close();
		rename( '/tmp/wordpress', $destination );
	}

	$versionFile = file_get_contents( $destination . '/wp-includes/version.php' );
	if ( false === $versionFile || ! str_contains( $versionFile, "\$wp_version = '" . WORDPRESS_VERSION . "'" ) ) {
		fwrite( STDERR, "WordPress source at $destination is not " . WORDPRESS_VERSION . ".\n" );
		exit( 2 );
	}

	return $destination;
}

/**
 * Load the WordPress functions that save and parse post content.
 *
 * The named functions are read from the WordPress tree and evaluated so the
 * test runs that source. plugin.php, kses.php, and the block parser are
 * loaded as files because the save path calls into them.
 */
function bootstrap_wordpress( string $wordpressSource ): void {
	if ( ! defined( 'ABSPATH' ) ) {
		define( 'ABSPATH', $wordpressSource . '/' );
	}
	if ( ! defined( 'WPINC' ) ) {
		define( 'WPINC', 'wp-includes' );
	}

	require ABSPATH . WPINC . '/plugin.php';
	require ABSPATH . WPINC . '/class-wp-token-map.php';
	$htmlApiFiles = array(
		'html-api/html5-named-character-references.php',
		'html-api/class-wp-html-attribute-token.php',
		'html-api/class-wp-html-span.php',
		'html-api/class-wp-html-doctype-info.php',
		'html-api/class-wp-html-text-replacement.php',
		'html-api/class-wp-html-decoder.php',
		'html-api/class-wp-html-tag-processor.php',
	);
	foreach ( $htmlApiFiles as $htmlApiFile ) {
		require ABSPATH . WPINC . '/' . $htmlApiFile;
	}
	require ABSPATH . WPINC . '/kses.php';
	require ABSPATH . WPINC . '/class-wp-block-parser.php';

	load_wordpress_function( ABSPATH . WPINC . '/functions.php', 'wp_allowed_protocols' );
	load_wordpress_function( ABSPATH . WPINC . '/formatting.php', 'map_deep' );
	load_wordpress_function( ABSPATH . WPINC . '/formatting.php', 'stripslashes_from_strings_only' );
	load_wordpress_function( ABSPATH . WPINC . '/formatting.php', 'stripslashes_deep' );
	load_wordpress_function( ABSPATH . WPINC . '/formatting.php', 'wp_slash' );
	load_wordpress_function( ABSPATH . WPINC . '/formatting.php', 'wp_unslash' );
	load_wordpress_function( ABSPATH . WPINC . '/blocks.php', 'parse_blocks' );
}

/**
 * True when a token has the requested id.
 */
function token_is( mixed $token, int $tokenId ): bool {
	return is_array( $token ) && $tokenId === $token[0];
}

/**
 * Skip whitespace tokens and return the next index.
 *
 * @param array<int, array{0:int,1:string,2:int}|string> $tokens
 */
function next_non_whitespace_token( array $tokens, int $index ): int {
	$tokenCount = count( $tokens );
	while ( $index < $tokenCount && token_is( $tokens[ $index ], T_WHITESPACE ) ) {
		$index++;
	}
	return $index;
}

/**
 * Evaluate one named function from a WordPress source file.
 */
function load_wordpress_function( string $path, string $functionName ): void {
	if ( function_exists( $functionName ) ) {
		return;
	}

	$tokens = token_get_all( (string) file_get_contents( $path ) );
	$tokenCount = count( $tokens );
	for ( $index = 0; $index < $tokenCount; $index++ ) {
		if ( ! is_array( $tokens[ $index ] ) || T_FUNCTION !== $tokens[ $index ][0] ) {
			continue;
		}
		$nameIndex = next_non_whitespace_token( $tokens, $index + 1 );
		if ( ! token_is( $tokens[ $nameIndex ] ?? null, T_STRING ) ) {
			continue;
		}
		if ( $functionName !== $tokens[ $nameIndex ][1] ) {
			continue;
		}

		$source = extract_function_source( $tokens, $index );
		eval( $source );
		return;
	}

	throw new RuntimeException( "Could not load $functionName from $path" );
}

/**
 * Return the source of a function starting at its function token.
 *
 * @param array<int, array{0:int,1:string,2:int}|string> $tokens
 */
function extract_function_source( array $tokens, int $functionIndex ): string {
	$braceDepth = 0;
	$started = false;
	$source = '';
	$tokenCount = count( $tokens );
	for ( $index = $functionIndex; $index < $tokenCount; $index++ ) {
		$text = is_array( $tokens[ $index ] ) ? $tokens[ $index ][1] : $tokens[ $index ];
		$source .= $text;
		if ( '{' === $text ) {
			$braceDepth++;
			$started = true;
		} elseif ( '}' === $text ) {
			$braceDepth--;
			if ( $started && 0 === $braceDepth ) {
				return $source;
			}
		}
	}

	throw new RuntimeException( 'Could not find the end of a WordPress function.' );
}

/**
 * Load the program block and the WordPress functions its catalog lookup calls.
 *
 * The lookup is given an empty cached program list, which is the path used
 * when the block has no matching program. That returns the catalog exception
 * URL without contacting the catalog. headingTag and linkText are not passed
 * through sanitize_title(); it is only the program-name lookup key.
 */
function bootstrap_plugin(): void {
	if ( ! defined( 'HOUR_IN_SECONDS' ) ) {
		define( 'HOUR_IN_SECONDS', 3600 );
	}
	if ( ! defined( 'ACALOG_BASE_URL' ) ) {
		define( 'ACALOG_BASE_URL', CATALOG_BASE_URL );
	}
	if ( ! defined( 'ACALOG_BASE_API_URL' ) ) {
		define( 'ACALOG_BASE_API_URL', 'https://api.example.test' );
	}
	if ( ! defined( 'ACALOG_API_KEY' ) ) {
		define( 'ACALOG_API_KEY', PLACEHOLDER_API_KEY );
	}

	$pluginParent = sys_get_temp_dir() . '/bawb-plugin-parent';
	if ( ! is_dir( $pluginParent ) ) {
		mkdir( $pluginParent );
	}
	$pluginLink = $pluginParent . '/bc-acalog-wordpress-blocks';
	if ( ! file_exists( $pluginLink ) ) {
		symlink( dirname( __DIR__ ), $pluginLink );
	}
	if ( ! defined( 'WP_PLUGIN_DIR' ) ) {
		define( 'WP_PLUGIN_DIR', $pluginParent );
	}

	if ( ! function_exists( 'get_site_transient' ) ) {
		/**
		 * Return the cached catalog id and an empty program list.
		 */
		function get_site_transient( string $transient ) {
			if ( str_contains( $transient, 'active_catalog' ) ) {
				return 1;
			}
			if ( str_contains( $transient, 'all_programs' ) ) {
				return array();
			}
			return false;
		}
	}
	if ( ! function_exists( 'set_site_transient' ) ) {
		/**
		 * The seeded cache must be used. Writing a transient means a lookup missed it.
		 */
		function set_site_transient( string $transient, $value, int $expiration ): bool {
			throw new RuntimeException( 'Catalog lookup tried to refresh transient ' . $transient );
		}
	}
	if ( ! function_exists( 'sanitize_title' ) ) {
		/**
		 * Lookup key only. The render callback does not sanitize headings with this.
		 */
		function sanitize_title( string $title ): string {
			return strtolower( $title );
		}
	}

	require WP_PLUGIN_DIR . '/bc-acalog-wordpress-blocks/src/program/block.php';
}

/**
 * Save attributes the way wp_insert_post() does, then render the block.
 *
 * REST creates posts with wp_insert_post( wp_slash( $prepared ) ). The database
 * copy is wp_unslash() of that value after content_save_pre, and users without
 * unfiltered_html have wp_filter_post_kses() on that hook.
 *
 * @param array<string, string> $attributes
 */
function render_program_block( array $attributes ): string {
	return render_stored_comment( program_block_comment( $attributes ) );
}

/**
 * Save a block comment and render the first parsed block.
 *
 * Link-text cases pass a comment that already contains JSON unicode escapes.
 * json_encode() would escape the backslash, so the parser would not decode
 * those escapes into markup.
 */
function render_stored_comment( string $comment ): string {
	$stored = stored_post_content( $comment );
	$blocks = parse_blocks( $stored );
	if ( ! isset( $blocks[0]['blockName'] ) || 'bawb/program' !== $blocks[0]['blockName'] ) {
		throw new RuntimeException( 'The stored program block did not parse: ' . $stored );
	}

	stream_wrapper_unregister( 'http' );
	stream_wrapper_unregister( 'https' );
	try {
		return bawb\program_callback( $blocks[0]['attrs'] );
	} finally {
		stream_wrapper_restore( 'http' );
		stream_wrapper_restore( 'https' );
	}
}

/**
 * Build the self-closing block comment a dynamic block stores.
 *
 * @param array<string, string> $attributes
 */
function program_block_comment( array $attributes ): string {
	$json = json_encode( $attributes, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	if ( false === $json ) {
		throw new RuntimeException( 'Could not encode block attributes.' );
	}
	return '<!-- wp:bawb/program ' . $json . ' /-->';
}

/**
 * Apply the post-content save filters that run for an author or contributor.
 */
function stored_post_content( string $content ): string {
	return wp_unslash( wp_filter_post_kses( wp_slash( $content ) ) );
}

/**
 * Reject markup that would run in a browser, and require the wrapper element.
 */
function assert_safe_program_markup( string $html, string $expectedWrapper ): void {
	$document = new DOMDocument();
	$previous = libxml_use_internal_errors( true );
	$loaded = $document->loadHTML( '<?xml encoding="utf-8"?>' . $html );
	libxml_clear_errors();
	libxml_use_internal_errors( $previous );
	if ( ! $loaded ) {
		throw new RuntimeException( 'Rendered markup could not be parsed: ' . $html );
	}

	$body = $document->getElementsByTagName( 'body' )->item( 0 );
	$wrapper = first_element_child( $body );
	if ( null === $wrapper ) {
		throw new RuntimeException( 'Rendered markup has no element: ' . $html );
	}
	if ( $expectedWrapper !== strtolower( $wrapper->tagName ) ) {
		throw new RuntimeException(
			'Expected <' . $expectedWrapper . '> but rendered <' . $wrapper->tagName . '>: ' . $html
		);
	}

	$allowedTags = array( 'p', 'h2', 'h3', 'h4', 'h5', 'h6', 'a', 'strong', 'em', 'b', 'i' );
	$elements = $document->getElementsByTagName( '*' );
	foreach ( $elements as $element ) {
		$tagName = strtolower( $element->tagName );
		if ( in_array( $tagName, array( 'html', 'body' ), true ) ) {
			continue;
		}
		if ( ! in_array( $tagName, $allowedTags, true ) ) {
			throw new RuntimeException( 'Rendered a disallowed <' . $tagName . '> element: ' . $html );
		}
		if ( ! $element->hasAttributes() ) {
			continue;
		}
		foreach ( $element->attributes as $attribute ) {
			$name = strtolower( $attribute->name );
			if ( str_starts_with( $name, 'on' ) ) {
				throw new RuntimeException( 'Rendered an event handler ' . $name . ': ' . $html );
			}
		}
	}

	$anchor = $document->getElementsByTagName( 'a' )->item( 0 );
	if ( null === $anchor ) {
		throw new RuntimeException( 'Rendered markup has no catalog link: ' . $html );
	}
	$href = $anchor->getAttribute( 'href' );
	if ( CATALOG_BASE_URL . '#exception' !== $href ) {
		throw new RuntimeException( 'Catalog link href changed: ' . $href );
	}
}

/**
 * Require the visible link text the editor stored.
 */
function assert_link_text( string $html, string $expectedText ): void {
	$document = new DOMDocument();
	$previous = libxml_use_internal_errors( true );
	$document->loadHTML( '<?xml encoding="utf-8"?>' . $html );
	libxml_clear_errors();
	libxml_use_internal_errors( $previous );
	$anchor = $document->getElementsByTagName( 'a' )->item( 0 );
	$text = null === $anchor ? '' : $anchor->textContent;
	if ( $expectedText !== $text ) {
		throw new RuntimeException( 'Expected link text ' . $expectedText . ' but rendered ' . $text );
	}
}

/**
 * Return the first element child, skipping whitespace text nodes.
 */
function first_element_child( ?DOMNode $parent ): ?DOMElement {
	if ( null === $parent ) {
		return null;
	}
	foreach ( $parent->childNodes as $child ) {
		if ( $child instanceof DOMElement ) {
			return $child;
		}
	}
	return null;
}

/**
 * Run one test and return 1 when it fails.
 */
function run_test( string $name, callable $test ): int {
	try {
		$test();
		fwrite( STDOUT, "PASS $name\n" );
		return 0;
	} catch ( Throwable $error ) {
		fwrite( STDOUT, "FAIL $name\n" );
		fwrite( STDOUT, '  ' . $error->getMessage() . "\n" );
		return 1;
	}
}
