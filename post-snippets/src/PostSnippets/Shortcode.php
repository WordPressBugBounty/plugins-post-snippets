<?php
namespace PostSnippets;

if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Shortcode Handling.
 *
 */
class Shortcode
{
    /**
     * Registered snippet shortcode tags for this request.
     *
     * @var string[]
     */
    private static $registered_tags = array();

    public function __construct()
    {
        $this->create();

        add_filter( 'the_content', array( __CLASS__, 'encodeHtmlInShortcodeAttrs' ), 7 );
        add_filter( 'widget_text', array( __CLASS__, 'encodeHtmlInShortcodeAttrs' ), 7 );
        add_filter( 'widget_block_content', array( __CLASS__, 'encodeHtmlInShortcodeAttrs' ), 7 );
    }

    /**
     * Create the functions for shortcodes dynamically and register them
     */
    public function create()
    {
        global $wpdb;
            $post_snippets_cache_generation = wp_cache_get( 'post_snippets_generation', 'post_snippets' );
            if ( false === $post_snippets_cache_generation ) {
                $post_snippets_cache_generation = '1';
                wp_cache_set( 'post_snippets_generation', $post_snippets_cache_generation, 'post_snippets' );
            }
        
        $table_name = $wpdb->prefix . \PostSnippets::TABLE_NAME;

        $snippets = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE snippet_shortcode = %d AND snippet_status = 1 AND snippet_content != ''", $table_name, 1 ), ARRAY_A );

        foreach ($snippets as $snippet) {
            self::$registered_tags[] = $snippet['snippet_title'];

            add_shortcode( $snippet['snippet_title'], 
            function ( $atts, $content = null ) use ( $snippet ){
                return wp_kses_post( (string) $this->evaluateSnippet( $snippet, $atts, $content ) );
            });
        }    
    }

    /**
     * Encode HTML inside snippet shortcode attributes before wpautop/do_shortcode.
     *
     * WordPress splits on tags like <h1> inside attributes, which empties the
     * value and leaves leftover markup such as empty paragraphs.
     *
     * @param string $content Content that may contain snippet shortcodes.
     * @return string
     */
    public static function encodeHtmlInShortcodeAttrs( $content )
    {
        if ( ! is_string( $content ) || $content === '' || strpos( $content, '[' ) === false || empty( self::$registered_tags ) ) {
            return $content;
        }

        $tags = array_unique( array_filter( self::$registered_tags ) );
        $tag_group = implode( '|', array_map( static function ( $tag ) {
            return preg_quote( $tag, '/' );
        }, $tags ) );

        if ( $tag_group === '' ) {
            return $content;
        }

        return preg_replace_callback(
            '/\[(' . $tag_group . ')(?![\w-])([^\]]*)\]/s',
            array( __CLASS__, 'encodeHtmlInShortcodeMatch' ),
            $content
        );
    }

    /**
     * @param array $match Full shortcode match.
     * @return string
     */
    private static function encodeHtmlInShortcodeMatch( $match )
    {
        $inside = preg_replace_callback(
            '/(["\'])(.*?)\1/s',
            static function ( $quoted ) {
                $encoded = str_replace(
                    array( '<', '>' ),
                    array( '&lt;', '&gt;' ),
                    $quoted[2]
                );

                return $quoted[1] . $encoded . $quoted[1];
            },
            $match[2]
        );

        return '[' . $match[1] . $inside . ']';
    }

    public static function evaluateSnippet($snippet, $atts = array(), $content = null){

        if( !empty($snippet) ){

            $default_atts = self::filterVars( $snippet['snippet_vars'] );
            $render_raw_html = self::shouldRenderRawHtml( $snippet );

            foreach ((array) $atts as $key => $val) {
                if ( is_numeric($key) ) {
                    $attribute = explode('=', $val, 2);
                    
                    if (count($attribute) < 2) {
                        continue;
                    }
                    
                    $keyName  = trim($attribute[0]);
                    $keyValue = trim($attribute[1], " \t\n\r\0\x0B\"'");
                    
                    $atts[$keyName] = $keyValue;
                    unset($atts[$key]);
                }
            }

            $short_atts = shortcode_atts( $default_atts, $atts );

            $snippet_content =  $snippet['snippet_content'];

            if ( ! empty( $snippet['snippet_php'] ) && (int) $snippet['snippet_php'] === 1 ) {
                $snippet_content = stripslashes( $snippet_content );
            }

            if ( $content != null ) {
                $short_atts["content"] = $content;
            }
            $snippet_content = self::replaceSnippetVariables(
                $snippet_content,
                $short_atts,
                ! empty( $snippet['snippet_php'] ) && (int) $snippet['snippet_php'] === 1,
                $render_raw_html
            );

            // There might be the case that a snippet contains
            // the post snippets reserved variable {content} to
            // capture the content in enclosed shortcodes, but
            // the shortcode is used without enclosing it. To
            // avoid outputting {content} as part of the string
            // lets remove possible occurences.
            $snippet_content = str_replace( "{content}", "", $snippet_content );

            // Handle PHP shortcodes
            if ( $snippet['snippet_php'] == 1 ) {
                $snippet_content = self::phpEval( $snippet_content );
                
                // WPTexturize the Snippet
                if ( ! empty( $snippet['snippet_wptexturize'] ) && ( $snippet['snippet_wptexturize'] == true ) ) {
                    $snippet_content = html_entity_decode( addslashes ( wptexturize ( htmlentities( stripslashes ( $snippet_content ), ENT_NOQUOTES ) ) ) );
                }

            } else {
                if ( ! empty( $snippet['snippet_wptexturize'] ) && ( $snippet['snippet_wptexturize'] == true ) ) {
                    $snippet_content = addslashes( wptexturize( stripslashes( $snippet_content ) ) );
                }
            }            
            
            $snippet_content = do_shortcode( stripslashes( $snippet_content ) );

            // Variables from posts are always escaped. Render HTML allows the
            // admin-authored body and PHP output to include post HTML. That
            // output is still sanitized, including evaluated PHP.
            if ( ! $render_raw_html ) {
                $snippet_content = esc_html( $snippet_content );
            } else {
                $snippet_content = wp_kses_post( $snippet_content );
            }

            return $snippet_content;
        }
    }

    /**
     * Evaluate a snippet as PHP code.
     *
     * @since   Post Snippets 1.9
     * @param   string  $content    The snippet to evaluate
     * @return  string              The result of the evaluation
     */
    public static function phpEval($content)
    {
        if (defined('POST_SNIPPETS_DISABLE_PHP')) {
            return $content;
        }

        /**Removing Initial PHP Tag */
        $content = ltrim($content, "<?php<?PHP<?=");
        
        ob_start();
        eval( $content );
        $content = ob_get_clean();

        return addslashes($content);
    }

    public static function replaceSnippetVariables($snippet_content, $short_atts, $php_snippet = false, $render_raw_html = true)
    {
        foreach ( $short_atts as $key => $val ) {
            $short_atts[ $key ] = self::sanitizeVariableValue( $key, $val, $php_snippet, $render_raw_html );
        }

        if ( $php_snippet ) {
            return self::replacePhpVariables( $snippet_content, $short_atts );
        }

        foreach ( $short_atts as $key => $val ) {
            $snippet_content = str_replace( '{' . $key . '}', $val, $snippet_content );
        }

        return $snippet_content;
    }

    public static function sanitizeVariableValue($key, $val, $php_snippet = false, $render_raw_html = true)
    {
        $val = (string) $val;

        $colon = strpos($key, ':');

        if ( $colon !== false ) {
            $text = explode( ':', $key );
            $type = isset( $text[1] ) ? strtolower( $text[1] ) : '';

            switch ( $type ) {
                case 'url':
                    $val = esc_url( $val );
                    break;
                case 'html':
                    $val = wp_kses_post( html_entity_decode( $val, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
                    break;
                case 'text':
                    $val = esc_html( $val );
                    break;
                case 'attr':
                    $val = esc_attr( $val );
                    break;
                case 'xml':
                    $val = esc_xml( $val );
                    break;
                case 'textarea':
                    $val = esc_textarea( $val );
                    break;
                default:
                    $val = esc_html( $val );
                    break;
            }

            return $val;
        }

        // PHP snippets consume values as code, not HTML. Typed values were
        // already sanitized above; untyped values stay literal for eval.
        if ( $php_snippet ) {
            return $val;
        }

        $val = html_entity_decode( $val, ENT_QUOTES | ENT_HTML5, 'UTF-8' );

        if ( self::shouldAllowRawVariableValue( $render_raw_html ) ) {
            return $val;
        }

        return esc_html( $val );
    }

    /**
     * Whether untyped variable values may pass through as HTML.
     *
     * Render HTML must be enabled on the snippet. The decision follows the
     * author of the post that contains the shortcode, including when that
     * post is rendered inside a widget (for example a Latest Posts block
     * showing full content). Contributor-authored posts always escape
     * untyped values.
     *
     * Shortcodes written into the widget itself stay trusted, because that
     * markup is admin-configured and has no post author. Theme PHP calls
     * with no post context stay trusted as well.
     */
    public static function shouldAllowRawVariableValue( $render_raw_html )
    {
        if ( ! $render_raw_html ) {
            return false;
        }

        $in_widget = doing_filter( 'widget_text' ) || doing_filter( 'widget_block_content' );

        if ( $in_widget && ! self::isRenderingStoredPostContent() ) {
            return true;
        }

        $post = get_post();

        if ( $post && ! empty( $post->post_author ) ) {
            return user_can( (int) $post->post_author, 'unfiltered_html' );
        }

        return true;
    }

    /**
     * Whether the current shortcode is running inside stored post content.
     *
     * Widget filters stay active while a block widget renders a post, so the
     * widget check alone cannot tell admin widget markup from a Contributor
     * post shown by Latest Posts or the Post Content block.
     *
     * @return bool
     */
    private static function isRenderingStoredPostContent()
    {
        if ( doing_filter( 'the_content' ) ) {
            return true;
        }

        foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 20 ) as $frame ) {
            if ( isset( $frame['function'] ) && 'render_block_core_latest_posts' === $frame['function'] ) {
                return true;
            }
        }

        return false;
    }

    public static function shouldRenderRawHtml( $snippet )
    {
        if ( ! array_key_exists( 'snippet_rawhtml', $snippet ) ) {
            return true;
        }

        return (int) $snippet['snippet_rawhtml'] === 1;
    }

    public static function replacePhpVariables($snippet_content, $short_atts)
    {
        $string_pattern = '/\'(?:\\\\.|[^\'\\\\])*\'|"(?:\\\\.|[^"\\\\])*"/s';

        $snippet_content = preg_replace_callback(
            $string_pattern,
            function ( $matches ) use ( $short_atts ) {
                $literal = $matches[0];
                $quote = $literal[0];
                $body = substr( $literal, 1, -1 );

                foreach ( $short_atts as $key => $val ) {
                    $body = str_replace(
                        '{' . $key . '}',
                        self::escapePhpStringLiteralValue( $val, $quote ),
                        $body
                    );
                }

                return $quote . $body . $quote;
            },
            $snippet_content
        );

        foreach ( $short_atts as $key => $val ) {
            $snippet_content = str_replace( '{' . $key . '}', self::php_literal( $val ), $snippet_content );
        }

        return $snippet_content;
    }

    /**
     * Encode a value as a single-quoted PHP literal.
     *
     * @param mixed $val Value inserted into evaluated snippet code.
     * @return string
     */
    private static function php_literal( $val ) {
        return "'" . str_replace( array( '\\', "'" ), array( '\\\\', "\\'" ), (string) $val ) . "'";
    }

    public static function escapePhpStringLiteralValue($val, $quote)
    {
        if ( $quote === '"' ) {
            return str_replace(
                array( '\\', '"', '$' ),
                array( '\\\\', '\\"', '\\$' ),
                $val
            );
        }

        return str_replace(
            array( '\\', "'" ),
            array( '\\\\', "\\'" ),
            $val
        );
    }

    /**
     * Filters Snippet Variables
     * of Undesired Text.
     *
     * @since   Post Snippets 3.1.4
     * @param   string  $vars       The snippet variable string
     * @return  array               The result of the evaluation
     */
    public static function filterVars($vars = '')
    {
        if ( empty($vars) ) {
            return array();
        }

        if ( is_string($vars) ) {
            $vars = explode(",", $vars);
        }

        if ( is_array($vars) ) {
            $default_atts = array();

            foreach ($vars as $key => $var) {
                if ( !is_numeric($key) ) {
                    $default_atts[$key] = is_scalar($var) ? (string)$var : '';
                    continue;
                }

                if ( !is_string($var) ) {
                    continue;
                }

                $attribute = explode('=', $var);        /**This Results in array seperated by = sign */

                foreach ($attribute as $attr_key => $value) {    //Filtering Empty Values generated with such variable texts one,two=,,,=xx=one,,==two
                    if( empty($value) ) unset($attribute[$attr_key]);
                }

                if( empty($attribute) ) continue;   /**After Unsetting Empty values above, any empty array still remains, so this line is skipping that */

                $attribute = array_values($attribute);      //resetting index to start with zero

                $default_value = (count($attribute) > 1) ? $attribute[1] : '';      /**Default values of vars, if set any */

                $default_atts[$attribute[0]] = $default_value;      /**Setting Default Atts for shortcode_atts  */
            }

            return $default_atts;
        }

        return array();
    }
}
