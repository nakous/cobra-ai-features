<?php

namespace CobraAI\Features\Register;

use CobraAI\FeatureBase;

class Feature extends FeatureBase
{
    protected string $feature_id = 'register';
    protected string $name = 'User Registration';
    protected string $description = 'Enhanced user registration with email verification and admin approval';
    protected string $version = '1.3.0';
    protected string $author = 'Onlevelup.com';
    protected bool $has_settings = true;
    protected bool $has_admin = true;

    /**
     * User registration handler
     */
    public $registration;

    /**
     * Email handler
     */

    public $email;

    /**
     * Shortcode handler
     */
    public $shortcode;

    /**
     * Setup feature
     */
    protected function setup(): void
    {
        global $wpdb;

        // Define feature tables
        $this->tables = [
            'verification_tokens' => [
                'name' => $wpdb->prefix . 'cobra_verification_tokens',
                'schema' => [
                    'id' => 'bigint(20) NOT NULL AUTO_INCREMENT',
                    'user_id' => 'bigint(20) NOT NULL',
                    'token' => 'varchar(255) NOT NULL',
                    'type' => "enum('email_verify','password_reset') NOT NULL",
                    'expires_at' => 'datetime NOT NULL',
                    'created_at' => 'datetime NOT NULL DEFAULT CURRENT_TIMESTAMP',
                    'PRIMARY KEY' => '(id)',
                    'UNIQUE KEY' => 'token (token)',
                    'KEY' => [
                        'user_id' => '(user_id)',
                        'type' => '(type)',
                        'expires_at' => '(expires_at)'
                    ]
                ]
            ]
        ];

        // Load required files
        require_once __DIR__ . '/includes/UserRegistrationHandler.php';
        require_once __DIR__ . '/includes/EmailHandler.php';
        require_once __DIR__ . '/includes/ShortcodeHandler.php';
        require_once __DIR__ . '/includes/LoginProtection.php';
        require_once __DIR__ . '/includes/PasswordPolicy.php';
        require_once __DIR__ . '/includes/UsernamePolicy.php';
        require_once __DIR__ . '/includes/RegistrationScreens.php';
        require_once __DIR__ . '/includes/EmailVerification.php';
        require_once __DIR__ . '/includes/ChoiceFields.php';
        require_once __DIR__ . '/includes/Notifications.php';

        // Initialize components
        $this->init_components();

        // Add hooks
        // // resend_verification

    }

    private $screens;

    public function screens(): RegistrationScreens
    {
        if (!$this->screens) {
            $this->screens = new RegistrationScreens($this);
        }
        return $this->screens;
    }

    /**
     * Get default options
     */
    protected function get_feature_default_options(): array
    {
        return [
            'general' => [
                'disable_admin_menu' => true,
                'use_recaptcha' => true,
                'default_role' => 'pending',
                'verification_reminder' => false,
                'password_changed_notice' => true,
                'password_reset_admin_notice' => false,
            ],
            'pages' => [
                'login' => '',
                'register' => '',
                'forgot_password' => '',
                'reset_password' => '',
                'account' => '',
                'logout' => '',
                'policy' => '',
            ],
            'redirects' => [
                'after_login' => 'account',
                'after_logout' => 'login',
                'after_register' => '',
            ],
            'emails' => [
                'global_template' => $this->get_default_email_template(),
                'verification' => $this->get_default_verification_email(),
                'confirmation' => $this->get_default_confirmation_email(),
                'verification_reminder' => $this->get_default_reminder_email(),
                'password_changed' => $this->get_default_password_changed_email(),
            ],
            'fields' => [
                'username' => ['enabled' => true, 'required' => true],
                'email' => ['enabled' => true, 'required' => true],
                'password' => ['enabled' => true, 'required' => true],
                'confirm_password' => ['enabled' => true, 'required' => true],
                'first_name' => ['enabled' => true, 'required' => false],
                'last_name' => ['enabled' => true, 'required' => false],
                'phone' => ['enabled' => true, 'required' => false],
                'address' => ['enabled' => true, 'required' => false],
                'city' => ['enabled' => true, 'required' => false],
                'state' => ['enabled' => true, 'required' => false],
                'zip' => ['enabled' => true, 'required' => false],
                'country' => ['enabled' => true, 'required' => false],
                'company' => ['enabled' => true, 'required' => false],
                'website' => ['enabled' => true, 'required' => false],
                'about' => ['enabled' => true, 'required' => false],
                'avatar' => ['enabled' => true, 'required' => false],
            ],
        ];
    }

    /**
     * Initialize components
     */
    private function init_components(): void
    {
        // Initialize handlers
        $this->registration = new UserRegistrationHandler($this);
        $this->email = new EmailHandler($this);
        // Generic event: welcome e-mail of an account created elsewhere (mobile application, social login)
        add_action('cobra_register_send_welcome', [$this->email, 'send_welcome_once']);
        $this->shortcode = new ShortcodeHandler($this);
    }

    /**
     * Load the form assets only on pages that show one of the forms. A form printed
     * somewhere else (theme, widget) loads them when it is rendered.
     */
    public function enqueue_assets(): void
    {
        // The inline scripts of the forms need jQuery before they run, wherever the form is printed
        wp_enqueue_script('jquery');

        $found = false;
        $post = is_singular() ? get_queried_object() : null;

        if ($post instanceof \WP_Post) {
            foreach (['cobra_login', 'cobra_register', 'cobra_forgot_password', 'cobra_reset_password',
                'cobra_account', 'cobra_logout', 'cobra_confirm_registration'] as $tag) {
                if (has_shortcode($post->post_content, $tag)) {
                    $found = true;
                    break;
                }
            }
        }

        if (apply_filters('cobra_register_load_assets', $found)) {
            $this->load_assets();
        }
    }

    public function load_assets(): void
    {
        static $loaded = false;

        if (!$loaded) {
            $loaded = true;
            parent::enqueue_assets();
        }
    }

    /**
     * Register shortcodes
     */
    public function register_shortcodes(): void
    {
        add_shortcode('cobra_login', [$this->shortcode, 'login_form']);
        add_shortcode('cobra_register', [$this->shortcode, 'register_form']);
        add_shortcode('cobra_forgot_password', [$this->shortcode, 'forgot_password_form']);
        add_shortcode('cobra_reset_password', [$this->shortcode, 'reset_password_form']);
        add_shortcode('cobra_account', [$this->shortcode, 'account_form']);
        add_shortcode('cobra_logout', [$this->shortcode, 'logout_link']);
        add_shortcode('cobra_confirm_registration', [$this->shortcode, 'confirm_registration']);
    }

    /**
     * Initialize hooks
     */
    public function init_hooks(): void
    {
        parent::init_hooks();
        add_filter('manage_users_columns', [$this, 'add_user_columns']);
        add_filter('manage_users_custom_column', [$this, 'manage_user_columns'], 10, 3);
        add_filter('manage_users_sortable_columns', [$this, 'sort_user_table_by_created_at']);
        add_action('pre_get_users', [$this, 'default_sort_pre_get_users']);
        add_action('show_user_profile', [$this, 'add_custom_user_fields']);
        add_action('edit_user_profile', [$this, 'add_custom_user_fields']);
        add_action('personal_options_update', [$this, 'save_custom_user_fields']);
        add_action('edit_user_profile_update', [$this, 'save_custom_user_fields']);
        add_action('wp_ajax_cobra_create_page', [$this, 'handle_create_page']);
        add_action('wp_ajax_cobra_reset_page_setting', [$this, 'handle_reset_page_setting']);
        // resend_verification
        add_action('wp_ajax_cobra_resend_verification', [$this->registration, 'handle_resend_verification']);
        (new EmailVerification($this->registration))->hooks();
        (new Notifications())->hooks();
        // Choices of the registration form, saved before the registration e-mails (priority 10)
        add_action('user_register', [ChoiceFields::class, 'save'], 5);

        // Reminder to confirm the address (two days after registration, once)
        add_action(UserRegistrationHandler::REMINDER_CRON, [$this->registration, 'send_verification_reminders']);
        add_action('init', [$this->registration, 'schedule_reminders']);

        // "Your password was changed" notice, which replaces the one of WordPress
        add_action('after_password_reset', [$this->registration, 'on_password_reset'], 20, 1);
        add_action('profile_update', [$this->registration, 'on_profile_update'], 20, 2);
        add_filter('send_password_change_email', [$this->registration, 'filter_core_password_notice']);
        // Account page « change password » form, handled before any output.
        add_action('template_redirect', [$this->shortcode, 'handle_password_change']);
        // « Check your inbox » screen and logout links with an outdated token.
        $this->screens()->hooks();
        // WordPress writes to the administrator after every password reset: only when asked to.
        $general = $this->get_settings('general');
        if (empty($general['password_reset_admin_notice'])) {
            remove_action('after_password_reset', 'wp_password_change_notification');
        }
        // WordPress' own reset screen (wp-login.php) follows the same password rule.
        add_action('validate_password_reset', [$this, 'validate_core_password_reset'], 10, 1);
        
        // Add resend verification link to user row actions
        add_filter('user_row_actions', [$this, 'add_resend_verification_action'], 10, 2);
        
        // Block / unblock the e-mails of an account (user meta cobra_account_blocked)
        add_filter('user_row_actions', [$this, 'add_block_action'], 11, 2);
        add_action('admin_post_cobra_toggle_account_block', [$this, 'handle_toggle_block']);

        // Handle resend verification action (non-AJAX)
        add_action('admin_init', [$this, 'handle_resend_verification_action']);
        
        // Add admin notices
        add_action('admin_notices', [$this, 'display_admin_notices']);
        
        // Add admin scripts for users page
        add_action('admin_enqueue_scripts', [$this, 'enqueue_users_admin_scripts']);
        // User management
        (new LoginProtection())->hooks(); // web login forms only

        add_action('register_post', [UserRegistrationHandler::class, 'mark_web_registration']);
        add_action('user_register', [$this->registration, 'handle_registration']);
        add_action('wp_logout', [$this->registration, 'handle_logout']);

        // Email verification
        add_action('template_redirect', [$this->registration, 'handle_email_verification']);

        // Custom roles
        add_role('pending', 'Pending', []);

        $this->shortcode->short_add_action();
    }

    /**
     * Initialize admin
     */
    public function init_admin(): void
    {
        $settings = $this->get_settings();

        // Use proper array access with default values
        $disable_admin = $settings['general']['disable_admin_menu'] ?? false;

        if ($disable_admin) {
            $this->disable_admin_menu();
        }
    }

    /**
     * "Block" / "Unblock" link of the users list: a blocked account receives no e-mail
     * (checked by the SMTP module, option "Excluded Addresses").
     */
    public function add_block_action($actions, $user)
    {
        if (!current_user_can('edit_user', $user->ID) || $user->ID === get_current_user_id()) {
            return $actions;
        }
        $blocked = (bool) get_user_meta($user->ID, 'cobra_account_blocked', true);
        $url = wp_nonce_url(admin_url('admin-post.php?action=cobra_toggle_account_block&user_id=' . $user->ID), 'cobra_toggle_account_block_' . $user->ID);
        $actions['cobra_block'] = '<a href="' . esc_url($url) . '">' . esc_html($blocked ? __('Unblock e-mails', 'cobra-ai') : __('Block e-mails', 'cobra-ai')) . '</a>';

        return $actions;
    }

    public function handle_toggle_block(): void
    {
        $user_id = isset($_GET['user_id']) ? absint($_GET['user_id']) : 0;
        if (!$user_id || !current_user_can('edit_user', $user_id) || $user_id === get_current_user_id()) {
            wp_die(esc_html__('You do not have permission to perform this action', 'cobra-ai'), 403);
        }
        check_admin_referer('cobra_toggle_account_block_' . $user_id);

        $blocked = !get_user_meta($user_id, 'cobra_account_blocked', true);
        if ($blocked) {
            update_user_meta($user_id, 'cobra_account_blocked', time());
        } else {
            delete_user_meta($user_id, 'cobra_account_blocked');
        }
        do_action('cobra_register_account_block_changed', $user_id, $blocked);

        wp_safe_redirect(wp_get_referer() ?: admin_url('users.php'));
        exit;
    }

    /**
     * Default text of the verification reminder
     */
    private function get_default_reminder_email(): string
    {
        return '<p>' . __('Hello {user_name},', 'cobra-ai') . '</p>'
            . '<p>' . __('Your email address is not confirmed yet. Confirm it to use your account fully.', 'cobra-ai') . '</p>'
            . '<p style="text-align:center;margin:28px 0;"><a href="{verification_link}" style="display:inline-block;background:{{brand_color}};color:#ffffff;font-weight:bold;padding:12px 30px;text-decoration:none;border-radius:4px;">' . __('Confirm my email address', 'cobra-ai') . '</a></p>'
            . '<p style="font-size:14px;color:#666666;">' . __('This link expires in {expiry_time}. If you did not create this account, ignore this message: no other reminder will be sent.', 'cobra-ai') . '</p>';
    }

    /**
     * Default text of the "password changed" notice
     */
    private function get_default_password_changed_email(): string
    {
        return '<p>' . __('Hello {user_name},', 'cobra-ai') . '</p>'
            . '<p>' . __('The password of your account on {site_name} was changed on {change_date}.', 'cobra-ai') . '</p>'
            . '<p>' . __('If you did not make this change, choose a new password right away:', 'cobra-ai') . ' <a href="{forgot_password_url}">' . __('Reset Password', 'cobra-ai') . '</a></p>';
    }

    /**
     * Add user columns
     */
    public function add_user_columns($columns): array
    {
        $columns['verified']    = __('Email Verified', 'cobra-ai');
        $columns['reg_source']  = __('Source', 'cobra-ai');
        $columns['reg_auth']    = __('Auth', 'cobra-ai');
        $columns['created_at']  = __('Created At', 'cobra-ai');
        return $columns;
    }

    /**
     * Detect registration source and auth method from user meta.
     * Returns ['source' => string, 'auth' => string, 'source_color' => string, 'auth_color' => string]
     */
    private function get_user_reg_info(int $user_id): array
    {
        $discovery  = get_user_meta($user_id, 'discovery_source', true);
        $provider   = get_user_meta($user_id, 'provider', true);
        $is_google  = get_user_meta($user_id, 'cobra_google_registered', true);

        // Known app slugs → display labels
        $app_labels = [
            'permis_b'      => 'Permis B',
            'permis_a'      => 'Permis A',
            'permis_c'      => 'Permis C',
            'permis_bateau' => 'Permis Bateau',
        ];

        // Is it a Google auth call? (suffix _google added by API)
        $is_google_app = str_ends_with((string) $discovery, '_google');
        $base_source   = $is_google_app ? substr((string) $discovery, 0, -7) : (string) $discovery;

        // Source App
        if (in_array($discovery, ['Web_Form', 'Web_Google'], true) || (!$discovery && !$provider)) {
            $source       = 'Web';
            $source_color = '#2e7d32';
        } elseif (in_array($discovery, ['Mobile', 'Google_Mobile'], true) || ($provider === 'google' && !$discovery)) {
            $source       = 'App Mobile v1';
            $source_color = '#1976d2';
        } elseif (in_array($discovery, ['Mobile_V2', 'Google_Mobile_V2'], true)) {
            $source       = 'App Mobile v2';
            $source_color = '#1565c0';
        } elseif (isset($app_labels[$base_source])) {
            $source       = $app_labels[$base_source];
            $source_color = '#0277bd';
        } else {
            // Unknown app_source sent by a new app — show it as-is
            $source       = $base_source ?: 'Inconnu';
            $source_color = '#546e7a';
        }

        // Auth Method
        if ($discovery === 'Web_Google' || $is_google === '1' || $is_google === 1) {
            $auth       = 'Google (Web)';
            $auth_color = '#e65100';
        } elseif ($is_google_app || $provider === 'google' || in_array($discovery, ['Google_Mobile', 'Google_Mobile_V2'], true)) {
            $auth       = 'Google (App)';
            $auth_color = '#e65100';
        } elseif ($discovery !== 'Web_Form' && (in_array($discovery, ['Mobile', 'Mobile_V2'], true) || $base_source)) {
            $auth       = 'API';
            $auth_color = '#6a1b9a';
        } else {
            $auth       = 'Formulaire';
            $auth_color = '#546e7a';
        }

        return compact('source', 'auth', 'source_color', 'auth_color');
    }

    /**
     * Manage user columns
     */
    public function manage_user_columns($value, $column_name, $user_id): string
    {
        switch ($column_name) {
            case 'verified':
                return get_user_meta($user_id, '_email_verified', true) ? '✅' : '❌';

            case 'reg_source':
            case 'reg_auth':
                $info  = $this->get_user_reg_info($user_id);
                $label = $column_name === 'reg_source' ? $info['source'] : $info['auth'];
                $color = $column_name === 'reg_source' ? $info['source_color'] : $info['auth_color'];
                return sprintf(
                    '<span style="display:inline-block;padding:2px 8px;border-radius:3px;font-size:11px;font-weight:600;color:#fff;background:%s;">%s</span>',
                    esc_attr($color),
                    esc_html($label)
                );

            case 'created_at':
                $user = get_user_by('id', $user_id);
                return !empty($user->user_registered) ? $user->user_registered : 'None';

            default:
                return $value;
        }
    }
    public function sort_user_table_by_created_at($sortable): array
    {
        // Add custom column to sortable array
        $sortable['created_at'] = 'user_registered';
        return $sortable;
    }

    public function default_sort_pre_get_users(   $q ): void {

        // Only touch the Users screen in wp‑admin (not frontend queries).
        if ( ! is_admin() ) {
            return;
        }
        $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
        if ( ! $screen || 'users' !== $screen->id ) {
            return;
        }
    
        $orderby = $q->get( 'orderby' );
    
        // If the user clicked our column header, $_GET['orderby']=user_registered
        // already (see 1️⃣); nothing to translate.
        // But "old" URLs bookmarked with orderby=created_at will still work:
        if ( empty( $_REQUEST['orderby'] ) ) {
            $q->set( 'orderby', 'user_registered' ); // newest ...
            $q->set( 'order',   'DESC' );            // ... first
        }
    
        /* Back‑compat for bookmarked links that still use ?orderby=created_at */
        if ( 'created_at' === $q->get( 'orderby' ) ) {
            $q->set( 'orderby', 'user_registered' );
        }
    }

    /** Applies the password rule to the password chosen on wp-login.php. */
    public function validate_core_password_reset($errors): void
    {
        $password = isset($_POST['pass1']) ? (string) $_POST['pass1'] : '';
        $message  = $password !== '' ? PasswordPolicy::error($password) : '';
        if ($message !== '' && $errors instanceof \WP_Error) {
            $errors->add('weak_password', $message);
        }
    }

    /**
     * Add resend verification link to user row actions
     */
    public function add_resend_verification_action($actions, $user): array
    {
        // Only show for users who haven't verified their email
        $is_verified = get_user_meta($user->ID, '_email_verified', true);
        
        if (!$is_verified && current_user_can('edit_users')) {
            // Resend verification email link
            $resend_nonce = wp_create_nonce('resend_verification_' . $user->ID);
            $resend_url = add_query_arg([
                'action' => 'resend_verification',
                'user_id' => $user->ID,
                '_wpnonce' => $resend_nonce
            ], admin_url('users.php'));
            
            $actions['resend_verification'] = sprintf(
                '<a href="%s" onclick="return confirm(\'%s\');" style="color:#0073aa;">%s</a>',
                esc_url($resend_url),
                esc_js(__('Are you sure you want to resend the verification email?', 'cobra-ai')),
                __('Renvoyer email validation', 'cobra-ai')
            );
            
            // Manual confirm email link
            $confirm_nonce = wp_create_nonce('confirm_email_' . $user->ID);
            $confirm_url = add_query_arg([
                'action' => 'confirm_email',
                'user_id' => $user->ID,
                '_wpnonce' => $confirm_nonce
            ], admin_url('users.php'));
            
            $actions['confirm_email'] = sprintf(
                '<a href="%s" onclick="return confirm(\'%s\');" style="color:#46b450;">%s</a>',
                esc_url($confirm_url),
                esc_js(__('Are you sure you want to confirm this email manually?', 'cobra-ai')),
                __('✓ Confirm email', 'cobra-ai')
            );
        }
        
        return $actions;
    }

    /**
     * Handle resend verification action (non-AJAX)
     */
    public function handle_resend_verification_action(): void
    {
        // Handle resend verification
        if (isset($_GET['action']) && $_GET['action'] === 'resend_verification') {
            $this->process_resend_verification();
        }
        
        // Handle manual confirm email
        if (isset($_GET['action']) && $_GET['action'] === 'confirm_email') {
            $this->process_confirm_email();
        }
    }
    
    /**
     * Process resend verification
     */
    private function process_resend_verification(): void
    {
        if (!isset($_GET['user_id']) || !isset($_GET['_wpnonce'])) {
            return;
        }
        
        $user_id = absint($_GET['user_id']);
        
        // Verify nonce
        if (!wp_verify_nonce($_GET['_wpnonce'], 'resend_verification_' . $user_id)) {
            wp_die(__('Unauthorized action.', 'cobra-ai'));
        }
        
        // Check permissions
        if (!current_user_can('edit_users')) {
            wp_die(__('You do not have permission to perform this action.', 'cobra-ai'));
        }
        
        // Check if user exists
        $user = get_user_by('id', $user_id);
        if (!$user) {
            wp_redirect(add_query_arg('resend_status', 'user_not_found', admin_url('users.php')));
            exit;
        }
        
        // Check if already verified
        $is_verified = get_user_meta($user_id, '_email_verified', true);
        if ($is_verified) {
            wp_redirect(add_query_arg('resend_status', 'already_verified', admin_url('users.php')));
            exit;
        }
        
        try {
            // Generate new verification token
            global $wpdb;
            $token = wp_generate_password(32, false);
            
            // Delete old tokens for this user
            $wpdb->delete(
                $this->get_table_name('verification_tokens'),
                ['user_id' => $user_id, 'type' => 'email_verify'],
                ['%d', '%s']
            );
            
            // Save new token
            $wpdb->insert(
                $this->get_table_name('verification_tokens'),
                [
                    'user_id' => $user_id,
                    'token' => $token,
                    'type' => 'email_verify',
                    'expires_at' => gmdate('Y-m-d H:i:s', time() + DAY_IN_SECONDS),
                ],
                ['%d', '%s', '%s', '%s']
            );
            
            // Send verification email
            $result = $this->email->send_verification_email($user_id, $token);
            
            if ($result) {
                wp_redirect(add_query_arg([
                    'resend_status' => 'success',
                    'resend_email' => urlencode($user->user_email)
                ], admin_url('users.php')));
            } else {
                wp_redirect(add_query_arg('resend_status', 'email_failed', admin_url('users.php')));
            }
        } catch (\Exception $e) {
            wp_redirect(add_query_arg([
                'resend_status' => 'error',
                'resend_message' => urlencode($e->getMessage())
            ], admin_url('users.php')));
        }
        
        exit;
    }
    
    /**
     * Process manual email confirmation
     */
    private function process_confirm_email(): void
    {
        if (!isset($_GET['user_id']) || !isset($_GET['_wpnonce'])) {
            return;
        }
        
        $user_id = absint($_GET['user_id']);
        
        // Verify nonce
        if (!wp_verify_nonce($_GET['_wpnonce'], 'confirm_email_' . $user_id)) {
            wp_die(__('Unauthorized action.', 'cobra-ai'));
        }
        
        // Check permissions
        if (!current_user_can('edit_users')) {
            wp_die(__('You do not have permission to perform this action.', 'cobra-ai'));
        }
        
        // Check if user exists
        $user = get_user_by('id', $user_id);
        if (!$user) {
            wp_redirect(add_query_arg('confirm_status', 'user_not_found', admin_url('users.php')));
            exit;
        }
        
        // Check if already verified
        $is_verified = get_user_meta($user_id, '_email_verified', true);
        if ($is_verified) {
            wp_redirect(add_query_arg('confirm_status', 'already_verified', admin_url('users.php')));
            exit;
        }
        
        try {
            // Mark email as verified
            update_user_meta($user_id, '_email_verified', true);
            
            // Update user role if pending
            if (in_array('pending', (array) $user->roles)) {
                $user->set_role('subscriber');
            }
            
            // Delete any pending verification tokens
            global $wpdb;
            $wpdb->delete(
                $this->get_table_name('verification_tokens'),
                ['user_id' => $user_id, 'type' => 'email_verify'],
                ['%d', '%s']
            );
            
            wp_redirect(add_query_arg([
                'confirm_status' => 'success',
                'confirm_email' => urlencode($user->user_email)
            ], admin_url('users.php')));
            
        } catch (\Exception $e) {
            wp_redirect(add_query_arg([
                'confirm_status' => 'error',
                'confirm_message' => urlencode($e->getMessage())
            ], admin_url('users.php')));
        }
        
        exit;
    }

    /**
     * Display admin notices for resend verification
     */
    public function display_admin_notices(): void
    {
        $screen = get_current_screen();
        if (!$screen || $screen->id !== 'users') {
            return;
        }

        // Resend verification notices
        if (isset($_GET['resend_status'])) {
            $this->display_resend_notice();
        }

        // Confirm email notices
        if (isset($_GET['confirm_status'])) {
            $this->display_confirm_notice();
        }
    }
    
    /**
     * Display resend verification notice
     */
    private function display_resend_notice(): void
    {
        $status = sanitize_text_field($_GET['resend_status']);
        $email = isset($_GET['resend_email']) ? sanitize_email(urldecode($_GET['resend_email'])) : '';
        $message = isset($_GET['resend_message']) ? sanitize_text_field(urldecode($_GET['resend_message'])) : '';
        
        switch ($status) {
            case 'success':
                $notice_class = 'notice-success';
                $notice_message = sprintf(
                    __('✅ Verification email sent again to %s', 'cobra-ai'),
                    '<strong>' . esc_html($email) . '</strong>'
                );
                break;
            case 'already_verified':
                $notice_class = 'notice-warning';
                $notice_message = __('⚠️ This user has already confirmed their email.', 'cobra-ai');
                break;
            case 'user_not_found':
                $notice_class = 'notice-error';
                $notice_message = __('❌ User not found.', 'cobra-ai');
                break;
            case 'email_failed':
                $notice_class = 'notice-error';
                $notice_message = __('❌ The email could not be sent. Check your SMTP settings.', 'cobra-ai');
                break;
            case 'error':
                $notice_class = 'notice-error';
                $notice_message = sprintf(__('❌ Error: %s', 'cobra-ai'), esc_html($message));
                break;
            default:
                return;
        }
        
        printf(
            '<div class="notice %s is-dismissible"><p>%s</p></div>',
            esc_attr($notice_class),
            wp_kses($notice_message, ['strong' => []])
        );
    }

    /**
     * Display confirm email notice
     */
    private function display_confirm_notice(): void
    {
        $status = sanitize_text_field($_GET['confirm_status']);
        $email = isset($_GET['confirm_email']) ? sanitize_email(urldecode($_GET['confirm_email'])) : '';
        $message = isset($_GET['confirm_message']) ? sanitize_text_field(urldecode($_GET['confirm_message'])) : '';
        
        switch ($status) {
            case 'success':
                $notice_class = 'notice-success';
                $notice_message = sprintf(
                    __('✅ Email confirmed manually for %s', 'cobra-ai'),
                    '<strong>' . esc_html($email) . '</strong>'
                );
                break;
            case 'already_verified':
                $notice_class = 'notice-warning';
                $notice_message = __('⚠️ This user has already confirmed their email.', 'cobra-ai');
                break;
            case 'user_not_found':
                $notice_class = 'notice-error';
                $notice_message = __('❌ User not found.', 'cobra-ai');
                break;
            case 'error':
                $notice_class = 'notice-error';
                $notice_message = sprintf(__('❌ Error: %s', 'cobra-ai'), esc_html($message));
                break;
            default:
                return;
        }
        
        printf(
            '<div class="notice %s is-dismissible"><p>%s</p></div>',
            esc_attr($notice_class),
            wp_kses($notice_message, ['strong' => []])
        );
    }

    /**
     * Enqueue admin scripts for users page
     */
    public function enqueue_users_admin_scripts($hook): void
    {
        if ($hook !== 'users.php') {
            return;
        }
        
        // Add inline styles for the resend link
        wp_add_inline_style('common', '
            .row-actions .resend_verification a {
                color: #0073aa !important;
            }
            .row-actions .resend_verification a:hover {
                color: #00a0d2 !important;
            }
        ');
    }

    /**
     * Add custom user fields
     */
    public function add_custom_user_fields($user): void
    {
        require_once __DIR__ . '/views/user-fields.php';
    }
    public function  get_field_label($field): string
    {
        $labels = [
            'username' => __('Username', 'cobra-ai'),
            'email' => __('Email', 'cobra-ai'),
            'password' => __('Password', 'cobra-ai'),
            'confirm_password' => __('Confirm Password', 'cobra-ai'),
            'first_name' => __('First Name', 'cobra-ai'),
            'last_name' => __('Last Name', 'cobra-ai'),
            'phone' => __('Phone', 'cobra-ai'),
            'address' => __('Address', 'cobra-ai'),
            'city' => __('City', 'cobra-ai'),
            'state' => __('State', 'cobra-ai'),
            'zip' => __('Zip', 'cobra-ai'),
            'country' => __('Country', 'cobra-ai'),
            'company' => __('Company', 'cobra-ai'),
            'website' => __('Website', 'cobra-ai'),
            'about' => __('About', 'cobra-ai'),
            'avatar' => __('Avatar', 'cobra-ai'),
        ];

        return $labels[$field] ?? '';
    }
    /**
     * Save custom user fields
     */
    public function save_custom_user_fields($user_id): void
    {
        if (!current_user_can('edit_user', $user_id)) {
            return;
        }

        $fields = $this->get_settings('fields');
        foreach ($fields as $field => $config) {
            if ($config['enabled'] && isset($_POST[$field])) {
                update_user_meta($user_id, $field, sanitize_text_field($_POST[$field]));
            }
        }
    }

    /**
     * Disable admin menu for non-admin users
     */
    private function disable_admin_menu(): void
    {
        if (!current_user_can('manage_options')) {
            add_filter('show_admin_bar', '__return_false');
            //     exit;
        }
    }

    /**
     * Get default email template
     */
    private function get_default_email_template(): string
    {
        return file_get_contents(__DIR__ . '/templates/email/global.html');
    }

    /**
     * Get default verification email
     */
    private function get_default_verification_email(): string
    {
        return file_get_contents(__DIR__ . '/templates/email/verification.html');
    }

    /**
     * Get default confirmation email
     */
    private function get_default_confirmation_email(): string
    {
        return file_get_contents(__DIR__ . '/templates/email/confirmation.html');
    }

    /**
     * Validate settings
     */
    protected function validate_settings(array $settings): array
    {
        // Get default settings
        $defaults = $this->get_feature_default_options();

        // Handle general settings
        if (isset($settings['general'])) {
            // exit;
            // Start with the defaults
            $validated_general = $defaults['general'];

            // Set boolean values properly from form input
            $validated_general['disable_admin_menu'] = isset($settings['general']['disable_admin_menu']) && $settings['general']['disable_admin_menu'];
            $validated_general['use_recaptcha'] = isset($settings['general']['use_recaptcha']) && $settings['general']['use_recaptcha'];
            $validated_general['verification_reminder'] = !empty($settings['general']['verification_reminder']);
            $validated_general['password_changed_notice'] = !empty($settings['general']['password_changed_notice']);
            $validated_general['password_reset_admin_notice'] = !empty($settings['general']['password_reset_admin_notice']);

            // Handle default role
            if (!empty($settings['general']['default_role'])) {
                $valid_roles = array_keys(get_editable_roles());
                $validated_general['default_role'] = in_array($settings['general']['default_role'], $valid_roles)
                    ? $settings['general']['default_role']
                    : $defaults['general']['default_role'];
            }

            // Replace the general settings
            $settings['general'] = $validated_general;
        }

        // Validate pages settings
        if (isset($settings['pages'])) {
            $settings['pages'] = wp_parse_args($settings['pages'], $defaults['pages']);

            // Ensure all page IDs are integers
            foreach ($settings['pages'] as $key => $value) {
                if ($value) {
                    $settings['pages'][$key] = absint($value);
                }
            }
        }

        // Validate redirects — accepted formats: empty, a published page ID, a valid URL, or a relative path starting with '/'
        if (isset($settings['redirects'])) {
            $settings['redirects'] = wp_parse_args($settings['redirects'], $defaults['redirects']);

            foreach ($settings['redirects'] as $key => $value) {
                if ($value === '' || $value === null) {
                    continue;
                }

                // Numeric → treat as page ID, must exist and be published
                if (is_numeric($value)) {
                    $page_id = absint($value);
                    if ($page_id > 0 && get_post_status($page_id) === 'publish') {
                        $settings['redirects'][$key] = $page_id;
                        continue;
                    }
                    $settings['redirects'][$key] = $defaults['redirects'][$key] ?? '';
                    continue;
                }

                // Full URL
                if (filter_var($value, FILTER_VALIDATE_URL)) {
                    $settings['redirects'][$key] = esc_url_raw($value);
                    continue;
                }

                // Relative path (e.g. /dashboard)
                if (is_string($value) && strpos($value, '/') === 0) {
                    $settings['redirects'][$key] = esc_url_raw($value);
                    continue;
                }

                // Anything else → fall back to default
                $settings['redirects'][$key] = $defaults['redirects'][$key] ?? '';
            }
        }

        // Validate email settings
        if (isset($settings['emails'])) {
            $settings['emails'] = wp_parse_args($settings['emails'], $defaults['emails']);

            // Additional email template validation if needed
        }

        if (isset($settings['fields'])) {
            // Start with a fresh fields array
            $validated_fields = [];

            // Get all possible fields from defaults
            $all_fields = array_keys($defaults['fields']);

            // Process each field
            foreach ($all_fields as $field_key) {
                // Handle required system fields
                if (in_array($field_key, ['username', 'email', 'password', 'confirm_password'])) {
                    $validated_fields[$field_key] = [
                        'enabled' => true,
                        'required' => true
                    ];
                    continue;
                }

                // Handle optional fields
                $validated_fields[$field_key] = [
                    'enabled' => isset($settings['fields'][$field_key]['enabled']) && $settings['fields'][$field_key]['enabled'],
                    'required' => isset($settings['fields'][$field_key]['required']) && $settings['fields'][$field_key]['required']
                ];
            }

            // Replace the fields settings with validated ones
            $settings['fields'] = $validated_fields;
        }
        return $settings;
    }
    /**
     * Get reCAPTCHA feature
     */
    protected function get_recaptcha_feature()
    {
        global $cobra_ai;
        return $cobra_ai ? $cobra_ai->get_feature('recaptcha') : null;
    }
    /**
     * Check if reCAPTCHA is available and configured
     */
    public function is_recaptcha_available(): bool
    {
        $recaptcha = $this->get_recaptcha_feature();
        return $recaptcha && $recaptcha->is_ready();
    }


    /**
     * Add this method to your Feature class
     */
    public function handle_create_page(): void
    {
        try {
            // Verify nonce
            if (!check_ajax_referer('cobra_create_page', 'nonce', false)) {
                throw new \Exception(__('Invalid security token.', 'cobra-ai'));
            }

            // Verify permissions
            if (!current_user_can('publish_pages')) {
                throw new \Exception(__('You do not have permission to create pages.', 'cobra-ai'));
            }

            // Get and validate data
            $page_type = sanitize_key($_POST['page_type'] ?? '');
            $page_title = sanitize_text_field($_POST['page_title'] ?? '');
            $page_content = sanitize_text_field($_POST['page_content'] ?? '');

            if (!$page_type || !$page_title || !$page_content) {
                throw new \Exception(__('Missing required data.', 'cobra-ai'));
            }

            // Create page
            $page_id = wp_insert_post([
                'post_title' => $page_title,
                'post_content' => $page_content,
                'post_status' => 'publish',
                'post_type' => 'page'
            ]);

            if (is_wp_error($page_id)) {
                throw new \Exception($page_id->get_error_message());
            }

            // Update settings
            $settings = $this->get_settings();
            $settings['pages'][$page_type] = $page_id;
            $this->update_settings($settings, 'pages');

            wp_send_json_success([
                'message' => __('Page created successfully.', 'cobra-ai'),
                'page_id' => $page_id
            ]);
        } catch (\Exception $e) {
            wp_send_json_error([
                'message' => $e->getMessage()
            ]);
        }
    }

    /**
     * Handle AJAX request to reset page setting
     */
    public function handle_reset_page_setting(): void
    {
        
        try {
            // Verify nonce
            if (!check_ajax_referer('cobra_reset_page', 'nonce', false)) {
                throw new \Exception(__('Invalid security token.', 'cobra-ai'));
            }

            // Verify permissions
            if (!current_user_can('manage_options')) {
                throw new \Exception(__('You do not have permission to reset page settings.', 'cobra-ai'));
            }

            // Get and validate data
            $field = sanitize_key($_POST['field'] ?? '');

            if (!$field) {
                throw new \Exception(__('Missing required field data.', 'cobra-ai'));
            }

            // Reset the setting
            $result = $this->update_setting('pages.' . $field, '');
            
            if (!$result) {
                throw new \Exception(__('Failed to reset page setting.', 'cobra-ai'));
            }

            wp_send_json_success([
                'message' => __('Page setting reset successfully.', 'cobra-ai')
            ]);
        } catch (\Exception $e) {
            error_log("Exception in handle_reset_page_setting: " . $e->getMessage());
            wp_send_json_error([
                'message' => $e->getMessage()
            ]);
        }
    }

    /**
     * Update settings
     */
    public function update_settings(array $new_settings, string $tab = 'general'): bool
    {
        try {
            // Get current settings
            $current_settings = $this->get_settings();

            // Get current tab being updated
            $current_tab = $_POST['tab'] ?? $tab;

            // Prepare settings to update
            $settings_to_update = $current_settings;
            // exit;
            // Update only the current tab's settings
            switch ($current_tab) {
                case 'general':

                    $settings_to_update['general'] = isset($new_settings['general']) ?
                        $new_settings['general'] :
                        $current_settings['general'];
                    break;

                case 'pages':
                    $settings_to_update['pages'] = wp_parse_args(
                        $new_settings['pages'] ?? [],
                        $current_settings['pages'] ?? []
                    );
                    
                    // Process redirect fields with page/url selection
                    $redirects = $new_settings['redirects'] ?? [];
                    $processed_redirects = [];
                    
                    foreach (['after_login', 'after_logout', 'policy'] as $redirect_field) {
                        // Check if we have the final processed value
                        if (isset($redirects[$redirect_field])) {
                            $processed_redirects[$redirect_field] = $redirects[$redirect_field];
                        }
                        // Otherwise, process from page/url fields (fallback for direct form submission)
                        elseif (isset($redirects[$redirect_field . '_page']) && !empty($redirects[$redirect_field . '_page'])) {
                            $processed_redirects[$redirect_field] = $redirects[$redirect_field . '_page'];
                        }
                        elseif (isset($redirects[$redirect_field . '_url']) && !empty($redirects[$redirect_field . '_url'])) {
                            $processed_redirects[$redirect_field] = $redirects[$redirect_field . '_url'];
                        }
                        else {
                            $processed_redirects[$redirect_field] = '';
                        }
                    }
                    
                    $settings_to_update['redirects'] = wp_parse_args(
                        $processed_redirects,
                        $current_settings['redirects'] ?? []
                    );
                    break;

                case 'emails':
                    $email_settings = $new_settings['emails'] ?? [];
                    // Sync layout/footer to shared option so all features share them
                    if (isset($email_settings['global_template'])) {
                        \CobraAI\SharedEmailLayout::save_layout(wp_kses_post($email_settings['global_template']));
                    }
                    if (isset($email_settings['email_footer'])) {
                        \CobraAI\SharedEmailLayout::save_footer(wp_kses_post($email_settings['email_footer']));
                    }
                    $settings_to_update['emails'] = wp_parse_args(
                        $email_settings,
                        $current_settings['emails'] ?? []
                    );
                    break;

                case 'fields':
                    $settings_to_update['fields'] = isset($new_settings['fields']) ?
                        $new_settings['fields'] :
                        $current_settings['fields'];
                    break;
            }

            // Validate settings
            $settings_to_update = $this->validate_settings($settings_to_update);

            // Update the settings
            $updated = update_option(
                'cobra_ai_' . $this->get_feature_id() . '_options',
                $settings_to_update
            );

            if ($updated) {
                do_action('cobra_ai_feature_settings_updated_' . $this->get_feature_id(), $settings_to_update);
            }

            return $updated;
        } catch (\Exception $e) {
            error_log(sprintf(
                'Failed to update settings for feature %s: %s',
                $this->get_feature_id(),
                $e->getMessage()
            ));
            throw $e;
        }
    }
    protected function get_js_translations(): array
    {
        return   [
            'passwordTooShort' => __('Password must be at least 8 characters', 'cobra-ai'),
            'passwordNeedsUpper' => __('Add uppercase letter', 'cobra-ai'),
            'passwordNeedsLower' => __('Add lowercase letter', 'cobra-ai'),
            'passwordNeedsNumber' => __('Add number', 'cobra-ai'),
            'passwordNeedsLetter' => __('Include at least one letter', 'cobra-ai'),
            'passwordNeedsSpecial' => __('Add special character', 'cobra-ai'),
            'passwordTooLong' => __('Password must be less than 60 characters', 'cobra-ai'),
            'veryWeak' => __('Very Weak', 'cobra-ai'),
            'weak' => __('Weak', 'cobra-ai'),
            'medium' => __('Medium', 'cobra-ai'),
            'strong' => __('Strong', 'cobra-ai'),
            'veryStrong' => __('Very Strong', 'cobra-ai'),
            'passwordsMatch' => __('Passwords match', 'cobra-ai'),
            'passwordsMismatch' => __('Passwords do not match', 'cobra-ai'),
            'available' => __('Available', 'cobra-ai'),
            'checkFailed' => __('Check failed', 'cobra-ai'),
            'hidePassword' => __('Hide password', 'cobra-ai'),
            'showPassword' => __('Show password', 'cobra-ai'),
            'fieldRequired' => __('This field is required', 'cobra-ai'),
            'passwordTooWeak' => __('Password is too weak', 'cobra-ai'),
            'passwordRequirements' => __('Password does not meet the requirements', 'cobra-ai'),
            'passwordMismatch' => __('Passwords do not match', 'cobra-ai'),
            'checkRequired' => __('Please tick this box', 'cobra-ai'),
            'invalidEmail' => __('Please enter a valid email address', 'cobra-ai'),
            'invalidFormat' => __('This format is not accepted', 'cobra-ai')
        ];
    }

    /**
     * Update a specific setting using dot notation
     * Example: update_setting('pages.login', 123)
     */
    public function update_setting(string $key, $value): bool
    {
        $current_settings = $this->get_settings();
        $keys = explode('.', $key);
        $temp = &$current_settings;
        
        // Navigate to the parent of the key to update
        for ($i = 0; $i < count($keys) - 1; $i++) {
            if (!isset($temp[$keys[$i]])) {
                $temp[$keys[$i]] = [];
            }
            $temp = &$temp[$keys[$i]];
        }
        
        // Set the final value
        $temp[$keys[count($keys) - 1]] = $value;
        
        // Use the parent FeatureBase update_settings method
        try {
            return parent::update_settings($current_settings);
        } catch (\Exception $e) {
            error_log("Failed to update setting {$key}: " . $e->getMessage());
            return false;
        }
    }

    protected function is_html_allowed_field(string $key): bool
    {
        $allowed_html_fields = ['global_template', 'verification', 'confirmation', 'verification_reminder', 'password_changed'];

        return in_array($key, $allowed_html_fields, true);
    }
}
