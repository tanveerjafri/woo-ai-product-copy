<?php
/**
 * Plugin Name:          AI Product Copy for WooCommerce
 * Plugin URI:           https://github.com/tanveerjafri/woo-ai-product-copy
 * Description:          Claude writes product descriptions, short descriptions and image alt text from your product data and photo. Nothing goes live until you review and approve it, and every change can be undone.
 * Version:              1.0.0
 * Requires at least:    6.4
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * WC requires at least: 8.0
 * WC tested up to:      9.9
 * Author:               Tanveer Jafri
 * Author URI:           https://tanveerjafri.com
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          ai-product-copy
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WAPC_VERSION', '1.0.0' );
define( 'WAPC_DIR', plugin_dir_path( __FILE__ ) );
define( 'WAPC_URL', plugin_dir_url( __FILE__ ) );

add_action( 'before_woocommerce_init', function () {
	if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
		// The plugin only touches products, never orders or checkout.
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
	}
} );

require_once WAPC_DIR . 'includes/settings.php';
require_once WAPC_DIR . 'includes/claude.php';
require_once WAPC_DIR . 'includes/writer.php';
require_once WAPC_DIR . 'includes/admin.php';

add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), function ( $links ) {
	array_unshift( $links, '<a href="' . esc_url( admin_url( 'edit.php?post_type=product&page=ai-product-copy' ) ) . '">' . esc_html__( 'Open', 'ai-product-copy' ) . '</a>' );
	return $links;
} );
