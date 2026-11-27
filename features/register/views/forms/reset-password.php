<?php
// Prevent direct access
defined('ABSPATH') || exit;

// Get reset key and user ID from URL
$reset_key = isset($_GET['key']) ? sanitize_text_field($_GET['key']) : '';
$user_id = isset($_GET['user_id']) ? absint($_GET['user_id']) : 0;

// Verify reset key
$is_valid_key = $this->verify_reset_key($user_id, $reset_key);
?>

<?php cobra_ai_icon_styles(); ?>
<div class="cobra-reset-password-wrapper">
    <?php 
    // Show errors if any
    if (!empty($errors->get_error_messages())): ?>
        <div class="cobra-message error">
            <?php foreach ($errors->get_error_messages() as $error): ?>
                <p><?php echo esc_html($error); ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if ($success): ?>
        <div class="cobra-message success">
            <p><?php _e('Your password has been reset successfully.', 'cobra-ai'); ?></p>
            <?php if ($this->get_page_url('login')): ?>
                <p>
                    <a href="<?php echo esc_url($this->get_page_url('login')); ?>" class="button">
                        <?php _e('Log in with your new password', 'cobra-ai'); ?>
                    </a>
                </p>
            <?php endif; ?>
        </div>

    <?php elseif (!$is_valid_key): ?>
        <div class="cobra-message error">
            <p><?php _e('This password reset link is invalid or has expired.', 'cobra-ai'); ?></p>
            <?php if ($this->get_page_url('forgot_password')): ?>
                <p>
                    <a href="<?php echo esc_url($this->get_page_url('forgot_password')); ?>">
                        <?php _e('Request a new password reset link', 'cobra-ai'); ?>
                    </a>
                </p>
            <?php endif; ?>
        </div>

    <?php else: ?>
        <div class="cobra-form-header">
            <h2><?php _e('Reset Your Password', 'cobra-ai'); ?></h2>
            <p><?php _e('Please enter your new password below.', 'cobra-ai'); ?></p>
        </div>

        <form method="post" class="cobra-form" id="cobra-reset-password-form">
            <?php wp_nonce_field('cobra_reset_password', '_wpnonce'); ?>
            <input type="hidden" name="cobra_reset_password" value="1">
            <input type="hidden" name="key" value="<?php echo esc_attr($reset_key); ?>">
            <input type="hidden" name="user_id" value="<?php echo esc_attr($user_id); ?>">

            <div class="cobra-form-row">
                <label for="password">
                    <?php _e('New Password', 'cobra-ai'); ?>
                    <span class="required">*</span>
                </label>
                <div class="password-wrapper">
                    <input type="password" 
                           name="password" 
                           id="password" 
                           required
                           minlength="8"
                           data-cobra-new-password
                           autocomplete="new-password">
                    <button type="button" 
                            class="toggle-password" 
                            aria-label="<?php esc_attr_e('Toggle password visibility', 'cobra-ai'); ?>">
                        <?php echo cobra_ai_password_toggle_icon(); ?>
                    </button>
                </div>
                <div class="password-strength-meter" aria-live="polite"><span class="strength-track"><span class="strength-bar"></span></span><span class="strength-text"></span></div>
                <p class="description">
                    <?php _e('Password must be at least 8 characters long and include a letter and a number.', 'cobra-ai'); ?>
                </p>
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
                           data-cobra-confirm="#password"
                           autocomplete="new-password">
                    <button type="button" 
                            class="toggle-password" 
                            aria-label="<?php esc_attr_e('Toggle password visibility', 'cobra-ai'); ?>">
                        <?php echo cobra_ai_password_toggle_icon(); ?>
                    </button>
                </div>
            </div>

            <?php if ($this->is_recaptcha_enabled()): ?>
                <div class="cobra-form-row recaptcha">
                    <?php $this->render_recaptcha('reset_password'); ?>
                </div>
            <?php endif; ?>

            <div class="cobra-form-row submit">
                <button type="submit" class="cobra-button">
                    <?php _e('Reset Password', 'cobra-ai'); ?>
                </button>
            </div>

            <div class="cobra-form-links">
                <?php if ($this->get_page_url('login')): ?>
                    <a href="<?php echo esc_url($this->get_page_url('login')); ?>">
                        <?php _e('Back to login', 'cobra-ai'); ?>
                    </a>
                <?php endif; ?>
            </div>
        </form>

        <div class="cobra-password-requirements">
            <h3><?php _e('Password Requirements', 'cobra-ai'); ?></h3>
            <ul>
                <li class="requirement" data-requirement="length">
                    <span class="requirement-icon"><span class="requirement-icon__yes"><?php echo cobra_ai_icon('check'); ?></span><span class="requirement-icon__no"><?php echo cobra_ai_icon('close'); ?></span></span>
                    <?php _e('At least 8 characters long', 'cobra-ai'); ?>
                </li>
                <li class="requirement" data-requirement="letter">
                    <span class="requirement-icon"><span class="requirement-icon__yes"><?php echo cobra_ai_icon('check'); ?></span><span class="requirement-icon__no"><?php echo cobra_ai_icon('close'); ?></span></span>
                    <?php _e('Contains a letter', 'cobra-ai'); ?>
                </li>
                <li class="requirement" data-requirement="number">
                    <span class="requirement-icon"><span class="requirement-icon__yes"><?php echo cobra_ai_icon('check'); ?></span><span class="requirement-icon__no"><?php echo cobra_ai_icon('close'); ?></span></span>
                    <?php _e('Contains number', 'cobra-ai'); ?>
                </li>
            </ul>
        </div>
    <?php endif; ?>
</div>

