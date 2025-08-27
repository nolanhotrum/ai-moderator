<?php
function ai_moderator_display_settings_page() {
    // Check user capabilities
    if (!current_user_can('manage_options')) {
        return;
    }
    
    // Show error if settings not saved
    if (isset($_GET['settings-updated'])) {
        add_settings_error(
            'ai_moderator_messages',
            'ai_moderator_message',
            __('Settings Saved', 'ai-moderator'),
            'updated'
        );
    }
    
    // Show error messages
    settings_errors('ai_moderator_messages');
    ?>
    <div class="wrap">
        <h1><?php echo esc_html(get_admin_page_title()); ?></h1>
        <form action="options.php" method="post">
            <?php
            settings_fields('ai_moderator_settings');
            do_settings_sections('ai_moderator_settings');
            ?>
            <table class="form-table">
                <tr>
                    <th scope="row">
                        <label for="ai_moderator_api_key">
                            <?php _e('API Key', 'ai-moderator'); ?>
                        </label>
                    </th>
                    <td>
                        <input type="password" 
                               id="ai_moderator_api_key" 
                               name="ai_moderator_api_key" 
                               value="<?php echo esc_attr(get_option('ai_moderator_api_key')); ?>" 
                               class="regular-text">
                        <p class="description">
                            <?php 
                            printf(
                                __('Get your API key from the %sPerspective API%s', 'ai-moderator'),
                                '<a href="https://perspectiveapi.com" target="_blank">',
                                '</a>'
                            );
                            ?>
                        </p>
                    </td>
                </tr>
                <tr>
                    <th scope="row">
                        <label for="ai_moderator_threshold">
                            <?php _e('Toxicity Threshold', 'ai-moderator'); ?>
                        </label>
                    </th>
                    <td>
                        <input type="number" 
                               id="ai_moderator_threshold" 
                               name="ai_moderator_threshold" 
                               value="<?php echo esc_attr(get_option('ai_moderator_threshold', 0.7)); ?>" 
                               min="0" max="1" step="0.05">
                        <p class="description">
                            <?php _e('Content scoring above this threshold will be blocked (0.0-1.0)', 'ai-moderator'); ?>
                        </p>
                    </td>
                </tr>
            </table>
            <?php submit_button(__('Save Settings', 'ai-moderator')); ?>
        </form>
    </div>
    <?php
}