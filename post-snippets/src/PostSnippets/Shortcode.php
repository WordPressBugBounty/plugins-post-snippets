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
                return (string) $this->evaluateSnippet( $snippet, $atts, $content );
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
            
            $snippet_content = stripslashes( $snippet_content );

            // Variables from posts are always escaped. Render HTML allows the
            // admin-authored body and PHP output to include post HTML. Sanitize
            // that snippet-authored markup first, then expand nested shortcodes
            // so callbacks keep the markup they generate (maps, embeds, etc.).
            if ( ! $render_raw_html ) {
                return esc_html( do_shortcode( $snippet_content ) );
            }

            return do_shortcode( self::ksesPostWithSvg( $snippet_content ) );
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
                    $decoded_html = html_entity_decode( $val, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
                    $val = self::shouldAllowRawVariableValue( $render_raw_html )
                        ? self::ksesPostWithSvg( $decoded_html )
                        : wp_kses_post( $decoded_html );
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

        if ( ! $render_raw_html ) {
            return esc_html( $val );
        }

        if ( self::shouldAllowRawVariableValue( $render_raw_html ) ) {
            return $val;
        }

        return wp_kses_post( $val );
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
        if ( doing_filter( 'the_content' ) || doing_filter( 'get_the_excerpt' ) || doing_filter( 'the_excerpt' ) ) {
            return true;
        }

        $post_render_functions = array(
            'render_block_core_latest_posts',
            'render_block_core_post_content',
            'render_block_core_post_excerpt',
        );

        foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 20 ) as $frame ) {
            if ( isset( $frame['function'] ) && in_array( $frame['function'], $post_render_functions, true ) ) {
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

    /**
     * Sanitize snippet-authored markup with post HTML plus iframe, style, SVG, and form tags.
     *
     * @param string $content Snippet markup before nested shortcodes run.
     * @return string
     */
    public static function ksesPostWithSvg( $content )
    {
        return wp_kses( (string) $content, self::getAllowedHtml() );
    }

    /**
     * Build the allowed HTML map for snippet output, extending post tags with SVG, forms, iframe, and style.
     *
     * @return array<string, array<string, bool>>
     */
    public static function getAllowedHtml()
    {
        static $allowed_html = null;

        if ( null !== $allowed_html ) {
            return $allowed_html;
        }

        $global_attrs = array(
            'id'               => true,
            'class'            => true,
            'style'            => true,
            'title'            => true,
            'role'             => true,
            'tabindex'         => true,
            'hidden'           => true,
            'dir'              => true,
            'lang'             => true,
            'aria-hidden'      => true,
            'aria-label'       => true,
            'aria-labelledby'  => true,
            'aria-describedby' => true,
            'aria-expanded'    => true,
            'aria-controls'    => true,
            'aria-current'     => true,
            'aria-live'        => true,
        );

        $svg_common = array_merge(
            $global_attrs,
            array(
                'fill'             => true,
                'fill-opacity'     => true,
                'fill-rule'        => true,
                'stroke'           => true,
                'stroke-width'     => true,
                'stroke-linecap'   => true,
                'stroke-linejoin'  => true,
                'stroke-miterlimit'=> true,
                'stroke-dasharray' => true,
                'stroke-dashoffset'=> true,
                'stroke-opacity'   => true,
                'opacity'          => true,
                'transform'        => true,
                'clip-path'        => true,
                'clip-rule'        => true,
                'mask'             => true,
                'filter'           => true,
                'display'          => true,
                'visibility'       => true,
                'color'            => true,
                'vector-effect'    => true,
                'shape-rendering'  => true,
            )
        );

        $svg_tags = array(
            'svg' => array_merge(
                $svg_common,
                array(
                    'xmlns'               => true,
                    'xmlns:xlink'         => true,
                    'version'             => true,
                    'width'               => true,
                    'height'              => true,
                    'viewbox'             => true,
                    'preserveaspectratio' => true,
                    'x'                   => true,
                    'y'                   => true,
                    'role'                => true,
                    'aria-hidden'         => true,
                    'aria-label'          => true,
                    'aria-labelledby'     => true,
                    'focusable'           => true,
                    'tabindex'            => true,
                )
            ),
            'g'     => $svg_common,
            'path'  => array_merge(
                $svg_common,
                array(
                    'd'          => true,
                    'pathlength' => true,
                )
            ),
            'circle' => array_merge(
                $svg_common,
                array(
                    'cx' => true,
                    'cy' => true,
                    'r'  => true,
                )
            ),
            'ellipse' => array_merge(
                $svg_common,
                array(
                    'cx' => true,
                    'cy' => true,
                    'rx' => true,
                    'ry' => true,
                )
            ),
            'rect' => array_merge(
                $svg_common,
                array(
                    'x'      => true,
                    'y'      => true,
                    'width'  => true,
                    'height' => true,
                    'rx'     => true,
                    'ry'     => true,
                )
            ),
            'line' => array_merge(
                $svg_common,
                array(
                    'x1' => true,
                    'y1' => true,
                    'x2' => true,
                    'y2' => true,
                )
            ),
            'polyline' => array_merge(
                $svg_common,
                array(
                    'points' => true,
                )
            ),
            'polygon' => array_merge(
                $svg_common,
                array(
                    'points' => true,
                )
            ),
            'text' => array_merge(
                $svg_common,
                array(
                    'x'                  => true,
                    'y'                  => true,
                    'dx'                 => true,
                    'dy'                 => true,
                    'text-anchor'        => true,
                    'dominant-baseline'  => true,
                    'alignment-baseline' => true,
                    'font-family'        => true,
                    'font-size'          => true,
                    'font-weight'        => true,
                    'font-style'         => true,
                    'letter-spacing'     => true,
                )
            ),
            'tspan' => array_merge(
                $svg_common,
                array(
                    'x'                  => true,
                    'y'                  => true,
                    'dx'                 => true,
                    'dy'                 => true,
                    'text-anchor'        => true,
                    'dominant-baseline'  => true,
                    'alignment-baseline' => true,
                    'font-family'        => true,
                    'font-size'          => true,
                    'font-weight'        => true,
                    'font-style'         => true,
                    'letter-spacing'     => true,
                )
            ),
            'defs' => $svg_common,
            'symbol' => array_merge(
                $svg_common,
                array(
                    'viewbox'             => true,
                    'preserveaspectratio' => true,
                    'x'                   => true,
                    'y'                   => true,
                    'width'               => true,
                    'height'              => true,
                )
            ),
            'use' => array_merge(
                $svg_common,
                array(
                    'href'       => true,
                    'xlink:href' => true,
                    'x'          => true,
                    'y'          => true,
                    'width'      => true,
                    'height'     => true,
                )
            ),
            'clippath' => array(
                'id'            => true,
                'class'         => true,
                'clippathunits' => true,
                'transform'     => true,
            ),
            'mask' => array(
                'id'               => true,
                'class'            => true,
                'x'                => true,
                'y'                => true,
                'width'            => true,
                'height'           => true,
                'maskunits'        => true,
                'maskcontentunits' => true,
            ),
            'lineargradient' => array(
                'id'                => true,
                'class'             => true,
                'x1'                => true,
                'y1'                => true,
                'x2'                => true,
                'y2'                => true,
                'gradientunits'     => true,
                'gradienttransform' => true,
                'spreadmethod'      => true,
                'href'              => true,
                'xlink:href'        => true,
            ),
            'radialgradient' => array(
                'id'                => true,
                'class'             => true,
                'cx'                => true,
                'cy'                => true,
                'r'                 => true,
                'fx'                => true,
                'fy'                => true,
                'fr'                => true,
                'gradientunits'     => true,
                'gradienttransform' => true,
                'spreadmethod'      => true,
                'href'              => true,
                'xlink:href'        => true,
            ),
            'stop' => array(
                'id'           => true,
                'class'        => true,
                'offset'       => true,
                'stop-color'   => true,
                'stop-opacity' => true,
                'style'        => true,
            ),
            'pattern' => array(
                'id'                  => true,
                'class'               => true,
                'x'                   => true,
                'y'                   => true,
                'width'               => true,
                'height'              => true,
                'patternunits'        => true,
                'patterncontentunits' => true,
                'patterntransform'    => true,
                'viewbox'             => true,
                'preserveaspectratio' => true,
                'href'                => true,
                'xlink:href'          => true,
            ),
            'title' => array(
                'id'    => true,
                'class' => true,
            ),
            'desc' => array(
                'id'    => true,
                'class' => true,
            ),
            'marker' => array_merge(
                $svg_common,
                array(
                    'markerwidth'  => true,
                    'markerheight' => true,
                    'refx'         => true,
                    'refy'         => true,
                    'orient'       => true,
                    'markerunits'  => true,
                    'viewbox'      => true,
                )
            ),
            'image' => array_merge(
                $svg_common,
                array(
                    'href'                => true,
                    'xlink:href'          => true,
                    'x'                   => true,
                    'y'                   => true,
                    'width'               => true,
                    'height'              => true,
                    'preserveaspectratio' => true,
                )
            ),
            'filter' => array(
                'id'          => true,
                'class'       => true,
                'x'           => true,
                'y'           => true,
                'width'       => true,
                'height'      => true,
                'filterunits' => true,
            ),
            'fegaussianblur' => array(
                'in'           => true,
                'stddeviation' => true,
                'result'       => true,
            ),
            'feoffset' => array(
                'in'     => true,
                'dx'     => true,
                'dy'     => true,
                'result' => true,
            ),
            'feblend' => array(
                'in'     => true,
                'in2'    => true,
                'mode'   => true,
                'result' => true,
            ),
            'fecolormatrix' => array(
                'in'     => true,
                'type'   => true,
                'values' => true,
                'result' => true,
            ),
            'femerge' => array(
                'result' => true,
            ),
            'femergenode' => array(
                'in' => true,
            ),
        );

        $form_tags = array(
            'form' => array(
                'id'             => true,
                'class'          => true,
                'style'          => true,
                'action'         => true,
                'method'         => true,
                'enctype'        => true,
                'accept-charset' => true,
                'target'         => true,
                'name'           => true,
                'novalidate'     => true,
                'autocomplete'   => true,
                'rel'            => true,
                'role'           => true,
                'aria-label'     => true,
                'aria-labelledby'=> true,
            ),
            'input' => array(
                'id'               => true,
                'class'            => true,
                'style'            => true,
                'type'             => true,
                'name'             => true,
                'value'            => true,
                'placeholder'      => true,
                'checked'          => true,
                'disabled'         => true,
                'readonly'         => true,
                'required'         => true,
                'multiple'         => true,
                'autocomplete'     => true,
                'autofocus'        => true,
                'min'              => true,
                'max'              => true,
                'step'             => true,
                'minlength'        => true,
                'maxlength'        => true,
                'pattern'          => true,
                'size'             => true,
                'accept'           => true,
                'alt'              => true,
                'src'              => true,
                'width'            => true,
                'height'           => true,
                'list'             => true,
                'form'             => true,
                'tabindex'         => true,
                'aria-label'       => true,
                'aria-labelledby'  => true,
                'aria-describedby' => true,
                'aria-required'    => true,
            ),
            'select' => array(
                'id'               => true,
                'class'            => true,
                'style'            => true,
                'name'             => true,
                'multiple'         => true,
                'size'             => true,
                'disabled'         => true,
                'required'         => true,
                'autocomplete'     => true,
                'autofocus'        => true,
                'form'             => true,
                'tabindex'         => true,
                'aria-label'       => true,
                'aria-labelledby'  => true,
                'aria-describedby' => true,
                'aria-required'    => true,
            ),
            'option' => array(
                'id'       => true,
                'class'    => true,
                'value'    => true,
                'selected' => true,
                'disabled' => true,
                'label'    => true,
            ),
            'optgroup' => array(
                'id'       => true,
                'class'    => true,
                'label'    => true,
                'disabled' => true,
            ),
            'textarea' => array(
                'id'               => true,
                'class'            => true,
                'style'            => true,
                'name'             => true,
                'rows'             => true,
                'cols'             => true,
                'placeholder'      => true,
                'disabled'         => true,
                'readonly'         => true,
                'required'         => true,
                'minlength'        => true,
                'maxlength'        => true,
                'wrap'             => true,
                'autocomplete'     => true,
                'autofocus'        => true,
                'form'             => true,
                'tabindex'         => true,
                'aria-label'       => true,
                'aria-labelledby'  => true,
                'aria-describedby' => true,
                'aria-required'    => true,
            ),
            'fieldset' => array(
                'id'       => true,
                'class'    => true,
                'style'    => true,
                'disabled' => true,
                'form'     => true,
                'name'     => true,
            ),
            'legend' => array(
                'id'    => true,
                'class' => true,
                'style' => true,
            ),
            'datalist' => array(
                'id'    => true,
                'class' => true,
            ),
            'output' => array_merge(
                $global_attrs,
                array(
                    'for'  => true,
                    'form' => true,
                    'name' => true,
                )
            ),
            'progress' => array_merge(
                $global_attrs,
                array(
                    'max'   => true,
                    'value' => true,
                )
            ),
            'meter' => array_merge(
                $global_attrs,
                array(
                    'value'   => true,
                    'min'     => true,
                    'max'     => true,
                    'low'     => true,
                    'high'    => true,
                    'optimum' => true,
                )
            ),
        );

        $html5_extra_tags = array(
            'picture' => $global_attrs,
            'source'  => array(
                'src'    => true,
                'srcset' => true,
                'sizes'  => true,
                'media'  => true,
                'type'   => true,
                'width'  => true,
                'height' => true,
            ),
            'canvas' => array_merge(
                $global_attrs,
                array(
                    'width'  => true,
                    'height' => true,
                )
            ),
            'iframe' => array_merge(
                $global_attrs,
                array(
                    'src'             => true,
                    'name'            => true,
                    'width'           => true,
                    'height'          => true,
                    'allow'           => true,
                    'allowfullscreen' => true,
                    'frameborder'     => true,
                    'loading'         => true,
                    'referrerpolicy'  => true,
                    'sandbox'         => true,
                )
            ),
            'dialog' => array_merge(
                $global_attrs,
                array(
                    'open' => true,
                )
            ),
            'time' => array_merge(
                $global_attrs,
                array(
                    'datetime' => true,
                )
            ),
            'data' => array_merge(
                $global_attrs,
                array(
                    'value' => true,
                )
            ),
            'wbr'      => $global_attrs,
            'bdi'      => $global_attrs,
            'search'   => $global_attrs,
            'template' => $global_attrs,
            'slot'     => array_merge(
                $global_attrs,
                array(
                    'name' => true,
                )
            ),
            'noscript' => $global_attrs,
            'style'    => array(
                'type'   => true,
                'media'  => true,
                'scoped' => true,
            ),
        );

        $allowed_html = array_merge( wp_kses_allowed_html( 'post' ), $svg_tags, $form_tags, $html5_extra_tags );

        return $allowed_html;
    }
}
