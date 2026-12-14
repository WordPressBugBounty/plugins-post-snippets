<?php
/**
 * Post Snippets AI Integration - Enhanced Version
 */

defined( 'ABSPATH' ) || exit;

use WordPress\AiClient\Messages\DTO\Message;
use WordPress\AiClient\Messages\DTO\MessagePart;
use WordPress\AiClient\Messages\Enums\MessageRoleEnum;

class Post_Snippets_Chatbot {

    /**
     * Constructor
     */
    public function __construct() {
        add_action('wp_ajax_post_snippets_chatbot_ask', array($this, 'chatbot_ask'));
        add_action('wp_ajax_post_snippets_check_api_key', array($this, 'check_api_key'));
    }

    /**
     * Check if API key is configured
     */
    public function check_api_key() {
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
            return;
        }

        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'post_snippets_chatbot')) {
            wp_send_json_error('Invalid nonce');
            return;
        }

        if ( ! $this->ai_text_generation_ready() ) {
            wp_send_json_error( 'Connect an AI provider in WordPress before starting the chat.' );
        }

        wp_send_json_success( 'AI provider is connected' );
    }

    /**
     * Handle AI Chat requests
     */
    public function chatbot_ask() {
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
            return;
        }

        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'post_snippets_chatbot')) {
            wp_send_json_error('Invalid nonce');
            return;
        }

        if ( ! $this->ai_text_generation_ready() ) {
            wp_send_json_error( 'Connect an AI provider in WordPress before starting the chat.' );
            return;
        }

        $prompt = sanitize_textarea_field( (string) filter_input( INPUT_POST, 'prompt', FILTER_UNSAFE_RAW ) );
        $messages = array();

        $raw_messages = filter_input( INPUT_POST, 'messages', FILTER_UNSAFE_RAW );
        if ( is_string( $raw_messages ) ) {
            if (strlen($raw_messages) <= 200000) {
                $decoded = json_decode($raw_messages, true);
                $messages = $this->sanitize_chat_messages($decoded);
            }
        }

        if (!$messages) {
            $messages = [
                ['role' => 'system', 'content' => 'You are an advanced AI code completion assistant for PHP. Given the current file content and cursor position, suggest the most likely next code block, statement, or completion. If the user types a PHP keyword or partial statement, expand it into a complete, correct code block. When providing code, always wrap it in proper code blocks using triple backticks with language specification (```php for PHP code, ```javascript for JavaScript, etc.). For regular text responses, use normal formatting.'],
                ['role' => 'user', 'content' => $prompt]
            ];
        } else {
            $messages[] = ['role' => 'user', 'content' => $prompt];
        }

        $system_instruction = 'You are an advanced AI code completion assistant for PHP. Given the current file content and cursor position, suggest the most likely next code block, statement, or completion. If the user types a PHP keyword or partial statement, expand it into a complete, correct code block. When providing code, always wrap it in proper code blocks using triple backticks with language specification (```php for PHP code, ```javascript for JavaScript, etc.). For regular text responses, use normal formatting.';
        $history            = array();

        foreach ( $messages as $message ) {
            if ( 'system' === $message['role'] ) {
                $system_instruction = $message['content'];
                continue;
            }

            $role      = ( 'assistant' === $message['role'] ) ? MessageRoleEnum::model() : MessageRoleEnum::user();
            $history[] = new Message( $role, array( new MessagePart( $message['content'] ) ) );
        }

        $builder = wp_ai_client_prompt()
            ->using_system_instruction( $system_instruction )
            ->using_temperature( 0.7 )
            ->using_max_tokens( 4000 );

        if ( $history ) {
            $builder = $builder->with_history( ...$history );
        } else {
            $builder = $builder->with_text( $prompt );
        }

        $ai_response = $builder->generate_text();

        if ( is_wp_error( $ai_response ) ) {
            wp_send_json_error( $ai_response->get_error_message() );
            return;
        }

        $ai_response = trim( (string) $ai_response );
        if ( '' === $ai_response ) {
            wp_send_json_error( 'Invalid AI response' );
            return;
        }

        $messages[] = array(
            'role'    => 'assistant',
            'content' => $ai_response,
        );

        wp_send_json_success(
            array(
                'content'  => $ai_response,
                'messages' => $messages,
            )
        );
    }

    /**
     * Whether this site can generate text through the WordPress AI client.
     *
     * @return bool
     */
    private function ai_text_generation_ready() {
        return function_exists( 'wp_ai_client_prompt' ) && wp_ai_client_prompt()->is_supported_for_text_generation();
    }

    /**
     * Keep only role and text from a decoded chat history.
     *
     * @param mixed $messages Decoded JSON.
     * @return array
     */
    private function sanitize_chat_messages($messages) {
        if (!is_array($messages)) {
            return array();
        }

        $clean = array();
        $allowed_roles = array('system', 'user', 'assistant');

        foreach (array_slice($messages, -20) as $message) {
            if (!is_array($message)) {
                continue;
            }

            $role = isset($message['role']) ? sanitize_key($message['role']) : '';
            if (!in_array($role, $allowed_roles, true)) {
                continue;
            }

            if (!isset($message['content']) || !is_string($message['content'])) {
                continue;
            }

            $content = sanitize_textarea_field($message['content']);
            if ($content === '') {
                continue;
            }

            if (strlen($content) > 8000) {
                $content = substr($content, 0, 8000);
            }

            $clean[] = array(
                'role'    => $role,
                'content' => $content,
            );
        }

        return $clean;
    }
}

new Post_Snippets_Chatbot();