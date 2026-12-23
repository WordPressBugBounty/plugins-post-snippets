<?php
namespace PostSnippets;

if ( ! defined( 'ABSPATH' ) ) exit;

class DBTable{

    /**
     * Schema version stored in the post_snippets_db_version option.
     *
     * Bump this when CREATE TABLE definitions change so dbDelta runs once,
     * then is skipped on subsequent requests.
     */
    const DB_VERSION = '1.3';

    public $post_snippets_db_version = self::DB_VERSION;

    function __construct() {

        $stored_version = get_option( 'post_snippets_db_version', '' );
        if ( '' === (string) $stored_version ) {
            $stored_version = get_option( 'psp_db_version', '' );
            if ( '' !== (string) $stored_version ) {
                update_option( 'post_snippets_db_version', $stored_version );
                delete_option( 'psp_db_version' );
            }
        }

        if ( (string) $stored_version === self::DB_VERSION ) {
            return;
        }

        $this->create_db_table();
        $this->remove_groups();

        self::update_db_table_previous( get_option(\PostSnippets::OPTION_KEY) );  /**Update table with previous version snippets, for backward compatibility */

    }    
    
    function create_db_table(){
        
        global $wpdb;
            $post_snippets_cache_generation = wp_cache_get( 'post_snippets_generation', 'post_snippets' );
            if ( false === $post_snippets_cache_generation ) {
                $post_snippets_cache_generation = '1';
                wp_cache_set( 'post_snippets_generation', $post_snippets_cache_generation, 'post_snippets' );
            }

        $snippets_table_name = $wpdb->prefix . \PostSnippets::TABLE_NAME;

        $charset_collate = $wpdb->get_charset_collate();        
        
        $sql = "CREATE TABLE $snippets_table_name (
            ID bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            snippet_title text NOT NULL,
            snippet_content longtext NOT NULL,
            snippet_date datetime DEFAULT '0000-00-00 00:00:00' NOT NULL,
            snippet_vars longtext NOT NULL,
            snippet_desc longtext NOT NULL,
            snippet_status smallint(11) unsigned NOT NULL,
            snippet_shortcode smallint(11) unsigned NOT NULL,
            snippet_php smallint(11) unsigned NOT NULL,
            snippet_wptexturize smallint(11) unsigned NOT NULL,
            snippet_rawhtml smallint(11) unsigned NOT NULL DEFAULT 1,
            PRIMARY KEY  (ID)
        ) $charset_collate;";

        require_once( ABSPATH . 'wp-admin/includes/upgrade.php' );
        dbDelta( $sql );
    
        update_option( 'post_snippets_db_version', self::DB_VERSION );
        delete_option( 'psp_db_version' );
    }

    /**
     * Groups belong to Pro. Drop the free copy of that table and column.
     *
     * @return void
     */
    function remove_groups(){

        global $wpdb;
            $post_snippets_cache_generation = wp_cache_get( 'post_snippets_generation', 'post_snippets' );
            if ( false === $post_snippets_cache_generation ) {
                $post_snippets_cache_generation = '1';
                wp_cache_set( 'post_snippets_generation', $post_snippets_cache_generation, 'post_snippets' );
            }

        $snippets_table = $wpdb->prefix . \PostSnippets::TABLE_NAME;
        $groups_table = $wpdb->prefix . 'pspro_groups';

        wp_cache_flush_group( 'post_snippets' );
        $wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $groups_table ) );

        $column = $wpdb->get_var( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $snippets_table, 'snippet_group' ) );
        if ( $column ) {
            wp_cache_flush_group( 'post_snippets' );
        $wpdb->query( $wpdb->prepare( 'ALTER TABLE %i DROP COLUMN snippet_group', $snippets_table ) );
        }
    }

    
    
    public static function update_db_table_previous( $snippets, $old_import = false ){

        global $wpdb;
            $post_snippets_cache_generation = wp_cache_get( 'post_snippets_generation', 'post_snippets' );
            if ( false === $post_snippets_cache_generation ) {
                $post_snippets_cache_generation = '1';
                wp_cache_set( 'post_snippets_generation', $post_snippets_cache_generation, 'post_snippets' );
            }
        
        $table_name = $wpdb->prefix . \PostSnippets::TABLE_NAME;

        // $wpdb->show_errors();
        // $wpdb->print_error();

        $count = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table_name ) );

        if (!empty($snippets) && $count == 0 || $old_import) {

            foreach ($snippets as $snippet) {

                $snippet_php = PSallSnippets::get_snippet_php($snippet["php"]);

                if ( ! \PostSnippets::current_user_can_import_snippet_type( $snippet_php ) ) {
                    continue;
                }

                // Sanitize snippet content before inserting
                $snippet_content = Edit::sanitize_snippet_content(
                    $snippet["snippet"] ?? '', 
                    $snippet_php
                );

                $snippet_added = wp_cache_flush_group( 'post_snippets' );
                $wpdb->insert(
                    $table_name,
                    array(
                        'snippet_title'         => Edit::filter_snippet_title( $snippet["title"] ?? '' ),
                        'snippet_content'       => $snippet_content,
                        'snippet_date'          => current_time( 'mysql' ),
                        'snippet_vars'          => Edit::filter_snippet_vars( $snippet['vars'] ?? '' ),
                        'snippet_desc'          => sanitize_textarea_field( $snippet["description"] ?? '' ),
                        'snippet_status'        => 1,     //Enabled by default
                        'snippet_shortcode'     => ( ($snippet["shortcode"]      ?? 0 ) == 1 ) ? 1 : 0,
                        'snippet_php'           => $snippet_php,
                        'snippet_wptexturize'   => ( ($snippet["wptexturize"]    ?? 0 ) == 1 ) ? 1 : 0,
                        'snippet_rawhtml'       => 1,
                    ) 
                );

            }        
        }
    }
}