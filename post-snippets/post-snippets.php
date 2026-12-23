<?php
/**
 * Post Snippets
 *
 * @package         PS
 * @author          Postsnippets <support@wpexperts.io>
 * @license         GPL-2.0-or-later
 * @link            https://www.postsnippets.com
 *
 * @wordpress-plugin
 * Plugin Name: Post Snippets
 * Plugin URI: https://www.postsnippets.com
 * Description: Create a library of reusable content and insert it into your posts and pages. Navigate to "Settings > Post Snippets" to get started.
 * Version: 4.2.9
 * Author: Postsnippets
 * Author URI: https://www.postsnippets.com
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Requires at least: 6.2
 * Requires PHP: 8.0
 * Text Domain: post-snippets
 * Domain Path: /lang
 */

if ( ! defined( 'ABSPATH' ) ) exit;

if ( !function_exists( 'postsnippets_fs' ) ) {
    // Create a helper function for easy SDK access.
    function postsnippets_fs()
    {
        global  $postsnippets_fs ;

        if ( !isset( $postsnippets_fs ) ) {
            // Include Freemius SDK (vendor copy; start.php selects the newest shared SDK).
            require_once dirname( __FILE__ ) . '/vendor/freemius/start.php';
            $postsnippets_fs = fs_dynamic_init( array(
                'id'             => '1576',
                'slug'           => 'post-snippets',
                'type'           => 'plugin',
                'public_key'     => 'pk_58a2ec84c44485a459aae07bfaf5f',
                'is_premium'     => false,
                // If your plugin is a serviceware, set this option to false.
                'has_premium_version' => true,
                'has_addons'     => false,
                'has_paid_plans' => true,
                'trial'          => array(
                'days'               => 14,
                'is_require_payment' => true,
            ),
                'menu'           => array(
                'slug'    => 'post-snippets',
                'contact' => false,
                'support' => false,
            ),
                'is_live'        => true,
            ) );
        }

        return $postsnippets_fs;
    }






    // Init Freemius.
    postsnippets_fs();
    // Signal that SDK was initiated.
    do_action( 'postsnippets_fs_loaded' );
    function postsnippets_fs_settings_url()
    {
        return admin_url( 'admin.php?page=post-snippets' );
    }


    postsnippets_fs()->add_action( 'after_uninstall', 'postsnippets_fs_uninstall_cleanup' );


        function postsnippets_fs_uninstall_cleanup() {
            $settings = get_option("post_snippets");
            $complete_uninstall = isset($settings['complete_uninstall']) ? $settings['complete_uninstall'] : false;

            if ($complete_uninstall) {

                global $wpdb;

                $wild = '%';
                $find = "post_snippets";
                $option_search = $wild . $wpdb->esc_like( $find ) . $wild;

                $option_cache_key = 'post_snippets_uninstall_options_' . md5( $option_search );
                $option_names = wp_cache_get( $option_cache_key, 'post_snippets' );
                if ( false === $option_names ) {
                    $option_names = $wpdb->get_results( $wpdb->prepare( 'SELECT option_name FROM %i WHERE option_name LIKE %s', $wpdb->options, $option_search ), ARRAY_A );
                    wp_cache_set( $option_cache_key, $option_names, 'post_snippets' );
                }

                if( !empty($option_names) ){
                    $option_names = array_column($option_names, 'option_name');
                    foreach ($option_names as $option_name) {

                        delete_option($option_name);

                        // for site options in Multisite
                        delete_site_option($option_name);

                    }
                }
                $wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'pspro_snippets' ) );
                wp_cache_flush_group( 'post_snippets' );
            }
        }

  //  postsnippets_fs()->add_filter( 'connect_url', 'postsnippets_fs_settings_url' );
  //  postsnippets_fs()->add_filter( 'after_skip_url', 'postsnippets_fs_settings_url' );
  //  postsnippets_fs()->add_filter( 'after_connect_url', 'postsnippets_fs_settings_url' );
  //  postsnippets_fs()->add_filter( 'after_pending_connect_url', 'postsnippets_fs_settings_url' );
    /**
     * Only show Post Snippets submenu when PS is open, not on all Settings pages
     */
    function postsnippets_show_submenu( $is_visible )
    {
        $page = \PostSnippets::current_page_slug();
        if ( $is_visible && $page !== '' && false !== strpos( $page, 'post-snippets' ) ) {
            return true;
        }
        return false;
    }

    postsnippets_fs()->add_filter(
        'is_submenu_visible',
        'postsnippets_show_submenu',
        10,
        2
    );
    if ( !defined( 'POST_SNIPPETS_MAIN_FILE' ) ) {
        define( 'POST_SNIPPETS_MAIN_FILE', basename( __FILE__ ) );
    }
    if ( !defined( 'POST_SNIPPETS_VERSION' ) ) {
        define( 'POST_SNIPPETS_VERSION', '4.2.9' );
    }
    if ( !defined( 'POST_SNIPPETS_MAIN_FILE_PATH' ) ) {
        define( 'POST_SNIPPETS_MAIN_FILE_PATH', __FILE__ );
    }
    if ( !defined( 'POST_SNIPPETS_DIRECTORY' ) ) {
        define( 'POST_SNIPPETS_DIRECTORY', plugin_basename( dirname( __FILE__ ) ) );
    }
    if ( !defined( 'POST_SNIPPETS_PATH' ) ) {
        define( 'POST_SNIPPETS_PATH', plugin_dir_path( __FILE__ ) );
    }
    if ( !defined( 'POST_SNIPPETS_URL' ) ) {
        define( 'POST_SNIPPETS_URL', plugins_url( '', __FILE__ ) . '/' );
    }
    if ( !defined( 'POST_SNIPPETS_MAIN_PAGE_URL' ) ) {
        define( 'POST_SNIPPETS_MAIN_PAGE_URL', esc_url( admin_url( 'admin.php?page=post-snippets' ) ) );
    }
    class PostSnippets
    {
        /** Holds the plugin instance */
        private static  $instance = false ;
        /** Define plugin constants */
        const  MIN_PHP_VERSION      = '8.0' ;
        const  MIN_WP_VERSION       = '6.2' ;
        const  SETTINGS             = 'post_snippets' ;
        const  VERSION_KEY          = 'post_snippets_version' ;
        const  OPTION_KEY           = 'post_snippets_options' ;
        const  USER_META_KEY        = 'post_snippets' ;
        const  FILE                 = __FILE__ ;

        const  TABLE_NAME           = 'pspro_snippets';
        const  EDIT_CLASS           = 'PostSnippets\Edit';

        const  DUPLICATE_SETTINGS   = 'duplicate_option' ;

        /**
         * Singleton class
         */
        public static function getInstance()
        {
            if ( !self::$instance ) {
                self::$instance = new self();
            }
            return self::$instance;
        }

        /**
         * Initializes the plugin.
         */
        private function __construct()
        {
            if ( !$this->testHost() ) {
                return;
            }
            add_action( 'after_setup_theme', array( &$this, 'phpExecState' ) );
            add_action( 'admin_enqueue_scripts', array( &$this, 'enqueue_ai_chatbot_script' ) );
            // add_action( 'admin_enqueue_scripts', array($this, 'enqueue_hide_seek_search_library') );

            //requiring PS functions file
            require_once 'src/PS_functions.php';
            require_once 'views/integration/class_ps_ai.php';

            new \PostSnippets\Admin();
            new \PostSnippets\WPEditor();
            new \PostSnippets\Shortcode();

        }

        /**
         * PSR-0 compliant autoloader to load classes as needed.
         *
         * @param  string $classname
         *
         * @return void
         */
        public static function autoload( $className )
        {
            if ( __CLASS__ !== mb_substr( $className, 0, strlen( __CLASS__ ) ) ) {
                return;
            }

            $className = ltrim( $className, '\\' );
            $fileName = '';
            $namespace = '';

            if ( $lastNsPos = strrpos( $className, '\\' ) ) {
                $namespace = substr( $className, 0, $lastNsPos );
                $className = substr( $className, $lastNsPos + 1 );
                $fileName = str_replace( '\\', DIRECTORY_SEPARATOR, $namespace );
                $fileName .= DIRECTORY_SEPARATOR;
            }

            $fileName .= str_replace( '_', DIRECTORY_SEPARATOR, $className );

            require 'src' . DIRECTORY_SEPARATOR . $fileName . '.php';
        }

        /**
         * Whether the current user may create or manage PHP snippets.
         *
         * POST_SNIPPETS_ALLOW_EDIT_POSTS can grant edit_posts users access to
         * HTML snippets. PHP snippet management stays administrator-only.
         *
         * @return bool
         */
        public static function current_user_can_manage_php_snippets()
        {
            return current_user_can( 'manage_options' );
        }

        /**
         * Whether a stored snippet is a PHP snippet.
         *
         * @param int $snippet_id Snippet ID.
         * @return bool
         */
        public static function snippet_is_php( $snippet_id )
        {
            $snippet_id = absint( $snippet_id );
            if ( $snippet_id < 1 ) {
                return false;
            }

            global $wpdb;
            $table_name = $wpdb->prefix . self::TABLE_NAME;
            $snippet_php = $wpdb->get_var( $wpdb->prepare( 'SELECT snippet_php FROM %i WHERE ID = %d', $table_name, $snippet_id ) );

            return (int) $snippet_php === 1;
        }

        /**
         * Whether the current user may modify a stored snippet.
         *
         * @param int $snippet_id Snippet ID.
         * @return bool
         */
        public static function current_user_can_modify_snippet( $snippet_id )
        {
            if ( self::snippet_is_php( $snippet_id ) && ! self::current_user_can_manage_php_snippets() ) {
                return false;
            }

            return true;
        }

        /**
         * Whether an imported snippet type is allowed for the current user.
         *
         * @param mixed $snippet_php Imported snippet type.
         * @return bool
         */
        public static function current_user_can_import_snippet_type( $snippet_php )
        {
            if ( (int) $snippet_php === 1 && ! self::current_user_can_manage_php_snippets() ) {
                return false;
            }

            return true;
        }

        // -------------------------------------------------------------------------
        // Helpers
        // -------------------------------------------------------------------------
        /**
         * Allow snippets to be retrieved directly from PHP.
         *
         * @since   Post Snippets 1.8.9.1
         *
         * @param  string       $name      The name of the snippet to retrieve
         * @param  string|array $variables The variables to pass to the snippet,
         *                                 formatted as a query string or an associative array.
         *
         * @return string  The Snippet
         */
        public static function getSnippet( $name = '', $variables = '' )
        {

            if( empty($name) ){
                return;
            }

            global $wpdb;
            $table_name = $wpdb->prefix . \PostSnippets::TABLE_NAME;

            $wild = '%';
            $find = $name;
            $snippet_title_like = $wild . $wpdb->esc_like( $find ) . $wild;

            $snippet_cache_key = 'post_snippets_by_title_' . md5( $table_name . '|' . $snippet_title_like );
            $particular_snippets = wp_cache_get( $snippet_cache_key, 'post_snippets' );
            if ( false === $particular_snippets ) {
                $particular_snippets = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE snippet_title LIKE %s', $table_name, $snippet_title_like ), ARRAY_A );
                wp_cache_set( $snippet_cache_key, $particular_snippets, 'post_snippets' );
            }

            if( empty($particular_snippets) ){
                return;
            }

            foreach($particular_snippets as $particular_snippet){   /**Multiple Snippets of Similar Name (Case Sensitive) */

                if( strcmp($particular_snippet['snippet_title'], $name) == 0  && !empty($particular_snippet) ){
                    $snippet = $particular_snippet;
                    break;
                }
            }

            if( empty( $snippet ) || empty( $snippet['snippet_content'] ) ){
                return;
            }

            if ( !is_array( $variables ) ) {
                parse_str( htmlspecialchars_decode( $variables ), $variables );
            }

            return (string) \PostSnippets\Shortcode::evaluateSnippet( $snippet, $variables );
        }

        // -------------------------------------------------------------------------
        // Environment Checks
        // -------------------------------------------------------------------------
        /**
         * Checks PHP and WordPress versions.
         */
        private function testHost()
        {
            // Check if PHP is too old

            if ( version_compare( PHP_VERSION, self::MIN_PHP_VERSION, '<' ) ) {
                // Display notice
                add_action( 'admin_notices', array( &$this, 'phpVersionError' ) );
                return false;
            }

            // Check if WordPress is too old
            global  $wp_version ;

            if ( version_compare( $wp_version, self::MIN_WP_VERSION, '<' ) ) {
                add_action( 'admin_notices', array( &$this, 'wpVersionError' ) );
                return false;
            }

            return true;
        }

        /**
         * Displays a warning when installed on an old PHP version.
         */
        public function phpVersionError()
        {
            echo '<div class="error"><p><strong>';
            echo wp_kses_post(
                sprintf(
                    'Error: %3$s requires PHP version %1$s or greater.<br/>Your installed PHP version: %2$s',
                    esc_html( self::MIN_PHP_VERSION ),
                    esc_html( PHP_VERSION ),
                    esc_html( $this->getPluginName() )
                )
            );
            echo '</strong></p></div>';
        }

        /**
         * Displays a warning when installed in an old WordPress version.
         */
        public function wpVersionError()
        {
            echo '<div class="error"><p><strong>';
            echo esc_html(
                sprintf(
                    'Error: %2$s requires WordPress version %1$s or greater.',
                    self::MIN_WP_VERSION,
                    $this->getPluginName()
                )
            );
            echo '</strong></p></div>';
        }

        /**
         * Get the name of this plugin.
         *
         * @return string The plugin name.
         */
        private function getPluginName()
        {
            $data = get_plugin_data( self::FILE );
            return $data['Name'];
        }

        // -------------------------------------------------------------------------
        // Deprecated methods
        // -------------------------------------------------------------------------
        /**
         * Allow plugins to disable the PHP Code execution feature with a filter.
         * Deprecated: Use the POST_SNIPPETS_DISABLE_PHP global constant to disable
         * PHP instead.
         *
         * @see        http://wordpress.org/extend/plugins/post-snippets/faq/
         * @since      2.1
         * @deprecated 2.3
         */
        public function phpExecState()
        {
            $filter = apply_filters( 'post_snippets_php_execution_enabled', true );

            if ( $filter == false and !defined( 'POST_SNIPPETS_DISABLE_PHP' ) ) {
                _deprecated_function( 'post_snippets_php_execution_enabled', '2.3', 'define(\'POST_SNIPPETS_DISABLE_PHP\', true);' );
                define( 'POST_SNIPPETS_DISABLE_PHP', true );
            }

        }

        /*
        public function enqueue_hide_seek_search_library() {
            wp_enqueue_script('jquery-hideseek', plugin_dir_url( __FILE__ ) . 'assets-pro/jquery.hideseek.js', array( 'jquery' ), '1.0.0', true  );
        }
        */



        /**
         * routines to run after the plugin is activated.
         */
        public static function post_snippet_pro_activated() {

            /**Create DB Table, if not already */
            new \PostSnippets\DBTable();


        }

        /**
         * routines to run to check whether the plugin is activated .
         */
        public static function post_snippet_pro_update_check() {

            $current_plugin_verion = get_option( self::VERSION_KEY );
            $current_db_version = get_option( 'post_snippets_db_version', get_option( 'psp_db_version', '' ) );
            $target_db_version = \PostSnippets\DBTable::DB_VERSION;

            if ( ! $current_plugin_verion || version_compare( $current_plugin_verion, POST_SNIPPETS_VERSION, '<' ) || version_compare( (string) $current_db_version, $target_db_version, '<' ) ) {

                /**Create or update DB Table */
                new \PostSnippets\DBTable();
                update_option( self::VERSION_KEY, POST_SNIPPETS_VERSION );
            }

        }

        /**
         * Read an option, copying a legacy short-prefix option forward once.
         *
         * @param string $key        Current option name.
         * @param string $legacy_key Previous option name.
         * @param mixed  $default    Value when neither option exists.
         * @return mixed
         */
        /**
         * Admin page slug for the current request.
         *
         * Uses the slug WordPress already resolved for this admin screen.
         *
         * @return string
         */
        public static function current_page_slug() {
            global $plugin_page;

            if ( is_string( $plugin_page ) && '' !== $plugin_page ) {
                return sanitize_key( $plugin_page );
            }

            if ( function_exists( 'get_current_screen' ) ) {
                $screen = get_current_screen();
                if ( is_object( $screen ) && is_string( $screen->id ) && preg_match( '/(post-snippets(?:-edit(?:-css|-js)?)?)$/', $screen->id, $matches ) ) {
                    return sanitize_key( $matches[1] );
                }
            }

            return '';
        }

        public static function migrate_option( $key, $legacy_key, $default = false ) {
            $value = get_option( $key, null );
            if ( null !== $value ) {
                return $value;
            }

            $legacy = get_option( $legacy_key, null );
            if ( null === $legacy ) {
                return $default;
            }

            update_option( $key, $legacy );
            delete_option( $legacy_key );

            return $legacy;
        }

        public function enqueue_ai_chatbot_script( $hook = '' ) {
            $page = self::current_page_slug();
            $allowed_pages = array( 'post-snippets-edit', 'post-snippets-edit-css', 'post-snippets-edit-js', 'post-snippets-chatbot' );

            if ( ! in_array( $page, $allowed_pages, true ) && false === strpos( (string) $hook, 'post-snippets-edit' ) && false === strpos( (string) $hook, 'post-snippets-chatbot' ) ) {
                return;
            }
            wp_register_script( 'post-snippets-chatbot', plugins_url( '/assets/chatbot-script.js', \PostSnippets::FILE ), array( 'jquery' ), POST_SNIPPETS_VERSION, true );
            wp_localize_script(
                'post-snippets-chatbot',
                'postSnippetsChatbot',
                array(
                    'ajaxurl'   => admin_url( 'admin-ajax.php' ),
                    'nonce' => wp_create_nonce( 'post_snippets_chatbot' ),
                    'settings_url' => admin_url( 'options-connectors.php' )
                )
            );

            wp_enqueue_script( 'post-snippets-chatbot' );
        }

    }
    add_action( 'plugins_loaded', array( 'PostSnippets', 'getInstance' ) );
    add_action( 'init', array( 'PostSnippets', 'post_snippet_pro_update_check' ), 20 ); /**Check For Version and Update Accordingly */

    /**
     * Load all of the necessary class files for the plugin
     */
    spl_autoload_register( 'PostSnippets::autoload' );

    register_activation_hook( __FILE__, array( 'PostSnippets', 'post_snippet_pro_activated' ) );



}