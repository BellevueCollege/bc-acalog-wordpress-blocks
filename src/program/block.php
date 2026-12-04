<?php 
namespace bawb;
use bawb\acalog_api\API;
require_once WP_PLUGIN_DIR . '/bc-acalog-wordpress-blocks/classes/class-acalog-api.php';

/**
 * Wrapper elements the editor toolbar offers for the program link.
 */
const PROGRAM_ALLOWED_HEADING_TAGS = array( 'h2', 'h3', 'h4', 'h5', 'h6', 'p' );
const PROGRAM_FALLBACK_HEADING_TAG = 'p';

/**
 * Inline formats the editor allows in the link text (bold and italic).
 */
const PROGRAM_ALLOWED_LINK_TEXT_TAGS = array(
	'strong' => array(),
	'em'     => array(),
	'b'      => array(),
	'i'      => array(),
);

function program_callback( $attributes ) {

    // Instantiate the API
    $API = new API( api_base_url: ACALOG_BASE_API_URL, api_key: ACALOG_API_KEY );

    // Get the link to the program
    $link =  $API->get_program_link_by_name( $attributes['selectedProgram'] );

    // Parse the link to include a class for success or exception
    $success = str_contains( $link, 'exception' ) ? 'api-exception' : 'api-success';

    $link = esc_url( $link );

    $heading_tag = get_program_heading_tag( $attributes['headingTag'] );

    // Block attributes are stored as JSON, so post-content filtering does not sanitize them.
    $link_text = wp_kses( (string) $attributes['linkText'], PROGRAM_ALLOWED_LINK_TEXT_TAGS );

    // Return the link
	return "<{$heading_tag} class='bawb-program-link-wrapper'><a class='program-link $success' href='$link'>{$link_text}</a></{$heading_tag}>";
}

/**
 * Return the stored heading tag when it is allowed, otherwise the fallback tag.
 *
 * @param mixed $heading_tag Heading tag attribute stored with the block.
 * @return string Element name that is safe to print.
 */
function get_program_heading_tag( $heading_tag ): string {
	if ( in_array( $heading_tag, PROGRAM_ALLOWED_HEADING_TAGS, true ) ) {
		return $heading_tag;
	}

	return PROGRAM_FALLBACK_HEADING_TAG;
}
