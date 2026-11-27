<?php

namespace CobraAI\Features\Recaptcha\Includes;

defined('ABSPATH') || exit;

/**
 * Handles reCAPTCHA response verification
 */
class RecaptchaVerifier {
    
    /**
     * Parent feature instance
     */
    private $feature;

    /**
     * Verification endpoint
     */
    private const VERIFY_URL = 'https://www.google.com/recaptcha/api/siteverify';

    /** Same form, different action names */
    private const ACTION_ALIASES = [
        'cobra_login' => 'login',
        'lostpassword' => 'forgot_password',
        'cobra_contact_form_submit' => 'contact',
        'contact_form' => 'contact',
        'comments' => 'comment'
    ];

    /** Errors that come from the site configuration, not from the visitor */
    private const CONFIGURATION_ERRORS = ['missing-input-secret', 'invalid-input-secret', 'bad-request'];

    /** Google refuses tokens after 2 minutes; the margin covers server clock differences */
    private const MAX_TOKEN_AGE = 150;
    
    /**
     * Outcome of the tokens already checked in this request: true, or the refusal message.
     * A token is single-use, so checking it a second time would always fail.
     */
    private static array $checked = [];

    /**
     * Constructor
     */
    public function __construct($feature) {
        $this->feature = $feature;
    }

    /**
     * Verify reCAPTCHA response
     *
     * @param string $response The reCAPTCHA response token
     * @param string $action The action name for v3
     * @return bool Whether verification was successful
     * @throws \Exception If verification fails
     */
    public function verify_response(string $response, string $action = ''): bool {
        $key = $response === '' ? '' : md5($response . '|' . $action);

        if ($key !== '' && isset(self::$checked[$key])) {
            if (self::$checked[$key] !== true) {
                throw new \Exception(self::$checked[$key]);
            }
            return true;
        }

        try {
            // Get settings
            $settings = $this->feature->get_settings();
         
            // Check if we have required keys
            if (empty($settings['secret_key'])) {
                throw new \Exception($this->get_error_message('missing_input_secret'));
            }

            if (empty($response)) {
                throw new \Exception($this->get_error_message('missing_input_response'));
            }

            // Prepare verification data
            $verify_data = [
                'secret' => $settings['secret_key'],
                'response' => $response,
                'remoteip' => ClientIp::get()
            ];

            // Make API request
            $name = self::ACTION_ALIASES[$action] ?? $action;
            $v3 = $settings['version'] === 'v3';

            try {
                $result = $this->make_verification_request($verify_data);
            } catch (\Exception $e) {
                $this->let_through_or_refuse($name, $e->getMessage());
                $result = null;
            }

            if ($result !== null && empty($result['success'])) {
                $codes = (array) ($result['error-codes'] ?? []);

                if (array_intersect($codes, self::CONFIGURATION_ERRORS)) {
                    // A wrong key must not lock everybody out of the login forms
                    $this->let_through_or_refuse($name, implode(', ', $codes));
                } else {
                    $this->record($name, null, 'refused: ' . implode(', ', $codes));
                    throw new \Exception($v3 ? $this->get_error_message('security_check_failed') : $this->get_error_from_codes($codes));
                }
            } elseif ($result !== null && $v3) {
                // For v3: action, domain, age and score
                $score = isset($result['score']) ? (float) $result['score'] : null;
                $reason = '';

                if (($result['action'] ?? '') !== $action) {
                    $reason = 'action';
                } elseif (!in_array(strtolower((string) ($result['hostname'] ?? '')), $this->allowed_hostnames($settings), true)) {
                    $reason = 'hostname';
                } elseif (empty($result['challenge_ts']) || time() - (int) strtotime((string) $result['challenge_ts']) > self::MAX_TOKEN_AGE) {
                    $reason = 'expired';
                } elseif ($score === null || $score < $this->minimum_score($settings, $name)) {
                    $reason = 'score';
                }

                // Scores are recorded (never the token) so the minimums can be adjusted
                $this->record($name, $score, $reason === '' ? 'accepted' : 'refused: ' . $reason);

                if ($reason !== '') {
                    throw new \Exception($this->get_error_message('security_check_failed'));
                }
            }

            if ($key !== '') {
                self::$checked[$key] = true;
            }
            return true;

        } catch (\Exception $e) {
            if ($key !== '') {
                self::$checked[$key] = $e->getMessage();
            }

            // Log error
            $this->log_error('Verification failed: ' . $e->getMessage(), [
                'action' => $action,
                'ip' => ClientIp::get()
            ]);

            // For monitoring (number of refused checks)
            do_action('cobra_recaptcha_refused', $action);

            throw $e;
        }
    }

    /**
     * Google cannot answer: the login and password reset forms stay usable (login attempts
     * are limited elsewhere and a reset link is already secret), the others are refused.
     *
     * @throws \Exception when the action is not allowed through
     */
    private function let_through_or_refuse(string $action, string $cause): void
    {
        $open = (array) apply_filters('cobra_recaptcha_fail_open_actions', ['login', 'reset_password']);
        $allowed = in_array($action, $open, true);

        if (method_exists($this->feature, 'log')) {
            $this->feature->log('warning', 'reCAPTCHA unavailable', [
                'action' => $action,
                'allowed' => $allowed,
                'cause' => $cause
            ]);
        }

        if (!$allowed) {
            throw new \Exception($this->get_error_message('unavailable'));
        }
    }

    private function allowed_hostnames(array $settings): array
    {
        $hosts = array_filter((array) ($settings['allowed_hostnames'] ?? []));

        if (!$hosts) {
            foreach ([home_url(), site_url()] as $url) {
                $host = (string) wp_parse_url($url, PHP_URL_HOST);
                $bare = preg_replace('/^www\./', '', $host);
                array_push($hosts, $host, $bare, 'www.' . $bare);
            }
        }

        return array_map('strtolower', (array) apply_filters('cobra_recaptcha_allowed_hostnames', array_values(array_unique($hosts))));
    }

    private function minimum_score(array $settings, string $action): float
    {
        return (float) ($settings['action_thresholds'][$action] ?? $settings['score_threshold'] ?? 0.5);
    }

    private function record(string $action, ?float $score, string $outcome): void
    {
        if (method_exists($this->feature, 'log')) {
            $this->feature->log('info', 'reCAPTCHA check', [
                'action' => $action,
                'score' => $score,
                'outcome' => $outcome
            ]);
        }
    }

    /**
     * Make verification request to Google
     *
     * @param array $data Request data
     * @return array Response data
     * @throws \Exception If request fails
     */
    private function make_verification_request(array $data): array {
        // Build query
        $query = http_build_query($data);
       
        // Make request
        $response = wp_remote_post(self::VERIFY_URL, [
            'body' => $query,
            'timeout' => 10,
            'sslverify' => true
        ]);

        // Check for errors
        if (is_wp_error($response)) {
            throw new \Exception($response->get_error_message());
        }

        if ((int) wp_remote_retrieve_response_code($response) >= 500) {
            throw new \Exception('Verification server error');
        }

        // Get response body
        $body = wp_remote_retrieve_body($response);

        // Decode JSON response
        $result = json_decode($body, true);

        if (json_last_error() !== JSON_ERROR_NONE || !is_array($result)) {
            throw new \Exception('Invalid response from verification server');
        }

        return $result;
    }

    /**
     * Log verification attempt
     */
    private function log_verification_attempt(array $result, string $action): void {
        global $wpdb;

        try {
            $logs_table = $this->feature->get_logs_table();
            
            if (empty($logs_table)) {
                return;
            }

            $wpdb->insert(
                $logs_table,
                [
                    'form_type' => $action,
                    'ip_address' => ClientIp::get(),
                    'verification_status' => !empty($result['success']),
                    'error_code' => isset($result['error-codes']) ? implode(',', $result['error-codes']) : null,
                    'created_at' => current_time('mysql')
                ],
                ['%s', '%s', '%d', '%s', '%s']
            );

        } catch (\Exception $e) {
            $this->log_error('Failed to log verification attempt: ' . $e->getMessage());
        }
    }

    /**
     * Get error message from error codes
     */
    private function get_error_from_codes(array $codes): string {
        if (empty($codes)) {
            return $this->get_error_message('unknown_error');
        }

        $messages = [];
        foreach ($codes as $code) {
            $messages[] = $this->get_error_message($code);
        }

        return implode(' ', $messages);
    }

    /**
     * Get error message
     */
    private function get_error_message(string $code): string {
        $settings = $this->feature->get_settings();
        $messages = $settings['error_messages'] ?? [];

        if ($code === 'missing_input_response' && ($settings['version'] ?? '') === 'v3') {
            return $this->feature->missing_response_message();
        }

        return $messages[$code] ?? $this->get_default_error_message($code);
    }

    /**
     * Get default error message
     */
    private function get_default_error_message(string $code): string {
        $defaults = [
            'missing_input_secret' => __('The secret key is missing.', 'cobra-ai'),
            'invalid_input_secret' => __('The secret key is invalid or malformed.', 'cobra-ai'),
            'missing_input_response' => __('Please complete the reCAPTCHA.', 'cobra-ai'),
            'invalid_input_response' => __('The reCAPTCHA response is invalid or expired.', 'cobra-ai'),
            'bad_request' => __('The request is invalid or malformed.', 'cobra-ai'),
            'timeout_or_duplicate' => __('The response is no longer valid: either is too old or has been used previously.', 'cobra-ai'),
            'invalid_action' => __('The action name does not match.', 'cobra-ai'),
            'low_score' => __('The verification score is too low.', 'cobra-ai'),
            'unknown_error' => __('An unknown error occurred.', 'cobra-ai'),
            'security_check_failed' => __('Security check failed. Please try again or contact us.', 'cobra-ai'),
            'unavailable' => __('Security check unavailable. Please try again in a moment.', 'cobra-ai')
        ];

        return $defaults[$code] ?? $defaults['unknown_error'];
    }

    /**
     * Log error
     */
    private function log_error(string $message, array $context = []): void {
        if (method_exists($this->feature, 'log_error')) {
            $this->feature->log_error($message, $context);
        }
    }

    /**
     * Clean old logs
     */
    public function cleanup_logs(int $days = 30): bool {
        try {
            $logs_table = $this->feature->get_logs_table();
            
            if (empty($logs_table)) {
                return false;
            }

            global $wpdb;
            
            return $wpdb->query(
                $wpdb->prepare(
                    "DELETE FROM {$logs_table} WHERE created_at < DATE_SUB(NOW(), INTERVAL %d DAY)",
                    $days
                )
            ) !== false;

        } catch (\Exception $e) {
            $this->log_error('Failed to cleanup logs: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Test API keys
     */
    public function test_keys(string $site_key, string $secret_key): array {
        try {
            // Basic format validation
            if (!preg_match('/^[a-zA-Z0-9_-]+$/', $site_key)) {
                throw new \Exception('Invalid site key format');
            }

            if (!preg_match('/^[a-zA-Z0-9_-]+$/', $secret_key)) {
                throw new \Exception('Invalid secret key format');
            }

            // Make a test verification request
            $result = $this->make_verification_request([
                'secret' => $secret_key,
                'response' => 'test',
                'remoteip' => ClientIp::get()
            ]);

            // Expected to fail but should get valid error codes
            if (empty($result['error-codes']) || !is_array($result['error-codes'])) {
                throw new \Exception('Invalid response from verification server');
            }

            return [
                'success' => true,
                'message' => 'API keys appear to be valid'
            ];

        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
}