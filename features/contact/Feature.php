<?php

namespace CobraAI\Features\Contact;

use CobraAI\FeatureBase;

use function CobraAI\{
    cobra_ai_db
};

class Feature extends FeatureBase
{

    protected string $feature_id = 'contact';
    protected string $name = 'Contact Form';
    protected string $description = 'Add a customizable contact form to your website with spam protection and admin reply interface';
    protected string $version = '1.1.0';
    protected string $author = 'Onlevelup.com';
    protected bool $has_settings = true;
  
    protected function setup(): void
    {
        global $wpdb;
        
        // Define database tables - just one table for submissions
        $this->tables = [
            'submissions' => [
                'name' => $wpdb->prefix . 'cobra_contact_submissions',
                'schema' => [
                    'id' => 'bigint(20) NOT NULL AUTO_INCREMENT',
                    'name' => 'varchar(100) NOT NULL',
                    'email' => 'varchar(100) NOT NULL',
                    'subject' => 'varchar(255) NOT NULL',
                    'message' => 'text NOT NULL',
                    'status' => "enum('unread','read','replied') NOT NULL DEFAULT 'unread'",
                    'user_id' => 'bigint(20) DEFAULT NULL',
                    'user_ip' => 'varchar(45) DEFAULT NULL',
                    'user_agent' => 'text DEFAULT NULL',
                    'created_at' => 'datetime NOT NULL DEFAULT CURRENT_TIMESTAMP',
                    'updated_at' => 'datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP',
                    'response' => 'text DEFAULT NULL',
                    'response_date' => 'datetime DEFAULT NULL',
                    'PRIMARY KEY' => '(id)',
                    'KEY' => [
                        'status' => '(status)',
                        'created_at' => '(created_at)'
                    ]
                ]
            ]
        ];
    }

    const REMINDER_CRON = 'cobra_contact_pending_reminder';

    protected function init_hooks(): void
    {
        parent::init_hooks();
        

        // Register shortcodes
        $this->register_shortcodes();

        // Admin hooks
        add_action('admin_menu', [$this, 'add_admin_menu']);
        
        // Account page of the register module: where to write about personal data.
        add_filter('cobra_register_privacy_contact_url', function ($url) {
            return $url ?: $this->contact_page_url();
        });

        // AJAX handlers for form submission
        add_action('wp_ajax_cobra_contact_submit', [$this, 'handle_form_submission']);
        add_action('wp_ajax_nopriv_cobra_contact_submit', [$this, 'handle_form_submission']);
        
        // AJAX handlers for admin actions
        add_action('wp_ajax_cobra_contact_mark_read', [$this, 'mark_as_read']);
        add_action('wp_ajax_cobra_contact_send_reply', [$this, 'send_reply']);
        add_action('wp_ajax_cobra_contact_delete_message', [$this, 'delete_message']);
        
        // Add admin dashboard widget
        add_action('wp_dashboard_setup', [$this, 'add_dashboard_widget']);
        
        // Handle form notification emails
        add_action('cobra_contact_form_submitted', [$this, 'send_notification_email'], 10, 2);
        // Acknowledgment to the visitor, and reminder of the messages left unanswered
        add_action('cobra_contact_form_submitted', [$this, 'send_acknowledgment'], 20, 2);
        add_action('init', [$this, 'schedule_pending_reminder']);
        add_action(self::REMINDER_CRON, [$this, 'send_pending_reminders']);

        
        // Profile tab integration
        add_action('cobra_register_profile_tab', [$this, 'contact_account_custom_tab']);
        add_action('cobra_register_profile_tab_content', [$this, 'contact_account_custom_tab_content'], 10, 2);
        
        // AJAX handlers for user messages
        add_action('wp_ajax_cobra_contact_get_user_messages', [$this, 'get_user_messages']);
        add_action('wp_ajax_cobra_contact_get_conversation', [$this, 'get_conversation']);
        add_action('wp_ajax_cobra_contact_send_user_reply', [$this, 'send_user_reply']);

    }

    /**
     * The public.css / public.js files of this feature are empty: only jQuery, used by the
     * inline script of the form, has to be there before the form runs.
     */
    public function enqueue_assets(): void
    {
        wp_enqueue_script('jquery');
    }

    protected function register_shortcodes(): void
    {
        add_shortcode('cobra_contact_form', [$this, 'render_contact_form_shortcode']);
    }

    public function add_admin_menu(): void
    {
        add_submenu_page(
            'cobra-ai-dashboard',
            __('Contact Submissions', 'cobra-ai'),
            __('Contact Submissions', 'cobra-ai'),
            'manage_options',
            'cobra-contact-submissions',
            [$this, 'render_submissions_page']
        );
        
        // Hidden page for viewing a single submission
        add_submenu_page(
            'cobra-contact-submissions',
            __('View Submission', 'cobra-ai'),
            __('View Submission', 'cobra-ai'),
            'manage_options',
            'cobra-contact-view-submission',
            [$this, 'render_submission_detail']
        );
    }

    public function add_dashboard_widget(): void
    {
        if (current_user_can('manage_options')) {
            wp_add_dashboard_widget(
                'cobra_contact_dashboard_widget',
                __('Recent Contact Submissions', 'cobra-ai'),
                [$this, 'render_dashboard_widget']
            );
        }
    }

    public function render_dashboard_widget(): void
    {
        global $wpdb;
        $table_name = $this->tables['submissions']['name'];
        
        $recent_submissions = $wpdb->get_results(
            "SELECT * FROM $table_name ORDER BY created_at DESC LIMIT 5"
        );
        
        if (empty($recent_submissions)) {
            echo '<p>' . __('No submissions yet.', 'cobra-ai') . '</p>';
            return;
        }
        
        echo '<ul class="cobra-contact-recent-list">';
        foreach ($recent_submissions as $submission) {
            $status_class = 'status-' . $submission->status;
            $view_url = admin_url('admin.php?page=cobra-contact-view-submission&id=' . $submission->id);
            
            echo '<li class="' . esc_attr($status_class) . '">';
            echo '<a href="' . esc_url($view_url) . '">';
            echo '<span class="submission-name">' . esc_html($submission->name) . '</span>';
            echo '<span class="submission-subject">' . esc_html($this->subject_label($submission->subject)) . '</span>';
            echo '<span class="submission-date">' . esc_html(sprintf(__('%s ago', 'cobra-ai'), human_time_diff(strtotime($submission->created_at), current_time('timestamp')))) . '</span>';
            echo '</a>';
            echo '</li>';
        }
        echo '</ul>';
        
        $all_url = admin_url('admin.php?page=cobra-contact-submissions');
        echo '<p class="cobra-contact-view-all"><a href="' . esc_url($all_url) . '">' . __('View all submissions', 'cobra-ai') . '</a></p>';
        
        // Add some basic styling
        echo '<style>
            .cobra-contact-recent-list {
                margin: 0;
                padding: 0;
            }
            .cobra-contact-recent-list li {
                padding: 8px 0;
                border-bottom: 1px solid #eee;
                position: relative;
            }
            .cobra-contact-recent-list li:last-child {
                border-bottom: none;
            }
            .cobra-contact-recent-list li a {
                display: block;
                text-decoration: none;
                color: #23282d;
            }
            .cobra-contact-recent-list li.status-unread a {
                font-weight: bold;
            }
            .cobra-contact-recent-list li.status-unread:before {
                content: "";
                display: block;
                width: 6px;
                height: 6px;
                background: #0073aa;
                border-radius: 50%;
                position: absolute;
                left: -10px;
                top: 50%;
                transform: translateY(-50%);
            }
            .submission-name {
                display: block;
            }
            .submission-subject {
                display: block;
                font-size: 12px;
                color: #72777c;
            }
            .submission-date {
                display: block;
                font-size: 11px;
                color: #72777c;
            }
            .cobra-contact-view-all {
                text-align: right;
                margin: 8px 0 0;
            }
        </style>';
    }

    public function is_recaptcha_enabled(): bool
    {
        $settings = $this->get_settings();
        // Check if reCAPTCHA is enabled in settings
        if (empty($settings['general']['use_recaptcha'])) {
            return false;
        }

        // Get reCAPTCHA feature
        global $cobra_ai;
        $recaptcha = $cobra_ai->get_feature('recaptcha');

        // Check if reCAPTCHA feature is available and ready
        return $recaptcha && $recaptcha->is_ready();
    }

    private function should_verify_recaptcha(): bool
    {
        $settings = $this->get_settings();
        return !empty($settings['general']['use_recaptcha']);
    }

    private function verify_recaptcha(string $action): ?\WP_Error
    {
        if (!$this->should_verify_recaptcha()) {
            return null;
        }
        
        global $cobra_ai;
        $recaptcha = $cobra_ai->get_feature('recaptcha');
        if (!$recaptcha || !$recaptcha->is_ready()) {
            return null;
        }

        $response = $_POST['g-recaptcha-response'] ?? '';
        if (!$response) {
            return new \WP_Error(
                'recaptcha_required',
                method_exists($recaptcha, 'missing_response_message')
                    ? $recaptcha->missing_response_message()
                    : __('Please complete the reCAPTCHA verification.', 'cobra-ai')
            );
        }

        try {
            $result = $recaptcha->verify_response($response, $action);
            if (!$result) {
                return new \WP_Error(
                    'recaptcha_failed',
                    __('reCAPTCHA verification failed. Please try again.', 'cobra-ai')
                );
            }
        } catch (\Exception $e) {
            return new \WP_Error(
                'recaptcha_error',
                $e->getMessage()
            );
        }

        return null;
    }

    public function render_contact_form_shortcode($atts): string
    {
        $atts = shortcode_atts([
            'title' => '',
            'subject_options' => '',
            'show_subject' => 'yes',
            'submit_button_text' => __('Send Message', 'cobra-ai'),
            'success_message' => __('Thank you! Your message has been sent successfully.', 'cobra-ai'),
            'error_message' => __('Sorry, there was an error sending your message. Please try again later.', 'cobra-ai'),
            'redirect_url' => '',
        ], $atts);
        
        // Start output buffering
        ob_start();
        
        // Get form settings
        $settings = $this->get_settings();
        
        // Convert subject options to array
        $subject_options = $this->form_subjects((string) $atts['subject_options']);
        
        // Determine which fields to show
        $show_name = $settings['fields']['show_name'] ?? true;
        $show_email = $settings['fields']['show_email'] ?? true;
        $show_subject = $atts['show_subject'] === 'yes' && ($settings['fields']['show_subject'] ?? true);
        $show_message = $settings['fields']['show_message'] ?? true;
        
        // Include form template
        include $this->path . 'templates/contact-form.php';
        
        // Get the buffered content
        return ob_get_clean();
    }

    public function handle_form_submission(): void
    {
        // Verify nonce
        if (!check_ajax_referer('cobra_contact_form_submit', 'nonce', false)) {
            wp_send_json_error(['message' => __('Security verification failed. Please refresh the page and try again.', 'cobra-ai')]);
        }
        
        // Get form data
        $name = isset($_POST['name']) ? sanitize_text_field(wp_unslash($_POST['name'])) : '';
        $email = isset($_POST['email']) ? sanitize_email(wp_unslash($_POST['email'])) : '';
        $subject = isset($_POST['subject']) ? sanitize_text_field(wp_unslash($_POST['subject'])) : '';
        $message = isset($_POST['message']) ? sanitize_textarea_field(wp_unslash($_POST['message'])) : '';
        
        // Validate required fields
        $settings = $this->get_settings();
        $required_fields = [];
        
        if ($settings['fields']['show_name'] ?? true) {
            $required_fields[] = 'name';
        }
        
        if ($settings['fields']['show_email'] ?? true) {
            $required_fields[] = 'email';
        }
        
        if ($settings['fields']['show_subject'] ?? true) {
            $required_fields[] = 'subject';
        }
        
        if ($settings['fields']['show_message'] ?? true) {
            $required_fields[] = 'message';
        }
        
        foreach ($required_fields as $field) {
            if (empty($$field)) {
                wp_send_json_error(['message' => sprintf(__('Please fill in the %s field.', 'cobra-ai'), $field)]);
            }
        }
        
        // Validate email
        if (!empty($email) && !is_email($email)) {
            wp_send_json_error(['message' => __('Please enter a valid email address.', 'cobra-ai')]);
        }
        
        // Verify reCAPTCHA if enabled
        if ($this->should_verify_recaptcha()) {
            $recaptcha_response = $this->verify_recaptcha('cobra_contact_form_submit');
            if (is_wp_error($recaptcha_response)) {
                wp_send_json_error(['message' => $recaptcha_response->get_error_message()]);
            }
        }
        
        // Insert submission into database
        global $wpdb;
        $table_name = $this->tables['submissions']['name'];
        
        $data = [
            'name' => $name,
            'email' => $email,
            'subject' => $subject,
            'message' => $message,
            'status' => 'unread',
            'user_id' => is_user_logged_in() ? get_current_user_id() : null,
            'user_ip' => filter_var($_SERVER['REMOTE_ADDR'] ?? '', FILTER_VALIDATE_IP) ?: '',
            'user_agent' => sanitize_text_field($_SERVER['HTTP_USER_AGENT'] ?? ''),
            'created_at' => current_time('mysql')
        ];
        
        $result = $wpdb->insert($table_name, $data);
        
        if ($result === false) {
            wp_send_json_error(['message' => __('Failed to save your message. Please try again later.', 'cobra-ai')]);
        }
        
        // Get the new submission ID
        $submission_id = $wpdb->insert_id;
        
        // Trigger action for notification emails
        do_action('cobra_contact_form_submitted', $submission_id, $data);
        
        // Send success response
        wp_send_json_success([
            'message' => __('Thank you! Your message has been sent successfully.', 'cobra-ai'),
            'submission_id' => $submission_id
        ]);
    }

    public function render_submissions_page(): void
    {
        // Check permissions
        if (!current_user_can('manage_options')) {
            return;
        }
        
        // Include Submissions table class
        require_once $this->path . 'includes/Submissions_Table.php';
        
        // Create an instance of the table
        $submissions_table = new Submissions_Table();
        $submissions_table->prepare_items();
        
        // Include view
        include $this->path . 'views/submissions.php';
    }

    public function render_submission_detail(): void
    {
        // Check permissions
        if (!current_user_can('manage_options')) {
            return;
        }
        
        $submission_id = isset($_GET['id']) ? absint($_GET['id']) : 0;
        
        if ($submission_id <= 0) {
            wp_die(__('Invalid submission ID.', 'cobra-ai'));
        }
        
        global $wpdb;
        $table_name = $this->tables['submissions']['name'];
        
        $submission = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $table_name WHERE id = %d",
            $submission_id
        ));
        
        if (!$submission) {
            wp_die(__('Submission not found.', 'cobra-ai'));
        }
        
        // Mark as read if it's unread
        if ($submission->status === 'unread') {
            $wpdb->update(
                $table_name,
                ['status' => 'read'],
                ['id' => $submission_id],
                ['%s'],
                ['%d']
            );
            
            // Refresh the submission data
            $submission = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM $table_name WHERE id = %d",
                $submission_id
            ));
        }
        
        // Include view
        include $this->path . 'views/submission-detail.php';
    }

    public function mark_as_read(): void
    {
        // Verify nonce and permissions
        if (!check_ajax_referer('cobra_contact_admin', 'nonce', false) || !current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Permission denied.', 'cobra-ai')]);
        }
        
        $submission_id = isset($_POST['submission_id']) ? absint($_POST['submission_id']) : 0;
        
        if ($submission_id <= 0) {
            wp_send_json_error(['message' => __('Invalid submission ID.', 'cobra-ai')]);
        }
        
        global $wpdb;
        $table_name = $this->tables['submissions']['name'];
        
        $result = $wpdb->update(
            $table_name,
            ['status' => 'read'],
            ['id' => $submission_id],
            ['%s'],
            ['%d']
        );
        
        if ($result === false) {
            wp_send_json_error(['message' => __('Failed to mark message as read.', 'cobra-ai')]);
        }
        
        wp_send_json_success(['message' => __('Message marked as read.', 'cobra-ai')]);
    }

    public function send_reply(): void
    {
        // Verify nonce and permissions
        if (!check_ajax_referer('cobra_contact_admin', 'nonce', false) || !current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Permission denied.', 'cobra-ai')]);
        }
        
        $submission_id = isset($_POST['submission_id']) ? absint($_POST['submission_id']) : 0;
        $response = isset($_POST['response']) ? wp_kses_post(wp_unslash($_POST['response'])) : '';
        
        if ($submission_id <= 0 || empty($response)) {
            wp_send_json_error(['message' => __('Invalid submission ID or empty response.', 'cobra-ai')]);
        }
        
        global $wpdb;
        $table_name = $this->tables['submissions']['name'];
        
        // Get the submission data
        $submission = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $table_name WHERE id = %d",
            $submission_id
        ));
        
        if (!$submission) {
            wp_send_json_error(['message' => __('Submission not found.', 'cobra-ai')]);
        }
        
        // Update the submission with response
        $result = $wpdb->update(
            $table_name,
            [
                'status' => 'replied',
                'response' => $response,
                'response_date' => current_time('mysql')
            ],
            ['id' => $submission_id],
            ['%s', '%s', '%s'],
            ['%d']
        );
        
        if ($result === false) {
            wp_send_json_error(['message' => __('Failed to save response.', 'cobra-ai')]);
        }
        
        // Send email to the contact
        $to = $submission->email;
        $subject = sprintf(__('Re: %s', 'cobra-ai'), $this->subject_label($submission->subject));
        
        $headers = ['Content-Type: text/html; charset=UTF-8'];
        
        // Get email template from settings or use default
        $email_template = $this->get_settings('reply_email_template', '');
        if (empty($email_template)) {
            $email_template = $this->get_default_reply_template();
        }
        
        // Replace variables in template
        $email_body = str_replace(
            ['{{name}}', '{{subject}}', '{{message}}', '{{response}}'],
            [
                esc_html($submission->name),
                esc_html($this->subject_label($submission->subject)),
                nl2br(esc_html($submission->message)),
                nl2br($response),
            ],
            $email_template
        );
        
        // Send the email
        $email_body = $this->apply_email_context($email_body, 'reply', $to);
        $mail_sent = \CobraAI\SharedEmailLayout::send($to, $subject, $email_body, $headers);
        
        if (!$mail_sent) {
            wp_send_json_error(['message' => __('Your response is saved, but the email could not be sent. Check the email settings and try again.', 'cobra-ai')]);
        }

        wp_send_json_success([
            'message' => __('Response sent successfully.', 'cobra-ai'),
            'mail_sent' => $mail_sent
        ]);
    }

    public function delete_message(): void
    {
        // Verify nonce and permissions
        if (!check_ajax_referer('cobra_contact_admin', 'nonce', false) || !current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Permission denied.', 'cobra-ai')]);
        }
        
        $submission_id = isset($_POST['submission_id']) ? absint($_POST['submission_id']) : 0;
        
        if ($submission_id <= 0) {
            wp_send_json_error(['message' => __('Invalid submission ID.', 'cobra-ai')]);
        }
        
        global $wpdb;
        $table_name = $this->tables['submissions']['name'];
        
        $result = $wpdb->delete(
            $table_name,
            ['id' => $submission_id],
            ['%d']
        );
        
        if ($result === false) {
            wp_send_json_error(['message' => __('Failed to delete message.', 'cobra-ai')]);
        }
        
        wp_send_json_success(['message' => __('Message deleted successfully.', 'cobra-ai')]);
    }

    public function send_notification_email($submission_id, $data): void
    {
        $admin_email = get_option('admin_email');
        $site_name = get_bloginfo('name');
        
        // Get notification settings
        $notifications_enabled = $this->get_settings('notifications.enabled', true);
        $notification_recipients = $this->get_settings('notifications.recipients', $admin_email);
        
        if (!$notifications_enabled) {
            return;
        }
        
        // If there are multiple recipients, split them
        $recipients = explode(',', $notification_recipients);
        $recipients = array_map('trim', $recipients);
        
        $subject = sprintf(__('New Contact Form Submission on %s', 'cobra-ai'), $site_name);
        
        $headers = ['Content-Type: text/html; charset=UTF-8'];
        
        // Get notification template from settings or use default
        $notification_template = $this->get_settings('notification_email_template', '');
        if (empty($notification_template)) {
            $notification_template = $this->get_default_notification_template();
        }
        
        // Get admin URL for submission
        $admin_url = admin_url('admin.php?page=cobra-contact-view-submission&id=' . $submission_id);
        
        // Replace variables in template
        $email_body = str_replace(
            ['{{site_name}}', '{{name}}', '{{email}}', '{{subject}}', '{{message}}', '{{submission_link}}'],
            [
                esc_html($site_name),
                esc_html($data['name']),
                esc_html($data['email']),
                esc_html($this->subject_label($data['subject'])),
                nl2br(esc_html($data['message'])),
                esc_url($admin_url),
            ],
            $notification_template
        );
        
        // Send to each recipient
        // « Reply » in the mailbox writes to the person who sent the message.
        if (is_email($data['email'])) {
            $from = trim(str_replace(['<', '>', '"', ',', "\r", "\n"], ' ', (string) $data['name']));
            $headers[] = 'Reply-To: ' . ($from !== '' ? '"' . $from . '" <' . $data['email'] . '>' : $data['email']);
        }

        foreach ($recipients as $recipient) {
            \CobraAI\SharedEmailLayout::send($recipient, $subject, $this->apply_email_context($email_body, 'notification', $recipient), $headers);
        }
    }

    /** Saved template of a message, or the default one. */
    private function email_template(string $key, string $default): string
    {
        $template = $this->get_settings($key, '');

        return trim((string) $template) !== '' ? $template : $default;
    }

    /**
     * Confirms to the visitor that the message arrived. Nothing typed in the form is repeated, so the
     * form cannot be used to write to someone else; one acknowledgment per address every ten minutes.
     */
    public function send_acknowledgment($submission_id, $data): void
    {
        $settings = $this->get_settings();
        $email = sanitize_email($data['email'] ?? '');
        if (empty($settings['acknowledgment']['enabled']) || !is_email($email)) {
            return;
        }
        $lock = 'cobra_ack_' . md5(strtolower($email));
        if (get_transient($lock)) {
            return;
        }
        set_transient($lock, 1, 10 * MINUTE_IN_SECONDS);

        $body = str_replace(
            ['{{site_name}}', '{{id}}'],
            [esc_html(get_bloginfo('name')), (int) $submission_id],
            $this->email_template('ack_email_template', $this->get_default_ack_template())
        );
        \CobraAI\SharedEmailLayout::send($email, sprintf(__('We received your message (no. %d)', 'cobra-ai'), $submission_id), $this->apply_email_context($body, 'acknowledgment', $email));
    }

    public function schedule_pending_reminder(): void
    {
        $settings = $this->get_settings();
        $enabled = !empty($settings['notifications']['pending_reminder']);
        $next = wp_next_scheduled(self::REMINDER_CRON);
        if ($enabled && !$next) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'hourly', self::REMINDER_CRON);
        } elseif (!$enabled && $next) {
            wp_clear_scheduled_hook(self::REMINDER_CRON);
        }
    }

    /**
     * One reminder to the administrator for the messages without answer after 48 hours.
     *
     * @return int Number of messages listed.
     */
    public function send_pending_reminders(): int
    {
        $settings = $this->get_settings();
        if (empty($settings['notifications']['pending_reminder'])) {
            return 0;
        }
        global $wpdb;
        $table = $this->tables['submissions']['name'];
        $now = current_time('timestamp');
        $last = (int) get_option('cobra_contact_last_reminded', 0);
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT id, name, email, subject, created_at FROM $table
             WHERE status <> 'replied' AND id > %d AND created_at <= %s AND created_at > %s ORDER BY id ASC LIMIT 50",
            $last,
            gmdate('Y-m-d H:i:s', $now - 2 * DAY_IN_SECONDS),
            gmdate('Y-m-d H:i:s', $now - 7 * DAY_IN_SECONDS)
        ));
        if (!$rows) {
            return 0;
        }
        update_option('cobra_contact_last_reminded', (int) end($rows)->id, false);

        $list = '';
        foreach ($rows as $row) {
            $url = admin_url('admin.php?page=cobra-contact-view-submission&id=' . (int) $row->id);
            $list .= '<li><a href="' . esc_url($url) . '">#' . (int) $row->id . ' — ' . esc_html($this->subject_label($row->subject)) . '</a> (' . esc_html($row->name . ', ' . $row->email) . ', ' . esc_html(mysql2date(get_option('date_format') . ' H:i', $row->created_at)) . ')</li>';
        }
        $body = str_replace(
            ['{{site_name}}', '{{count}}', '{{list}}'],
            [esc_html(get_bloginfo('name')), count($rows), '<ul>' . $list . '</ul>'],
            $this->email_template('pending_reminder_email_template', $this->get_default_pending_template())
        );
        $recipients = $settings['notifications']['recipients'] ?: get_option('admin_email');
        foreach (array_filter(array_map('trim', explode(',', $recipients))) as $recipient) {
            \CobraAI\SharedEmailLayout::send($recipient, sprintf(__('Contact messages without answer: %d', 'cobra-ai'), count($rows)), $this->apply_email_context($body, 'pending_reminder', $recipient));
        }

        return count($rows);
    }

    public function get_default_ack_template(): string
    {
        return '<div style="font-family:Arial,sans-serif;line-height:1.6;color:#333333;">'
            . '<p>' . __('Hello,', 'cobra-ai') . '</p>'
            . '<p>' . __('We received your message on {{site_name}}. Its number is {{id}}.', 'cobra-ai') . '</p>'
            . '<p>' . __('We will answer you by email as soon as possible.', 'cobra-ai') . '</p>'
            . '<p style="font-size:13px;color:#777777;">' . __('If you did not send this message, ignore this email.', 'cobra-ai') . '</p></div>';
    }

    public function get_default_user_reply_template(): string
    {
        return '<div style="font-family:Arial,sans-serif;line-height:1.6;color:#333333;">'
            . '<p>' . __('{{name}} ({{email}}) replied to message no. {{id}}: {{subject}}', 'cobra-ai') . '</p>'
            . '<div style="padding:12px 16px;border-left:4px solid {{brand_color}};background:#f8f9fa;">{{reply}}</div>'
            . '<p style="font-size:13px;color:#777777;">' . __('Original message:', 'cobra-ai') . ' {{original}}</p>'
            . '<p><a href="{{admin_link}}" style="display:inline-block;padding:10px 20px;background:{{brand_color}};color:#ffffff;text-decoration:none;border-radius:4px;">' . __('View in the admin', 'cobra-ai') . '</a></p></div>';
    }

    public function get_default_pending_template(): string
    {
        return '<div style="font-family:Arial,sans-serif;line-height:1.6;color:#333333;">'
            . '<p>' . __('These messages received on {{site_name}} have had no answer for more than 48 hours ({{count}}):', 'cobra-ai') . '</p>{{list}}</div>';
    }

    /** Subjects offered when the site configures none. */
    private static function default_subjects(): array
    {
        return [
            'General Inquiry'   => __('General Inquiry', 'cobra-ai'),
            'Technical Support' => __('Technical Support', 'cobra-ai'),
            'Billing Question'  => __('Billing Question', 'cobra-ai'),
            'Feedback'          => __('Feedback', 'cobra-ai'),
        ];
    }

    /**
     * Subject as it must be read. Older messages stored an identifier (« general-inquiry »); the default
     * subjects are translated.
     */
    public function subject_label($value): string
    {
        $value = (string) $value;
        $slug = function ($text) {
            return strtolower(str_replace(' ', '-', (string) $text));
        };

        foreach (self::default_subjects() as $source => $label) {
            if ($value === $source || $value === $slug($source)) {
                return $label;
            }
        }
        $configured = $this->get_settings('subjects', []);
        foreach ((array) $configured as $subject) {
            if ($value === $slug($subject)) {
                return (string) $subject;
            }
        }

        return $value;
    }

    /** Subjects of the form: those of the shortcode, else those of the settings. */
    private function form_subjects(string $from_shortcode): array
    {
        $list = $from_shortcode !== '' ? explode(',', $from_shortcode) : (array) $this->get_settings('subjects', []);
        $list = array_filter(array_map('trim', $list));
        if (!$list) {
            $list = array_keys(self::default_subjects());
        }

        return array_values(array_unique(array_map([$this, 'subject_label'], $list)));
    }

    /** Address of the published page holding the contact form, or an empty string. */
    public function contact_page_url(): string
    {
        global $wpdb;
        static $url = null;

        if ($url === null) {
            $id = (int) $wpdb->get_var(
                "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type = 'page' AND post_content LIKE '%[cobra_contact_form%' ORDER BY ID ASC LIMIT 1"
            );
            $url = $id ? (string) get_permalink($id) : '';
        }

        return $url;
    }

    /**
     * Applies the site context (brand colour, filter cobra_ai_email_context) to a contact message.
     */
    private function apply_email_context(string $html, string $type, string $email = ''): string
    {
        $context = \CobraAI\SharedEmailLayout::context(0, 'contact_' . $type, $email);
        $color = sanitize_hex_color($context['brand_color']) ?: \CobraAI\SharedEmailLayout::DEFAULT_COLOR;

        // A template saved as plain text keeps its lines, inside the common layout of the site.
        if (!preg_match('/<(?:html|body|div|p|br|table|h[1-6]|ul|ol)\b/i', $html)) {
            $html = \CobraAI\SharedEmailLayout::render(wpautop(make_clickable(trim($html))), $context);
        }

        return str_replace('{{brand_color}}', $color, $html);
    }

    public function get_default_notification_template(): string
    {
        return '<div style="font-family:Arial,sans-serif;line-height:1.6;color:#333333;">'
            . '<h2 style="margin:0 0 16px;font-size:20px;">' . __('New message from the contact form', 'cobra-ai') . '</h2>'
            . '<p>' . __('A new message has been submitted on {{site_name}}:', 'cobra-ai') . '</p>'
            . '<p><strong>' . __('Name:', 'cobra-ai') . '</strong> {{name}}<br>'
            . '<strong>' . __('Email:', 'cobra-ai') . '</strong> <a href="mailto:{{email}}">{{email}}</a><br>'
            . '<strong>' . __('Subject:', 'cobra-ai') . '</strong> {{subject}}</p>'
            . '<div style="padding:12px 16px;border-left:4px solid {{brand_color}};background:#f8f9fa;">{{message}}</div>'
            . '<p><a href="{{submission_link}}" style="display:inline-block;padding:10px 20px;background:{{brand_color}};color:#ffffff;text-decoration:none;border-radius:4px;">' . __('View in the admin', 'cobra-ai') . '</a></p></div>';
    }

    public function get_default_reply_template(): string
    {
        return '<div style="font-family:Arial,sans-serif;line-height:1.6;color:#333333;">'
            . '<p>' . __('Hello {{name}},', 'cobra-ai') . '</p>'
            . '<p>' . __('Thank you for contacting us. Here is our answer:', 'cobra-ai') . '</p>'
            . '<div style="padding:12px 16px;border-left:4px solid {{brand_color}};background:#f8f9fa;">{{response}}</div>'
            . '<p style="margin-top:20px;font-size:14px;color:#666666;">' . __('Your message:', 'cobra-ai') . ' <strong>{{subject}}</strong></p>'
            . '<div style="font-size:14px;color:#666666;">{{message}}</div>'
            . '<p>' . __('If you have any other question, do not hesitate to contact us again.', 'cobra-ai') . '</p></div>';
    }


    /**
     * Add contact messages tab to user profile
     */
    public function contact_account_custom_tab()
    {
        // DEBUG: Toujours afficher l'onglet pour tester
        
        // Check if the user is logged in
        if (!is_user_logged_in()) {
            return;
        }


        // Count user messages
        $user_id = get_current_user_id();
        global $wpdb;
        $table_name = $this->tables['submissions']['name'];
        
        $message_count = 0;
        
        // Check if table exists before querying
        if ($wpdb->get_var("SHOW TABLES LIKE '$table_name'") === $table_name) {
            $message_count = $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM $table_name WHERE user_id = %d",
                $user_id
            ));
        }

        ?>
        <li>
            <a href="#contact-messages" data-tab="contact-messages">
                <?php _e('My messages', 'cobra-ai'); ?>
                <?php if ($message_count > 0): ?>
                    <span class="cobra-tab-count">(<?php echo $message_count; ?>)</span>
                <?php endif; ?>
            </a>
        </li>
        <?php
        
    }

    /**
     * Display contact messages tab content
     */
    public function contact_account_custom_tab_content()
    {
        
        // Check if the user is logged in
        if (!is_user_logged_in()) {
            return;
        }


        cobra_ai_icon_styles();
        ?>
        <div class="cobra-tab-content" id="contact-messages-content">
            <div class="contact-messages-header">
                <h3><?php _e('My contact messages', 'cobra-ai'); ?></h3>
                <p><?php _e('View your contact messages and the replies received.', 'cobra-ai'); ?></p>
                <?php if ($this->contact_page_url() !== ''): ?>
                    <p><a class="cobra-button" href="<?php echo esc_url($this->contact_page_url()); ?>"><?php _e('Contact us', 'cobra-ai'); ?></a></p>
                <?php endif; ?>
            </div>
            
            <div class="contact-messages-list" id="contact-messages-list">
                <!-- Les messages seront chargés via AJAX -->
                <div class="loading-messages">
                    <p><?php _e('Loading messages...', 'cobra-ai'); ?></p>
                </div>
            </div>
        </div>

        <!-- Modal pour afficher la conversation -->
        <div id="contact-conversation-modal" class="cobra-modal" style="display: none;">
            <div class="cobra-modal-content">
                <div class="cobra-modal-header">
                    <h4><?php _e('Conversation', 'cobra-ai'); ?></h4>
                    <span class="cobra-modal-close">&times;</span>
                </div>
                <div class="cobra-modal-body">
                    <div id="conversation-content">
                        <!-- Le contenu de la conversation sera chargé ici -->
                    </div>
                    
                    <div class="reply-section" style="display: none;">
                        <h5><?php _e('Reply', 'cobra-ai'); ?></h5>
                        <textarea id="user-reply-message" placeholder="<?php esc_attr_e('Your reply...', 'cobra-ai'); ?>" rows="4"></textarea>
                        <div class="reply-actions">
                            <button type="button" class="cobra-button send-reply-btn"><?php _e('Send the reply', 'cobra-ai'); ?></button>
                            <button type="button" class="cobra-button button-secondary cancel-reply-btn"><?php _e('Cancel', 'cobra-ai'); ?></button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <style>
        .contact-messages-header {
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 1px solid #e1e1e1;
        }

        .contact-message-item {
            background: #fff;
            border: 1px solid #e1e1e1;
            border-radius: 8px;
            padding: 20px;
            margin-bottom: 15px;
            transition: box-shadow 0.3s ease;
            cursor: pointer;
        }

        .contact-message-item:hover {
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }

        .contact-message-item.unread {
            border-left: 4px solid #0073aa;
            background: #f8f9fa;
        }

        .contact-message-item.replied {
            border-left: 4px solid #46b450;
        }

        .message-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 10px;
        }

        .message-subject {
            font-weight: 600;
            font-size: 16px;
            color: #333;
            margin: 0;
        }

        .message-date {
            color: #666;
            font-size: 12px;
        }

        .message-status {
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 11px;
            font-weight: 500;
            text-transform: uppercase;
        }

        .message-status.unread {
            background: #e3f2fd;
            color: #1976d2;
        }

        .message-status.read {
            background: #fff3e0;
            color: #f57c00;
        }

        .message-status.replied {
            background: #e8f5e8;
            color: #2e7d32;
        }

        .message-preview {
            color: #555;
            margin: 8px 0;
            line-height: 1.4;
        }

        .message-meta {
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 12px;
            color: #666;
            margin-top: 10px;
        }

        .cobra-modal {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.7);
            z-index: 10000;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .cobra-modal-content {
            background: #fff;
            border-radius: 8px;
            max-width: 700px;
            width: 90%;
            max-height: 80vh;
            overflow-y: auto;
        }

        .cobra-modal-header {
            padding: 20px;
            border-bottom: 1px solid #e1e1e1;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .cobra-modal-header h4 {
            margin: 0;
            font-size: 18px;
        }

        .cobra-modal-close {
            font-size: 24px;
            cursor: pointer;
            color: #666;
        }

        .cobra-modal-close:hover {
            color: #333;
        }

        .cobra-modal-body {
            padding: 20px;
        }

        .cobra-modal-body h5 {
            margin: 0 0 8px;
            font-size: 16px;
        }

        .cobra-modal-body textarea {
            box-sizing: border-box;
            width: 100%;
            padding: 10px 12px;
            font-size: 16px;
            border: 1px solid #d5dae1;
            border-radius: 8px;
        }

        .cobra-modal .reply-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 12px;
        }

        .conversation-message {
            background: #f8f9fa;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 15px;
            border-left: 4px solid #0073aa;
        }

        .conversation-reply {
            background: #e8f5e8;
            border-left-color: #46b450;
        }

        .conversation-user-reply {
            background: #fff3e0;
            border-left-color: #f57c00;
        }

        .conversation-meta {
            font-size: 12px;
            color: #666;
            margin-bottom: 8px;
        }

        .conversation-content {
            line-height: 1.6;
        }

        .reply-section {
            margin-top: 20px;
            padding-top: 20px;
            border-top: 1px solid #e1e1e1;
        }

        .reply-section textarea {
            width: 100%;
            border: 1px solid #ddd;
            border-radius: 4px;
            padding: 10px;
            font-family: inherit;
            resize: vertical;
        }

        .reply-actions {
            margin-top: 10px;
        }

        .reply-actions .button {
            margin-right: 10px;
        }

        .cobra-tab-count {
            background: #0073aa;
            color: white;
            padding: 2px 6px;
            border-radius: 10px;
            font-size: 11px;
            margin-left: 5px;
        }

        .loading-messages {
            text-align: center;
            padding: 40px;
            color: #666;
        }

        .no-messages {
            text-align: center;
            padding: 40px;
            color: #666;
        }
        </style>

        <script>
        jQuery(document).ready(function($) {
            // Définir ajaxurl pour le frontend
            if (typeof ajaxurl === 'undefined') {
                var ajaxurl = '<?php echo admin_url('admin-ajax.php'); ?>';
            }
            
            // Charger les messages au chargement de l'onglet
            if ($('#contact-messages-content').length) {
                loadUserMessages();
            }
            
            // Gérer le clic sur un message
            $(document).on('click', '.contact-message-item', function() {
                const messageId = $(this).data('message-id');
                openConversation(messageId);
            });
            
            // Fermer la modal
            $(document).on('click', '.cobra-modal-close, .cobra-modal', function(e) {
                if (e.target === this) {
                    $('#contact-conversation-modal').hide();
                }
            });
            
            // Empêcher la fermeture en cliquant sur le contenu
            $(document).on('click', '.cobra-modal-content', function(e) {
                e.stopPropagation();
            });
            
            // Gérer l'envoi de réponse
            $(document).on('click', '.send-reply-btn', function() {
                sendUserReply();
            });
            
            // Annuler la réponse
            $(document).on('click', '.cancel-reply-btn', function() {
                $('.reply-section').hide();
                $('#user-reply-message').val('');
            });
            
            function loadUserMessages() {
                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    data: {
                        action: 'cobra_contact_get_user_messages',
                        nonce: '<?php echo wp_create_nonce("cobra_contact_user_nonce"); ?>'
                    },
                    success: function(response) {
                        if (response.success) {
                            $('#contact-messages-list').html(response.data.html);
                        } else {
                            $('#contact-messages-list').html('<div class="no-messages"><p>' + response.data.message + '</p></div>');
                        }
                    },
                    error: function() {
                        $('#contact-messages-list').html('<div class="no-messages"><p><?php echo esc_js(__('The messages could not be loaded.', 'cobra-ai')); ?></p></div>');
                    }
                });
            }
            
            function openConversation(messageId) {
                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    data: {
                        action: 'cobra_contact_get_conversation',
                        message_id: messageId,
                        nonce: '<?php echo wp_create_nonce("cobra_contact_user_nonce"); ?>'
                    },
                    success: function(response) {
                        if (response.success) {
                            $('#conversation-content').html(response.data.html);
                            $('#contact-conversation-modal').data('message-id', messageId).show();
                            
                            // Montrer la section de réponse si l'admin a déjà répondu
                            if (response.data.can_reply) {
                                $('.reply-section').show();
                            }
                        } else {
                            alert(response.data.message);
                        }
                    },
                    error: function() {
                        alert('<?php echo esc_js(__('The conversation could not be loaded.', 'cobra-ai')); ?>');
                    }
                });
            }
            
            function sendUserReply() {
                const messageId = $('#contact-conversation-modal').data('message-id');
                const replyText = $('#user-reply-message').val().trim();
                
                if (!replyText) {
                    alert('<?php echo esc_js(__('Please enter your reply.', 'cobra-ai')); ?>');
                    return;
                }
                
                $('.send-reply-btn').prop('disabled', true).text('<?php echo esc_js(__('Sending...', 'cobra-ai')); ?>');
                
                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    data: {
                        action: 'cobra_contact_send_user_reply',
                        message_id: messageId,
                        reply: replyText,
                        nonce: '<?php echo wp_create_nonce("cobra_contact_user_nonce"); ?>'
                    },
                    success: function(response) {
                        if (response.success) {
                            // Recharger la conversation
                            openConversation(messageId);
                            $('#user-reply-message').val('');
                            
                            // Recharger la liste des messages
                            loadUserMessages();
                        } else {
                            alert(response.data.message);
                        }
                    },
                    error: function() {
                        alert('<?php echo esc_js(__('The reply could not be sent.', 'cobra-ai')); ?>');
                    },
                    complete: function() {
                        $('.send-reply-btn').prop('disabled', false).text('<?php echo esc_js(__('Send the reply', 'cobra-ai')); ?>');
                    }
                });
            }
        });
        </script>
        <?php
    }

    /**
     * Get user messages via AJAX
     */
    public function get_user_messages()
    {
        // Verify nonce and user authentication
        if (!check_ajax_referer('cobra_contact_user_nonce', 'nonce', false) || !is_user_logged_in()) {
            wp_send_json_error(['message' => __('Access denied.', 'cobra-ai')]);
        }
        
        $user_id = get_current_user_id();
        global $wpdb;
        $table_name = $this->tables['submissions']['name'];
        
        $messages = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM $table_name WHERE user_id = %d ORDER BY created_at DESC",
            $user_id
        ));
        
        if (empty($messages)) {
            wp_send_json_error(['message' => __('No message found.', 'cobra-ai')]);
        }
        
        ob_start();
        foreach ($messages as $message) {
            $status_class = $message->status;
            $status_text = $this->get_status_text($message->status);
            $has_response = !empty($message->response);
            
            ?>
            <div class="contact-message-item <?php echo esc_attr($status_class); ?>" data-message-id="<?php echo esc_attr($message->id); ?>">
                <div class="message-header">
                    <h4 class="message-subject"><?php echo esc_html($this->subject_label($message->subject)); ?></h4>
                    <div class="message-meta-right">
                        <span class="message-status <?php echo esc_attr($status_class); ?>"><?php echo esc_html($status_text); ?></span>
                        <span class="message-date"><?php echo esc_html(mysql2date('d/m/Y H:i', $message->created_at)); ?></span>
                    </div>
                </div>
                
                <div class="message-preview">
                    <?php echo esc_html(wp_trim_words($message->message, 20)); ?>
                </div>
                
                <div class="message-meta">
                    <span><?php _e('Sent on', 'cobra-ai'); ?> <?php echo esc_html(mysql2date(__('Y-m-d H:i', 'cobra-ai'), $message->created_at)); ?></span>
                    <?php if ($has_response): ?>
                        <span class="has-response"><?php echo cobra_ai_icon('check'); ?> <?php _e('Reply received', 'cobra-ai'); ?></span>
                    <?php endif; ?>
                </div>
            </div>
            <?php
        }
        
        $html = ob_get_clean();
        wp_send_json_success(['html' => $html]);
    }

    /**
     * Get conversation details via AJAX
     */
    public function get_conversation()
    {
        // Verify nonce and user authentication
        if (!check_ajax_referer('cobra_contact_user_nonce', 'nonce', false) || !is_user_logged_in()) {
            wp_send_json_error(['message' => __('Access denied.', 'cobra-ai')]);
        }
        
        $message_id = isset($_POST['message_id']) ? absint($_POST['message_id']) : 0;
        $user_id = get_current_user_id();
        
        if ($message_id <= 0) {
            wp_send_json_error(['message' => __('Invalid message ID.', 'cobra-ai')]);
        }
        
        global $wpdb;
        $table_name = $this->tables['submissions']['name'];
        
        // Get the message and verify it belongs to the user
        $message = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $table_name WHERE id = %d AND user_id = %d",
            $message_id,
            $user_id
        ));
        
        if (!$message) {
            wp_send_json_error(['message' => __('Message not found.', 'cobra-ai')]);
        }
        
        // Mark as read if unread
        if ($message->status === 'unread') {
            $wpdb->update(
                $table_name,
                ['status' => 'read'],
                ['id' => $message_id],
                ['%s'],
                ['%d']
            );
        }
        
        ob_start();
        ?>
        <div class="conversation-message">
            <div class="conversation-meta">
                <strong><?php _e('Your message', 'cobra-ai'); ?></strong> - 
                <?php echo esc_html(mysql2date(__('Y-m-d H:i', 'cobra-ai'), $message->created_at)); ?>
            </div>
            <div class="conversation-content">
                <h5><?php echo esc_html($this->subject_label($message->subject)); ?></h5>
                <p><?php echo nl2br(esc_html($message->message)); ?></p>
            </div>
        </div>
        
        <?php if (!empty($message->response)): ?>
            <div class="conversation-message conversation-reply">
                <div class="conversation-meta">
                    <strong><?php _e('Reply from the team', 'cobra-ai'); ?></strong> - 
                    <?php echo esc_html(mysql2date(__('Y-m-d H:i', 'cobra-ai'), $message->response_date)); ?>
                </div>
                <div class="conversation-content">
                    <?php echo wpautop(esc_html($message->response)); ?>
                </div>
            </div>
        <?php endif; ?>
        
        <?php
        $html = ob_get_clean();
        $can_reply = !empty($message->response); // User can only reply if admin responded first
        
        wp_send_json_success([
            'html' => $html,
            'can_reply' => $can_reply
        ]);
    }

    /**
     * Send user reply via AJAX
     */
    public function send_user_reply()
    {
        // Verify nonce and user authentication
        if (!check_ajax_referer('cobra_contact_user_nonce', 'nonce', false) || !is_user_logged_in()) {
            wp_send_json_error(['message' => __('Access denied.', 'cobra-ai')]);
        }
        
        $message_id = isset($_POST['message_id']) ? absint($_POST['message_id']) : 0;
        $reply = isset($_POST['reply']) ? wp_kses_post(wp_unslash($_POST['reply'])) : '';
        $user_id = get_current_user_id();
        
        if ($message_id <= 0 || empty($reply)) {
            wp_send_json_error(['message' => __('Invalid data.', 'cobra-ai')]);
        }
        
        global $wpdb;
        $table_name = $this->tables['submissions']['name'];
        
        // Verify message belongs to user and has an admin response
        $message = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $table_name WHERE id = %d AND user_id = %d",
            $message_id,
            $user_id
        ));
        
        if (!$message || empty($message->response)) {
            wp_send_json_error(['message' => __('This message cannot be answered.', 'cobra-ai')]);
        }
        
        // Create a new submission as user reply
        $user = get_userdata($user_id);
        $result = $wpdb->insert(
            $table_name,
            [
                'name' => $user->display_name,
                'email' => $user->user_email,
                'subject' => 'Re: ' . $this->subject_label($message->subject),
                'message' => $reply,
                'status' => 'unread',
                'user_id' => $user_id,
                'user_ip' => filter_var($_SERVER['REMOTE_ADDR'] ?? '', FILTER_VALIDATE_IP) ?: '',
                'user_agent' => sanitize_text_field($_SERVER['HTTP_USER_AGENT'] ?? ''),
                'created_at' => current_time('mysql')
            ],
            [
                '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s'
            ]
        );
        
        if ($result === false) {
            wp_send_json_error(['message' => __('The reply could not be sent.', 'cobra-ai')]);
        }
        
        // Send notification email to admin about user reply
        $this->send_user_reply_notification($user, $message, $reply);
        
        wp_send_json_success(['message' => __('Your reply has been sent.', 'cobra-ai')]);
    }

    /**
     * Send notification email when user replies
     */
    private function send_user_reply_notification($user, $original_message, $reply)
    {
        $notifications = $this->get_settings('notifications');
        if (!$notifications['enabled']) {
            return;
        }
        
        $to = $notifications['recipients'];
        $subject = sprintf(__('[%s] New user reply: %s', 'cobra-ai'),
                          get_bloginfo('name'),
                          $this->subject_label($original_message->subject));

        $body = str_replace(
            ['{{name}}', '{{email}}', '{{id}}', '{{subject}}', '{{original}}', '{{reply}}', '{{admin_link}}', '{{site_name}}'],
            [
                esc_html($user->display_name),
                esc_html($user->user_email),
                (int) $original_message->id,
                esc_html($this->subject_label($original_message->subject)),
                esc_html(wp_trim_words($original_message->message, 20)),
                nl2br(wp_kses_post($reply)),
                esc_url(admin_url('admin.php?page=cobra-contact-submissions')),
                esc_html(get_bloginfo('name')),
            ],
            $this->email_template('user_reply_email_template', $this->get_default_user_reply_template())
        );

        \CobraAI\SharedEmailLayout::send($to, $subject, $this->apply_email_context($body, 'user_reply', $to), [
            'Reply-To: ' . $user->user_email,
        ]);
    }

    /**
     * Get status text for display
     */
    private function get_status_text($status)
    {
        switch ($status) {
            case 'unread':
                return __('Unread', 'cobra-ai');
            case 'read':
                return __('Read', 'cobra-ai');
            case 'replied':
                return __('Replied', 'cobra-ai');
            default:
                return $status;
        }
    }


    /** E-mail templates keep their HTML when the settings are saved. */
    protected function is_html_allowed_field(string $key): bool
    {
        return in_array($key, ['notification_email_template', 'reply_email_template', 'ack_email_template', 'user_reply_email_template', 'pending_reminder_email_template'], true);
    }

    protected function validate_settings(array $settings): array
    {
        if (isset($settings['subjects']) && is_string($settings['subjects'])) {
            $settings['subjects'] = array_values(array_filter(
                array_map('trim', explode("\n", $settings['subjects']))
            ));
        }
        return $settings;
    }

    protected function get_feature_default_options(): array
    {
        return [
            'fields' => [
                'show_name' => true,
                'show_email' => true,
                'show_subject' => true,
                'show_message' => true,
                'name_label' => __('Your Name', 'cobra-ai'),
                'email_label' => __('Your Email', 'cobra-ai'),
                'subject_label' => __('Subject', 'cobra-ai'),
                'message_label' => __('Your Message', 'cobra-ai'),
                'submit_button_text' => __('Send Message', 'cobra-ai'),
                'autofill_for_logged_in' => true,
            ],
            'general' => [
                'use_recaptcha' => false, // Simple toggle for enabling/disabling reCAPTCHA
            ],
            'subjects' => [
                'General Inquiry',
                'Technical Support',
                'Billing Question',
                'Feedback'
            ],
            'notifications' => [
                'enabled' => true,
                'recipients' => get_option('admin_email'),
                'pending_reminder' => false,
            ],
            'acknowledgment' => [
                'enabled' => false,
            ],
            'messages' => [
                'success' => __('Thank you! Your message has been sent successfully.', 'cobra-ai'),
                'error' => __('Sorry, there was an error sending your message. Please try again later.', 'cobra-ai'),
                'required_fields' => __('Please fill in all required fields.', 'cobra-ai'),
                'invalid_email' => __('Please enter a valid email address.', 'cobra-ai'),
            ],
            'styling' => [
                'css_class' => 'animated-form',
                'include_default_css' => true,
            ]
        ];
    }
}