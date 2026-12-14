<?php
namespace PostSnippets;

if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Post Snippets Features.
 *
 *
 * @author   WPExperts <support@wpexperts.io>
 * @link     https://www.wpexperts.io
 */

class Features {

	public function showFeatures() {
		$html = '';
		ob_start();
?>
		<div class="wrap">
				<div id="pt-features">
						<div id="pt-features-content">

								<div class="ps_features_wrap">



								</div>

						</div>
						<!-- .pt-features-content -->
				</div>
				<!-- .pt-features -->
		</div><!-- .wrap -->
	<?php

	$html .= ob_get_contents();
	ob_end_clean();

	return $html;
	}
}
