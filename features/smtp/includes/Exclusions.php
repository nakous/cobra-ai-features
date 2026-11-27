<?php

namespace CobraAI\Features\SMTP;

/**
 * Recipients who must not receive e-mails, checked before every message (filter pre_wp_mail).
 * Active only when the option is enabled in the SMTP settings.
 *
 *  - invalid address: permanent bounce (SMTP 5xx or webhook), 3 temporary bounces in a row, or a
 *    domain without mail server;
 *  - spam complaint: only messages carrying a List-Unsubscribe header are refused;
 *  - suppressed address (hash only, e.g. deleted account): lifted when the address registers again;
 *  - blocked account (user meta cobra_account_blocked) or account without any role (rejected).
 *
 * For other code: filter cobra_ai_email_exclusion_reason ($reason, $email, $marketing), actions
 * cobra_ai_email_suppress ($email, $reason) and cobra_ai_email_event ($event, $email).
 */
class Exclusions
{
    const DB_VERSION = '1';
    const OPT_VERSION = 'cobra_email_status_db';
    const OPT_LOG = 'cobra_email_refused_log';
    const OPT_STATS = 'cobra_email_event_stats';
    const SOFT_LIMIT = 3;
    const META_INVALID = 'cobra_email_invalid';
    const META_BLOCKED = 'cobra_account_blocked';

    private $settings;

    public function __construct(array $settings)
    {
        $this->settings = $settings;
    }

    public function hooks(): void
    {
        add_action('init', [self::class, 'install']);
        add_filter('wp_mail', [$this, 'filter_recipients'], 99);
        add_filter('pre_wp_mail', [$this, 'block_message'], 5, 2);
        add_filter('cobra_ai_email_exclusion_reason', [$this, 'filter_reason'], 10, 3);
        add_action('wp_mail_failed', [$this, 'on_mail_failed']);
        add_action('rest_api_init', [$this, 'register_routes']);
        // Before the registration e-mails (priority 10)
        add_action('user_register', [$this, 'on_user_register'], 1);
        add_action('cobra_ai_email_suppress', [$this, 'suppress'], 10, 2);
        add_action('admin_post_cobra_email_reactivate', [$this, 'reactivate']);
        add_filter('manage_users_columns', [$this, 'user_column']);
        add_filter('manage_users_custom_column', [$this, 'user_column_value'], 10, 3);
    }

    public static function table(): string
    {
        global $wpdb;
        return $wpdb->prefix . 'cobra_email_status';
    }

    public static function install(): void
    {
        global $wpdb;
        if (get_option(self::OPT_VERSION) === self::DB_VERSION) {
            return;
        }
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $table = self::table();
        dbDelta("CREATE TABLE {$table} (
            email_hash char(64) NOT NULL,
            email varchar(190) NOT NULL DEFAULT '',
            state varchar(12) NOT NULL DEFAULT '',
            reason varchar(190) NOT NULL DEFAULT '',
            soft_bounces smallint(5) unsigned NOT NULL DEFAULT 0,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (email_hash),
            KEY state (state)
        ) {$wpdb->get_charset_collate()};");
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) === $table) {
            update_option(self::OPT_VERSION, self::DB_VERSION);
        }
    }

    private static function key(string $email): string
    {
        return hash('sha256', strtolower(trim($email)));
    }

    public static function get(string $email)
    {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . self::table() . ' WHERE email_hash = %s', self::key($email)));
    }

    private static function save(string $email, string $state, string $reason, int $soft = 0): void
    {
        global $wpdb;
        $wpdb->replace(self::table(), [
            'email_hash'   => self::key($email),
            // A suppressed address is kept as a hash only
            'email'        => $state === 'suppressed' ? '' : strtolower(trim($email)),
            'state'        => $state,
            'reason'       => substr($reason, 0, 190),
            'soft_bounces' => $soft,
            'updated_at'   => gmdate('Y-m-d H:i:s'),
        ]);
        $user = get_user_by('email', $email);
        if ($user) {
            if ($state === 'invalid') {
                update_user_meta($user->ID, self::META_INVALID, ['date' => gmdate('Y-m-d H:i:s'), 'reason' => $reason]);
            } elseif ($state === '') {
                delete_user_meta($user->ID, self::META_INVALID);
            }
        }
    }

    public function suppress(string $email, string $reason = ''): void
    {
        if (is_email($email)) {
            self::save($email, 'suppressed', $reason);
        }
    }

    public static function clear(string $email): void
    {
        global $wpdb;
        $wpdb->delete(self::table(), ['email_hash' => self::key($email)]);
        $user = get_user_by('email', $email);
        if ($user) {
            delete_user_meta($user->ID, self::META_INVALID);
        }
    }

    /**
     * Why this address must not receive the message, or an empty string.
     *
     * @param bool $marketing Message which can be unsubscribed from.
     */
    public static function reason(string $email, bool $marketing = false): string
    {
        $row = self::get($email);
        if ($row) {
            if ($row->state === 'invalid') {
                return 'invalid address (' . $row->reason . ')';
            }
            if ($row->state === 'suppressed') {
                return 'suppressed address';
            }
            if ($row->state === 'complaint' && $marketing) {
                return 'spam complaint';
            }
        }
        $user = get_user_by('email', $email);
        if ($user) {
            if (get_user_meta($user->ID, self::META_BLOCKED, true)) {
                return 'blocked account';
            }
            if (empty($user->roles) && !is_multisite()) {
                return 'rejected account';
            }
        }
        return '';
    }

    public function filter_reason($reason, $email = '', $marketing = false)
    {
        return $reason !== '' ? $reason : self::reason((string) $email, (bool) $marketing);
    }

    /** Addresses of a "to" value: "a@x.com, Name <b@y.com>" or an array. */
    private static function recipients($to): array
    {
        $list = [];
        foreach (is_array($to) ? $to : explode(',', (string) $to) as $entry) {
            $entry = trim((string) $entry);
            if ($entry === '') {
                continue;
            }
            $address = preg_match('/<([^>]+)>/', $entry, $match) ? $match[1] : $entry;
            $list[] = ['entry' => $entry, 'email' => strtolower(trim($address))];
        }
        return $list;
    }

    private static function is_marketing($headers): bool
    {
        return stripos(is_array($headers) ? implode("\n", $headers) : (string) $headers, 'List-Unsubscribe') !== false;
    }

    /** Several recipients: the refused ones are removed, the message goes to the others. */
    public function filter_recipients($atts)
    {
        $recipients = self::recipients($atts['to'] ?? '');
        if (count($recipients) < 2) {
            return $atts;
        }
        $marketing = self::is_marketing($atts['headers'] ?? '');
        $kept = [];
        $refused = [];
        foreach ($recipients as $recipient) {
            $reason = self::reason($recipient['email'], $marketing);
            if ($reason === '') {
                $kept[] = $recipient['entry'];
            } else {
                $refused[$recipient['email']] = $reason;
            }
        }
        if ($kept && $refused) {
            foreach ($refused as $email => $reason) {
                self::log($email, $reason, (string) ($atts['subject'] ?? ''));
            }
            $atts['to'] = $kept;
        }
        return $atts;
    }

    /** Nobody left to write to: the message is not sent (wp_mail returns false). */
    public function block_message($return, $atts)
    {
        if ($return !== null || !is_array($atts)) {
            return $return;
        }
        $recipients = self::recipients($atts['to'] ?? '');
        $marketing = self::is_marketing($atts['headers'] ?? '');
        $refused = [];
        foreach ($recipients as $recipient) {
            $reason = self::reason($recipient['email'], $marketing);
            if ($reason === '') {
                return $return;
            }
            $refused[$recipient['email']] = $reason;
        }
        foreach ($refused as $email => $reason) {
            self::log($email, $reason, (string) ($atts['subject'] ?? ''));
        }
        return $refused ? false : $return;
    }

    private static function log(string $email, string $reason, string $subject): void
    {
        $log = get_option(self::OPT_LOG, []);
        $log = is_array($log) ? $log : [];
        $parts = explode('@', $email, 2);
        array_unshift($log, [
            'time'    => time(),
            'email'   => substr($parts[0], 0, 2) . '…@' . ($parts[1] ?? ''),
            'reason'  => $reason,
            'subject' => substr($subject, 0, 120),
        ]);
        update_option(self::OPT_LOG, array_slice($log, 0, 200), false);
    }

    /** Permanent refusal (5xx) of a recipient by the SMTP server. */
    public function on_mail_failed($error): void
    {
        if (!is_wp_error($error)) {
            return;
        }
        $message = $error->get_error_message();
        if (stripos($message, 'recipients failed') === false) {
            return;
        }
        $data = $error->get_error_data();
        $sent_to = array_column(self::recipients($data['to'] ?? ''), 'email');
        if (preg_match_all('/([A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,})>?\s*:\s*(?:SMTP code:\s*)?(5\d\d)\b/i', $message, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $email = strtolower($match[1]);
                if (in_array($email, $sent_to, true)) {
                    self::save($email, 'invalid', 'SMTP ' . $match[2]);
                }
            }
        }
    }

    public function register_routes(): void
    {
        register_rest_route('cobra-ai/v1', '/email-events', [
            'methods'             => 'POST',
            'callback'            => [$this, 'handle_events'],
            'permission_callback' => function ($request) {
                $token = (string) ($this->settings['exclusions']['webhook_token'] ?? '');
                return $token !== '' && hash_equals($token, (string) $request->get_param('token'));
            },
        ]);
    }

    /** Webhook of the sending service (Brevo format: {"event": "...", "email": "..."}). */
    public function handle_events($request)
    {
        $body = $request->get_json_params();
        if (!is_array($body)) {
            return new \WP_REST_Response(['received' => 0], 400);
        }
        $events = isset($body['event']) ? [$body] : $body;
        $count = 0;
        foreach (array_slice($events, 0, 500) as $event) {
            $email = isset($event['email']) ? sanitize_email((string) $event['email']) : '';
            $name = isset($event['event']) ? sanitize_key(str_replace(' ', '_', (string) $event['event'])) : '';
            if ($name !== '' && is_email($email)) {
                self::apply_event($name, $email);
                $count++;
            }
        }
        return new \WP_REST_Response(['received' => $count], 200);
    }

    public static function apply_event(string $event, string $email): void
    {
        $row = self::get($email);
        $state = $row ? $row->state : '';
        $soft = $row ? (int) $row->soft_bounces : 0;

        if (in_array($event, ['hard_bounce', 'invalid_email', 'invalid', 'blocked'], true)) {
            $event = 'hard_bounce';
            self::save($email, 'invalid', 'bounce');
        } elseif ($event === 'soft_bounce') {
            if ($state === '') {
                $soft++;
                self::save($email, $soft >= self::SOFT_LIMIT ? 'invalid' : '', $soft >= self::SOFT_LIMIT ? 'repeated temporary bounces' : 'temporary bounce', $soft);
            }
        } elseif ($event === 'delivered') {
            if ($state === '' && $soft > 0) {
                self::clear($email);
            }
        } elseif ($event === 'spam' || $event === 'complaint') {
            $event = 'spam';
            if ($state !== 'invalid') {
                self::save($email, 'complaint', 'spam complaint');
            }
        } else {
            return;
        }

        self::count($event);
        do_action('cobra_ai_email_event', $event, $email);
    }

    private static function count(string $event): void
    {
        $stats = get_option(self::OPT_STATS, []);
        $stats = is_array($stats) ? $stats : [];
        $day = gmdate('Y-m-d');
        $stats[$day][$event] = ($stats[$day][$event] ?? 0) + 1;
        krsort($stats);
        update_option(self::OPT_STATS, array_slice($stats, 0, 90, true), false);
    }

    /** Totals of the events received since a date (Y-m-d). */
    public static function totals(string $since): array
    {
        $totals = [];
        foreach ((array) get_option(self::OPT_STATS, []) as $day => $events) {
            if ($day >= $since) {
                foreach ($events as $event => $number) {
                    $totals[$event] = ($totals[$event] ?? 0) + $number;
                }
            }
        }
        return $totals;
    }

    public function on_user_register($user_id): void
    {
        $user = get_userdata((int) $user_id);
        if (!$user || !is_email($user->user_email)) {
            return;
        }
        $row = self::get($user->user_email);
        if ($row && $row->state === 'suppressed') {
            self::clear($user->user_email);
        }
        if (!empty($this->settings['exclusions']['check_mx']) && !self::has_mail_server($user->user_email)) {
            self::save($user->user_email, 'invalid', 'domain without mail server');
        }
    }

    /** False only when the domain certainly has no mail server (a DNS failure counts as true). */
    public static function has_mail_server(string $email): bool
    {
        $domain = (string) substr((string) strrchr($email, '@'), 1);
        $known = apply_filters('cobra_ai_email_domain_check', null, $domain);
        if ($known !== null) {
            return (bool) $known;
        }
        if ($domain === '' || !function_exists('dns_get_record')) {
            return true;
        }
        $mx = @dns_get_record($domain . '.', DNS_MX);
        if ($mx === false || $mx) {
            return true;
        }
        $address = @dns_get_record($domain . '.', DNS_A);

        return $address === false || !empty($address);
    }

    public function reactivate(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to perform this action', 'cobra-ai'), 403);
        }
        $hash = isset($_GET['hash']) ? sanitize_key($_GET['hash']) : '';
        check_admin_referer('cobra_email_reactivate_' . $hash);
        global $wpdb;
        $email = $wpdb->get_var($wpdb->prepare('SELECT email FROM ' . self::table() . ' WHERE email_hash = %s', $hash));
        if ($email) {
            self::clear($email);
        }
        wp_safe_redirect(wp_get_referer() ?: admin_url());
        exit;
    }

    public function user_column($columns)
    {
        $columns['cobra_delivery'] = __('Delivery', 'cobra-ai');
        return $columns;
    }

    public function user_column_value($value, $column, $user_id)
    {
        if ($column !== 'cobra_delivery') {
            return $value;
        }
        $user = get_userdata((int) $user_id);
        if (!$user) {
            return $value;
        }
        $reason = self::reason($user->user_email, true);
        if ($reason === '') {
            return '—';
        }
        if (strpos($reason, 'invalid address') === 0) {
            $label = __('Unreachable address', 'cobra-ai');
        } elseif ($reason === 'spam complaint') {
            $label = __('Spam complaint', 'cobra-ai');
        } else {
            $label = __('No e-mail (blocked)', 'cobra-ai');
        }
        return '<span style="color:#b32d2e" title="' . esc_attr($reason) . '">' . esc_html($label) . '</span>';
    }
}
