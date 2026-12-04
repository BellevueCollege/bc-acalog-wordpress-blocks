<?php 
namespace bawb;
use bawb\acalog_api\API;
require_once WP_PLUGIN_DIR . '/bc-acalog-wordpress-blocks/classes/class-acalog-api.php';

const PROGRAM_ALLOWED_HEADING_TAGS = array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p' );
const PROGRAM_DEFAULT_HEADING_TAG = 'h2';

// Match the bold and italic formats the editor allows in link text.
const PROGRAM_ALLOWED_LINK_TEXT_HTML = array(
    'strong' => array(),
    'b'      => array(),
    'em'     => array(),
    'i'      => array(),
);

/**
 * Render the program catalog link.
 *
 * Block attributes come from post content, so they are sanitized here rather than trusted from the editor.
 *
 * @param array $attributes Block attributes.
 * @return string Link markup.
 */
function program_callback( $attributes ) {

    // Instantiate the API
    $API = new API( api_base_url: ACALOG_BASE_API_URL, api_key: ACALOG_API_KEY );

    // Get the link to the program
    $link =  $API->get_program_link_by_name( $attributes['selectedProgram'] );

    // Parse the link to include a class for success or exception
    $success = str_contains( $link, 'exception' ) ? 'api-exception' : 'api-success';

    // Get link text
    $link_text = wp_kses( $attributes['linkText'], PROGRAM_ALLOWED_LINK_TEXT_HTML );

    $heading_tag = in_array( $attributes['headingTag'], PROGRAM_ALLOWED_HEADING_TAGS, true )
        ? $attributes['headingTag']
        : PROGRAM_DEFAULT_HEADING_TAG;

    $link = esc_url( $link );

    // Return the link
	return "<{$heading_tag} class='bawb-program-link-wrapper'><a class='program-link $success' href='$link'>{$link_text}</a></{$heading_tag}>";
}
