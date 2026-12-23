<?php
namespace PostSnippets;

if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Post Snippets All Snippets Table.
 *
 * Class to view list of all Snippets extending WP_List_Table class.
 *
 */
if (class_exists('PostSnippets')) {

    if (!class_exists('WP_List_Table')) {
        require_once(ABSPATH . 'wp-admin/includes/class-wp-list-table.php');
    }

    class PSallSnippets extends \WP_List_Table
    {

        /**
         * Generates the table navigation above or bellow the table 
         * 
         * @param string $which 
         * @return void
         */


        function display_tablenav($which)
        {
            ?>
            <div class="tablenav <?php echo esc_attr($which); ?>">

                <div class="alignleft actions bulkactions">
                    <?php $this->bulk_actions($which); ?>
                </div>
                <?php
                $this->extra_tablenav($which);
                $this->pagination($which);
                ?>
                <br class="clear" />
            </div>
            <?php

        }



        function column_snippet_title($item)
        {  //function name is array key of the column

            $snippet_status = ($item['snippet_status'] == esc_attr__('Active', 'post-snippets') ? esc_attr__('Deactivate', 'post-snippets') : esc_attr__('Activate', 'post-snippets'));

            $action_nonce = wp_create_nonce('ps-snippets-hover-trigger_' . $item['ID']);

            $page = Edit::get_snippet_page($item['snippet_php']);

            $actions = array();

            if ( \PostSnippets::current_user_can_modify_snippet( $item['ID'] ) ) {
                $actions = array(
                    'edit' => sprintf('<a href="?page=%s&action=%s&snippet=%s&_wpnonce=%s">%s</a>', esc_attr($page), 'edit', $item['ID'], $action_nonce, esc_attr__('Edit', 'post-snippets')),
                    'delete' => sprintf('<button class="link_style_button red" type=%s name=%s value=%s>%s</button>', esc_attr('submit'), 'delete', $item['ID'], esc_attr__('Delete', 'post-snippets')),
                    'status' => sprintf('<button class="link_style_button" type=%s name=%s value=%s>%s</button>', esc_attr('submit'), sanitize_title($snippet_status), $item['ID'], $snippet_status),
                    'duplicate' => sprintf('<button class="link_style_button" type=%s name=%s value=%s>%s</button>', esc_attr('submit'), 'duplicate', $item['ID'], esc_attr__('Duplicate', 'post-snippets')),
                );
            }

            return sprintf( '%1$s %2$s', esc_html( $item['snippet_title'] ), $this->row_actions( $actions ) );
        }


        function get_bulk_actions()
        {   //Bulk Action Dropdown
            $actions = array(
                'enable' => esc_attr__('Enable', 'post-snippets'),
                'disable' => esc_attr__('Disable', 'post-snippets'),
                'delete' => esc_attr__('Delete', 'post-snippets'),
            );
            return $actions;
        }

        function column_cb($item)
        {     //Checkbox column
            return sprintf(
                '<input type="checkbox" name="snippets[]" value="%s" class="post-snippet-table-individual-checkbox"/>',
                $item['ID']
            );
        }

        /**This will add vals to table class */
        function __construct()
        {
            parent::__construct(array(
                'singular' => 'psp_all_snippet', //Singular label
                'plural' => 'psp_all_snippets', //plural label, also this well be one of the table css class
                //    'ajax'   => false //We won't support Ajax for this table
            ));
        }


        /**
         * Add extra markup in the toolbars before or after the list
         * @param string $which, helps you decide if you add the markup after (bottom) or before (top) the list
         */
        /**
         * Status filter from the list table. Empty when no filter is selected.
         *
         * @return string
         */
        private static function filter_status() {
            $status = sanitize_text_field( (string) filter_input( INPUT_GET, 'status', FILTER_UNSAFE_RAW ) );
            return ( '0' === $status || '1' === $status ) ? $status : '';
        }

        function extra_tablenav($which)
        {

            if ($which == "top") {
                //The code that goes before the table is here
                ?>

                <div class="alignleft actions">
                    <label class="screen-reader-text"
                        for="filter_by_status"><?php esc_html_e('Filter by status', 'post-snippets') ?></label>
                    <select name="status" id="filter_by_status" class="postform">
                        <option value="-1"> <?php esc_html_e('Select Status', 'post-snippets') ?></option>
                        <option value="1" <?php echo esc_attr( ( '1' === self::filter_status() ) ? ' selected' : '' ); ?>>
                            <?php esc_html_e('Active', 'post-snippets') ?></option>
                        <option value="0" <?php echo esc_attr( ( '0' === self::filter_status() ) ? ' selected' : '' ); ?>>
                            <?php esc_html_e('Inactive', 'post-snippets') ?></option>
                    </select>
                    <input type="submit" name="status_filter_action" id="post-query-submit" class="button action"
                        value="<?php esc_attr_e('Filter', 'post-snippets') ?>">

                </div>

                <?php
            }
        }


        /**
         * Prepare the items for the table to process
         *
         * @return Void
         */
        public function prepare_items()
        {

            $this->trigger_hover_action();
            $this->process_bulk_action();
            $this->process_bulk_upload();

            global $wpdb;
            $post_snippets_cache_generation = wp_cache_get( 'post_snippets_generation', 'post_snippets' );
            if ( false === $post_snippets_cache_generation ) {
                $post_snippets_cache_generation = '1';
                wp_cache_set( 'post_snippets_generation', $post_snippets_cache_generation, 'post_snippets' );
            }

            $table_name = $wpdb->prefix . \PostSnippets::TABLE_NAME;

            // $snippets_query = $this->process_bulk_filter($table_name);

            // $snippets = $wpdb->get_results($wpdb->prepare($snippets_query, NULL), ARRAY_A );

            $snippets = $this->process_bulk_filter($table_name);

            if (!empty($snippets) && $snippets != NULL) {

                $data = $snippets;

                foreach ($data as $key => $value) {

                    $data[$key]['snippet_status'] = ($data[$key]['snippet_status'] == 1 ? esc_attr__('Active', 'post-snippets') : esc_attr__('InActive', 'post-snippets'));
                    $date = $data[$key]['snippet_date'];
                    $createDate = new \DateTime($date);
                    $data[$key]['snippet_date'] = $createDate->format('d-m-Y');

                    unset($data[$key]['snippet_content']);    /**No need for Snippet Content */
                    unset($data[$key]['snippet_vars']);    /**No need for Snippet Vars on List Table */

                    $data[$key]['snippet_desc'] = esc_html(stripslashes($data[$key]['snippet_desc']));
                }

                usort($data, array(&$this, 'sort_data'));   //sort_data is a function, use database related function

                $perPage = $this->get_items_per_page('psp_snippets_per_page', 10);
                $currentPage = $this->get_pagenum();
                $totalItems = count($data);

                $this->set_pagination_args(array(
                    'total_items' => $totalItems,
                    'per_page' => $perPage
                ));

                $data = array_slice($data, (($currentPage - 1) * $perPage), $perPage);

                $this->items = $data;

            }

            $columns = $this->get_columns();
            $hidden = $this->get_hidden_columns();
            $sortable = $this->get_sortable_columns();

            $this->_column_headers = array($columns, $hidden, $sortable);

        }

        /**
         * Override the parent columns method. Defines the columns to use in your listing table
         *
         * @return Array
         */
        public function get_columns()
        {
            $columns = array(
                'cb' => '<input type="checkbox" />',
                // 'id'          => 'ID',
                'snippet_title' => esc_attr__('Title', 'post-snippets'),
                'snippet_desc' => esc_attr__('Description', 'post-snippets'),
                'snippet_status' => esc_attr__('Status', 'post-snippets'),
                'snippet_date' => esc_attr__('Date', 'post-snippets'),

            );

            return $columns;
        }

        /**
         * Define which columns are hidden
         *
         * @return Array
         */
        public function get_hidden_columns()
        {
            return array();
        }

        /**
         * Define the sortable columns
         *
         * @return Array
         */
        public function get_sortable_columns()
        {
            return array('snippet_title' => array('snippet_title', false));
        }

        /**
         * Define what data to show on each column of the table
         *
         * @param  Array $item        Data
         * @param  String $column_name - Current column name
         *
         * @return Mixed
         */
        public function column_default($item, $column_name)
        {
            switch ($column_name) {
                case 'ID':
                case 'snippet_title':
                case 'snippet_desc':
                case 'snippet_status':
                case 'snippet_date':
                    $content = $this->col_content_short_length($item[$column_name]);
                    return $content;

                default:
                    return '';
            }
        }

        /**
         * @param $col : column content
         *
         * @return content Short Content
         */
        public function col_content_short_length($col)
        {
            $content = str_replace(array("\r\n", "\r", "\n"), "[BR]", htmlspecialchars($col));
            $content = mb_strimwidth($content, 0, 100, " ...");
            return $content;
        }

        /**
         * Allows you to sort the data by the variables set in the $_GET
         *
         * @return Mixed
         */
        private function sort_data($a, $b)
        {
            // Set defaults
            $orderby = 'snippet_title';
            $order = 'asc';

            // If orderby is set, use this as the sort column
            $requested_orderby = sanitize_key( (string) filter_input( INPUT_GET, 'orderby', FILTER_UNSAFE_RAW ) );
            if ( in_array( $requested_orderby, array( 'ID', 'snippet_title', 'snippet_desc', 'snippet_status', 'snippet_date' ), true ) ) {
                $orderby = $requested_orderby;
            }

            // If order is set use this as the order
            $requested_order = sanitize_key( (string) filter_input( INPUT_GET, 'order', FILTER_UNSAFE_RAW ) );
            if ( 'desc' === $requested_order ) {
                $order = 'desc';
            }


            $result = strcmp($a[$orderby], $b[$orderby]);

            if ($order === 'asc') {
                return $result;
            }

            return -$result;
        }


        /**
         * Trigger Actions from the Hovering Actions section
         *
         * @return NULL
         */
        private function trigger_hover_action()
        {

            if (isset($_REQUEST['delete'])) {

                check_admin_referer('pspro_all_snippets', 'pspro_all_snippets_nonce');

                $snippet_id = intval($_REQUEST['delete']);

                if ( ! \PostSnippets::current_user_can_modify_snippet( $snippet_id ) ) {
                    printf('<div class="notice notice-error is-dismissible"><p>%s..</p></div>', esc_html__('There has been an Error', 'post-snippets'));
                } elseif ($this->delete_snippet($snippet_id)) {
                    printf('<div class="notice notice-success is-dismissible"><p>%s..</p></div>', esc_html__('Snippet Deleted', 'post-snippets'));
                } else {
                    printf('<div class="notice notice-error is-dismissible"><p>%s..</p></div>', esc_html__('There has been an Error', 'post-snippets'));
                }

            } elseif (isset($_REQUEST['deactivate'])) {    /**if it needs to be deactivate */

                check_admin_referer('pspro_all_snippets', 'pspro_all_snippets_nonce');

                $snippet_id = intval($_REQUEST['deactivate']);

                if ( ! \PostSnippets::current_user_can_modify_snippet( $snippet_id ) ) {
                    printf('<div class="notice notice-error is-dismissible"><p>%s..</p></div>', esc_html__('There has been an Error', 'post-snippets'));
                } elseif ($this->change_snippet_status($snippet_id, 0)) {
                    printf('<div class="notice notice-success is-dismissible"><p>%s..</p></div>', esc_html__('Snippet Deactivated', 'post-snippets'));
                } else {
                    printf('<div class="notice notice-error is-dismissible"><p>%s..</p></div>', esc_html__('There has been an Error', 'post-snippets'));
                }
            } elseif (isset($_REQUEST['activate'])) {    /**if it needs to be activated */

                check_admin_referer('pspro_all_snippets', 'pspro_all_snippets_nonce');

                $snippet_id = intval($_REQUEST['activate']);

                if ( ! \PostSnippets::current_user_can_modify_snippet( $snippet_id ) ) {
                    printf('<div class="notice notice-error is-dismissible"><p>%s..</p></div>', esc_html__('There has been an Error', 'post-snippets'));
                } elseif ($this->change_snippet_status($snippet_id, 1)) {
                    printf('<div class="notice notice-success is-dismissible"><p>%s..</p></div>', esc_html__('Snippet Activated', 'post-snippets'));
                } else {
                    printf('<div class="notice notice-error is-dismissible"><p>%s..</p></div>', esc_html__('There has been an Error', 'post-snippets'));
                }
            } elseif (isset($_REQUEST['duplicate'])) {      /**If duplicate is clicked */

                check_admin_referer('pspro_all_snippets', 'pspro_all_snippets_nonce');

                $snippet_id = intval($_REQUEST['duplicate']);

                if ( ! \PostSnippets::current_user_can_modify_snippet( $snippet_id ) ) {
                    printf('<div class="notice notice-error is-dismissible"><p>%s..</p></div>', esc_html__('There has been an Error', 'post-snippets'));
                } elseif ($this->duplicate_snippet($snippet_id)) {
                    printf('<div class="notice notice-success is-dismissible"><p>%s..</p></div>', esc_html__('Snippet Duplicated', 'post-snippets'));
                } else {
                    printf('<div class="notice notice-error is-dismissible"><p>%s..</p></div>', esc_html__('There has been an Error', 'post-snippets'));
                }
            }
        }

        /**
         * Delete Snippet from the Hovering Actions section
         *
         * @return NULL
         */
        private function delete_snippet($snippet_id)
        {

            global $wpdb;
            $post_snippets_cache_generation = wp_cache_get( 'post_snippets_generation', 'post_snippets' );
            if ( false === $post_snippets_cache_generation ) {
                $post_snippets_cache_generation = '1';
                wp_cache_set( 'post_snippets_generation', $post_snippets_cache_generation, 'post_snippets' );
            }
            $table_name = $wpdb->prefix . \PostSnippets::TABLE_NAME;

            wp_cache_flush_group( 'post_snippets' );
            if ( $wpdb->delete( $table_name, array( 'ID' => $snippet_id ), array( '%d' ) ) ) {
                return true;
            }

        }



        /**
         * Change Snippet Status from the Hovering Actions section
         * 
         * @param  Array|Int    $snippet_ids     Snippets ID Array or Int
         * @param  Int          $action         Whether to activate(1) or deactivate(0)
         *
         * @return Boolean
         */
        private function change_snippet_status($snippet_ids, $action)
        {

            global $wpdb;
            $post_snippets_cache_generation = wp_cache_get( 'post_snippets_generation', 'post_snippets' );
            if ( false === $post_snippets_cache_generation ) {
                $post_snippets_cache_generation = '1';
                wp_cache_set( 'post_snippets_generation', $post_snippets_cache_generation, 'post_snippets' );
            }
            $table_name = $wpdb->prefix . \PostSnippets::TABLE_NAME;

            if (!is_array($snippet_ids)) {

                $snippet_ids = array($snippet_ids);

            }

            $success = true;

            foreach ($snippet_ids as $key => $snippet_id) {
                $snippet_id = intval($snippet_id);
                $snippet_status = $wpdb->get_var( $wpdb->prepare( 'SELECT snippet_status FROM %i WHERE ID = %d', $table_name, $snippet_id ) );

                if ($action == 1 && $snippet_status != 1) {    /**If its Already Active, Skip */

                    $res = $this->update_snippet_status($snippet_id, $action, $table_name, $wpdb);
                    if ($res === false) {
                        $success = false;
                    }
                } elseif ($action == 0 && $snippet_status != 0) {    /**If its Already InActive, Skip */

                    $res = $this->update_snippet_status($snippet_id, $action, $table_name, $wpdb);
                    if ($res === false) {
                        $success = false;
                    }
                }
            }

            return $success;
        }


        /**
         * Change Snippet Status from the Hovering Actions section
         * 
         * @param  Int    $snippet_id     Snippets ID
         * @param  Int    $action         Whether to activate(1) or deactivate(0)
         *
         * @return Int|Bool
         */
        private function update_snippet_status($snippet_id, $action, $table_name, $wpdb)
        {

            $status_updated = wp_cache_flush_group( 'post_snippets' );
            $wpdb->update(
                $table_name,
                array(              /**Data to be updated */
                    'snippet_status' => $action,
                ),
                array(                      /**Where Coulum = ? */
                    'ID' => $snippet_id,
                ),
                array(                      /**Data Format, %d or %s */
                    '%d'
                ),
                array(                      /**Where Format, %d or %s */
                    '%d'
                )
            );

            return $status_updated;

        }


        /**
         * Duplicate Snippet from the Hovering Actions section
         *
         * @return NULL
         */
        public static function duplicate_snippet($snippet_id)
        {

            global $wpdb;
            $post_snippets_cache_generation = wp_cache_get( 'post_snippets_generation', 'post_snippets' );
            if ( false === $post_snippets_cache_generation ) {
                $post_snippets_cache_generation = '1';
                wp_cache_set( 'post_snippets_generation', $post_snippets_cache_generation, 'post_snippets' );
            }
            $table_name = $wpdb->prefix . \PostSnippets::TABLE_NAME;

            $current_time = current_time( 'mysql' );
            $snippet_id   = absint( $snippet_id );

            if ( ! \PostSnippets::current_user_can_modify_snippet( $snippet_id ) ) {
                return false;
            }

            $snippet_title = $wpdb->get_var( $wpdb->prepare( 'SELECT snippet_title FROM %i WHERE ID = %d', $table_name, $snippet_id ) );
            $snippet_title = Edit::number_duplicate_snippet_title( (string) $snippet_title );
            $snippet_title = trim( $snippet_title );

            $data = wp_cache_flush_group( 'post_snippets' );
            $wpdb->query(
                $wpdb->prepare(
                    "INSERT INTO %i
                    (snippet_title,
                     snippet_content,
                     snippet_date,
                     snippet_vars,
                     snippet_desc,
                     snippet_status,
                     snippet_shortcode,
                     snippet_php,
                     snippet_wptexturize)
                     SELECT
                     %s,
                     snippet_content,
                     %s,
                     snippet_vars,
                     snippet_desc,
                     snippet_status,
                     snippet_shortcode,
                     snippet_php,
                     snippet_wptexturize
                     FROM %i WHERE ID = %d",
                    $table_name,
                    $snippet_title,
                    $current_time,
                    $table_name,
                    $snippet_id
                )
            );


            if ($data) {
                return true;
            }

        }

        /**
         * Process Bulk Action
         *
         * @return NULL
         */
        private function process_bulk_action()
        {

            $action = $this->current_action();
            $snippet_ids = array();

            if (isset($_REQUEST['snippets']) && is_array($_REQUEST['snippets'])) {
                $snippet_ids = array_values(array_unique(array_filter(array_map('absint', wp_unslash($_REQUEST['snippets'])))));
            }

            if ($action && !empty($snippet_ids)) {

                check_admin_referer('pspro_all_snippets', 'pspro_all_snippets_nonce');

                $snippet_ids = array_values( array_filter( $snippet_ids, array( '\PostSnippets', 'current_user_can_modify_snippet' ) ) );

                if ( empty( $snippet_ids ) ) {
                    printf('<div class="notice notice-error is-dismissible"><p>%s..</p></div>', esc_html__('There has been an Error', 'post-snippets'));
                    return;
                }

                if ($action == 'enable') {

                    if ($this->change_snippet_status($snippet_ids, 1)) {
                        printf('<div class="notice notice-success is-dismissible"><p>%s..</p></div>', esc_html__('Snippets Activated', 'post-snippets'));
                    } else {
                        printf('<div class="notice notice-error is-dismissible"><p>%s..</p></div>', esc_html__('There has been an Error', 'post-snippets'));
                    }

                } elseif ($action == 'disable') {

                    if ($this->change_snippet_status($snippet_ids, 0)) {
                        printf('<div class="notice notice-success is-dismissible"><p>%s..</p></div>', esc_html__('Snippets Deactivated', 'post-snippets'));
                    } else {
                        printf('<div class="notice notice-error is-dismissible"><p>%s..</p></div>', esc_html__('There has been an Error', 'post-snippets'));
                    }

                } elseif ($action == 'delete') {

                    $has_error = false;
                    foreach ($snippet_ids as $snippet_id) {
                        if (!$this->delete_snippet($snippet_id)) {
                            $has_error = true;
                        }
                    }

                    if (!$has_error) {
                        printf('<div class="notice notice-success is-dismissible"><p>%s..</p></div>', esc_html__('Snippets Deleted', 'post-snippets'));
                    } else {
                        printf('<div class="notice notice-error is-dismissible"><p>%s..</p></div>', esc_html__('There has been an Error', 'post-snippets'));
                    }

                }

            }

        }

        /**
         * Process Bulk Filter
         * 
         *
         * @return NULL
         */
        private function process_bulk_filter($table_name)
        {

            global $wpdb;
            $post_snippets_cache_generation = wp_cache_get( 'post_snippets_generation', 'post_snippets' );
            if ( false === $post_snippets_cache_generation ) {
                $post_snippets_cache_generation = '1';
                wp_cache_set( 'post_snippets_generation', $post_snippets_cache_generation, 'post_snippets' );
            }

            if ( null !== filter_input( INPUT_GET, 'status_filter_action', FILTER_UNSAFE_RAW ) ) {

                check_admin_referer('pspro_all_snippets', 'pspro_all_snippets_nonce');

                $status_filter = sanitize_text_field( (string) filter_input( INPUT_GET, 'status', FILTER_UNSAFE_RAW ) );

                if ( '0' === $status_filter || '1' === $status_filter ) {

                    return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE snippet_status = %d', $table_name, (int) $status_filter ), ARRAY_A );

                } else {
                    return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i', $table_name ), ARRAY_A );
                }
            } else {
                // return "SELECT * FROM $table_name";     //Get all Snippets
                return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i', $table_name ), ARRAY_A );
            }
        }



        /**
         * Process Bulk Upload
         * 
         *
         * @return NULL
         */
        private function process_bulk_upload()
        {

            if (isset($_REQUEST['psp_upload_selected']) && isset($_REQUEST['snippets']) && is_array($_REQUEST['snippets']) && !empty($_REQUEST['snippets'])) {

                check_admin_referer('pspro_all_snippets', 'pspro_all_snippets_nonce');

            }
        }

        public static function get_all_snippets_gutenberg()
        {

            global $wpdb;
            $post_snippets_cache_generation = wp_cache_get( 'post_snippets_generation', 'post_snippets' );
            if ( false === $post_snippets_cache_generation ) {
                $post_snippets_cache_generation = '1';
                wp_cache_set( 'post_snippets_generation', $post_snippets_cache_generation, 'post_snippets' );
            }

            $table_name = $wpdb->prefix . \PostSnippets::TABLE_NAME;

            $all_snippets = $wpdb->get_results( $wpdb->prepare( 'SELECT ID, snippet_title, snippet_vars FROM %i WHERE snippet_status = %d AND snippet_php != %d AND snippet_php != %d', $table_name, 1, 2, 3 ), ARRAY_A );

            $snippet_list = array();

            if (!empty($all_snippets)) {
                foreach ($all_snippets as $snippet) {
                    if (array_key_exists("ID", $snippet) && array_key_exists("snippet_title", $snippet)) {
                        $snippet_list[(string) $snippet["ID"]] =
                            array(
                                'snippet_title' => $snippet["snippet_title"],
                                'snippet_vars' => Shortcode::filterVars($snippet["snippet_vars"])
                            );
                    }
                }
            }

            // Cast so JSON is {} when empty, not []. The block reads all_snippets.all_snippets.data.
            return (object) $snippet_list;

        }

        public static function render_block_content($attributes)
        {

            if (empty($attributes)) {
                return;
            }

            global $wpdb;
            $post_snippets_cache_generation = wp_cache_get( 'post_snippets_generation', 'post_snippets' );
            if ( false === $post_snippets_cache_generation ) {
                $post_snippets_cache_generation = '1';
                wp_cache_set( 'post_snippets_generation', $post_snippets_cache_generation, 'post_snippets' );
            }
            $table_name = $wpdb->prefix . \PostSnippets::TABLE_NAME;
            $atts = array();
            $snippet = '';

            //Backward Compatibility, getting Snippet ID From Name
            if (!isset($attributes["snippetID"]) && isset($attributes["snippet"])) {

                $particular_snippets = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE snippet_title = %s AND snippet_status = 1', $table_name, $attributes['snippet'] ), ARRAY_A );

                if (!empty($particular_snippets)) {

                    $snippet = array();
                    foreach ($particular_snippets as $particular_snippet) {   /**Multiple Snippets of Similar Name (Case Sensitive) */

                        if (strcmp($particular_snippet['snippet_title'], $attributes["snippet"]) == 0 && !empty($particular_snippet)) {
                            $snippet = $particular_snippet;
                            if (isset($attributes['vars']) && !empty($attributes['vars'])) {
                                //for backward compatibility for variables
                                $atts_value = explode("=", $attributes['vars']);
                                if (isset($atts_value[0]) && isset($atts_value[1])) {
                                    $atts[$atts_value[0]] = $atts_value[1];
                                }
                            }
                            break;
                        }
                    }
                }
            } elseif (isset($attributes["snippetID"]) && is_numeric($attributes["snippetID"])) {

                $snippet_id = intval($attributes["snippetID"]);

                $snippet = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE ID = %d AND snippet_status = 1', $table_name, $snippet_id ), ARRAY_A );

                if (!empty($snippet)) {
                    $snippet = $snippet[0];
                }

                $atts = $attributes["snippetVars"] ?? [];

                if (!empty($atts) || is_array($atts)) {     /**Removing Empty Arrays, so that they get default Vals(snippet_vars) */
                    foreach ($atts as $key => $att) {
                        if (empty($att)) {
                            unset($atts[$key]);
                        }
                    }
                }

            } else {
                return;
            }

            return Shortcode::evaluateSnippet($snippet, $atts);

        }

        public static function get_snippet_php($php)
        {

            if (empty($php)) {
                return 0;
            }

            if (in_array($php, array(0, 1, 2, 3))) {
                return $php;
            }

            return 0;

        }



        public static function run_snippets($snippets)
        {

            if (empty($snippets)) {
                return;
            }

            foreach ($snippets as $snippet) {

                if ($snippet['snippet_php'] == 2 && !empty($snippet['snippet_content'])) {
                    $js = preg_replace( '#</?script[^>]*>#i', '', stripslashes( $snippet['snippet_content'] ) );
                    $js = str_ireplace( '</script', '', $js );
                    wp_print_inline_script_tag( $js );
                } elseif ($snippet['snippet_php'] == 3 && !empty($snippet['snippet_content'])) {
                    $css = wp_strip_all_tags( stripslashes( $snippet['snippet_content'] ) );
                    $css = str_ireplace( '</style', '', $css );
                    echo wp_kses(
                        '<style>' . $css . '</style>',
                        array(
                            'style' => array(),
                        )
                    );
                }

            }


        }

        public static function run_admin_js_css()
        {

            $freemius_admin = sanitize_text_field( (string) filter_input( INPUT_GET, '_fs_blog_admin', FILTER_UNSAFE_RAW ) );
            if ( wp_doing_ajax() || '' !== $freemius_admin ) {
                return true;
            }

            global $wpdb;
            $post_snippets_cache_generation = wp_cache_get( 'post_snippets_generation', 'post_snippets' );
            if ( false === $post_snippets_cache_generation ) {
                $post_snippets_cache_generation = '1';
                wp_cache_set( 'post_snippets_generation', $post_snippets_cache_generation, 'post_snippets' );
            }
            $table_name = $wpdb->prefix . \PostSnippets::TABLE_NAME;

            if (is_admin()) {

                $wild = '%';
                $find = 'admin';
                $snippet_var_like = $wild . $wpdb->esc_like($find) . $wild;

                $snippets = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE (snippet_php = %d OR snippet_php = %d) AND snippet_vars LIKE %s AND snippet_status = 1', $table_name, 2, 3, $snippet_var_like ), ARRAY_A );

            }

            if (empty($snippets) || empty(array_filter($snippets))) {
                return;
            }

            self::run_snippets($snippets);


        }

        public static function run_frontend_header_js()
        {

            global $wpdb;
            $post_snippets_cache_generation = wp_cache_get( 'post_snippets_generation', 'post_snippets' );
            if ( false === $post_snippets_cache_generation ) {
                $post_snippets_cache_generation = '1';
                wp_cache_set( 'post_snippets_generation', $post_snippets_cache_generation, 'post_snippets' );
            }
            $table_name = $wpdb->prefix . \PostSnippets::TABLE_NAME;

            $wild = '%';
            $find = 'frontend';
            $snippet_var_like = $wild . $wpdb->esc_like($find) . $wild;
            $location_not_like = 'footer';
            $snippet_var_not_like = $wild . $wpdb->esc_like($location_not_like) . $wild;

            $snippets = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE (snippet_php = %d) AND snippet_status = 1 AND snippet_vars LIKE %s AND snippet_vars NOT LIKE %s', $table_name, 2, $snippet_var_like, $snippet_var_not_like ), ARRAY_A );

            $updated_snippets = self::filter_snippets_for_page($snippets, $location_not_like);

            // echo "<pre>";
            // print_r($updated_snippets);
            // echo "</pre>";

            // die("Debugging");

            self::run_snippets($updated_snippets);

        }

        public static function run_frontend_footer_js_css()
        {

            global $wpdb;
            $post_snippets_cache_generation = wp_cache_get( 'post_snippets_generation', 'post_snippets' );
            if ( false === $post_snippets_cache_generation ) {
                $post_snippets_cache_generation = '1';
                wp_cache_set( 'post_snippets_generation', $post_snippets_cache_generation, 'post_snippets' );
            }
            $table_name = $wpdb->prefix . \PostSnippets::TABLE_NAME;

            $wild = '%';
            $find = 'frontend';
            $snippet_var_like = $wild . $wpdb->esc_like($find) . $wild;
            $location_not_like = 'header';
            $snippet_var_not_like = $wild . $wpdb->esc_like($location_not_like) . $wild;

            $snippets = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE (snippet_php = %d OR snippet_php = %d) AND snippet_status = 1 AND snippet_vars LIKE %s AND snippet_vars NOT LIKE %s', $table_name, 2, 3, $snippet_var_like, $snippet_var_not_like ), ARRAY_A );

            $updated_snippets = self::filter_snippets_for_page($snippets, $location_not_like);

            // echo "<pre>";
            // print_r($updated_snippets);
            // echo "</pre>";

            // die("Debugging");

            self::run_snippets($updated_snippets);


        }


        public static function filter_snippets_for_page($snippets, $location = 'header')
        {

            if (empty($snippets)) {
                return;
            }

            $updated_snippets = array();

            foreach ($snippets as $snippet) {

                $snippets_vars = Shortcode::filterVars($snippet["snippet_vars"]);
                $snippets_vars_keys = array_keys($snippets_vars);

                if (in_array($location, $snippets_vars_keys) || !in_array('frontend', $snippets_vars_keys)) {
                    continue;
                }

                if (in_array('all_website', $snippets_vars_keys)) {
                    $updated_snippets[] = $snippet;
                }

                if (is_front_page() || is_home()) {

                    if (in_array('homepage', $snippets_vars_keys)) {
                        $updated_snippets[] = $snippet;
                    }
                }

                if (is_page()) {
                    if (in_array('all_pages', $snippets_vars_keys)) {
                        $updated_snippets[] = $snippet;
                    }
                }

                if (is_single()) {
                    if (in_array('all_posts', $snippets_vars_keys)) {
                        $updated_snippets[] = $snippet;
                    }
                }

                if (in_array('specific_page', $snippets_vars_keys)) {

                    $specific_page = $snippets_vars['specific_page'] ?? '';

                    if (!empty($specific_page) && is_numeric($specific_page) && (is_page($specific_page) || is_single($specific_page))) {

                        $updated_snippets[] = $snippet;

                    }
                }

            }

            return $updated_snippets;
        }
    }
}