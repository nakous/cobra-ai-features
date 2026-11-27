<?php

namespace CobraAI\Features\Register;

/**
 * "My notifications" tab of the account page: one switch per category of optional e-mails.
 *
 * The site declares the categories with the filter `cobra_ai_notification_categories`
 * ([ key => ['label' => '…', 'help' => '…'] ]); no category, no tab. Choices are stored in the user
 * meta `cobra_email_prefs` ([ key => 0|1 ], a missing key meaning "wanted").
 * Action after a change: cobra_ai_notification_preference_changed ($user_id, $key, $wanted).
 */
class Notifications
{
    const META = 'cobra_email_prefs';
    const ACTION = 'cobra_save_notifications';

    public function hooks(): void
    {
        add_action('cobra_register_profile_tab', [$this, 'tab']);
        add_action('cobra_register_profile_tab_content', [$this, 'content']);
        add_action('template_redirect', [$this, 'save']);
    }

    public static function categories(): array
    {
        $categories = apply_filters('cobra_ai_notification_categories', []);

        return is_array($categories) ? $categories : [];
    }

    private static function wants(int $user_id, string $key): bool
    {
        $prefs = get_user_meta($user_id, self::META, true);
        $wanted = !is_array($prefs) || !isset($prefs[$key]) || !empty($prefs[$key]);

        return (bool) apply_filters('cobra_ai_notification_wanted', $wanted, $user_id, $key);
    }

    public function tab(): void
    {
        if (!self::categories()) {
            return;
        }
        echo '<li><a href="#notifications" data-tab="notifications">' . esc_html__('My notifications', 'cobra-ai') . '</a></li>';
    }

    public function content(): void
    {
        $categories = self::categories();
        if (!$categories) {
            return;
        }
        $user_id = get_current_user_id();
        echo '<div class="cobra-tab-content" id="notifications-content">';
        if (isset($_GET['notifications']) && $_GET['notifications'] === 'saved') {
            echo '<p role="status"><strong>' . esc_html__('Your choices are saved.', 'cobra-ai') . '</strong></p>';
        }
        echo '<form method="post" class="cobra-form" id="notifications-form">';
        wp_nonce_field(self::ACTION, '_notifications_nonce');
        echo '<input type="hidden" name="' . esc_attr(self::ACTION) . '" value="1">';
        foreach ($categories as $key => $category) {
            echo '<div class="cobra-form-row"><label style="display:flex;gap:12px;align-items:flex-start;cursor:pointer">'
                . '<input type="checkbox" style="width:22px;height:22px;flex:0 0 22px" name="cobra_notifications[' . esc_attr($key) . ']" value="1"' . checked(self::wants($user_id, (string) $key), true, false) . '>'
                . '<span><strong>' . esc_html($category['label']) . '</strong><br>' . esc_html($category['help'] ?? '') . '</span></label></div>';
        }
        echo '<p>' . esc_html__('E-mails about your account and your purchases are always sent.', 'cobra-ai') . '</p>';
        echo '<div class="cobra-form-row"><button type="submit" class="cobra-button">' . esc_html__('Save', 'cobra-ai') . '</button></div></form></div>';
    }

    public function save(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || empty($_POST[self::ACTION]) || !is_user_logged_in()) {
            return;
        }
        $nonce = isset($_POST['_notifications_nonce']) ? sanitize_text_field(wp_unslash($_POST['_notifications_nonce'])) : '';
        if (!wp_verify_nonce($nonce, self::ACTION)) {
            return;
        }
        $user_id = get_current_user_id();
        $posted = isset($_POST['cobra_notifications']) ? (array) wp_unslash($_POST['cobra_notifications']) : [];
        $prefs = get_user_meta($user_id, self::META, true);
        $prefs = is_array($prefs) ? $prefs : [];
        $changed = [];
        foreach (array_keys(self::categories()) as $key) {
            $wanted = !empty($posted[$key]);
            if (self::wants($user_id, (string) $key) !== $wanted) {
                $changed[$key] = $wanted;
            }
            $prefs[$key] = $wanted ? 1 : 0;
        }
        update_user_meta($user_id, self::META, $prefs);
        foreach ($changed as $key => $wanted) {
            do_action('cobra_ai_notification_preference_changed', $user_id, (string) $key, $wanted);
        }

        // Back to the page which holds the form (wp_get_referer() is empty when it is the current page)
        $back = get_queried_object_id() ? get_permalink(get_queried_object_id()) : (wp_get_raw_referer() ?: home_url('/'));
        wp_safe_redirect(add_query_arg('notifications', 'saved', $back) . '#notifications');
        exit;
    }
}
