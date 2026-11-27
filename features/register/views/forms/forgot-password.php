<?php
// Prevent direct access
defined('ABSPATH') || exit;
?>

<div class="cobra-forgot-password-wrapper">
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
            <p><?php _e('If an account exists for these details, password reset instructions have been sent by email.', 'cobra-ai'); ?></p>
            <?php if ($this->get_page_url('login')): ?>
                <p>
                    <a href="<?php echo esc_url($this->get_page_url('login')); ?>">
                        <?php _e('Return to login', 'cobra-ai'); ?>
                    </a>
                </p>
            <?php endif; ?>
        </div>
    <?php else: ?>

        <div class="cobra-form-header">
            <h2><?php _e('Reset Your Password', 'cobra-ai'); ?></h2>
            <p><?php _e('Enter your email address or username and we\'ll send you a link to reset your password.', 'cobra-ai'); ?></p>
        </div>

        <form method="post" class="cobra-form" id="cobra-forgot-password-form">
            <?php wp_nonce_field('cobra_forgot_password', '_wpnonce'); ?>
            <input type="hidden" name="cobra_forgot_password" value="1">

            <div class="cobra-form-row">
                <label for="user_login">
                    <?php _e('Email or Username', 'cobra-ai'); ?>
                    <span class="required">*</span>
                </label>
                <input type="text" 
                       name="user_login" 
                       id="user_login" 
                       value="<?php echo esc_attr($_POST['user_login'] ?? ''); ?>" 
                       required>
                <p class="description">
                    <?php _e('Enter the email address or username associated with your account.', 'cobra-ai'); ?>
                </p>
            </div>

            <?php if ($this->is_recaptcha_enabled()): ?>
                <div class="cobra-form-row recaptcha">
                    <?php $this->render_recaptcha('forgot_password'); ?>
                </div>
            <?php endif; ?>

            <div class="cobra-form-row submit">
                <button type="submit" class="cobra-button">
                    <?php _e('Send Reset Link', 'cobra-ai'); ?>
                </button>
            </div>

            <div class="cobra-form-links">
                <?php if ($this->get_page_url('login')): ?>
                    <a href="<?php echo esc_url($this->get_page_url('login')); ?>" class="login-link">
                        <?php _e('Back to login', 'cobra-ai'); ?>
                    </a>
                <?php endif; ?>

                <?php if ($this->get_page_url('register')): ?>
                    <a href="<?php echo esc_url($this->get_page_url('register')); ?>" class="register-link">
                        <?php _e('Create account', 'cobra-ai'); ?>
                    </a>
                <?php endif; ?>
            </div>
        </form>

    <?php endif; ?>
</div>

