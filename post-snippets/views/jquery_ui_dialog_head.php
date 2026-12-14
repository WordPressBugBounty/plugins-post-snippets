<?php 
if ( ! defined( 'ABSPATH' ) ) exit;

if ( ! function_exists( 'post_snippets_dialog_head' ) ) {
function post_snippets_dialog_head( $snippets, $snippet_stack ) {
?>

<!-- START: c and related functions -->
<script type='text/javascript'>
    <?php
    foreach ( $snippet_stack as $snippet_item ) {
        $snippet_key = isset( $snippet_item['key'] ) ? (int) $snippet_item['key'] : 0;
        $snippet_value = isset( $snippet_item['value'] ) ? (string) $snippet_item['value'] : '';
        echo 'var postsnippet_' . absint( $snippet_key ) . ' = ' . wp_json_encode( $snippet_value, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ";\n";
    } ?>

    jQuery(document).ready(function($){
        // We do the check to see if post snippets dialog is in the footer.
        // Some plugins, like 'download monitor' uses WordPress admin bootstrap and
        // then bring in admin_head but not admin_footer. So to allow other plugins
        // to do that 'hack', we bail out in thoise cases.
        if ($("#post-snippets-tabs").length>0) {

            if($.isFunction($().tabs)){ // Ensure the tabs function is available
                var tabs = $("#post-snippets-tabs").tabs();
            }

            $(function() {

                if($.isFunction($().dialog)){ // Ensure the dialog function is available

                    $("#post-snippets-dialog").dialog({
                        autoOpen: false,
                        modal: true,
                        dialogClass: 'wp-dialog',
                        buttons: {
                            Cancel: function() {
                                $(this).dialog("close");
                            },
                            "Insert": function() {
                                $(this).dialog("close");
                                <?php
                                global $wp_version;
                                if (version_compare($wp_version, '3.5', '<')) {
                                    ?>
                                    var selected = tabs.tabs('option', 'selected');
                                <?php

                                } else {
                                    ?>
                                    var selected = tabs.tabs('option', 'active');
                                <?php

                                }

                                foreach ($snippets as $key => $snippet) {
                                    $tab_id = absint( $key );
                                    ?>
                                    if (selected == <?php echo absint( $tab_id ); ?>) {
                                        insert_snippet = postsnippet_<?php echo absint( $tab_id ); ?>;
                                        <?php
                                        $snippet_vars = PostSnippets\Shortcode::filterVars( $snippet['snippet_vars'] );
                                    if (!empty($snippet_vars)) {
                                        foreach ($snippet_vars as $name => $val) {
                                            $field_id = 'var_' . $tab_id . '_' . preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $name );
                                            ?>
                                                insert_snippet = insert_snippet.replace(new RegExp('\\{' + <?php echo wp_json_encode( (string) $name ); ?> + '\\}', 'g'), jQuery(<?php echo wp_json_encode( '#' . $field_id ); ?>).val());
                                        <?php

                                        }
                                    }
                                    ?>
                                }

                            <?php

                            }
                            ?>

                                // Decide what method to use to insert the snippet depending
                                // from what editor the window was opened from
                                if (post_snippets_caller == 'html') {
                                    // HTML editor in WordPress 3.3 and greater
                                    QTags.insertContent(insert_snippet);
                                } else {
                                    // Visual Editor
                                    post_snippets_canvas.execCommand('mceInsertContent', false, insert_snippet);
                                }
                            }
                        },
                        width: 500,
                    });
                }
            });
        }
    });

    // Global variables to keep track on the canvas instance and from what editor
    // that opened the Post Snippets popup.
    var post_snippets_canvas;
    var post_snippets_caller = '';
</script>
<!-- END: Post Snippets jQuery UI and related functions -->
<?php
}
}
