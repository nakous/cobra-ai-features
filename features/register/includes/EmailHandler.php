<?php

namespace CobraAI\Features\Register;

class EmailHandler
{
    /**
     * Parent feature instance
     */
    private $feature;

    /**
     * Constructor
     */
    public function __construct($feature)
    {
        $this->feature = $feature;
    }

    /**
     * Send verification email
     */
    public function send_verification_email(int $user_id, string $token): bool
    {
        $user = get_user_by('id', $user_id);
        if (!$user) {
            return false;
        }

        $settings = $this->feature->get_settings();
        $template = $settings['emails']['verification'] ?? '';

        // Build verification URL
        $verify_url = add_query_arg([
            'action' => 'verify_email',
            'token' => $token,
            'user_id' => $user_id
        ], home_url());

        // Prepare variables
        $variables = [
            'user_name' => $user->display_name,
            'verification_link' =>   esc_url($verify_url) ,
            'verification_url' => $verify_url,
            'expiry_time' => '24 ' . __('hours', 'cobra-ai'),
            'site_name' => get_bloginfo('name')
        ];

        // Send email
        return $this->send_email(
            $user->user_email,
            __('Verify Your Email Address', 'cobra-ai'),
            $template,
            $variables,
            'verification',
            $user_id
        );
    }

    /**
     * Second and last invitation to confirm the address
     */
    public function send_verification_reminder(int $user_id, string $token): bool
    {
        $user = get_user_by('id', $user_id);
        if (!$user) {
            return false;
        }
        $settings = $this->feature->get_settings();
        $url = add_query_arg(['action' => 'verify_email', 'token' => $token, 'user_id' => $user_id], home_url());

        return $this->send_email(
            $user->user_email,
            __('Confirm your email address', 'cobra-ai'),
            $settings['emails']['verification_reminder'] ?? '',
            [
                'user_name'         => esc_html($user->display_name),
                'verification_link' => esc_url($url),
                'verification_url'  => esc_url($url),
                'expiry_time'       => '24 ' . __('hours', 'cobra-ai'),
                'site_name'         => get_bloginfo('name'),
            ],
            'verification_reminder',
            $user_id
        );
    }

    /**
     * Security notice after a password change
     */
    public function send_password_changed_email(int $user_id): bool
    {
        $user = get_user_by('id', $user_id);
        if (!$user) {
            return false;
        }
        $settings = $this->feature->get_settings();
        $page = (int) ($settings['pages']['forgot_password'] ?? 0);

        return $this->send_email(
            $user->user_email,
            __('Your password was changed', 'cobra-ai'),
            $settings['emails']['password_changed'] ?? '',
            [
                'user_name'           => esc_html($user->display_name),
                'change_date'         => esc_html(wp_date(get_option('date_format') . ' H:i')),
                'forgot_password_url' => esc_url($page ? get_permalink($page) : wp_lostpassword_url()),
                'site_name'           => get_bloginfo('name'),
            ],
            'password_changed',
            $user_id
        );
    }

    /**
     * Send confirmation email
     */
    public function send_confirmation_email(int $user_id): bool
    {
        $user = get_user_by('id', $user_id);
        if (!$user) {
            return false;
        }

        $settings = $this->feature->get_settings();
        $template = $settings['emails']['confirmation'] ?? '';

        // Get login URL
        $login_url = get_permalink($settings['pages']['login'] ?? '');

        // Prepare variables
        $variables = [
            'user_name' => $user->display_name,
            'login_link' => esc_url($login_url) ,
            'login_url' => $login_url,
            'site_name' => get_bloginfo('name')
        ];

        // Send email
        $sent = $this->send_email(
            $user->user_email,
            __('Email Verification Successful', 'cobra-ai'),
            $template,
            $variables,
            'confirmation',
            $user_id
        );
        if ($sent) {
            update_user_meta($user_id, '_cobra_welcome_sent', time());
        }

        return $sent;
    }

    /**
     * Welcome e-mail of an account created without address verification (mobile application, social login).
     * Sent once only. Triggered by the action cobra_register_send_welcome ($user_id).
     */
    public function send_welcome_once(int $user_id): bool
    {
        if (get_user_meta($user_id, '_cobra_welcome_sent', true) || EmailVerification::is_unverified($user_id)) {
            return false;
        }

        return $this->send_confirmation_email($user_id);
    }

    /**
     * Send approval email
     */
    public function send_approval_email(int $user_id): bool
    {
        $user = get_user_by('id', $user_id);
        if (!$user) {
            return false;
        }

        $settings = $this->feature->get_settings();
        $login_url = get_permalink($settings['pages']['login'] ?? '');

        $template = $this->get_template('approval');
        $variables = [
            'user_name' => $user->display_name,
            'login_link' => '<a href="' . esc_url($login_url) . '">' . __('Login', 'cobra-ai') . '</a>',
            'login_url' => $login_url
        ];

        return $this->send_email(
            $user->user_email,
            __('Account Approved', 'cobra-ai'),
            $template,
            $variables,
            'approval',
            $user_id
        );
    }

    /**
     * Send rejection email
     */
    public function send_rejection_email(int $user_id): bool
    {
        $user = get_user_by('id', $user_id);
        if (!$user) {
            return false;
        }

        $template = $this->get_template('rejection');
        $variables = [
            'user_name' => $user->display_name,
            'site_name' => get_bloginfo('name')
        ];

        return $this->send_email(
            $user->user_email,
            __('Account Application Status', 'cobra-ai'),
            $template,
            $variables,
            'rejection',
            $user_id
        );
    }

    /**
     * Send password reset email
     */
    public function send_password_reset_email(int $user_id, string $reset_key): bool
    {
        $user = get_user_by('id', $user_id);
        if (!$user) {
            return false;
        }

        $settings = $this->feature->get_settings();

        // Build reset URL
        $reset_url = add_query_arg([
            'action' => 'reset_password',
            'key' => $reset_key,
            'user_id' => $user_id
        ], get_permalink($settings['pages']['reset_password'] ?? ''));

        $template = $this->get_template('password_reset');
        $variables = [
            'user_name' => $user->display_name,
            'reset_link' => '<a href="' . esc_url($reset_url) . '">' . __('Reset Password', 'cobra-ai') . '</a>',
            'reset_url' => $reset_url,
            'expiry_time' => '24 ' . __('hours', 'cobra-ai')
        ];

        return $this->send_email(
            $user->user_email,
            __('Password Reset Request', 'cobra-ai'),
            $template,
            $variables,
            'password_reset',
            $user_id
        );
    }

    /**
     * Send admin notification
     */
    public function send_admin_notification(int $user_id, string $type): bool
    {
        $user = get_user_by('id', $user_id);
        if (!$user) {
            return false;
        }

        $admin_email = get_option('admin_email');
        $template = $this->get_template('admin_' . $type);
        $variables = [
            'user_name' => $user->display_name,
            'user_email' => $user->user_email,
            'registration_date' => get_user_meta($user_id, '_registration_date', true),
            'admin_url' => admin_url('user-edit.php?user_id=' . $user_id)
        ];

        $subject = sprintf(
            __('New User Registration: %s', 'cobra-ai'),
            $user->display_name
        );

        return $this->send_email(
            $admin_email,
            $subject,
            $template,
            $variables,
            'admin_notification'
        );
    }

    /**
     * Send email
     *
     * @param string $type    Identifier of the message, given to the filter cobra_ai_email_context.
     * @param int    $user_id Recipient account (0 for the administrator).
     */
    private function send_email(string $to, string $subject, string $template, array $variables = [], string $type = '', int $user_id = 0): bool
    {
        try {
            $context = \CobraAI\SharedEmailLayout::context($user_id, $type, $to);

            // Replace variables in content template ({{brand_color}} and {{site_name}} come from the context)
            $content = $this->replace_variables($template, array_merge([
                'brand_color' => $context['brand_color'],
                'site_name'   => $context['site_name'],
            ], $variables));

            // The site may add its own links after the text of a message
            $content .= (string) apply_filters('cobra_ai_email_extra_content', '', $type, $user_id);

            // Account e-mails are transactional: no unsubscribe link
            $body = \CobraAI\SharedEmailLayout::render($content, array_merge($context, ['subject' => $subject]));

            // Sender: the one configured in the SMTP module when it is active, otherwise the site administrator
            $sender = apply_filters('cobra_ai_email_sender', [
                'name'  => get_bloginfo('name'),
                'email' => get_option('admin_email'),
            ]);

            $headers = [
                'Content-Type: text/html; charset=UTF-8',
                'From: ' . wp_specialchars_decode($sender['name'], ENT_QUOTES) . ' <' . $sender['email'] . '>'
            ];

            return \CobraAI\SharedEmailLayout::send($to, $subject, $body, $headers);
        } catch (\Exception $e) {
            error_log('Email sending failed: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Get email template
     */
    private function get_template(string $template): string
    {
        $template_path = __DIR__ . '/../templates/email/' . $template . '.html';

        if (file_exists($template_path)) {
            return file_get_contents($template_path);
        }

        return '';
    }

    /**
     * Replace variables in template
     */
    private function replace_variables(string $template, array $variables): string
    {
        foreach ($variables as $key => $value) {
            // Replace double braces FIRST to avoid partial match inside {{key}}
            $template = str_replace('{{' . $key . '}}', $value, $template);
            $template = str_replace('{' . $key . '}',   $value, $template);
        }

        return $template;
    }

    
    /**
     * Get email footer with styling for HTML emails
     * 
     * @return string HTML formatted footer
     */
    public function get_email_footer(): string
    {
        $site_name = get_bloginfo('name');
        $site_url = home_url();
        $year = date('Y');
        $settings = $this->feature->get_settings();
        $support_email =    get_option('admin_email');
        $privacy_url =    $settings['pages']['policy'] ?? home_url();

        return '
    <p style="margin-bottom:10px; color:#666666; font-family:Arial, sans-serif; font-size:14px; text-align:center;">
        ' . sprintf(__('This email was sent from %s', 'cobra-ai'), $site_name) . '
    </p>
    <p style="margin-bottom:10px; color:#666666; font-family:Arial, sans-serif; font-size:14px; text-align:center;">
        ' . __('If you have any questions, please contact us at:', 'cobra-ai') . ' 
        <a href="mailto:' . esc_attr($support_email) . '" style="color:#0056b3; text-decoration:underline;">' . esc_html($support_email) . '</a>
    </p>
    <p style="margin:0; color:#666666; font-family:Arial, sans-serif; font-size:12px; text-align:center;">
        <a href="' . esc_url($site_url) . '" style="color:#666666; text-decoration:underline;">' . esc_html($site_name) . '</a> | 
        <a href="' . esc_url($privacy_url) . '" style="color:#666666; text-decoration:underline;">' . __('Privacy Policy', 'cobra-ai') . '</a>
    </p>
    <p style="margin:5px 0 0 0; color:#666666; font-family:Arial, sans-serif; font-size:12px; text-align:center;">
        &copy; ' . $year . ' ' . esc_html($site_name) . '. ' . __('All rights reserved.', 'cobra-ai') . '
    </p>';
    }
    /**
     * Get default templates
     */
    public function get_default_templates(): array
    {
        return [
            'verification' => $this->get_template('verification'),
            'confirmation' => $this->get_template('confirmation'),
            'approval' => $this->get_template('approval'),
            'rejection' => $this->get_template('rejection'),
            'password_reset' => $this->get_template('password_reset'),
            'admin_notification' => $this->get_template('admin_notification')
        ];
    }

     
}
