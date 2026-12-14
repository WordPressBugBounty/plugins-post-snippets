<?php 
if ( ! defined( 'ABSPATH' ) ) exit;

if ( ! function_exists( 'post_snippets_dialog_footer' ) ) {
function post_snippets_dialog_footer( $snippets ) {
?>

<!-- START: Post Snippets UI Dialog -->
<?php // Setup the dialog divs ?>
<div class="hidden">
    <div id="post-snippets-dialog" title="Post Snippets">
        <?php // Init the tabs div ?>
        <div id="post-snippets-tabs">

                <?php

                if ( empty($snippets)) {
                    echo wp_kses(
                        sprintf(
                            /* translators: %1$s and %2$s are the opening and closing anchor tags. */
                            __( 'No snippets found, to create them go to &nbsp;&nbsp; %1$sPost Snippets &rarr;%2$s', 'post-snippets' ),
                            '<a href="' . esc_url( admin_url( 'admin.php?page=post-snippets-edit' ) ) . '" class="button-primary">',
                            '</a>'
                        ),
                        array(
                            'a' => array(
                                'href'  => array(),
                                'class' => array(),
                            ),
                        )
                    );
                } else {
                    ?>
                <ul>
                    <?php
	                // Create a tab for each available snippet
	                foreach ( $snippets as $key => $snippet ) {
                        $tab_id = absint( $key );
		                ?>
                        <li><a href="#ps-tabs-<?php echo esc_attr( $tab_id ); ?>"><?php echo esc_html( $snippet['snippet_title'] ); ?></a></li>
		                <?php
	                }
	                ?>
                </ul>
              <?php
                }

            // Create a panel with form fields for each available snippet
            foreach ($snippets as $key => $snippet) {
                $tab_id = absint( $key );
                ?>
                <div id="ps-tabs-<?php echo esc_attr( $tab_id ); ?>">
                <?php
                // Print a snippet description is available
                if (isset($snippet['snippet_desc']) && !empty( $snippet['snippet_desc'] ) ) {
                    ?>
                    <p class="howto"><?php echo esc_html__( 'Description:', 'post-snippets' ); ?><br/>
                    <?php echo wp_kses_post( $snippet['snippet_desc'] ); ?></p>
                <?php

                }
                
                $snippet_vars = PostSnippets\Shortcode::filterVars( $snippet['snippet_vars'] );
                if ( !empty($snippet_vars) ) {
                    foreach ($snippet_vars as $name => $val) {
                        $field_id = 'var_' . $tab_id . '_' . preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $name );
                        ?>
                        <label for="<?php echo esc_attr( $field_id ); ?>"><?php echo esc_html( $name ); ?>:</label>
                        <input type="text" id="<?php echo esc_attr( $field_id ); ?>" name="<?php echo esc_attr( $field_id ); ?>" value="<?php echo esc_attr( $val ); ?>" style="width: 190px" />
                        <br/><br>
                    <?php

                    }
                }
                
                
                else {
                    // If no variables and no description available, output a text
                    // to inform the user that it's an insert snippet only.
                    if (empty($snippet['snippet_desc'])) {
                        ?>
                        <p class="howto"><?php esc_html_e('This snippet is insert only, no variables defined.', 'post-snippets');
                        ?></p>
                    <?php

                    }
                }
                ?>
                </div><!-- #ps-tabs-<?php echo esc_attr( $tab_id ); ?> -->
            <?php

            }
        // Close the tabs and dialog divs ?>
        </div><!-- #post-snippets-tabs -->
    </div><!-- #post-snippets-dialog -->
</div><!-- .hidden -->
<!-- END: Post Snippets UI Dialog -->
<?php
}
}
