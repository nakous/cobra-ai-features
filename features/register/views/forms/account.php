<?php
//'views/forms/account.php'
// Prevent direct access
defined('ABSPATH') || exit;

// Get current user
$current_user = wp_get_current_user();
?>

<div class="cobra-account-wrapper">
    <?php
    // Show messages if any
    if (!empty($errors->get_error_messages())): ?>
        <div class="cobra-message error">
            <?php foreach ($errors->get_error_messages() as $error): ?>
                <p><?php echo esc_html($error); ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <?php
    // Address not confirmed yet: notice with the button that sends the confirmation e-mail.
    echo apply_filters('cobra_register_verification_notice', '', $user->ID, ['title' => __('Your email address is not confirmed yet.', 'cobra-ai')]);
    ?>
    <?php if ($success): ?>
        <div class="cobra-message success" role="status">
            <p><?php echo esc_html($this->password_result !== null
                ? __('Your password has been changed.', 'cobra-ai')
                : __('Your profile has been updated successfully.', 'cobra-ai')); ?></p>
        </div>
    <?php endif; ?>

    <!-- Account Navigation -->
    <div class="cobra-account-nav">
        <ul class="cobra-tabs">
            <!-- add a hook for a dynanamic tabs, other feature can use this hook to display tabs -->

            <li>
                <a href="#profile" class="active" data-tab="profile">
                    <?php _e('Profile', 'cobra-ai'); ?>
                </a>
            </li>
            <?php
            // Display dynamic tabs added by other plugins
            do_action('cobra_register_profile_tab');
            ?>
            <li>
                <a href="#password" data-tab="password">
                    <?php _e('Change Password', 'cobra-ai'); ?>
                </a>
            </li>
            <?php if (!empty($settings['fields']['avatar']['enabled'])): ?>
                <li>
                    <a href="#avatar" data-tab="avatar">
                        <?php _e('Profile Picture', 'cobra-ai'); ?>
                    </a>
                </li>
            <?php endif; ?>
            <li>
                <a href="#privacy" data-tab="privacy">
                    <?php _e('Privacy', 'cobra-ai'); ?>
                </a>
            </li>
        </ul>
    </div>

    <!-- Profile Tab -->
    <div class="cobra-tab-content active" id="profile-content">
        <form method="post" class="cobra-form" id="profile-form">
            <?php wp_nonce_field('cobra_update_profile', '_profile_nonce'); ?>
            <input type="hidden" name="cobra_update_account" value="update_profile">

            <?php
            // Display enabled fields
            foreach ($fields as $field_key => $field_config):
                // Skip password and avatar fields
                if (in_array($field_key, ['password', 'confirm_password', 'avatar'])) {
                    continue;
                }

                if (!$field_config['enabled']) {
                    continue;
                }

                //     ? $current_user->user_email
                // if $field_key === username, get the username from the user object
                if ($field_key === 'username') {
                    $field_value = $current_user->user_login;
                } elseif ($field_key === 'email') {
                    $field_value = $current_user->user_email;
                } else {
                    $field_value = get_user_meta($current_user->ID, $field_key, true);
                }
            ?>
                <div class="cobra-form-row">
                    <label for="<?php echo esc_attr($field_key); ?>">
                        <?php echo esc_html($this->get_field_label($field_key) ?: ucfirst(str_replace('_', ' ', $field_key))); ?>
                        <?php if (!empty($field_config['required'])): ?>
                            <span class="required">*</span>
                        <?php endif; ?>
                    </label>

                    <?php if ($field_key === 'about'): ?>
                        <textarea name="<?php echo esc_attr($field_key); ?>"
                            id="<?php echo esc_attr($field_key); ?>"
                            rows="5"
                            <?php echo !empty($field_config['required']) ? 'required' : ''; ?>><?php echo esc_textarea($field_value); ?></textarea>

                    <?php elseif ($field_key === 'country'): ?>
                        <select name="<?php echo esc_attr($field_key); ?>"
                            id="<?php echo esc_attr($field_key); ?>"
                            <?php echo !empty($field_config['required']) ? 'required' : ''; ?>>
                            <option value=""><?php _e('Select Country', 'cobra-ai'); ?></option>
                            <?php
                            foreach ($this->get_countries() as $code => $name): ?>
                                <option value="<?php echo esc_attr($code); ?>"
                                    <?php selected($field_value, $code); ?>>
                                    <?php echo esc_html($name); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>

                    <?php else: ?>
                        <input type="<?php echo $field_key === 'email' ? 'email' : 'text'; ?>"
                            name="<?php echo esc_attr($field_key); ?>"
                            id="<?php echo esc_attr($field_key); ?>"
                            value="<?php echo esc_attr($field_value); ?>"
                            <?php echo !empty($field_config['required']) ? 'required' : ''; ?>
                            <?php echo $field_key === 'email' || $field_key === 'username' ? 'readonly' : ''; ?>>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>

            <?php \CobraAI\Features\Register\ChoiceFields::render(get_current_user_id()); ?>

            <div class="cobra-form-row cobra-account-actions">
                <button type="submit" class="cobra-button">
                    <?php _e('Update Profile', 'cobra-ai'); ?>
                </button>
                <!-- Logout btn -->
                <a href="<?php echo esc_url(wp_logout_url(home_url())); ?>"
                    class="cobra-button button-secondary">
                    <?php _e('Logout', 'cobra-ai'); ?>
                </a>
            </div>
        </form>
    </div>

    <!-- Password Tab -->
    <div class="cobra-tab-content" id="password-content">
        <form method="post" class="cobra-form" id="password-form">
            <?php wp_nonce_field('cobra_change_password', '_password_nonce'); ?>
            <input type="hidden" name="cobra_change_password" value="change_password">

            <div class="cobra-form-row">
                <label for="current_password">
                    <?php _e('Current Password', 'cobra-ai'); ?>
                    <span class="required">*</span>
                </label>
                <div class="password-wrapper">
                    <input type="password"
                        name="current_password"
                        id="current_password"
                        required
                        autocomplete="current-password">
                    <button type="button" class="toggle-password" aria-label="<?php esc_attr_e('Toggle password visibility', 'cobra-ai'); ?>">
                        <?php echo cobra_ai_password_toggle_icon(); ?>
                    </button>
                </div>
            </div>

            <div class="cobra-form-row">
                <label for="new_password">
                    <?php _e('New Password', 'cobra-ai'); ?>
                    <span class="required">*</span>
                </label>
                <div class="password-wrapper">
                    <input type="password"
                        name="new_password"
                        id="new_password"
                        required
                        autocomplete="new-password"
                        minlength="8" data-cobra-new-password>
                    <button type="button" class="toggle-password" aria-label="<?php esc_attr_e('Toggle password visibility', 'cobra-ai'); ?>">
                        <?php echo cobra_ai_password_toggle_icon(); ?>
                    </button>
                </div>
                <div class="password-strength-meter" aria-live="polite"><span class="strength-track"><span class="strength-bar"></span></span><span class="strength-text"></span></div>
                <p class="description"><?php _e('Password must be at least 8 characters long and include a letter and a number.', 'cobra-ai'); ?></p>
            </div>

            <div class="cobra-form-row">
                <label for="confirm_password">
                    <?php _e('Confirm New Password', 'cobra-ai'); ?>
                    <span class="required">*</span>
                </label>
                <div class="password-wrapper">
                    <input type="password"
                        name="confirm_password"
                        id="confirm_password"
                        required
                        autocomplete="new-password"
                        data-cobra-confirm="#new_password">
                    <button type="button" class="toggle-password" aria-label="<?php esc_attr_e('Toggle password visibility', 'cobra-ai'); ?>">
                        <?php echo cobra_ai_password_toggle_icon(); ?>
                    </button>
                </div>
            </div>

            <div class="cobra-form-row">
                <button type="submit" class="cobra-button">
                    <?php _e('Change Password', 'cobra-ai'); ?>
                </button>

            </div>
        </form>
    </div>
    <!-- add a hook for a dynanamic content tabs, other feature can use this hook to display tabs -->
    <!-- Avatar Tab -->
    <?php if (!empty($settings['fields']['avatar']['enabled'])): ?>
        <div class="cobra-tab-content" id="avatar-content">
            <form method="post" class="cobra-form" id="avatar-form" enctype="multipart/form-data">
                <?php wp_nonce_field('cobra_update_avatar', '_avatar_nonce'); ?>
                <input type="hidden" name="cobra_action" value="update_avatar">

                <div class="cobra-avatar-preview">
                    <?php
                    $avatar_id = get_user_meta($current_user->ID, 'avatar', true);
                    if ($avatar_id): ?>
                        <img src="<?php echo esc_url(wp_get_attachment_url($avatar_id)); ?>"
                            alt="<?php echo esc_attr($current_user->display_name); ?>"
                            class="current-avatar">
                    <?php else: ?>
                        <?php echo get_avatar($current_user->ID, 150); ?>
                    <?php endif; ?>
                </div>

                <div class="cobra-form-row">
                    <label for="avatar">
                        <?php _e('Upload New Picture', 'cobra-ai'); ?>
                    </label>
                    <input type="file"
                        name="avatar"
                        id="avatar"
                        accept="image/*">
                    <p class="description">
                        <?php _e('Maximum file size: 2MB. Allowed types: JPG, PNG, GIF', 'cobra-ai'); ?>
                    </p>
                </div>

                <?php if ($avatar_id): ?>
                    <div class="cobra-form-row">
                        <label>
                            <input type="checkbox" name="remove_avatar" value="1">
                            <?php _e('Remove current picture', 'cobra-ai'); ?>
                        </label>
                    </div>
                <?php endif; ?>

                <div class="cobra-form-row">
                    <button type="submit" class="cobra-button">
                        <?php _e('Update Picture', 'cobra-ai'); ?>
                    </button>
                </div>
            </form>
        </div>
    <?php endif; ?>

    <!-- Privacy Tab -->
    <div class="cobra-tab-content" id="privacy-content">
        <div class="cobra-gdpr-section">
            <h3><?php _e('Your Privacy Rights', 'cobra-ai'); ?></h3>
            <p><?php _e('You have the right to:', 'cobra-ai'); ?></p>
            <ul>
                <li><?php _e('Request a copy of your data', 'cobra-ai'); ?></li>
                <li><?php _e('Request data correction', 'cobra-ai'); ?></li>
                <li><?php _e('Request data deletion', 'cobra-ai'); ?></li>
            </ul>

            <div class="cobra-form-row cobra-account-actions">
                <?php if (get_privacy_policy_url()): ?>
                    <a href="<?php echo esc_url(get_privacy_policy_url()); ?>" class="cobra-button button-secondary" target="_blank" rel="noopener">
                        <?php _e('View Privacy Policy', 'cobra-ai'); ?>
                    </a>
                <?php endif; ?>
                <?php $contact_url = (string) apply_filters('cobra_register_privacy_contact_url', ''); ?>
                <?php if ($contact_url !== ''): ?>
                    <a href="<?php echo esc_url($contact_url); ?>" class="cobra-button">
                        <?php _e('Contact us about my data', 'cobra-ai'); ?>
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php

    do_action('cobra_register_profile_tab_content');
    ?>

</div>

