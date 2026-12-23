<?php
namespace PostSnippets;

if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Post Snippets I/O.
 *
 * Class to handle import and export of Snippets.
 *
 */
class ImportExport
{
    protected static $FILE_JSON;
    const MAX_IMPORT_BYTES = 52428800;

    /**
     * Send an export download before the admin page renders.
     *
     * The JSON file is sent as the HTTP response and is not saved on the server.
     *
     * @return void
     */
    public static function maybe_send_export()
    {
        if (! self::user_can_export()) {
            return;
        }

        self::delete_legacy_export_files();

        $exporter = new self();

        if ( null !== filter_input( INPUT_POST, 'postsnippets_export', FILTER_UNSAFE_RAW ) ) {
            check_admin_referer('postsnippets_export', 'postsnippets_export_nonce');
            $exporter->send_export(null);
        }

        $selected_ids = filter_input( INPUT_GET, 'snippets', FILTER_DEFAULT, FILTER_REQUIRE_ARRAY );
        if (
            null !== filter_input( INPUT_GET, 'psp_download_selected', FILTER_UNSAFE_RAW )
            && is_array( $selected_ids )
        ) {
            check_admin_referer('pspro_all_snippets', 'pspro_all_snippets_nonce');
            $exporter->send_export( self::normalize_ids( $selected_ids ) );
        }

        if (
            null !== filter_input( INPUT_POST, 'download', FILTER_UNSAFE_RAW )
            && null !== filter_input( INPUT_POST, 'snippet', FILTER_UNSAFE_RAW )
        ) {
            $page = \PostSnippets::current_page_slug();
            $edit_pages = array(
                'post-snippets-edit',
                'post-snippets-edit-css',
                'post-snippets-edit-js',
            );
            if (in_array($page, $edit_pages, true)) {
                check_admin_referer('pspro_edit_snippet', 'pspro_edit_snippet_nonce');
                $exporter->send_export( array( absint( filter_input( INPUT_POST, 'snippet', FILTER_SANITIZE_NUMBER_INT ) ) ) );
            }
        }
    }

    /**
     * Export the given snippet IDs, or every snippet when $snippets_ids is empty.
     *
     * @param array|string $snippets_ids Snippet IDs, or a legacy "(1,2)" list.
     * @return void
     */
    public function exportSnippets($snippets_ids)
    {
        if (is_string($snippets_ids)) {
            preg_match_all('/\d+/', $snippets_ids, $matches);
            $snippets_ids = $matches[0];
        }

        $this->send_export(self::normalize_ids($snippets_ids));
    }

    /**
     * Export every snippet when the tools form is submitted.
     *
     * @return void
     */
    public function exportAllSnippets()
    {
        if (! isset($_POST['postsnippets_export'])) {
            return;
        }

        check_admin_referer('postsnippets_export', 'postsnippets_export_nonce');
        $this->send_export(null);
    }

    /**
     * Handles uploading of a JSON export and imports the snippets.
     *
     * The uploaded file is read from PHP's temporary file and is not stored.
     *
     * @return string HTML to handle the import
     */
    public function importSnippets()
    {
        $import =
            '<br/><br/><strong>' .
            esc_html__('Import', 'post-snippets') .
            '</strong><br/>';
        if (
            !isset($_FILES['postsnippets_import_file'])
            || empty($_FILES['postsnippets_import_file'])
        ) {
            $import .=
                '<p>' . esc_html__('Import snippets from a post-snippets-export.json file. Imported snippets will get added at the bottom.', 'post-snippets') .
                '</p>';
            $import .=
                '<p>' . esc_html__('Please make sure no snippets have duplicate titles.', 'post-snippets') .
                '</p>';
            $import .= '<form method="post" enctype="multipart/form-data">';
            $import .= wp_nonce_field('postsnippets_import', 'postsnippets_import_nonce', true, false);
            $import .= '<input type="file" name="postsnippets_import_file" accept=".json,application/json"/>';
            $import .=
                '<input type="submit" class="button" value="' .
                esc_attr__('Import Snippets', 'post-snippets') . '"/>';
            $import .= '</form>';
        } else {

            check_admin_referer('postsnippets_import', 'postsnippets_import_nonce');

            if (! self::user_can_export()) {
                $import .=
                    '<p><strong>' .
                    esc_html__('Snippets could not be imported:', 'post-snippets') .
                    ' ' .
                    esc_html__('Upload failed.', 'post-snippets') .
                    '</strong></p>';
                return $import;
            }

            $upload = self::uploaded_import_file();
            $snippets = self::read_uploaded_export( $upload );

            if (is_wp_error($snippets)) {
                $import .=
                    '<p><strong>' .
                    esc_html__('Snippets could not be imported:', 'post-snippets') .
                    ' ' .
                    esc_html($snippets->get_error_message()) .
                    '</strong></p>';
            } elseif (is_string($snippets) && $snippets !== '') {

                $snippets = apply_filters(
                    'post_snippets_import',
                    $snippets
                );

                $imported_snippets = self::decode_import($snippets);

                if (!empty($imported_snippets) && is_array($imported_snippets)) {

                    $import .= $this->importAllSnippets($imported_snippets);
                } else {
                    $import .=
                        '<p><strong>' .
                        esc_html__('Empty Snippets.', 'post-snippets') .
                        '</strong></p>';
                }
            } else {
                $import .=
                    '<p><strong>' .
                    esc_html__('Snippets could not be imported:', 'post-snippets') .
                    ' ' .
                    esc_html__('Upload failed.', 'post-snippets') .
                    '</strong></p>';
            }
        }
        return $import;
    }


    function importAllSnippets($imported_snippets)
    {

        global $wpdb;
            $post_snippets_cache_generation = wp_cache_get( 'post_snippets_generation', 'post_snippets' );
            if ( false === $post_snippets_cache_generation ) {
                $post_snippets_cache_generation = '1';
                wp_cache_set( 'post_snippets_generation', $post_snippets_cache_generation, 'post_snippets' );
            }
        $table_name = $wpdb->prefix . \PostSnippets::TABLE_NAME;
        $snippet_added = false;

        if (self::is_legacy_import($imported_snippets)) {  /**Old Exported Files, Backward Compatibility */

            $current_snippets_titles = $wpdb->get_results( $wpdb->prepare( 'SELECT snippet_title FROM %i', $table_name ), ARRAY_A );
            $current_snippets_titles = array_column($current_snippets_titles, "snippet_title");

            if (!empty($current_snippets_titles)) {     /**If there are any Existing Snippets */

                foreach ($imported_snippets as $imported_snippet) {

                    if (in_array($imported_snippet['title'], $current_snippets_titles)) {
                        //duplicate according to settings
                        $snippet_added = $this->duplicateSnippet($imported_snippet);

                    } else {   /**No Duplicate */
                        DBTable::update_db_table_previous(array($imported_snippet), true);
                        $snippet_added = true;
                    }
                }

            } else { /**There aren't any Existing Snippets */

                DBTable::update_db_table_previous($imported_snippets, true);
                $snippet_added = true;

            }

            if ($snippet_added) {
                return
                    '<p><strong>' .
                    esc_html__('Snippets Added Successfully.', 'post-snippets') .
                    '</strong></p>';
            } else {
                return
                    '<p><strong>' .
                    esc_html__('Snippets Not Added.', 'post-snippets') .
                    '</strong></p>';
            }

        }

        $current_snippets_titles = $wpdb->get_results( $wpdb->prepare( 'SELECT snippet_title FROM %i', $table_name ), ARRAY_A );
        $imported_snippets_titles = array_column($imported_snippets, 'snippet_title');
        $current_snippets_titles = array_column($current_snippets_titles, "snippet_title");

        if (!empty($current_snippets_titles)) {     /**If there are any Existing Snippets */

            foreach ($imported_snippets as $imported_snippet) {

                if (in_array($imported_snippet['snippet_title'], $current_snippets_titles)) {
                    //duplicate according to settings
                    $snippet_added = $this->duplicateSnippet($imported_snippet);
                } else {   /**No Duplicate */

                    $snippet_added = Edit::addImportedSnippet($imported_snippet);

                }
            }
        } else { /**There aren't any Existing Snippets */

            foreach ($imported_snippets as $imported_snippet) {

                $snippet_added = Edit::addImportedSnippet($imported_snippet);

            }
        }

        if ($snippet_added) {

            return
                '<p><strong>' .
                esc_html__('Snippets Added Successfully.', 'post-snippets') .
                '</strong></p>';

        } else {
            return
                '<p><strong>' .
                esc_html__('Snippets Not Added.', 'post-snippets') .
                '</strong></p>';

        }
    }

    public function duplicateSnippet($imported_snippet)
    {

        $duplicate_option = get_option(\PostSnippets::SETTINGS);

        if (!isset($duplicate_option['duplicate_option'])) {
            return true;    /**If duplicate option doesn't exist.. maybe due to version difference */
        }

        if ($duplicate_option['duplicate_option'] == 'allow_duplicate') {

            if (isset($imported_snippet['snippet_title'])) {
                $imported_snippet['snippet_title'] = Edit::number_duplicate_snippet_title($imported_snippet['snippet_title']);
                return Edit::addImportedSnippet($imported_snippet);
            } else {   /**Old Version, title key */
                $imported_snippet["title"] = Edit::number_duplicate_snippet_title($imported_snippet["title"]);
                DBTable::update_db_table_previous(array($imported_snippet), true);
                return true;
            }
        }

        if ($duplicate_option['duplicate_option'] == 'replace_duplicate') {

            return $this->replaceSnippet($imported_snippet);

        }

        if ($duplicate_option['duplicate_option'] == 'skip_duplicate') {
            return true;
        }

        return true;

    }

    public function replaceSnippet($imported_snippet)
    {

        global $wpdb;
            $post_snippets_cache_generation = wp_cache_get( 'post_snippets_generation', 'post_snippets' );
            if ( false === $post_snippets_cache_generation ) {
                $post_snippets_cache_generation = '1';
                wp_cache_set( 'post_snippets_generation', $post_snippets_cache_generation, 'post_snippets' );
            }
        $table_name = $wpdb->prefix . \PostSnippets::TABLE_NAME;


        // $wild = '%';
        $find = $imported_snippet['snippet_title'] ?? $imported_snippet['title'];
        // $snippet_title_like = $wild . $wpdb->esc_like( $find ) . $wild;

        $particular_snippets = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE snippet_title = %s', $table_name, $find ), ARRAY_A );

        foreach ($particular_snippets as $particular_snippet) { /**DB query may return multiple snippets of same case-insensitive name */

            if (!empty($particular_snippet) && strcmp($particular_snippet['snippet_title'], $find) == 0) {  /**Filtering case-sensitively, cause DB is insensitive */
                $snippet_found = $particular_snippet;
                break;
            } else {
                continue;
            }

        }

        $snippet_php = PSallSnippets::get_snippet_php($imported_snippet['snippet_php'] ?? $imported_snippet['php']);

        if ( ! \PostSnippets::current_user_can_import_snippet_type( $snippet_php ) ) {
            return false;
        }

        if ( ! empty( $snippet_found['ID'] ) && ! \PostSnippets::current_user_can_modify_snippet( $snippet_found['ID'] ) ) {
            return false;
        }

        // Sanitize snippet content before updating
        $content_to_update = $imported_snippet['snippet_content'] ?? addslashes($imported_snippet['snippet'] ?? '');
        $sanitized_content = Edit::sanitize_snippet_content($content_to_update, $snippet_php);

        $snippet_updated = wp_cache_flush_group( 'post_snippets' );
        $wpdb->update(
            $table_name,
            array(
                // 'snippet_title'         => $snippet_title,
                'snippet_content' => $sanitized_content,
                'snippet_date' => current_time('mysql'),
                'snippet_vars' => $imported_snippet['snippet_vars'] ?? Edit::filter_snippet_vars($imported_snippet['vars'] ?? ''),
                'snippet_desc' => $imported_snippet['snippet_desc'] ?? sanitize_textarea_field($imported_snippet['description'] ?? ''),
                'snippet_status' => ($imported_snippet['snippet_status'] ?? $snippet_found['snippet_status']) == 1 ? 1 : 0,
                'snippet_shortcode' => ($imported_snippet['snippet_shortcode'] ?? $imported_snippet['shortcode'] ?? 0) == 1 ? 1 : 0,
                'snippet_php' => $snippet_php,
                'snippet_wptexturize' => ($imported_snippet['snippet_wptexturize'] ?? $imported_snippet['wptexturize'] ?? 0) == 1 ? 1 : 0,
                'snippet_rawhtml' => ($imported_snippet['snippet_rawhtml'] ?? $snippet_found['snippet_rawhtml'] ?? 1) == 1 ? 1 : 0,
            ),
            array(                      /**Where Coulum = ? */
                'ID' => $snippet_found['ID'],
            ),
            array(                      /**Data Format, %d or %s */
                '%s',
                '%s',
                '%s',
                '%s',
                '%d',
                '%d',
                '%d',
                '%d',
                '%d'
            ),
            array(                      /**Where Format, %d or %s */
                '%d'
            )
        );

        if ($snippet_updated) {
            return true;
        }

    }

    /**
     * Build the JSON export and send it as a download.
     *
     * Pass null to export every snippet. An array limits the export to those IDs.
     *
     * @param array|null $ids Snippet IDs, or null for all snippets.
     * @return void
     */
    private function send_export($ids)
    {
        $json = $this->build_export_json($ids);
        if (! is_string($json) || $json === '') {
            wp_die(esc_html__('There has been an Error', 'post-snippets'));
        }

        self::set_export_name();
        $this->deliver_download($json, self::$FILE_JSON);
    }

    /**
     * Snippet export as a JSON string. Nothing is written to disk.
     *
     * @param array|null $ids Snippet IDs, or null for all snippets.
     * @return string
     */
    private function build_export_json($ids)
    {
        global $wpdb;
            $post_snippets_cache_generation = wp_cache_get( 'post_snippets_generation', 'post_snippets' );
            if ( false === $post_snippets_cache_generation ) {
                $post_snippets_cache_generation = '1';
                wp_cache_set( 'post_snippets_generation', $post_snippets_cache_generation, 'post_snippets' );
            }

        $table_name = $wpdb->prefix . \PostSnippets::TABLE_NAME;

        if (null === $ids) {
            $snippets = $wpdb->get_results( $wpdb->prepare( 'SELECT snippet_title, snippet_content, snippet_date, snippet_vars, snippet_desc, snippet_status, snippet_shortcode, snippet_php, snippet_wptexturize, snippet_rawhtml FROM %i', $table_name ), ARRAY_A );
        } else {
            $ids = self::normalize_ids($ids);
            if (empty($ids)) {
                return '';
            }
            $rows = $wpdb->get_results( $wpdb->prepare( 'SELECT ID, snippet_title, snippet_content, snippet_date, snippet_vars, snippet_desc, snippet_status, snippet_shortcode, snippet_php, snippet_wptexturize, snippet_rawhtml FROM %i', $table_name ), ARRAY_A );
            $wanted = array_fill_keys( $ids, true );
            $snippets = array();
            foreach ( (array) $rows as $row ) {
                if ( is_array( $row ) && isset( $wanted[ (int) $row['ID'] ] ) ) {
                    unset( $row['ID'] );
                    $snippets[] = $row;
                }
            }
        }

        if (! is_array($snippets)) {
            $snippets = array();
        }

        $export_rows = array();
        foreach ($snippets as $snippet) {
            if (! is_array($snippet)) {
                continue;
            }
            foreach (array('snippet_content', 'snippet_title', 'snippet_vars', 'snippet_desc') as $field) {
                if (isset($snippet[$field]) && is_string($snippet[$field])) {
                    $snippet[$field] = stripslashes($snippet[$field]);
                }
            }
            $export_rows[] = $snippet;
        }

        $payload = array(
            'snippets' => $export_rows,
        );

        $json = wp_json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $json = apply_filters('post_snippets_export', $json);

        if (! is_string($json) || $json === '') {
            return '';
        }

        return $json;
    }

    /**
     * @param mixed $ids Raw ID list.
     * @return int[]
     */
    private static function normalize_ids($ids)
    {
        $clean = array();
        foreach ((array) $ids as $id) {
            if (! is_scalar($id)) {
                continue;
            }
            $id = absint($id);
            if ($id > 0) {
                $clean[] = $id;
            }
        }

        return array_values(array_unique($clean));
    }

    /**
     * Send a JSON download and stop. Nothing is stored on disk.
     *
     * @param string $body     JSON payload.
     * @param string $filename Download filename.
     * @return void
     */
    private function deliver_download($body, $filename)
    {
        if (headers_sent()) {
            wp_die(esc_html__('There has been an Error', 'post-snippets'));
        }

        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        $filename = sanitize_file_name($filename);
        $payload = json_decode( $body, true );
        $encoded = wp_json_encode( is_array( $payload ) ? $payload : array() );
        nocache_headers();
        header('Content-Type: application/json; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . strlen( $encoded ));
        echo wp_json_encode( is_array( $payload ) ? $payload : array() );
        exit;
    }

    /**
     * Columns written to an export. Database ID is assigned on import.
     *
     * @return string[]
     */
    private static function snippet_fields()
    {
        return array(
            'snippet_title',
            'snippet_content',
            'snippet_date',
            'snippet_vars',
            'snippet_desc',
            'snippet_status',
            'snippet_shortcode',
            'snippet_php',
            'snippet_wptexturize',
            'snippet_rawhtml',
        );
    }

    /**
     * Keep snippet fields from a file. Older files also use title/snippet keys.
     *
     * @param array $snippet One decoded row.
     * @return array
     */
    private static function only_snippet_fields($snippet)
    {
        $allowed = array_fill_keys(
            array_merge(
                self::snippet_fields(),
                array('title', 'snippet', 'description', 'vars', 'shortcode', 'php', 'wptexturize')
            ),
            true
        );

        return array_intersect_key($snippet, $allowed);
    }

    /**
     * Older exports used title/snippet keys and had no snippet_title column.
     *
     * @param array $imported_snippets Decoded snippet rows.
     * @return bool
     */
    private static function is_legacy_import($imported_snippets)
    {
        foreach ($imported_snippets as $snippet) {
            if (! is_array($snippet)) {
                continue;
            }

            return isset($snippet['title']) && ! isset($snippet['snippet_title']);
        }

        return false;
    }

    /**
     * Turn exported JSON into the array shape used by importAllSnippets().
     *
     * @param mixed $data JSON string or decoded array.
     * @return array
     */
    private static function decode_import($data)
    {
        if (is_string($data)) {
            $data = json_decode($data, true);
        }

        if (! is_array($data) || ! isset($data['snippets']) || ! is_array($data['snippets'])) {
            return array();
        }

        $imported = array();
        foreach ($data['snippets'] as $snippet) {
            if (! is_array($snippet)) {
                continue;
            }

            $has_title = (isset($snippet['snippet_title']) && $snippet['snippet_title'] !== '')
                || (isset($snippet['title']) && $snippet['title'] !== '');
            if (! $has_title) {
                continue;
            }

            $imported[] = self::only_snippet_fields($snippet);
        }

        return $imported;
    }

    /**
     * Read one uploaded JSON export from PHP's temporary upload.
     *
     * The file is never moved into the uploads directory.
     *
     * @param array $file A $_FILES entry.
     * @return string|\WP_Error JSON payload.
     */
    /**
     * Sanitized fields from the import upload.
     *
     * @return array
     */
    private static function uploaded_import_file() {
        check_admin_referer( 'postsnippets_import', 'postsnippets_import_nonce' );

        $file = array(
            'name'     => isset( $_FILES['postsnippets_import_file']['name'] ) ? sanitize_file_name( wp_unslash( $_FILES['postsnippets_import_file']['name'] ) ) : '',
            'type'     => isset( $_FILES['postsnippets_import_file']['type'] ) ? sanitize_mime_type( wp_unslash( $_FILES['postsnippets_import_file']['type'] ) ) : '',
            'tmp_name' => isset( $_FILES['postsnippets_import_file']['tmp_name'] ) ? sanitize_text_field( wp_unslash( $_FILES['postsnippets_import_file']['tmp_name'] ) ) : '',
            'error'    => isset( $_FILES['postsnippets_import_file']['error'] ) ? absint( $_FILES['postsnippets_import_file']['error'] ) : UPLOAD_ERR_NO_FILE,
            'size'     => isset( $_FILES['postsnippets_import_file']['size'] ) ? absint( $_FILES['postsnippets_import_file']['size'] ) : 0,
        );

        return $file;
    }

    private static function read_uploaded_export($file)
    {
        if (
            ! is_array($file)
            || ! isset($file['tmp_name'], $file['name'], $file['error'])
            || UPLOAD_ERR_OK !== (int) $file['error']
        ) {
            return new \WP_Error('post_snippets_upload', __('Upload failed.', 'post-snippets'));
        }

        $tmp = $file['tmp_name'];
        $name = wp_unslash($file['name']);
        $size = isset($file['size']) ? (int) $file['size'] : 0;

        if (! is_string($tmp) || ! is_uploaded_file($tmp)) {
            return new \WP_Error('post_snippets_upload', __('Upload failed.', 'post-snippets'));
        }

        if ($size < 2 || $size > self::MAX_IMPORT_BYTES) {
            return new \WP_Error('post_snippets_upload', __('Upload failed.', 'post-snippets'));
        }

        $extension = strtolower(pathinfo((string) $name, PATHINFO_EXTENSION));
        if ('json' !== $extension) {
            return new \WP_Error(
                'post_snippets_upload',
                __('Unsupported File Type:', 'post-snippets')
            );
        }

        $payload = file_get_contents($tmp);
        if (! is_string($payload) || $payload === '') {
            return new \WP_Error('post_snippets_upload', __('Upload failed.', 'post-snippets'));
        }

        if (substr($payload, 0, 3) === "\xEF\xBB\xBF") {
            $payload = substr($payload, 3);
        }

        $decoded = json_decode($payload, true);
        if (! is_array($decoded) || ! isset($decoded['snippets']) || ! is_array($decoded['snippets'])) {
            return new \WP_Error('post_snippets_upload', __('Upload failed.', 'post-snippets'));
        }

        return $payload;
    }


    /**
     * Remove export files left in uploads by older plugin versions.
     *
     * @return void
     */
    public static function delete_legacy_export_files()
    {
        $uploads = wp_upload_dir();
        if (! empty($uploads['error']) || empty($uploads['basedir'])) {
            return;
        }

        $base = wp_normalize_path(untrailingslashit($uploads['basedir']));
        $dir = $base . '/post-snippets';
        if (! is_dir($dir)) {
            return;
        }

        $real_base = realpath($base);
        $real_dir = realpath($dir);
        if (false === $real_base || false === $real_dir) {
            return;
        }

        $real_base = untrailingslashit(wp_normalize_path($real_base));
        $real_dir = untrailingslashit(wp_normalize_path($real_dir));
        $expected = $real_base . '/post-snippets';
        if (DIRECTORY_SEPARATOR === '\\') {
            $real_dir = strtolower($real_dir);
            $expected = strtolower($expected);
        }
        if ($real_dir !== $expected) {
            return;
        }

        $entries = scandir($dir);
        if (! is_array($entries)) {
            return;
        }

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $is_export_zip = (bool) preg_match('/^post-snippets-export-.+\.zip$/', $entry);
            if (! $is_export_zip && ! in_array($entry, array('index.php', 'post-snippets-export.cfg'), true)) {
                continue;
            }
            $path = $dir . '/' . $entry;
            if (is_file($path)) {
                wp_delete_file($path);
            }
        }

        $remaining = array_diff(scandir($dir), array('.', '..'));
        if (empty($remaining)) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
            WP_Filesystem();
            global $wp_filesystem;
            if ( $wp_filesystem ) {
                $wp_filesystem->rmdir( $dir, false );
            }
        }
    }

    /**
     * Whether the current user may import or export snippets.
     *
     * @return bool
     */
    private static function user_can_export()
    {
        if (current_user_can('manage_options')) {
            return true;
        }

        if (defined('POST_SNIPPETS_ALLOW_EDIT_POSTS') && current_user_can('edit_posts')) {
            return true;
        }

        return false;
    }

    /**
     * Set export file name
     */
    public static function set_export_name()
    {
        $date_part = wp_date('Y-m-d');
        self::$FILE_JSON = "post-snippets-export-{$date_part}.json";
    }
}
