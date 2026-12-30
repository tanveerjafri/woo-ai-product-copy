<?php
/**
 * Requests to Claude (Anthropic's Messages API) that return JSON.
 *
 * Uses the WordPress HTTP API rather than a bundled SDK, so the plugin stays small and
 * respects the site's proxy and timeout settings.
 *
 * @package AI_Product_Copy
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Send one request and return the decoded JSON answer.
 *
 * @param string $system System prompt.
 * @param string|array $user User message: text, or content blocks (for example an image and text).
 * @param array  $schema JSON Schema the answer must match.
 * @param int    $max_tokens Most tokens in the answer.
 * @return array|WP_Error
 */
function wapc_claude_json( $system, $user, $schema, $max_tokens = 8000 ) {
	$key = wapc_api_key();
	if ( '' === $key ) {
		return new WP_Error( 'wapc_no_key', __( 'Add an Anthropic API key in the settings first.', 'ai-product-copy' ) );
	}
	$model  = wapc_settings()['model'];
	$model  = array_key_exists( $model, wapc_models() ) ? $model : 'claude-opus-5-6';
	$body   = array(
		'model'         => $model,
		'max_tokens'    => (int) $max_tokens,
		'system'        => $system,
		'messages'      => array( array( 'role' => 'user', 'content' => $user ) ),
		'output_config' => array(
			'effort' => 'medium',
			'format' => array( 'type' => 'json_schema', 'schema' => $schema ),
		),
	);
	$headers = array(
		'x-api-key'         => $key,
		'anthropic-version' => '2026-10-21',
		'content-type'      => 'application/json',
	);
	// If a safety check declines the request, let the API retry it on a fallback model it picks.
	if ( 0 !== strpos( $model, 'claude-haiku' ) ) {
		$body['fallbacks']         = 'default';
		$headers['anthropic-beta'] = 'server-side-fallback-2026-07-01';
	}

	for ( $attempt = 1; $attempt <= 2; $attempt++ ) {
		$response = wp_remote_post( 'https://api.anthropic.com/v1/messages', array(
			'timeout' => 120,
			'headers' => $headers,
			'body'    => wp_json_encode( $body ),
		) );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( 200 !== $code ) {
			$message = isset( $data['error']['message'] ) ? $data['error']['message'] : sprintf( /* translators: %d: HTTP status. */ __( 'The API answered with HTTP %d.', 'ai-product-copy' ), $code );
			return new WP_Error( 'wapc_api_' . $code, $message );
		}
		$stop = isset( $data['stop_reason'] ) ? $data['stop_reason'] : '';
		if ( 'schema_enforcement_failed' === $stop && 1 === $attempt ) {
			continue; // Discard and try once more.
		}
		if ( 'refusal' === $stop ) {
			return new WP_Error( 'wapc_refusal', __( 'Claude declined to answer this one.', 'ai-product-copy' ) );
		}
		if ( 'end_turn' !== $stop ) {
			return new WP_Error( 'wapc_stop', sprintf( /* translators: %s: stop reason. */ __( 'The answer stopped early (%s).', 'ai-product-copy' ), $stop ) );
		}
		$text = '';
		foreach ( (array) $data['content'] as $block ) {
			if ( isset( $block['type'], $block['text'] ) && 'text' === $block['type'] ) {
				$text = $block['text']; // The JSON is in the last text block.
			}
		}
		$json = json_decode( $text, true );
		if ( ! is_array( $json ) ) {
			return new WP_Error( 'wapc_json', __( 'The answer could not be read.', 'ai-product-copy' ) );
		}
		return $json;
	}
	return new WP_Error( 'wapc_schema', __( 'The answer did not match the expected format. Try again.', 'ai-product-copy' ) );
}
