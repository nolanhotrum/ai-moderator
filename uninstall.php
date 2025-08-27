<?php
// Exit if uninstall not called from WordPress
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// Delete plugin options
delete_option('ai_moderator_threshold');
delete_option('ai_moderator_api_key');