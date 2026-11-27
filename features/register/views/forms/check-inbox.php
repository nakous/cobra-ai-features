<?php
/**
 * Screen shown on the registration page once the account is created: the address has to be confirmed.
 *
 * @var string $address   Masked email address.
 * @var string $key       Key of this registration, used to send the email again.
 * @var string $status    '' | 'sent' | 'wait'.
 * @var string $message   Why the email cannot be sent now.
 * @var string $login_url Sign-in page.
 */
defined('ABSPATH') || exit;
?>
<div class="cobra-check-inbox">
    <span class="cobra-check-inbox__icon" aria-hidden="true"><?php echo cobra_ai_icon('mail'); ?></span>
    <h2><?php esc_html_e('Check your inbox', 'cobra-ai'); ?></h2>
    <p><?php esc_html_e('Your account has been created. We sent a confirmation email to:', 'cobra-ai'); ?></p>
    <p class="cobra-check-inbox__address"><?php echo esc_html($address); ?></p>
    <p><?php esc_html_e('Open it and confirm your address to finish your registration.', 'cobra-ai'); ?></p>
    <p class="cobra-check-inbox__hint"><?php esc_html_e('Nothing received? Check your spam folder.', 'cobra-ai'); ?></p>

    <?php if ($status === 'sent'): ?>
        <p class="availability-feedback success" role="status"><?php esc_html_e('The email has been sent again.', 'cobra-ai'); ?></p>
    <?php elseif ($status === 'wait'): ?>
        <p class="cobra-form-error" role="status"><?php echo esc_html($message); ?></p>
    <?php endif; ?>

    <form method="post">
        <?php wp_nonce_field('cobra_resend_confirmation', '_resend_nonce'); ?>
        <input type="hidden" name="cobra_resend_confirmation" value="<?php echo esc_attr($key); ?>">
        <button type="submit" class="cobra-button button-secondary"><?php esc_html_e('Send the email again', 'cobra-ai'); ?></button>
    </form>
    <?php if ($login_url !== ''): ?>
        <a class="cobra-button" href="<?php echo esc_url($login_url); ?>"><?php esc_html_e('Sign in', 'cobra-ai'); ?></a>
    <?php endif; ?>
</div>
