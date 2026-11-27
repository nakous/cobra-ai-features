<?php
// Prevent direct access
defined('ABSPATH') || exit;
?>

<?php
// Hook for third-party authentication integrations (e.g., Google Auth)
do_action('cobra_before_register_form');
?>
<?php cobra_ai_icon_styles(); ?>
<div class="cobra-register-wrapper">
    <?php
    // Show success message
    if ($success): ?>
        <div class="cobra-message success">
            <p><?php _e('Registration successful! Please check your email to verify your account.', 'cobra-ai'); ?></p>
        </div>
    <?php else: ?>
        <?php echo $this->render_error_messages(); ?>
        <form method="post" class="cobra-form" id="cobra-register-form" action="<?php echo esc_url($form_action); ?>">
            <?php wp_nonce_field('cobra_register', '_wpnonce'); ?>
            <input type="hidden" name="cobra_register" value="1">

            <?php
            // Required Fields Section
            $required_fields = [
                'username' => [
                    'label' => esc_html__('Username', 'cobra-ai'),
                    'type' => 'text',
                    'autocomplete' => 'username',
                    'pattern' => \CobraAI\Features\Register\UsernamePolicy::pattern(),
                    'title' => \CobraAI\Features\Register\UsernamePolicy::message()
                ],
                'email' => [
                    'label' => __('Email', 'cobra-ai'),
                    'type' => 'email',
                    'autocomplete' => 'email'
                ],
                'password' => [
                    'label' => __('Password', 'cobra-ai'),
                    'type' => 'password',
                    'autocomplete' => 'new-password'
                ],
                'confirm_password' => [
                    'label' => __('Confirm Password', 'cobra-ai'),
                    'type' => 'password',
                    'autocomplete' => 'new-password'
                ]
            ];

            foreach ($required_fields as $field_id => $field): ?>
                <div class="cobra-form-row">
                    <label for="<?php echo esc_attr($field_id); ?>">
                        <?php echo esc_html($field['label']); ?>
                        <span class="required">*</span>
                    </label>

                    <?php if ($field['type'] === 'password'): ?>
                        <div class="password-wrapper">
                            <input type="password"
                                name="<?php echo esc_attr($field_id); ?>"
                                id="<?php echo esc_attr($field_id); ?>"
                                required
                                value="<?php echo $this->get_field_value($field_id, 'register'); ?>"
                                autocomplete="<?php echo esc_attr($field['autocomplete']); ?>"
                                <?php echo $field_id === 'password' ? 'minlength="8" data-cobra-new-password' : 'data-cobra-confirm="#password"'; ?>>
                            <button type="button" class="toggle-password" aria-label="<?php esc_attr_e('Toggle password visibility', 'cobra-ai'); ?>">
                                <?php echo cobra_ai_password_toggle_icon(); ?>
                            </button>
                        </div>
                        <?php if ($field_id === 'password'): ?>
                            <div class="password-strength-meter" aria-live="polite"><span class="strength-track"><span class="strength-bar"></span></span><span class="strength-text"></span></div>
                        <?php endif; ?>
                    <?php else: ?>
                        <input type="<?php echo esc_attr($field['type']); ?>"
                            name="<?php echo esc_attr($field_id); ?>"
                            id="<?php echo esc_attr($field_id); ?>"
                            value="<?php echo $this->get_field_value($field_id, 'register'); ?>"
                            required
                            autocomplete="<?php echo esc_attr($field['autocomplete']); ?>"
                            <?php if (!empty($field['pattern'])): ?>
                            pattern="<?php echo esc_attr($field['pattern']); ?>"
                            title="<?php echo esc_attr($field['title']); ?>"
                            <?php endif; ?>>
                    <?php endif; ?>
                </div>
            <?php endforeach;

            // Optional Fields
            foreach ($fields as $field_id => $field_config):
                // Skip required fields already handled
                if (isset($required_fields[$field_id])) {
                    continue;
                }

                // Skip disabled fields
                if (empty($field_config['enabled'])) {
                    continue;
                }
            ?>

                <div class="cobra-form-row">
                    <label for="<?php echo esc_attr($field_id); ?>">
                        <?php echo esc_html($this->get_field_label($field_id) ?: ucfirst(str_replace('_', ' ', $field_id))); ?>
                        <?php if (!empty($field_config['required'])): ?>
                            <span class="required">*</span> 
                        <?php endif; ?>
                    </label>

                    <?php switch ($field_id):
                        case 'about': ?>
                            <textarea name="<?php echo esc_attr($field_id); ?>"
                                id="<?php echo esc_attr($field_id); ?>"
                                rows="4"
                                <?php echo !empty($field_config['required']) ? 'required' : ''; ?>><?php echo esc_textarea($this->get_field_value($field_id, 'register') ?? ''); ?></textarea>
                        <?php break;

                        case 'country': ?>
                            <select name="<?php echo esc_attr($field_id); ?>"
                                id="<?php echo esc_attr($field_id); ?>"
                                <?php echo !empty($field_config['required']) ? 'required' : ''; ?>>
                                <option value=""><?php _e('Select Country', 'cobra-ai'); ?></option>
                                <?php foreach ($this->get_countries() as $code => $name): ?>
                                    <option value="<?php echo esc_attr($code); ?>"
                                        <?php selected($this->get_field_value($field_id, 'register') ?? '', $code); ?>>
                                        <?php echo esc_html($name); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        <?php break;

                        case 'phone': ?>
                            <input type="tel"
                                name="<?php echo esc_attr($field_id); ?>"
                                id="<?php echo esc_attr($field_id); ?>"
                                value="<?php echo esc_attr($this->get_field_value($field_id, 'register') ?? ''); ?>"
                                pattern="[0-9+\-\s()]+"
                                <?php echo !empty($field_config['required']) ? 'required' : ''; ?>>
                        <?php break;

                        default: ?>
                            <input type="text"
                                name="<?php echo esc_attr($field_id); ?>"
                                id="<?php echo esc_attr($field_id); ?>"
                                value="<?php echo esc_attr($this->get_field_value($field_id, 'register') ?? ''); ?>"
                                <?php echo !empty($field_config['required']) ? 'required' : ''; ?>>
                    <?php endswitch; ?>
                </div>
            <?php endforeach; ?>

            <?php \CobraAI\Features\Register\ChoiceFields::render(); ?>

            <?php if ($this->is_recaptcha_enabled()): ?>
                <div class="cobra-form-row recaptcha">
                    <?php $this->render_recaptcha('register'); ?>
                </div>
            <?php endif; ?>

            <?php
            // Privacy Policy Agreement
            $privacy_url =  get_privacy_policy_url();
            if ($privacy_url): ?>
                <div class="cobra-form-row privacy-agreement">
                    <label>
                        <input type="checkbox"
                            name="privacy_agreement"
                            value="1"
                            required>
                        <?php printf(
                            __('I have read and agree to the %s', 'cobra-ai'),
                            '<a href="' . esc_url($privacy_url) . '" target="_blank">' .
                                __('Privacy Policy', 'cobra-ai') .
                                '</a>'
                        ); ?>
                        <span class="required">*</span>
                    </label>
                </div>
            <?php endif; ?>

            <div class="cobra-form-row submit">
                <button type="submit" class="cobra-button">
                    <?php _e('Register', 'cobra-ai'); ?>
                </button>
            </div>

            <?php if ($this->get_page_url('login')): ?>
                <div class="cobra-form-links">
                    <p>
                        <?php printf(
                            __('Already have an account? %s', 'cobra-ai'),
                            '<a href="' . esc_url($this->get_page_url('login')) . '">' .
                                __('Login here', 'cobra-ai') .
                                '</a>'
                        ); ?>
                    </p>
                </div>
            <?php endif; ?>
        </form>

    <?php endif; // End success check 
    ?>
</div>
