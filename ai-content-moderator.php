<?php
/**
 * Plugin Name: AI Content Moderator
 * Description: Automatically moderates user content using AI
 * Author: Nolan Hotrum
 */

defined('ABSPATH') || exit;

define('AI_MODERATOR_PATH', plugin_dir_path(__FILE__));
define('AI_MODERATOR_URL', plugin_dir_url(__FILE__));

// ------ Safe includes (only require if file exists) ------
$class_file = AI_MODERATOR_PATH . 'includes/class-api-handler.php';
$settings_file = AI_MODERATOR_PATH . 'admin/settings-page.php';

if (file_exists($class_file)) {
    // avoid redeclare if already loaded by something else
    if (! class_exists('AI_Moderator_API')) {
        require_once $class_file;
    }
} else {
    error_log('AI Content Moderator: class-api-handler.php not found at ' . $class_file);
}

if (file_exists($settings_file)) {
    require_once $settings_file;
} else {
    error_log('AI Content Moderator: settings-page.php not found at ' . $settings_file);
}

// Activation - ensure options exist, but also check required files
register_activation_hook(__FILE__, 'ai_moderator_activate');
function ai_moderator_activate() {
    // create default options if not present
    if (get_option('ai_moderator_threshold') === false) {
        add_option('ai_moderator_threshold', 0.7);
    }
    if (get_option('ai_moderator_api_key') === false) {
        add_option('ai_moderator_api_key', '');
    }

    // sanity check: if class file or class missing, deactivate and notify admin
    if (! class_exists('AI_Moderator_API')) {
        // deactivate plugin to avoid fatal errors
        deactivate_plugins(plugin_basename(__FILE__));
        // attempt to notify admin via transient (shown on admin_init)
        set_transient('ai_moderator_activation_error', 'Required file or class not found. Please check plugin files.', 30);
    }
}

// show activation errors (transient) as admin notice
add_action('admin_notices', function() {
    if ($msg = get_transient('ai_moderator_activation_error')) {
        echo '<div class="notice notice-error"><p>' . esc_html($msg) . '</p></div>';
        delete_transient('ai_moderator_activation_error');
    }
});

// ---------- Settings registration ----------
add_action('admin_init', 'ai_moderator_settings_init');
function ai_moderator_settings_init() {
    register_setting('ai_moderator_settings', 'ai_moderator_api_key');
    register_setting('ai_moderator_settings', 'ai_moderator_threshold', [
        'type' => 'float',
        'sanitize_callback' => 'floatval'
    ]);
}

add_action('admin_menu', 'ai_moderator_admin_menu');
function ai_moderator_admin_menu() {
    add_options_page(
        'AI Content Moderation Settings',
        'AI Moderator',
        'manage_options',
        'ai-moderator-settings',
        'ai_moderator_display_settings_page'
    );
}

// ---------- Comment moderation ----------
add_filter('preprocess_comment', 'ai_moderator_check_comment', PHP_INT_MAX);
function ai_moderator_check_comment($comment_data) {
    // If the API class isn't available, allow comments and log
    if (! class_exists('AI_Moderator_API')) {
        error_log('AI Content Moderator: AI_Moderator_API class missing in preprocess_comment.');
        return $comment_data;
    }

    $threshold = (float) get_option('ai_moderator_threshold', 0.7);
    $api_key = get_option('ai_moderator_api_key', '');

    // Skip moderation if no API key configured
    if (empty($api_key)) {
        return $comment_data;
    }

    $content = isset($comment_data['comment_content']) ? $comment_data['comment_content'] : '';
    if ($content === '') {
        return $comment_data;
    }

    $result = AI_Moderator_API::analyze_text($content, $api_key);

    if (is_wp_error($result)) {
        // API error: log details and allow comment (safe fallback)
        error_log('AI Moderator API error: ' . $result->get_error_message());
        // include error data if available
        $extra = $result->get_error_data();
        if ($extra) {
            error_log('AI Moderator API error data: ' . print_r($extra, true));
        }
        return $comment_data;
    }

    if ($result && isset($result['toxicity_score'])) {
        $toxicity_score = (float) $result['toxicity_score'];

        if ($toxicity_score > $threshold) {
            // AJAX response (if appropriate)
            if (defined('DOING_AJAX') && DOING_AJAX) {
                wp_send_json_error([
                    'message' => __('Your comment was blocked for toxicity. Score: ', 'ai-moderator') . $toxicity_score
                ]);
            }

            // Normal comment submission: show friendly block page
            $message  = '<div style="max-width:600px;margin:2rem auto;padding:2rem;border:1px solid #e5e5e5;box-shadow:0 2px 10px rgba(0,0,0,0.1);font-family:sans-serif;">';
            $message .= '<h2 style="color:#d63638;margin-top:0;">Content Moderation Alert</h2>';
            $message .= '<p>Your comment was blocked because our AI detected potentially harmful content.</p>';
            $message .= '<blockquote style="background:#f8f8f8;padding:1rem;border-left:4px solid #d63638;margin:1.5rem 0;">' . esc_html($content) . '</blockquote>';
            $message .= '<p><strong>Toxicity Score:</strong> ' . number_format($toxicity_score, 3) . '/1.0';
            $message .= ' | <strong>Threshold:</strong> ' . $threshold . '</p>';
            $message .= '<div style="margin-top:1.5rem;">';
            $message .= '<a href="javascript:history.back()" style="display:inline-block;background:#2271b1;color:white;padding:10px 20px;text-decoration:none;border-radius:4px;margin-right:10px;">← Edit Comment</a>';
            $message .= '<a href="' . esc_url(get_permalink($comment_data['comment_post_ID'])) . '" style="display:inline-block;background:#555;color:white;padding:10px 20px;text-decoration:none;border-radius:4px;">View Post</a>';
            $message .= '</div></div>';

            wp_die(
                $message,
                'Comment Blocked by AI Moderation',
                ['response' => 403]
            );
        }
    }

    // default: let WordPress handle approval normally
    return $comment_data;
}

// ---------- Admin notice for missing API key ----------
add_action('admin_notices', 'ai_moderator_admin_notice');
function ai_moderator_admin_notice() {
    $api_key = get_option('ai_moderator_api_key');
    if (empty($api_key) && current_user_can('manage_options')) {
        $settings_url = admin_url('options-general.php?page=ai-moderator-settings');
        echo '<div class="notice notice-warning"><p>';
        printf(
            __('AI Content Moderator requires an API key to work. Please <a href="%s">configure it in the settings</a>.', 'ai-moderator'),
            esc_url($settings_url)
        );
        echo '</p></div>';
    }
}

// ---------- Debug footer widget (admin only) ----------
add_action('wp_footer', function() {
    if (current_user_can('manage_options')) {
        $api_key = get_option('ai_moderator_api_key');
        $threshold = get_option('ai_moderator_threshold', 0.7);

        echo '<div style="position:fixed;bottom:20px;right:20px;z-index:9999;background:#fff;padding:20px;border:3px solid red;max-width:500px;box-shadow:0 0 10px rgba(0,0,0,0.2);font-family:sans-serif;">';
        echo '<h3 style="margin-top:0;color:red;">AI MODERATOR DEBUG</h3>';
        echo '<p><strong>API Key:</strong> ' . ($api_key ? 'Set' : 'NOT SET!') . '</p>';
        echo '<p><strong>Threshold:</strong> ' . esc_html($threshold) . '</p>';
        echo '<p><strong>Hook:</strong> preprocess_comment</p>';
        echo '<p><em>Visible only to admins - remove after testing</em></p>';
        echo '</div>';
    }
});