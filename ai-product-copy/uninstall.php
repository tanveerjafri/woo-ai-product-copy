<?php
/**
 * Remove settings and any suggestions that were never approved. Approved text stays on the products.
 *
 * @package AI_Product_Copy
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
delete_option( 'wapc_settings' );
delete_post_meta_by_key( '_wapc_suggestion' );
delete_post_meta_by_key( '_wapc_previous' );
