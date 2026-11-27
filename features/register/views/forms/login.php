<?php
// Prevent direct access
defined('ABSPATH') || exit;
?>

<?php
// Hook for third-party login integrations (e.g., Google Auth)
do_action('cobra_before_login_form');
?>

 
<?php cobra_ai_icon_styles(); ?>
<div class="cobra-login-wrapper">
    <?php
    // Show message if account just verified
    if (isset($_GET['verified']) && $_GET['verified'] === '1'): ?>
        <div class="cobra-message success">
            <p><?php _e('Your email has been verified successfully. You can now login.', 'cobra-ai'); ?></p>
        </div>
    <?php endif; ?>
    <?php if (isset($_GET['verified']) && $_GET['verified'] === 'already'): ?>
        <div class="cobra-message success">
            <p><?php _e('Your email address is already confirmed. You can sign in.', 'cobra-ai'); ?></p>
        </div>
    <?php endif; ?>
    <?php
    // Show message if account is not verified because of verification link expired
    if (isset($_GET['verified']) && $_GET['verified'] === '0'): ?>
        <div class="cobra-message error">
            <p><?php _e('The verification link has expired. Please login to resend the verification email.', 'cobra-ai'); ?></p>
        </div>
    <?php endif; ?>
    <?php echo $this->render_error_messages(); ?>
    <form method="post" class="cobra-form" id="cobra-login-form" action="<?php echo esc_url($form_action); ?>">
        <?php wp_nonce_field('cobra_login', '_wpnonce'); ?>
        <input type="hidden" name="cobra_login" value="1">

        <div class="cobra-form-row">
            <label for="username">
                <?php _e('Username or Email', 'cobra-ai'); ?>
                <span class="required">*</span>
            </label>
            <input type="text"
                name="username"
                id="username"
                value="<?php echo $this->get_field_value('username', 'login'); ?>"
                required
                autocomplete="username">
        </div>

        <div class="cobra-form-row">
            <label for="password">
                <?php _e('Password', 'cobra-ai'); ?>
                <span class="required">*</span>
            </label>
            <div class="password-wrapper">
                <input type="password"
                    name="password"
                    id="password"
                    required
                    autocomplete="current-password">
                <button type="button" class="toggle-password" aria-label="<?php esc_attr_e('Toggle password visibility', 'cobra-ai'); ?>">
                    <?php echo cobra_ai_password_toggle_icon(); ?>
                </button>
            </div>
        </div>

        <div class="cobra-form-row remember-me">
            <label>
                <input type="checkbox" name="remember" value="1" <?php checked($this->get_field_value('remember', 'login'), '1'); ?>>
                <?php _e('Remember me', 'cobra-ai'); ?>
            </label>
        </div>

        <?php
        // Add reCAPTCHA if enabled
        if ($this->is_recaptcha_enabled()): ?>
            <div class="cobra-form-row recaptcha">
                <?php $this->render_recaptcha('cobra_login'); ?>
            </div>
        <?php endif; ?>

        <div class="cobra-form-row submit">
            <button type="submit" class="cobra-button">
                <?php _e('Login', 'cobra-ai'); ?>
            </button>
        </div>

        <div class="cobra-form-links">
            <?php if ($this->get_page_url('register')): ?>
                <a href="<?php echo esc_url($this->get_page_url('register')); ?>" class="register-link">
                    <?php _e('Create account', 'cobra-ai'); ?>
                </a>
            <?php endif; ?>

            <?php if ($this->get_page_url('forgot_password')): ?>
                <a href="<?php echo esc_url($this->get_page_url('forgot_password')); ?>" class="forgot-password-link">
                    <?php _e('Forgot password?', 'cobra-ai'); ?>
                </a>
            <?php endif; ?>
        </div>

        <?php if ($this->get_page_url('policy')): ?>
            <div class="cobra-form-policy">
                <p>
                    <?php printf(
                        __('By logging in, you agree to our %s', 'cobra-ai'),
                        '<a href="' . esc_url($this->get_page_url('policy')) . '">' .
                            __('Privacy Policy', 'cobra-ai') .
                            '</a>'
                    ); ?>
                </p>
            </div>
        <?php endif; ?>
    </form>
</div>

