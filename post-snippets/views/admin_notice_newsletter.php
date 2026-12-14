<?php

/**
 * Show a newsletter opt-in in Post Snippets settings.
 *
 * @package    PS
 * @subpackage Views
 * @author     WPExperts <support@wpexperts.io>
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Get amount of snippets
$post_snippets_snippet_count = count( get_option( 'post_snippets_options', array() ) );

?>

<div id="ps-newsletter-notice" class="updated">

	<div id="mlb2-6493346" class="ml-subscribe-form ml-subscribe-form-6493346">

		<div class="subscribe-form ml-block-success" style="display:none">
			<div class="form-section mb0">
				<p>
					<?php esc_html_e( 'Thank you for subscribing to the Post Snippets newsletter!', 'post-snippets' ); ?>
				</p>
			</div>
		</div>

        <!-- FOR NEW PLUGIN - UPDATE BELOW ID IN ACTION URL -->
		<form class="ml-block-form" action="https://app.mailerlite.com/webforms/submit/a3m1f7" data-id="177069"
		      data-code="c7d6k5" method="POST" target="_blank">
			<div class="subscribe-form horizontal">
				<div class="form-section horizontal" style="display: inline">
					<div class="form-group ml-field-email ml-validate-required ml-validate-email"
					     style="display: inline">
						<span
							class="subscribe-message"><?php esc_html_e( 'Subscribe for Post Snippets updates:', 'post-snippets' ); ?></span>
						<input style="display: inline" type="text" name="fields[email]" class="form-control"
						       placeholder="Email*" value="<?php echo esc_attr( wp_get_current_user()->user_email ); ?>">
					</div>
                    <div class="form-group ml-field-ps_count ml-validate-required" style="display: none">
                        <input style="display: none" type="text" name="fields[ps_count]" class="form-control" placeholder="PS Count*" value="<?php echo esc_attr( $post_snippets_snippet_count ); ?>" spellcheck="false" autocapitalize="off" autocorrect="off">
                    </div>

				</div>
				<div class="form-section horizontal" style="display: inline">
					<button type="submit" class="primary">
						<?php esc_html_e( 'Subscribe now!', 'post-snippets' ); ?>
					</button>
				</div>

				<a href="<?php echo esc_url( wp_nonce_url( add_query_arg( 'post-snippets-dismiss-newsletter', '1' ), 'post_snippets_dismiss_newsletter' ) ); ?>"
				   class="button-secondary"><?php esc_html_e( 'Hide this', 'post-snippets' ); ?></a>

				<div class="clearfix" style="clear: both;"></div>
				<input type="hidden" name="ml-submit" value="1"/>
			</div>
		</form>
	</div>
</div>




