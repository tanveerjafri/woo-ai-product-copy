<?php
/**
 * Products > AI Product Copy: pick products, write suggestions, review, approve, undo.
 *
 * @package AI_Product_Copy
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Capability needed to use the screen.
 *
 * @return string
 */
function wapc_cap() {
	return (string) apply_filters( 'wapc_capability', 'edit_products' );
}

add_action( 'admin_menu', function () {
	add_submenu_page( 'edit.php?post_type=product', __( 'AI Product Copy', 'ai-product-copy' ), __( 'AI Product Copy', 'ai-product-copy' ), wapc_cap(), 'ai-product-copy', 'wapc_render_page' );
} );

add_action( 'admin_enqueue_scripts', function ( $hook ) {
	if ( 'product_page_ai-product-copy' !== $hook ) {
		return;
	}
	wp_enqueue_style( 'wapc-admin', WAPC_URL . 'assets/admin.css', array(), WAPC_VERSION );
	wp_enqueue_script( 'wapc-admin', WAPC_URL . 'assets/admin.js', array(), WAPC_VERSION, true );
	wp_localize_script( 'wapc-admin', 'wapcData', array(
		'ajax'  => admin_url( 'admin-ajax.php' ),
		'nonce' => wp_create_nonce( 'wapc' ),
		'text'  => array(
			'writing'  => __( 'Writing…', 'ai-product-copy' ),
			'done'     => __( 'Suggestion ready', 'ai-product-copy' ),
			'failed'   => __( 'Failed', 'ai-product-copy' ),
			'progress' => __( 'Writing %1$d of %2$d…', 'ai-product-copy' ),
			'finished' => __( 'Done. Reload to review the suggestions.', 'ai-product-copy' ),
			'none'     => __( 'Select at least one product.', 'ai-product-copy' ),
			'approved' => __( 'Approved and saved.', 'ai-product-copy' ),
			'undone'   => __( 'The old text is back.', 'ai-product-copy' ),
		),
	) );
} );

/**
 * Product IDs for a filter, newest first, and the total.
 *
 * @param string $filter all|no_desc|no_short|no_alt|ready.
 * @param int    $page   Page number.
 * @param int    $per    Per page.
 * @return array ids, total.
 */
function wapc_query( $filter, $page, $per = 20 ) {
	global $wpdb;
	$where = "p.post_type = 'product' AND p.post_status IN ('publish','draft','pending','private')";
	$join  = '';
	if ( 'no_desc' === $filter ) {
		$where .= " AND TRIM(p.post_content) = ''";
	} elseif ( 'no_short' === $filter ) {
		$where .= " AND TRIM(p.post_excerpt) = ''";
	} elseif ( 'no_alt' === $filter ) {
		$join   = "INNER JOIN {$wpdb->postmeta} t ON t.post_id = p.ID AND t.meta_key = '_thumbnail_id' LEFT JOIN {$wpdb->postmeta} a ON a.post_id = t.meta_value AND a.meta_key = '_wp_attachment_image_alt'";
		$where .= " AND ( a.meta_value IS NULL OR TRIM(a.meta_value) = '' )";
	} elseif ( 'ready' === $filter ) {
		$join = "INNER JOIN {$wpdb->postmeta} s ON s.post_id = p.ID AND s.meta_key = '_wapc_suggestion'";
	}
	// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixed SQL parts above, values prepared below.
	$total = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p $join WHERE $where" );
	$ids   = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT p.ID FROM {$wpdb->posts} p $join WHERE $where ORDER BY p.post_date DESC LIMIT %d OFFSET %d", $per, max( 0, ( $page - 1 ) * $per ) ) );
	// phpcs:enable
	return array( 'ids' => array_map( 'intval', $ids ), 'total' => $total );
}

// AJAX: write, approve, discard, undo.
add_action( 'wp_ajax_wapc', function () {
	check_ajax_referer( 'wapc', 'nonce' );
	$id = isset( $_POST['product'] ) ? absint( $_POST['product'] ) : 0;
	$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
	if ( ! $id || ! current_user_can( wapc_cap() ) || ! current_user_can( 'edit_post', $id ) || 'product' !== get_post_type( $id ) ) {
		wp_send_json_error( array( 'message' => __( 'You are not allowed to edit this product.', 'ai-product-copy' ) ), 403 );
	}
	if ( 'write' === $do ) {
		$result = wapc_write( $id );
	} elseif ( 'approve' === $do ) {
		$result = wapc_apply( $id, array(
			'description' => isset( $_POST['description'] ) ? wp_unslash( $_POST['description'] ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized with wp_kses_post in wapc_apply().
			'short'       => isset( $_POST['short'] ) ? sanitize_textarea_field( wp_unslash( $_POST['short'] ) ) : '',
			'alt'         => isset( $_POST['alt'] ) ? sanitize_text_field( wp_unslash( $_POST['alt'] ) ) : '',
		) );
	} elseif ( 'discard' === $do ) {
		$result = delete_post_meta( $id, '_wapc_suggestion' );
	} elseif ( 'undo' === $do ) {
		$result = wapc_undo( $id );
	} else {
		$result = new WP_Error( 'wapc_action', __( 'Unknown action.', 'ai-product-copy' ) );
	}
	if ( is_wp_error( $result ) ) {
		wp_send_json_error( array( 'message' => $result->get_error_message() ) );
	}
	wp_send_json_success( is_array( $result ) ? $result : array() );
} );

add_action( 'admin_post_wapc_settings', function () {
	if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'ai-product-copy' ) );
	}
	check_admin_referer( 'wapc_settings' );
	$current = wapc_settings();
	$key     = isset( $_POST['api_key'] ) ? sanitize_text_field( wp_unslash( $_POST['api_key'] ) ) : '';
	$model   = isset( $_POST['model'] ) ? sanitize_text_field( wp_unslash( $_POST['model'] ) ) : '';
	$length  = isset( $_POST['length'] ) ? sanitize_key( wp_unslash( $_POST['length'] ) ) : 'medium';
	$fields  = isset( $_POST['fields'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['fields'] ) ) : array();
	update_option( 'wapc_settings', array(
		'api_key'  => ! empty( $_POST['remove_key'] ) ? '' : ( '' !== $key ? $key : $current['api_key'] ),
		'model'    => array_key_exists( $model, wapc_models() ) ? $model : 'claude-opus-5-6',
		'voice'    => isset( $_POST['voice'] ) ? sanitize_textarea_field( wp_unslash( $_POST['voice'] ) ) : '',
		'length'   => in_array( $length, array( 'short', 'medium', 'long' ), true ) ? $length : 'medium',
		'language' => isset( $_POST['language'] ) ? sanitize_text_field( wp_unslash( $_POST['language'] ) ) : '',
		'fields'   => array_values( array_intersect( $fields, array_keys( wapc_field_labels() ) ) ),
		'image'    => empty( $_POST['image'] ) ? 0 : 1,
	), false );
	wp_safe_redirect( admin_url( 'edit.php?post_type=product&page=ai-product-copy&tab=settings&saved=1' ) );
	exit;
} );

/** Print the page. */
function wapc_render_page() {
	if ( ! current_user_can( wapc_cap() ) ) {
		return;
	}
	$tab  = isset( $_GET['tab'] ) && 'settings' === $_GET['tab'] ? 'settings' : 'products'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$base = admin_url( 'edit.php?post_type=product&page=ai-product-copy' );
	?>
	<div class="wrap wapc-wrap">
		<h1><?php esc_html_e( 'AI Product Copy', 'ai-product-copy' ); ?></h1>
		<nav class="nav-tab-wrapper">
			<a class="nav-tab <?php echo 'products' === $tab ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url( $base ); ?>"><?php esc_html_e( 'Products', 'ai-product-copy' ); ?></a>
			<a class="nav-tab <?php echo 'settings' === $tab ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( 'tab', 'settings', $base ) ); ?>"><?php esc_html_e( 'Settings', 'ai-product-copy' ); ?></a>
		</nav>
		<?php 'settings' === $tab ? wapc_render_settings() : wapc_render_products( $base ); ?>
	</div>
	<?php
}

/**
 * Products tab.
 *
 * @param string $base Page URL.
 */
function wapc_render_products( $base ) {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended
	$filters = array(
		'no_desc'  => __( 'No description', 'ai-product-copy' ),
		'no_short' => __( 'No short description', 'ai-product-copy' ),
		'no_alt'   => __( 'Image without alt text', 'ai-product-copy' ),
		'ready'    => __( 'Suggestions to review', 'ai-product-copy' ),
		'all'      => __( 'All products', 'ai-product-copy' ),
	);
	$filter = isset( $_GET['filter'], $filters[ $_GET['filter'] ] ) ? sanitize_key( $_GET['filter'] ) : 'no_desc';
	$page   = max( 1, isset( $_GET['paged'] ) ? absint( $_GET['paged'] ) : 1 );
	// phpcs:enable
	$result = wapc_query( $filter, $page );
	if ( '' === wapc_api_key() ) {
		echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Add your Anthropic API key on the Settings tab to start writing.', 'ai-product-copy' ) . '</p></div>';
	}
	echo '<ul class="subsubsub">';
	$links = array();
	foreach ( $filters as $key => $label ) {
		$count   = wapc_query( $key, 1, 1 )['total'];
		$links[] = sprintf( '<li><a href="%s" class="%s">%s <span class="count">(%d)</span></a>', esc_url( add_query_arg( 'filter', $key, $base ) ), $key === $filter ? 'current' : '', esc_html( $label ), (int) $count );
	}
	echo implode( ' | </li>', $links ) . '</li></ul>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
	?>
	<p class="wapc-bulk">
		<button type="button" class="button button-primary wapc-write-selected"><?php esc_html_e( 'Write suggestions for selected', 'ai-product-copy' ); ?></button>
		<span class="wapc-progress" aria-live="polite"></span>
	</p>
	<table class="widefat striped wapc-table">
		<thead><tr><td class="check-column"><input type="checkbox" class="wapc-all"></td><th><?php esc_html_e( 'Product', 'ai-product-copy' ); ?></th><th><?php esc_html_e( 'Needs', 'ai-product-copy' ); ?></th><th><?php esc_html_e( 'Status', 'ai-product-copy' ); ?></th></tr></thead>
		<tbody>
		<?php if ( ! $result['ids'] ) : ?>
			<tr><td colspan="4"><?php esc_html_e( 'No products here.', 'ai-product-copy' ); ?></td></tr>
		<?php endif; ?>
		<?php foreach ( $result['ids'] as $id ) : ?>
			<?php
			$post       = get_post( $id );
			$thumb      = (int) get_post_thumbnail_id( $id );
			$suggestion = get_post_meta( $id, '_wapc_suggestion', true );
			$previous   = get_post_meta( $id, '_wapc_previous', true );
			$needs      = array();
			if ( '' === trim( $post->post_content ) ) {
				$needs[] = __( 'description', 'ai-product-copy' );
			}
			if ( '' === trim( $post->post_excerpt ) ) {
				$needs[] = __( 'short description', 'ai-product-copy' );
			}
			if ( $thumb && '' === trim( (string) get_post_meta( $thumb, '_wp_attachment_image_alt', true ) ) ) {
				$needs[] = __( 'alt text', 'ai-product-copy' );
			}
			?>
			<tr data-product="<?php echo (int) $id; ?>">
				<th class="check-column"><input type="checkbox" class="wapc-pick" value="<?php echo (int) $id; ?>"></th>
				<td class="wapc-name"><?php echo $thumb ? wp_get_attachment_image( $thumb, array( 40, 40 ) ) : ''; ?> <a href="<?php echo esc_url( get_edit_post_link( $id ) ); ?>"><?php echo esc_html( get_the_title( $id ) ); ?></a></td>
				<td><?php echo esc_html( $needs ? implode( ', ', $needs ) : __( 'nothing', 'ai-product-copy' ) ); ?></td>
				<td class="wapc-status">
					<?php if ( is_array( $suggestion ) ) : ?>
						<strong><?php esc_html_e( 'Suggestion ready', 'ai-product-copy' ); ?></strong>
					<?php elseif ( is_array( $previous ) ) : ?>
						<?php esc_html_e( 'Approved', 'ai-product-copy' ); ?> <button type="button" class="button-link wapc-undo"><?php esc_html_e( 'Undo', 'ai-product-copy' ); ?></button>
					<?php endif; ?>
				</td>
			</tr>
			<?php if ( is_array( $suggestion ) ) : ?>
				<tr class="wapc-review" data-product="<?php echo (int) $id; ?>"><td></td><td colspan="3">
					<div class="wapc-grid">
						<?php if ( '' !== $suggestion['description'] ) : ?>
							<div><p class="wapc-label"><?php esc_html_e( 'Current description', 'ai-product-copy' ); ?></p><div class="wapc-current"><?php echo $post->post_content ? wp_kses_post( wpautop( $post->post_content ) ) : '<em>' . esc_html__( 'Empty', 'ai-product-copy' ) . '</em>'; ?></div></div>
							<div><p class="wapc-label"><?php esc_html_e( 'Suggested description (edit if you like)', 'ai-product-copy' ); ?></p><textarea class="large-text code wapc-description" rows="8"><?php echo esc_textarea( $suggestion['description'] ); ?></textarea></div>
						<?php endif; ?>
						<?php if ( '' !== $suggestion['short'] ) : ?>
							<div><p class="wapc-label"><?php esc_html_e( 'Current short description', 'ai-product-copy' ); ?></p><div class="wapc-current"><?php echo $post->post_excerpt ? esc_html( $post->post_excerpt ) : '<em>' . esc_html__( 'Empty', 'ai-product-copy' ) . '</em>'; ?></div></div>
							<div><p class="wapc-label"><?php esc_html_e( 'Suggested short description', 'ai-product-copy' ); ?></p><textarea class="large-text wapc-short" rows="2"><?php echo esc_textarea( $suggestion['short'] ); ?></textarea></div>
						<?php endif; ?>
						<?php if ( '' !== $suggestion['alt'] ) : ?>
							<div><p class="wapc-label"><?php esc_html_e( 'Current alt text', 'ai-product-copy' ); ?></p><div class="wapc-current"><?php echo esc_html( (string) get_post_meta( $thumb, '_wp_attachment_image_alt', true ) ); ?></div></div>
							<div><p class="wapc-label"><?php esc_html_e( 'Suggested alt text', 'ai-product-copy' ); ?></p><input type="text" class="large-text wapc-alt" value="<?php echo esc_attr( $suggestion['alt'] ); ?>"></div>
						<?php endif; ?>
					</div>
					<p>
						<button type="button" class="button button-primary wapc-approve"><?php esc_html_e( 'Approve and save', 'ai-product-copy' ); ?></button>
						<button type="button" class="button wapc-rewrite"><?php esc_html_e( 'Write again', 'ai-product-copy' ); ?></button>
						<button type="button" class="button-link wapc-discard"><?php esc_html_e( 'Discard', 'ai-product-copy' ); ?></button>
						<span class="wapc-msg" aria-live="polite"></span>
					</p>
				</td></tr>
			<?php endif; ?>
		<?php endforeach; ?>
		</tbody>
	</table>
	<?php
	$pages = (int) ceil( $result['total'] / 20 );
	if ( $pages > 1 ) {
		echo '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post( paginate_links( array( 'base' => add_query_arg( array( 'filter' => $filter, 'paged' => '%#%' ), $base ), 'format' => '', 'current' => $page, 'total' => $pages ) ) ) . '</div></div>';
	}
}

/** Settings tab. */
function wapc_render_settings() {
	if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
		echo '<p>' . esc_html__( 'Only store managers can change these settings.', 'ai-product-copy' ) . '</p>';
		return;
	}
	$s = wapc_settings();
	if ( isset( $_GET['saved'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Settings saved.', 'ai-product-copy' ) . '</p></div>';
	}
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="wapc_settings">
		<?php wp_nonce_field( 'wapc_settings' ); ?>
		<table class="form-table" role="presentation">
			<tr><th scope="row"><label for="wapc-key"><?php esc_html_e( 'Anthropic API key', 'ai-product-copy' ); ?></label></th><td>
				<?php if ( defined( 'WAPC_ANTHROPIC_API_KEY' ) && WAPC_ANTHROPIC_API_KEY ) : ?>
					<p><?php esc_html_e( 'Set in wp-config.php.', 'ai-product-copy' ); ?></p>
				<?php else : ?>
					<input type="password" class="regular-text" id="wapc-key" name="api_key" autocomplete="off" placeholder="<?php echo esc_attr( $s['api_key'] ? __( 'Saved. Type a new key to replace it.', 'ai-product-copy' ) : 'sk-ant-…' ); ?>">
					<?php if ( $s['api_key'] ) : ?><label><input type="checkbox" name="remove_key" value="1"> <?php esc_html_e( 'Remove the saved key', 'ai-product-copy' ); ?></label><?php endif; ?>
				<?php endif; ?>
				<p class="description"><?php esc_html_e( 'Create one in the Claude Console. Requests are billed to your Anthropic account. You can also define WAPC_ANTHROPIC_API_KEY in wp-config.php.', 'ai-product-copy' ); ?></p>
			</td></tr>
			<tr><th scope="row"><label for="wapc-model"><?php esc_html_e( 'Model', 'ai-product-copy' ); ?></label></th><td><select id="wapc-model" name="model"><?php foreach ( wapc_models() as $id => $label ) : ?><option value="<?php echo esc_attr( $id ); ?>" <?php selected( $s['model'], $id ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'Write', 'ai-product-copy' ); ?></th><td><?php foreach ( wapc_field_labels() as $key => $label ) : ?><label><input type="checkbox" name="fields[]" value="<?php echo esc_attr( $key ); ?>" <?php checked( in_array( $key, (array) $s['fields'], true ) ); ?>> <?php echo esc_html( $label ); ?></label><br><?php endforeach; ?></td></tr>
			<tr><th scope="row"><label for="wapc-length"><?php esc_html_e( 'Description length', 'ai-product-copy' ); ?></label></th><td><select id="wapc-length" name="length">
				<option value="short" <?php selected( $s['length'], 'short' ); ?>><?php esc_html_e( 'Short (60 to 100 words)', 'ai-product-copy' ); ?></option>
				<option value="medium" <?php selected( $s['length'], 'medium' ); ?>><?php esc_html_e( 'Medium (120 to 200 words)', 'ai-product-copy' ); ?></option>
				<option value="long" <?php selected( $s['length'], 'long' ); ?>><?php esc_html_e( 'Long (250 to 400 words)', 'ai-product-copy' ); ?></option>
			</select></td></tr>
			<tr><th scope="row"><label for="wapc-voice"><?php esc_html_e( 'Brand voice', 'ai-product-copy' ); ?></label></th><td><textarea id="wapc-voice" name="voice" rows="4" class="large-text" placeholder="<?php esc_attr_e( 'For example: friendly and down to earth, British English, short sentences, talk to the reader as you.', 'ai-product-copy' ); ?>"><?php echo esc_textarea( $s['voice'] ); ?></textarea></td></tr>
			<tr><th scope="row"><label for="wapc-lang"><?php esc_html_e( 'Language', 'ai-product-copy' ); ?></label></th><td><input type="text" id="wapc-lang" name="language" class="regular-text" value="<?php echo esc_attr( $s['language'] ); ?>" placeholder="<?php echo esc_attr( get_locale() ); ?>"><p class="description"><?php esc_html_e( 'Leave empty to use the site language.', 'ai-product-copy' ); ?></p></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'Product photo', 'ai-product-copy' ); ?></th><td><label><input type="checkbox" name="image" value="1" <?php checked( $s['image'] ); ?>> <?php esc_html_e( 'Send the main product photo so Claude can describe what it shows', 'ai-product-copy' ); ?></label></td></tr>
		</table>
		<p class="description"><?php esc_html_e( 'Sent to Anthropic for each product: its name, current descriptions, categories, tags, attributes, price, weight, size and, if switched on, the main photo. Nothing about customers or orders.', 'ai-product-copy' ); ?></p>
		<?php submit_button(); ?>
	</form>
	<?php
}
