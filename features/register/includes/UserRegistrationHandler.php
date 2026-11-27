<?php

namespace CobraAI\Features\Register;

use WP_Error;

class UserRegistrationHandler
{
    /**
     * Parent feature instance
     */
    private $feature;

    /**
     * Email handler instance
     */
    private $email_handler;

    /**
     * True while an account coming from a web registration form (this feature's forms
     * or wp-login.php) is being created.
     */
    private static $from_web_form = false;

    /**
     * Constructor
     */
    const REMINDER_CRON = 'cobra_register_verification_reminder';

    public function __construct($feature)
    {
        $this->feature = $feature;
        $this->email_handler = new EmailHandler($feature);
    }

    /**
     * Mark the account about to be created as coming from a web registration form
     */
    public static function mark_web_registration(): void
    {
        self::$from_web_form = true;
    }

    /**
     * Handle user registration
     */
    public function handle_registration($user_id): void
    {
        try {
            // Get settings
            $settings = $this->feature->get_settings();

            // Set default role
            $user = get_user_by('id', $user_id);
            // checl meta cobra_google_registered if === 1 and exist
            $cobra_google_registered = get_user_meta($user_id, 'cobra_google_registered', true);

            // Accounts created by an API, a mobile app, an import or an administrator keep
            // their role and receive no verification e-mail from this feature.
            $should_handle = self::$from_web_form || $cobra_google_registered === "1";
            self::$from_web_form = false; // the mark is valid for one account only
            if (!apply_filters('cobra_register_should_handle', $should_handle, $user_id)) {
                return;
            }

            if ($cobra_google_registered === "1") {
                $user->set_role('subscriber');
                update_user_meta($user_id, '_email_verified', true);
                update_user_meta($user_id, '_registration_date', current_time('mysql'));
                // Track registration source for wp-admin/users.php display
                update_user_meta($user_id, 'discovery_source', 'Web_Google');
                $this->log_action($user_id, 'register', 'completed');
                // Notify other features (e.g. email-marketing onboarding)
                do_action('cobra_register_user_confirmed', $user_id);
                return;
            }else {
                $user->set_role($settings['general']['default_role']);

                // Generate verification token
                $token = $this->generate_verification_token($user_id);

                // Save registration data
                update_user_meta($user_id, '_email_verified', false);
                update_user_meta($user_id, '_registration_date', current_time('mysql'));
                // Track registration source for wp-admin/users.php display
                update_user_meta($user_id, 'discovery_source', 'Web_Form');
    
                // Log registration
                $this->log_action($user_id, 'register', 'completed');
    
                // Send verification email
                $this->email_handler->send_verification_email($user_id, $token);
            }
           
        } catch (\Exception $e) {
            $this->log_action($user_id, 'register', 'failed', ['error' => $e->getMessage()]);
        }
    }
    public function handle_resend_verification(): void
    {
        check_ajax_referer('cobra-ai-register', 'nonce');

        $user_id = absint($_POST['user_id'] ?? 0);

        // Validate user ID
        if ($user_id <= 0) {
            wp_send_json_error(['message' => __('Invalid user ID.', 'cobra-ai')]);
            return;
        }

        // Non-admins may only resend for themselves
        if (!current_user_can('manage_options') && get_current_user_id() !== $user_id) {
            wp_send_json_error(['message' => __('Permission denied.', 'cobra-ai')]);
            return;
        }

        $limited = !current_user_can('manage_options');
        if ($limited && ($refusal = EmailVerification::send_refusal($user_id)) !== '') {
            wp_send_json_error(['message' => $refusal]);
            return;
        }
        if (!empty($_POST['return_url'])) {
            EmailVerification::set_return_url($user_id, esc_url_raw(wp_unslash($_POST['return_url'])));
        }

        try {
            // Generate verification token
            $token = $this->generate_verification_token($user_id);

            // Send verification email
            if (!$this->email_handler->send_verification_email($user_id, $token)) {
                throw new \Exception('verification email not sent');
            }
            if ($limited) {
                EmailVerification::record_send($user_id);
            }

            wp_send_json_success([
                'message' => __('Verification email sent successfully.', 'cobra-ai')
            ]);
        } catch (\Exception $e) {
            $this->log_action($user_id, 'resend_verification', 'failed', ['error' => $e->getMessage()]);
            wp_send_json_error(['message' => __('Failed to send verification email.', 'cobra-ai')]);
        }
    }
    /**
     * Handle email verification
     */
    public function handle_email_verification(): void
    {
        if (
            !isset($_GET['action']) || $_GET['action'] !== 'verify_email' ||
            !isset($_GET['token']) || !isset($_GET['user_id'])
        ) {
            return;
        }

        try {
            $user_id = absint($_GET['user_id']);
            $token = sanitize_text_field(wp_unslash($_GET['token']));

            // Unknown or expired link
            if (!$this->has_valid_token($user_id, $token)) {
                wp_redirect(add_query_arg(['verified' => '0'], $this->get_page_url('login')));
                exit;
            }

            if (!EmailVerification::is_unverified($user_id)) {
                wp_redirect(add_query_arg(['verified' => 'already'], $this->get_page_url('login')));
                exit;
            }

            // Opening the link changes nothing: mail scanners open links before the user does.
            // The address is confirmed by the button of the page, which sends a POST request.
            if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || empty($_POST['cobra_confirm_email'])) {
                $this->ask_confirmation($user_id, $token);
            }

            $this->mark_verified($user_id, true);
            $this->delete_other_tokens($user_id, $token);

            // Still signed in as this user: back to the page the confirmation was asked from.
            $return_url = (string) get_user_meta($user_id, EmailVerification::META_RETURN, true);
            delete_user_meta($user_id, EmailVerification::META_RETURN);
            if ($return_url !== '' && get_current_user_id() === $user_id) {
                wp_safe_redirect(add_query_arg(['verified' => '1'], $return_url));
                exit;
            }

            // Redirect to login page with success message
            $redirect_url = add_query_arg(
                ['verified' => '1'],
                $this->get_page_url('login')
            );
            wp_redirect($redirect_url);
            exit;
        } catch (\Exception $e) {
            $this->log_action($user_id ?? 0, 'verify', 'failed', ['error' => $e->getMessage()]);
            wp_die($e->getMessage());
        }
    }

    /** New confirmation link sent to the address of the account. */
    public function send_new_confirmation(int $user_id): bool
    {
        return $this->email_handler->send_verification_email($user_id, $this->generate_verification_token($user_id));
    }

    /** Sends the visitor to the page holding the « confirm my address » button. */
    private function ask_confirmation(int $user_id, string $token): void
    {
        $settings = $this->feature->get_settings();

        if (!empty($settings['pages']['login'])) {
            nocache_headers();
            wp_safe_redirect(add_query_arg(
                ['cobra_confirm' => $token, 'cobra_user' => $user_id],
                $this->get_page_url('login')
            ));
            exit;
        }

        // No login page configured: the button is shown on a plain page.
        nocache_headers();
        wp_die(
            EmailVerification::confirmation_form($user_id, $token, $this->feature->get_path()),
            esc_html__('Confirm your email address', 'cobra-ai'),
            ['response' => 200]
        );
    }

    /** Records that the address of this account is confirmed. */
    public function mark_verified(int $user_id, bool $send_confirmation = false): void
    {
        // Update user status
        update_user_meta($user_id, '_email_verified', true);

        // Update user role if verification successful
        $user = get_user_by('id', $user_id);
        if ($user && in_array('pending', (array) $user->roles, true)) {
            $user->set_role('subscriber');
        }

        // Log verification
        $this->log_action($user_id, 'verify', 'completed');

        if ($send_confirmation) {
            $this->email_handler->send_confirmation_email($user_id);
        }

        // Notify other features (e.g. email-marketing onboarding)
        do_action('cobra_register_user_confirmed', $user_id);
    }

    /**
     * Handle user logout
     */
    public function handle_logout(): void
    {
        $settings = $this->feature->get_settings();
        $redirect_url = $settings['redirects']['after_logout'] ?? home_url();
        wp_redirect($redirect_url);
        exit;
    }

    /**
     * Register a new user
     */
    public function register_user(array $data): int
    {
        // Validate required fields
        $required_fields = $this->get_required_fields();
        foreach ($required_fields as $field) {
            if (empty($data[$field])) {
                throw new \Exception(sprintf(
                    __('Field "%s" is required.', 'cobra-ai'),
                    $field
                ));
            }
        }

        // Validate email
        if (!is_email($data['email'])) {
            throw new \Exception(__('Invalid email address.', 'cobra-ai'));
        }

        // Check if email exists
        if (email_exists($data['email'])) {
            throw new \Exception(__('Email address already registered.', 'cobra-ai'));
        }

        // Validate username: same rule as the form
        if (($refused = UsernamePolicy::error((string) $data['username'])) !== '') {
            throw new \Exception($refused);
        }
        if (username_exists($data['username'])) {
            throw new \Exception(__('Username already exists.', 'cobra-ai'));
        }

        // Validate password
        if ($data['password'] !== $data['confirm_password']) {
            throw new \Exception(__('Passwords do not match.', 'cobra-ai'));
        }
        if (($weak = PasswordPolicy::error((string) $data['password'])) !== '') {
            throw new \Exception($weak);
        }

        // Create user
        self::$from_web_form = true;
        try {
            $user_id = wp_create_user(
                $data['username'],
                $data['password'],
                $data['email']
            );
        } finally {
            self::$from_web_form = false;
        }

        // update option user 
        // not Show Toolbar when viewing site fpr user
        update_user_meta($user_id, 'show_admin_bar_front', 'false');

        if (is_wp_error($user_id)) {
            throw new \Exception($user_id->get_error_message());
        }

        // Save additional fields
        $fields = $this->get_enabled_fields();
        foreach ($fields as $field) {
            if (isset($data[$field]) && !in_array($field, ['username', 'email', 'password', 'confirm_password'])) {
                update_user_meta($user_id, $field, sanitize_text_field($data[$field]));
            }
        }

        return $user_id;
    }

    /**
     * Approve user
     */
    public function approve_user(int $user_id): bool
    {
        try {
            $user = get_user_by('id', $user_id);
            if (!$user) {
                throw new \Exception(__('User not found.', 'cobra-ai'));
            }

            // Update user role
            $user->set_role('subscriber');

            // Log action
            $this->log_action($user_id, 'approve', 'completed');

            // Send notification email
            $this->email_handler->send_approval_email($user_id);

            return true;
        } catch (\Exception $e) {
            $this->log_action($user_id, 'approve', 'failed', ['error' => $e->getMessage()]);
            return false;
        }
    }

    /**
     * Reject user
     */
    public function reject_user(int $user_id): bool
    {
        try {
            $user = get_user_by('id', $user_id);
            if (!$user) {
                throw new \Exception(__('User not found.', 'cobra-ai'));
            }

            // Send notification email while the account still has a role (an account without role gets no e-mail)
            $this->email_handler->send_rejection_email($user_id);

            // Update user role
            $user->set_role('');

            // Log action
            $this->log_action($user_id, 'reject', 'completed');

            return true;
        } catch (\Exception $e) {
            $this->log_action($user_id, 'reject', 'failed', ['error' => $e->getMessage()]);
            return false;
        }
    }

    /**
     * Schedules the reminder task when the option is enabled, removes it otherwise.
     */
    public function schedule_reminders(): void
    {
        $settings = $this->feature->get_settings();
        $enabled = !empty($settings['general']['verification_reminder']);
        $next = wp_next_scheduled(self::REMINDER_CRON);

        if ($enabled && !$next) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'hourly', self::REMINDER_CRON);
        } elseif (!$enabled && $next) {
            wp_clear_scheduled_hook(self::REMINDER_CRON);
        }
    }

    /**
     * One reminder to the accounts whose address is not confirmed two days after registration.
     * Older accounts (more than a week) are left alone. Nothing is sent to an excluded address.
     *
     * @return int Number of reminders sent.
     */
    public function send_verification_reminders(): int
    {
        $settings = $this->feature->get_settings();
        if (empty($settings['general']['verification_reminder'])) {
            return 0;
        }

        $users = get_users([
            'number'     => 50,
            'date_query' => [[
                'column' => 'user_registered',
                'after'  => gmdate('Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS),
                'before' => gmdate('Y-m-d H:i:s', time() - 2 * DAY_IN_SECONDS),
            ]],
            'meta_query' => [
                ['key' => '_email_verified', 'value' => ['', '0'], 'compare' => 'IN'],
                ['key' => '_cobra_reminder_sent', 'compare' => 'NOT EXISTS'],
            ],
        ]);

        $sent = 0;
        foreach ($users as $user) {
            if (!EmailVerification::is_unverified($user->ID)) {
                continue;
            }
            if (apply_filters('cobra_ai_email_exclusion_reason', '', $user->user_email, false) !== '') {
                continue;
            }
            // Marked before sending: a reminder is never sent twice
            update_user_meta($user->ID, '_cobra_reminder_sent', time());
            $token = $this->generate_verification_token($user->ID);
            if ($this->email_handler->send_verification_reminder($user->ID, $token)) {
                $sent++;
            }
        }

        return $sent;
    }

    public function on_password_reset($user): void
    {
        if ($user instanceof \WP_User) {
            $this->notify_password_change($user->ID);
        }
    }

    public function on_profile_update($user_id, $old_user_data = null): void
    {
        $user = get_userdata((int) $user_id);
        if ($user && $old_user_data && isset($old_user_data->user_pass) && $old_user_data->user_pass !== $user->user_pass) {
            $this->notify_password_change($user->ID);
        }
    }

    private function notify_password_change(int $user_id): void
    {
        static $done = [];
        $settings = $this->feature->get_settings();
        $user = get_userdata($user_id);
        // One notice per new password, even when two hooks report the same change
        $change = $user ? $user_id . '|' . $user->user_pass : '';
        if (empty($settings['general']['password_changed_notice']) || $change === '' || isset($done[$change])) {
            return;
        }
        $done[$change] = true;
        $this->email_handler->send_password_changed_email($user_id);
    }

    public function filter_core_password_notice($send)
    {
        $settings = $this->feature->get_settings();

        return empty($settings['general']['password_changed_notice']) ? $send : false;
    }

    /**
     * Generate verification token
     */
    private function generate_verification_token(int $user_id): string
    {
        global $wpdb;

        // Generate token
        $token = wp_generate_password(32, false);

        // Save token
        $wpdb->insert(
            $this->feature->get_table_name('verification_tokens'),
            [
                'user_id' => $user_id,
                'token' => $token,
                'type' => 'email_verify',
                'expires_at' => gmdate('Y-m-d H:i:s', time() + DAY_IN_SECONDS),
            ],
            ['%d', '%s', '%s', '%s']
        );

        return $token;
    }

    /**
     * Whether this confirmation link exists and is not expired. The link is not consumed: opening it
     * again after the confirmation says that the address is already confirmed.
     */
    public function has_valid_token(int $user_id, string $token): bool
    {
        global $wpdb;

        $table = $this->feature->get_table_name('verification_tokens');

        // expires_at is stored in UTC
        return (bool) $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$table} WHERE user_id = %d AND token = %s AND type = 'email_verify' AND expires_at > %s",
            $user_id,
            $token,
            gmdate('Y-m-d H:i:s')
        ));
    }

    /** Once the address is confirmed, the other links of the account stop working. */
    private function delete_other_tokens(int $user_id, string $token): void
    {
        global $wpdb;

        $table = $this->feature->get_table_name('verification_tokens');
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$table} WHERE user_id = %d AND type = 'email_verify' AND token <> %s",
            $user_id,
            $token
        ));
    }

    /**
     * Log action
     */
    private function log_action(int $user_id, string $action, string $status, array $data = []): void
    {
        // Logging is not enabled: nothing is recorded.
    }

    /**
     * Get required fields
     */
    private function get_required_fields(): array
    {
        $fields = [];
        $settings = $this->feature->get_settings();

        foreach ($settings['fields'] as $field => $config) {
            if ($config['enabled'] && $config['required']) {
                $fields[] = $field;
            }
        }

        // Always include essential fields
        return array_unique(array_merge(
            $fields,
            ['username', 'email', 'password', 'confirm_password']
        ));
    }

    /**
     * Get enabled fields
     */
    private function get_enabled_fields(): array
    {
        $fields = [];
        $settings = $this->feature->get_settings();

        foreach ($settings['fields'] as $field => $config) {
            if ($config['enabled']) {
                $fields[] = $field;
            }
        }

        return $fields;
    }

    /**
     * Get page URL
     */
    private function get_page_url(string $page): string
    {
        $settings = $this->feature->get_settings();
        $page_id = $settings['pages'][$page] ?? 0;

        return $page_id ? get_permalink($page_id) : home_url();
    }
}
