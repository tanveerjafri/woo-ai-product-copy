<?php
/**
 * Settings.
 *
 * @package AI_Product_Copy
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings with defaults.
 *
 * @return array
 */
function wapc_settings() {
	$saved = get_option( 'wapc_settings', array() );
	return wp_parse_args( is_array( $saved ) ? $saved : array(), array(
		'api_key'  => '',
		'model'    => 'claude-opus-5-6',
		'voice'    => '',
		'length'   => 'medium',
		'language' => '',
		'fields'   => array( 'description', 'short', 'alt' ),
		'image'    => 1,
	) );
}

/**
 * The API key: a WAPC_ANTHROPIC_API_KEY constant in wp-config.php wins over the saved setting.
 *
 * @return string
 */
function wapc_api_key() {
	if ( defined( 'WAPC_ANTHROPIC_API_KEY' ) && WAPC_ANTHROPIC_API_KEY ) {
		return (string) WAPC_ANTHROPIC_API_KEY;
	}
	return (string) wapc_settings()['api_key'];
}

/**
 * Models offered in the settings.
 *
 * @return array
 */
function wapc_models() {
	return apply_filters( 'wapc_models', array(
		'claude-opus-5-6'   => 'Claude Opus 5.6 (best writing)',
		'claude-sonnet-5-6' => 'Claude Sonnet 5.6 (balanced)',
		'claude-haiku-5-5'  => 'Claude Haiku 5.5 (lowest cost, large catalogs)',
	) );
}

/**
 * Which fields can be written.
 *
 * @return array
 */
function wapc_field_labels() {
	return array(
		'description' => __( 'Description', 'ai-product-copy' ),
		'short'       => __( 'Short description', 'ai-product-copy' ),
		'alt'         => __( 'Main image alt text', 'ai-product-copy' ),
	);
}
