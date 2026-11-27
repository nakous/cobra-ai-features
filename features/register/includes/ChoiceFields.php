<?php

namespace CobraAI\Features\Register;

/**
 * Extra choice lists asked at registration and editable in the account.
 *
 * The site declares them with the filter `cobra_register_choice_fields`:
 *   [ user_meta_key => ['label' => '…', 'placeholder' => '…', 'options' => [value => label]] ]
 * They are optional; only declared values are saved.
 */
class ChoiceFields
{
    const INPUT = 'cobra_choice';

    public static function fields(): array
    {
        $fields = apply_filters('cobra_register_choice_fields', []);

        return is_array($fields) ? array_filter($fields, function ($field) {
            return !empty($field['label']) && !empty($field['options']);
        }) : [];
    }

    public static function render(int $user_id = 0): void
    {
        foreach (self::fields() as $key => $field) {
            $posted = isset($_POST[self::INPUT][$key]) ? sanitize_key(wp_unslash($_POST[self::INPUT][$key])) : '';
            $current = $user_id ? (string) get_user_meta($user_id, $key, true) : $posted;
            $id = 'cobra-choice-' . sanitize_html_class($key);
            echo '<div class="cobra-form-row"><label for="' . esc_attr($id) . '">' . esc_html($field['label']) . '</label>';
            echo '<select id="' . esc_attr($id) . '" name="' . esc_attr(self::INPUT . '[' . $key . ']') . '">';
            echo '<option value="">' . esc_html($field['placeholder'] ?? '') . '</option>';
            foreach ($field['options'] as $value => $label) {
                echo '<option value="' . esc_attr($value) . '"' . selected($current, (string) $value, false) . '>' . esc_html($label) . '</option>';
            }
            echo '</select></div>';
        }
    }

    /** Saves the posted choices; an empty choice removes the stored value. */
    public static function save($user_id): void
    {
        $user_id = (int) $user_id;
        if (!isset($_POST[self::INPUT]) || !is_array($_POST[self::INPUT])) {
            return;
        }
        $posted = wp_unslash($_POST[self::INPUT]);
        foreach (self::fields() as $key => $field) {
            if (!isset($posted[$key])) {
                continue;
            }
            $value = sanitize_key($posted[$key]);
            if ($value === '') {
                delete_user_meta($user_id, $key);
            } elseif (isset($field['options'][$value])) {
                update_user_meta($user_id, $key, $value);
                do_action('cobra_register_choice_saved', $user_id, $key, $value);
            }
        }
    }
}
