<?php
/**
 * Confirmation of the email address: one button, so that merely opening the link changes nothing.
 *
 * @var string $action  URL receiving the POST request.
 * @var string $address Masked email address of the account.
 */
defined('ABSPATH') || exit;
?>
<div class="cobra-confirm-email">
    <h2><?php esc_html_e('Confirm your email address', 'cobra-ai'); ?></h2>
    <p><?php esc_html_e('Click the button below to confirm the address of your account.', 'cobra-ai'); ?></p>
    <?php if ($address !== ''): ?>
        <p class="cobra-confirm-email__address"><?php echo esc_html($address); ?></p>
    <?php endif; ?>
    <form method="post" action="<?php echo esc_url($action); ?>">
        <input type="hidden" name="cobra_confirm_email" value="1">
        <button type="submit" class="cobra-button cobra-confirm-email__button">
            <?php esc_html_e('Confirm my address', 'cobra-ai'); ?>
        </button>
    </form>
</div>
