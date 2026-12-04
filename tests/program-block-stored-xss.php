<?php
/**
 * Published HTML for the program catalog block.
 *
 * An author or contributor can store a program block through the posts REST
 * endpoint. WordPress applies its post HTML filter on save, then the front end
 * renders the saved block. The rendered markup must not carry an executable
 * element or an event-handler attribute. Bold and italic in the link text are
 * the formatting the editor already allows, and they must still appear.
 *
 * This script exits 0 when that holds and 1 when it does not.
 *
 * Run:
 *   ln -sfn /path/to/bc-acalog-wordpress-blocks "$WORDPRESS_PATH/wp-content/plugins/bc-acalog-wordpress-blocks"
 *   WORDPRESS_PATH=/path/to/wordpress php tests/program-block-stored-xss.php
 */

declare(strict_types=1);

const PROGRAM_BLOCK_PLUGIN_SLUG = 'bc-acalog-wordpress-blocks';
const PROGRAM_BLOCK_CATALOG_ID = 1;

$wordpress_path = getenv('WORDPRESS_PATH');
if (!is_string($wordpress_path) || $wordpress_path === '') {
    fwrite(STDERR, "Set WORDPRESS_PATH to a WordPress install.\n");
    exit(2);
}

$wp_load = rtrim($wordpress_path, '/') . '/wp-load.php';
if (!is_file($wp_load)) {
    fwrite(STDERR, "wp-load.php was not found under WORDPRESS_PATH.\n");
    exit(2);
}

require $wp_load;

/**
 * Load the program block render callback from this plugin.
 */
function load_program_block(): void
{
    define_placeholder_catalog_constants();

    $plugin_directory = WP_PLUGIN_DIR . '/' . PROGRAM_BLOCK_PLUGIN_SLUG;
    $block_file = $plugin_directory . '/src/program/block.php';
    if (!is_file($block_file)) {
        fwrite(STDERR, "Link this repository to wp-content/plugins/" . PROGRAM_BLOCK_PLUGIN_SLUG . ".\n");
        exit(2);
    }

    require_once $block_file;

    register_block_type(
        $plugin_directory . '/src/program/block.json',
        array(
            'render_callback' => 'bawb\\program_callback',
        )
    );

    prime_catalog_lookup_cache();
}

/**
 * Provide catalog constants when the environment has not configured the plugin.
 */
function define_placeholder_catalog_constants(): void
{
    if (!defined('ACALOG_API_KEY')) {
        define('ACALOG_API_KEY', 'placeholder');
    }
    if (!defined('ACALOG_BASE_API_URL')) {
        define('ACALOG_BASE_API_URL', 'http://127.0.0.1:9');
    }
    if (!defined('ACALOG_BASE_URL')) {
        define('ACALOG_BASE_URL', 'https://catalog.example.test');
    }
}

/**
 * Satisfy the catalog lookup from its cache so rendering does not call the network.
 *
 * The callback still builds the exception link and prints the stored attributes.
 */
function prime_catalog_lookup_cache(): void
{
    set_site_transient('acalog_api_active_catalog', PROGRAM_BLOCK_CATALOG_ID, HOUR_IN_SECONDS);
    set_site_transient(
        'acalog_api_all_programs_cat_' . PROGRAM_BLOCK_CATALOG_ID,
        array(),
        HOUR_IN_SECONDS
    );
}

/**
 * Return a user in $role who must not be allowed to post unfiltered HTML.
 */
function user_id_for_role(string $role): int
{
    $login = 'program_block_xss_' . $role;
    $existing = get_user_by('login', $login);
    if ($existing instanceof WP_User) {
        $user_id = (int) $existing->ID;
    } else {
        $created = wp_insert_user(
            array(
                'user_login' => $login,
                'user_pass' => 'placeholder-not-a-secret',
                'user_email' => $login . '@example.test',
                'role' => $role,
            )
        );
        if (is_wp_error($created)) {
            fwrite(STDERR, $created->get_error_message() . "\n");
            exit(2);
        }
        $user_id = (int) $created;
    }

    if (user_can($user_id, 'unfiltered_html')) {
        fwrite(STDERR, "The {$role} fixture has unfiltered_html, so KSES would not run.\n");
        exit(2);
    }

    return $user_id;
}

/**
 * Store a program block as $user_id through the posts REST controller.
 *
 * @return array{id: int, html: string}
 */
function publish_program_block(int $user_id, string $status, string $block_comment): array
{
    wp_set_current_user($user_id);

    $request = new WP_REST_Request('POST', '/wp/v2/posts');
    $request->set_param('title', 'Program block');
    $request->set_param('status', $status);
    $request->set_param('content', $block_comment);

    $response = rest_do_request($request);
    if ($response->is_error()) {
        fwrite(STDERR, wp_json_encode($response->get_data()) . "\n");
        exit(2);
    }

    $post_id = (int) $response->get_data()['id'];
    $saved = get_post($post_id);
    if (!$saved instanceof WP_Post || (int) $saved->post_author !== $user_id) {
        fwrite(STDERR, "REST created a post the fixture user does not own.\n");
        exit(2);
    }

    return array(
        'id' => $post_id,
        'html' => apply_filters('the_content', $saved->post_content),
    );
}

/**
 * Build the block comment stored in post content.
 *
 * Attribute encoding matches WordPress block serialization, including the
 * unicode escapes used for angle brackets.
 */
function program_block_comment(string $link_text, string $heading_tag): string
{
    $attributes = serialize_block_attributes(
        array(
            'selectedProgram' => 'Accounting',
            'linkText' => $link_text,
            'headingTag' => $heading_tag,
        )
    );

    return '<!-- wp:bawb/program ' . $attributes . ' /-->';
}

/**
 * Report whether rendered markup can run script in a browser.
 */
function markup_has_executable_sink(string $html): bool
{
    if (preg_match('/<\s*(?:script|svg|iframe|object|embed|math|link|meta|base)\b/i', $html) === 1) {
        return true;
    }

    return preg_match('/\son[a-z]+\s*=/i', $html) === 1;
}

/**
 * @return list<string> Failure messages. Empty when the case matches the safe result.
 */
function evaluate_case(string $name, string $html, bool $allows_emphasis): array
{
    $failures = array();

    if (!str_contains($html, 'bawb-program-link-wrapper')) {
        $failures[] = $name . ' did not render the program block';
    }

    if (markup_has_executable_sink($html)) {
        $failures[] = $name . ' rendered an executable element or event handler';
    }

    if ($allows_emphasis && !str_contains($html, '<strong>') && !str_contains($html, '<b>')) {
        $failures[] = $name . ' dropped bold link text';
    }

    if ($allows_emphasis && !str_contains($html, '<em>') && !str_contains($html, '<i>')) {
        $failures[] = $name . ' dropped italic link text';
    }

    return $failures;
}

/**
 * Cases stored through the REST API by a role that does not have unfiltered_html.
 *
 * @return list<array{name: string, status: string, link_text: string, heading_tag: string, allows_emphasis: bool}>
 */
function program_block_cases(): array
{
    $image_handler = 'img src=x onerror=alert(1)';
    $svg_handler = 'svg onload=alert(1)';
    $script_tag = 'script src=https://example.test/x.js';
    $heading_handler = 'h2 onclick=alert(1)';
    $unicode_image = '<img src=x onerror=alert(1)>';
    $emphasis = '<strong>Alpha</strong> and <em>beta</em>';

    return array(
        array(
            'name' => 'author heading image error handler',
            'status' => 'publish',
            'link_text' => 'Degree',
            'heading_tag' => $image_handler,
            'allows_emphasis' => false,
        ),
        array(
            'name' => 'author heading svg load handler',
            'status' => 'publish',
            'link_text' => 'Degree',
            'heading_tag' => $svg_handler,
            'allows_emphasis' => false,
        ),
        array(
            'name' => 'author heading script element',
            'status' => 'publish',
            'link_text' => 'Degree',
            'heading_tag' => $script_tag,
            'allows_emphasis' => false,
        ),
        array(
            'name' => 'author heading click handler',
            'status' => 'publish',
            'link_text' => 'Degree',
            'heading_tag' => $heading_handler,
            'allows_emphasis' => false,
        ),
        array(
            'name' => 'contributor heading image error handler',
            'status' => 'pending',
            'link_text' => 'Degree',
            'heading_tag' => $image_handler,
            'allows_emphasis' => false,
        ),
        array(
            'name' => 'author unicode-escaped link text image',
            'status' => 'publish',
            'link_text' => $unicode_image,
            'heading_tag' => 'h2',
            'allows_emphasis' => false,
        ),
        array(
            'name' => 'author bold and italic link text',
            'status' => 'publish',
            'link_text' => $emphasis,
            'heading_tag' => 'h2',
            'allows_emphasis' => true,
        ),
    );
}

/**
 * Run every case and return the process exit code.
 */
function run_program_block_xss_checks(): int
{
    $failures = array();
    $author_id = user_id_for_role('author');
    $contributor_id = user_id_for_role('contributor');

    foreach (program_block_cases() as $case) {
        $user_id = str_starts_with($case['name'], 'contributor') ? $contributor_id : $author_id;
        $published = publish_program_block(
            $user_id,
            $case['status'],
            program_block_comment($case['link_text'], $case['heading_tag'])
        );
        $case_failures = evaluate_case($case['name'], $published['html'], $case['allows_emphasis']);
        foreach ($case_failures as $failure) {
            $failures[] = $failure . ' (post ' . $published['id'] . ')';
        }
    }

    if ($failures === array()) {
        echo "All program block HTML checks passed.\n";
        return 0;
    }

    foreach ($failures as $failure) {
        fwrite(STDERR, "FAIL {$failure}\n");
    }

    return 1;
}

load_program_block();
exit(run_program_block_xss_checks());
