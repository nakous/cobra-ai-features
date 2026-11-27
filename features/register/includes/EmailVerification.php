<?php

namespace CobraAI\Features\Register;

/**
 * State of the e-mail confirmation, shared with the rest of the site through filters:
 *
 *   apply_filters('cobra_register_user_is_unverified', false, $user_id)
 *   apply_filters('cobra_register_verification_notice', '', $user_id, ['return_url' => …, 'title' => …])
 *
 * Only accounts explicitly marked as not verified (web form) are concerned: accounts without
 * the mark (older accounts, apps, imports) and administrators are never reported as unverified.
 */
class EmailVerification
{
    const META_VERIFIED = '_email_verified';
    const META_RETURN   = '_cobra_verification_return';
    const META_SENDS    = '_cobra_verification_sends';
    const MIN_DELAY     = 120; // seconds between two e-mails
    const DAILY_LIMIT   = 5;

    private $registration;

    public function __construct(UserRegistrationHandler $registration)
    {
        $this->registration = $registration;
    }

    public function hooks(): void
    {
        add_filter('cobra_register_user_is_unverified', [$this, 'filter_is_unverified'], 10, 2);
        add_filter('cobra_register_verification_notice', [$this, 'filter_notice'], 10, 3);
        // Following a password reset link proves that the address belongs to the user.
        add_action('after_password_reset', [$this, 'verify_after_password_reset']);
    }

    public static function is_unverified(int $user_id): bool
    {
        return $user_id > 0
            && metadata_exists('user', $user_id, self::META_VERIFIED)
            && !get_user_meta($user_id, self::META_VERIFIED, true)
            && !user_can($user_id, 'manage_options');
    }

    public function filter_is_unverified($unverified, $user_id): bool
    {
        return (bool) $unverified || self::is_unverified((int) $user_id);
    }

    public function verify_after_password_reset($user): void
    {
        if ($user instanceof \WP_User && self::is_unverified($user->ID)) {
            $this->registration->mark_verified($user->ID);
        }
    }

    /** « Confirm my address » button shown when a confirmation link is opened. */
    public static function confirmation_form(int $user_id, string $token, string $path): string
    {
        $user = get_user_by('id', $user_id);
        $address = $user ? self::mask_email($user->user_email) : '';
        $action = add_query_arg(
            ['action' => 'verify_email', 'token' => rawurlencode($token), 'user_id' => $user_id],
            home_url('/')
        );

        ob_start();
        include $path . 'views/forms/confirm-email.php';
        return (string) ob_get_clean();
    }

    /** « j•••@example.com » */
    public static function mask_email(string $email): string
    {
        $at = strrpos($email, '@');
        return $at ? substr($email, 0, 1) . '•••' . substr($email, $at) : '';
    }

    /** Page the user comes back to once the address is confirmed (same site only). */
    public static function set_return_url(int $user_id, string $url): void
    {
        $url = wp_validate_redirect($url, '');
        if ($url !== '') {
            update_user_meta($user_id, self::META_RETURN, $url);
        }
    }

    /** @return string Why a new e-mail cannot be sent now, or an empty string. */
    public static function send_refusal(int $user_id): string
    {
        $sends = self::recent_sends($user_id);
        if (count($sends) >= self::DAILY_LIMIT) {
            return __('You have reached today\'s limit. Please try again tomorrow.', 'cobra-ai');
        }
        $wait = $sends ? self::MIN_DELAY - (time() - max($sends)) : 0;

        return $wait > 0
            /* translators: %d: seconds to wait */
            ? sprintf(__('Please wait %d seconds before sending a new email.', 'cobra-ai'), $wait)
            : '';
    }

    public static function record_send(int $user_id): void
    {
        $sends   = self::recent_sends($user_id);
        $sends[] = time();
        update_user_meta($user_id, self::META_SENDS, $sends);
    }

    private static function recent_sends(int $user_id): array
    {
        return array_values(array_filter(
            array_map('intval', (array) get_user_meta($user_id, self::META_SENDS, true)),
            function ($time) {
                return $time > time() - DAY_IN_SECONDS;
            }
        ));
    }

    private static function masked_email(string $email): string
    {
        $at = strrpos($email, '@');

        return $at ? substr($email, 0, 1) . '•••' . substr($email, $at) : $email;
    }

    /**
     * Notice with the « send the confirmation e-mail » button, or the given HTML for other users.
     */
    public function filter_notice($html, $user_id, $args = []): string
    {
        $user_id = (int) $user_id;
        if (!self::is_unverified($user_id) || get_current_user_id() !== $user_id) {
            return (string) $html;
        }

        $args = wp_parse_args($args, [
            'title'      => __('Confirm your email address', 'cobra-ai'),
            'return_url' => '',
        ]);
        if ($args['return_url'] !== '') {
            self::set_return_url($user_id, $args['return_url']);
        }
        $user = get_userdata($user_id);
        $help = (string) apply_filters('cobra_register_verification_help_url', '');
        $id   = wp_unique_id('cobra-verify-');

        ob_start();
        ?>
        <div class="cobra-verify" id="<?php echo esc_attr($id); ?>" data-cobra-verify>
            <p class="cobra-verify__title"><strong><?php echo esc_html($args['title']); ?></strong></p>
            <p><?php echo esc_html(sprintf(/* translators: %s: masked e-mail address */ __('A confirmation link can be sent to %s.', 'cobra-ai'), self::masked_email($user->user_email))); ?></p>
            <button type="button" class="cobra-verify__send"><?php esc_html_e('Send the confirmation email', 'cobra-ai'); ?></button>
            <p class="cobra-verify__status" role="status" aria-live="polite"></p>
            <p class="cobra-verify__help">
                <?php esc_html_e('Also check your spam folder. The link is valid for 24 hours.', 'cobra-ai'); ?>
                <?php if ($help !== '') : ?>
                    <?php esc_html_e('Wrong address?', 'cobra-ai'); ?> <a href="<?php echo esc_url($help); ?>"><?php esc_html_e('Contact us', 'cobra-ai'); ?></a>
                <?php endif; ?>
            </p>
        </div>
        <style>.cobra-verify{border:1px solid currentColor;border-radius:12px;padding:16px;margin:0 0 16px;text-align:center}.cobra-verify p{margin:0 0 10px}.cobra-verify__send{min-height:44px;padding:10px 18px;border:0;border-radius:8px;cursor:pointer;font:inherit;font-weight:600;color:#fff;background:var(--cobra-verify-color,#2271b1)}.cobra-verify__send:disabled{opacity:.6;cursor:default}.cobra-verify__status:empty{display:none}.cobra-verify__help{font-size:.875em;opacity:.85}.cobra-verify a{color:inherit;text-decoration:underline}</style>
        <script>
        (function () {
            var box = document.getElementById(<?php echo wp_json_encode($id); ?>);
            if (!box) return;
            var button = box.querySelector('.cobra-verify__send'), status = box.querySelector('.cobra-verify__status');
            button.addEventListener('click', function () {
                button.disabled = true;
                var data = new URLSearchParams(<?php echo wp_json_encode([
                    'action'     => 'cobra_resend_verification',
                    'user_id'    => $user_id,
                    'nonce'      => wp_create_nonce('cobra-ai-register'),
                    'return_url' => (string) $args['return_url'],
                ]); ?>);
                fetch(<?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>, {method: 'POST', credentials: 'same-origin', body: data})
                    .then(function (r) { return r.json(); })
                    .then(function (r) {
                        status.textContent = (r.data && r.data.message) || '';
                        setTimeout(function () { button.disabled = false; }, r.success ? <?php echo self::MIN_DELAY * 1000; ?> : 3000);
                    })
                    .catch(function () {
                        status.textContent = <?php echo wp_json_encode(__('Failed to send verification email.', 'cobra-ai')); ?>;
                        button.disabled = false;
                    });
            });
        })();
        </script>
        <?php

        return (string) ob_get_clean();
    }
}
