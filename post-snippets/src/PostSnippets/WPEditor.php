<?php
namespace PostSnippets;

if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Post Snippets WP Editor.
 *
 */
class WPEditor
{
    const TINYMCE_PLUGIN_NAME = 'post_snippets';

    /**
     * Snippets loaded for the editor UI, cached for the current request.
     *
     * @var array|null
     */
    private $editor_snippets = null;

    /**
     * Encode a snippet value so it is safe to embed in an inline script.
     *
     * @param string $value Snippet content or shortcode.
     * @return string JSON string literal.
     */
    private function encodeSnippetForInlineScript($value)
    {
        return wp_json_encode(
            (string) $value,
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
        );
    }

    public function __construct()
    {
        add_action( 'current_screen', array( $this, 'register_editor_integration' ) );
        // Add Editor QuickTag button:
        add_action(
            'admin_print_footer_scripts',
            array(&$this, 'addQuicktagButton'),
            100
        );

        add_action('current_screen', array(&$this, 'registerEditorUiHooks'));
    }


    // -------------------------------------------------------------------------
    // WordPress Editor Buttons
    // -------------------------------------------------------------------------

    /**
     * Add TinyMCE button.
     *
     * Adds filters to add custom buttons to the TinyMCE editor (Visual Editor)
     * in WordPress.
     *
     * @since   Post Snippets 1.8.7
     */
    /**
     * Add the editor button after WordPress knows which admin screen is open.
     *
     * @param \WP_Screen $screen Current screen.
     * @return void
     */
    public function register_editor_integration( $screen )
    {
        $screen_id = ( is_object( $screen ) && isset( $screen->id ) ) ? $screen->id : '';
        if ( false !== strpos( $screen_id, 'post-snippets-edit' ) ) {
            return;
        }

        $this->addTinymceButton();
    }

    public function addTinymceButton()
    {
        // Don't bother doing this stuff if the current user lacks permissions
        if (!current_user_can('edit_posts') && !current_user_can('edit_pages')) {
            return;
        }

        // Add only in Rich Editor mode
        if (get_user_option('rich_editing') == 'true') {
            add_filter(
                'mce_external_plugins',
                array(&$this, 'registerTinymcePlugin')
            );
            add_filter(
                'mce_buttons',
                array(&$this, 'registerTinymceButton')
            );
        }
    }

    /**
     * Register TinyMCE button.
     *
     * Pushes the custom TinyMCE button into the array of with button names.
     * 'separator' or '|' can be pushed to the array as well. See the link
     * for all available TinyMCE controls.
     *
     * @see     wp-includes/class-wp-editor.php
     * @link    http://www.tinymce.com/wiki.php/Buttons/controls
     * @since   Post Snippets 1.8.7
     *
     * @param   array   $buttons    Filter supplied array of buttons to modify
     * @return  array               The modified array with buttons
     */
    public function registerTinymceButton($buttons)
    {
        if (!$this->isEditingPost()) {
            return $buttons;
        }

        array_push($buttons, 'separator', self::TINYMCE_PLUGIN_NAME);
        return $buttons;
    }

    /**
     * Register TinyMCE plugin.
     *
     * Adds the absolute URL for the TinyMCE plugin to the associative array of
     * plugins. Array structure: 'plugin_name' => 'plugin_url'
     *
     * @see     wp-includes/class-wp-editor.php
     * @since   Post Snippets 1.8.7
     *
     * @param   array   $plugins    Filter supplied array of plugins to modify
     * @return  array               The modified array with plugins
     */
    public function registerTinymcePlugin($plugins)
    {
        if (!$this->isEditingPost()) {
            return $plugins;
        }

        // Load the TinyMCE plugin, editor_plugin.js, into the array
        $plugins[self::TINYMCE_PLUGIN_NAME] =
            plugins_url('/tinymce/editor_plugin.js?ver=1.9', \PostSnippets::FILE);

        return $plugins;
    }


    /**
     * Adds a QuickTag button to the HTML editor.
     *
     * Compatible with WordPress 3.3 and newer.
     *
     * @see         wp-includes/js/quicktags.dev.js -> qt.addButton()
     * @since       Post Snippets 1.8.6
     */
    public function addQuicktagButton()
    {
        if (!$this->isEditingPost()) {
            return;
        }

        echo "\n<!-- START: Add QuickTag button for Post Snippets -->\n";
        ?>
        <script type="text/javascript" charset="utf-8">
            if (typeof QTags != 'undefined') {
                function qt_post_snippets() {
                    post_snippets_caller = 'html';
                    jQuery("#post-snippets-dialog").dialog("open");
                }
                QTags.addButton('post_snippets_id', 'Post Snippets', qt_post_snippets);
            }
        </script>
        <?php
        echo "\n<!-- END: Add QuickTag button for Post Snippets -->\n";
    }


    // -------------------------------------------------------------------------
    // JavaScript / jQuery handling for the post editor
    // -------------------------------------------------------------------------

    /**
     * Register editor UI assets and dialog hooks only on screens that use an editor.
     *
     * @param \WP_Screen $screen Current admin screen.
     */
    public function registerEditorUiHooks($screen)
    {
        $screen_id = ( is_object( $screen ) && isset( $screen->id ) ) ? $screen->id : '';
        $is_post_snippets_page = ( '' !== $screen_id && false !== strpos( $screen_id, 'post-snippets' ) );

        if ($is_post_snippets_page) {
            $this->enqueuePluginStyles();
            return;
        }

        if (!$this->isEditingPost()) {
            return;
        }

        $this->enqueueAssets();
        add_action('admin_head', array(&$this, 'jqueryUiDialog'));
        add_action('admin_footer', array(&$this, 'addJqueryUiDialog'));
    }

    /**
     * Styles used by Post Snippets admin screens and the editor insert dialog.
     */
    private function enqueuePluginStyles()
    {
        $style_url = plugins_url('/assets/post-snippets.css', \PostSnippets::FILE);
        wp_register_style('post-snippets', $style_url, false, POST_SNIPPETS_VERSION);
        wp_enqueue_style('post-snippets');
    }

    /**
     * Enqueues the necessary scripts and styles for the plugins
     *
     * @since       Post Snippets 1.7
     */
    public function enqueueAssets()
    {
        wp_enqueue_script('jquery-ui-dialog');
        wp_enqueue_script('jquery-ui-tabs');
        wp_enqueue_style('wp-jquery-ui-dialog');
        $this->enqueuePluginStyles();
    }

    /**
     * Load snippets for the editor dialog once per request.
     *
     * @return array
     */
    private function getEditorSnippets()
    {
        if ($this->editor_snippets !== null) {
            return $this->editor_snippets;
        }

        global $wpdb;
            $post_snippets_cache_generation = wp_cache_get( 'post_snippets_generation', 'post_snippets' );
            if ( false === $post_snippets_cache_generation ) {
                $post_snippets_cache_generation = '1';
                wp_cache_set( 'post_snippets_generation', $post_snippets_cache_generation, 'post_snippets' );
            }
        $table_name = $wpdb->prefix . \PostSnippets::TABLE_NAME;
        $snippets = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i', $table_name ), ARRAY_A );

        $this->editor_snippets = apply_filters('post_snippets_snippets_list', $snippets);

        if (!is_array($this->editor_snippets)) {
            $this->editor_snippets = array();
        }

        return $this->editor_snippets;
    }

    /**
     * jQuery control for the dialog and Javascript needed to insert snippets into the editor
     *
     * @since       Post Snippets 1.7
     */
    public function jqueryUiDialog()
    {
        if (!$this->isEditingPost()) {
            return;
        }

        $snippets = $this->getEditorSnippets();

        $snippetStack = array();

	  if (!empty($snippets) && is_array($snippets) || is_object($snippets)) {
		    foreach ( $snippets as $key => $snippet ) {
                $js_key = absint( $key );
			    if ( isset($snippet['snippet_shortcode']) && ! empty($snippet['snippet_shortcode']) && $snippet['snippet_shortcode'] == 1) {
				    # Build a long string of the variables, ie: varname1={varname1} varname2={varname2}
				    # so {varnameX} can be replaced at runtime.

                    $snippet_vars = Shortcode::filterVars( $snippet['snippet_vars'] );
                    $variables = '';
                    if ( !empty($snippet_vars) ) {
                        foreach ($snippet_vars as $name => $val){
                            $variables .= ' ' . $name . '="{' . $name . '}"';
                        }
                    }
				    $shortcode = $snippet['snippet_title'] . $variables;
                    array_push( $snippetStack, array( 'key' => $js_key, 'value' => '[' . $shortcode . ']' ) );
			    } else if(isset($snippet['snippet_content'])) {
				    // To use $snippet is probably not a good naming convention here.
				    // rename to js_snippet or something?
                    $snippet = stripslashes( $snippet['snippet_content'] );
				    # Print out the variable containing the snippet
                    array_push( $snippetStack, array( 'key' => $js_key, 'value' => $snippet ) );
			    }
		    }
	    }
        ?>

        <?php
        include dirname( __DIR__, 2 ) . '/views/jquery_ui_dialog_head.php';
        post_snippets_dialog_head( $snippets, $snippetStack );
    }

    /**
     * Build jQuery UI Window.
     *
     * Creates the jQuery for Post Editor popup window, its snippet tabs and the
     * form fields to enter variables.
     *
     * @since       Post Snippets 1.7
     */
    public function addJqueryUiDialog()
    {
        if (!$this->isEditingPost()) {
            return;
        }

        $snippets = $this->getEditorSnippets();
        include dirname( __DIR__, 2 ) . '/views/jquery_ui_dialog_footer.php';
        post_snippets_dialog_footer( $snippets );
    }

    /**
     * Determine if current screen is a post editing screen.
     *
     * @return boolean
     */
    protected function isEditingPost()
    {
        if (!is_admin()) {
            return false;
        }

        $settings = get_option(\PostSnippets::SETTINGS);
        $exclude = isset($settings['exclude_from_custom_editors']) ?
            $settings['exclude_from_custom_editors'] :
            false;

        if (function_exists('get_current_screen')) {
            $screen = get_current_screen();
        } else {
            $screen = false;
        }

        if (is_object($screen) && $screen->is_block_editor() && $screen->post_type != 'post' && $screen->post_type != 'page') {
            add_filter('allowed_block_types_all', 'post_snippets_exclude_block_from_editor', 10, 2);
        }

        $screen_id = ( is_object( $screen ) && isset( $screen->id ) ) ? $screen->id : '';
        if ( '' !== $screen_id && false !== strpos( $screen_id, 'post-snippets' ) ) {
            return false;
        }

        if (!is_object($screen)) {
            return false;
        }

        if ($exclude) {
            return ($screen->post_type == 'post' || $screen->post_type == 'page');
        }

        if ($screen->base === 'post' || !empty($screen->is_block_editor)) {
            return true;
        }

        return false;
    }

    /**
     * Strip Default Value.
     *
     * Checks if a variable string contains a default value, and if it does it
     * will strip it away and return the string with only the variable name
     * kept.
     *
     * @since   Post Snippets 1.9.3
     * @param   string  $variable   The variable to check for default value
     * @return  string              The variable without any default value
     */
    public function stripDefaultVal($variable)
    {
        // Check if variable contains a default defintion
        $def_pos = strpos($variable, '=');

        if ($def_pos !== false) {
            $split = str_split($variable, $def_pos);
            $variable = $split[0];
        }
        return $variable;
    }
}
