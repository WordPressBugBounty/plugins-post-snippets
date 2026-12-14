<?php

/**
 * Dismissible welcome notice on Post Snippets screens.
 *
 * @package    PS
 * @subpackage Views
 * @author     WPExperts <support@wpexperts.io>
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

?>

<div id="ps-admin-notice" class="notice notice-info is-dismissible">
    <p>
		<?php esc_html_e( 'Create a snippet here, then insert it from the post editor.', 'post-snippets' ); ?>
        <a href="<?php echo esc_url( wp_nonce_url( add_query_arg( 'post-snippets-dismiss-get-started', '1' ), 'post_snippets_dismiss_get_started' ) ); ?>"
           class="button-secondary"><?php esc_html_e( 'Hide this', 'post-snippets' ); ?></a>
    </p>
</div>
