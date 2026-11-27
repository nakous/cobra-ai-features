<?php

namespace CobraAI\Features\Register;

/**
 * Extra choice lists asked at registration and editable in the account.
 *
 * The site declares them with the filter `cobra_register_choice_fields`:
 *   [ user_meta_key => ['label' => '…', 'placeholder' => '…', 'options' => [value => label]] ]
 * With 'display' => 'cards' (and optionally 'icons' => [value => image URL]) the options are shown as
 * cards to tick, one at most.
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
            if (($field['display'] ?? '') === 'cards') {
                self::render_cards($key, $field, $current);
                continue;
            }
            echo '<div class="cobra-form-row"><label for="' . esc_attr($id) . '">' . esc_html($field['label']) . '</label>';
            echo '<select id="' . esc_attr($id) . '" name="' . esc_attr(self::INPUT . '[' . $key . ']') . '">';
            echo '<option value="">' . esc_html($field['placeholder'] ?? '') . '</option>';
            foreach ($field['options'] as $value => $label) {
                echo '<option value="' . esc_attr($value) . '"' . selected($current, (string) $value, false) . '>' . esc_html($label) . '</option>';
            }
            echo '</select></div>';
        }
    }

    private static function render_cards(string $key, array $field, string $current): void
    {
        $name = self::INPUT . '[' . $key . ']';
        echo '<fieldset class="cobra-form-row cobra-choice-cards"><legend>' . esc_html($field['label']) . '</legend>';
        // Sent when no card is ticked: removes the stored choice.
        echo '<input type="hidden" name="' . esc_attr($name) . '" value="">';
        echo '<div class="cobra-choice-cards__list">';
        foreach ($field['options'] as $value => $label) {
            echo '<label class="cobra-choice-card"><input type="radio" name="' . esc_attr($name) . '" value="' . esc_attr($value) . '"'
                . checked($current, (string) $value, false) . '><span class="cobra-choice-card__box">';
            if (!empty($field['icons'][$value])) {
                echo '<img src="' . esc_url($field['icons'][$value]) . '" alt="" width="56" height="56" loading="lazy">';
            }
            echo '<span>' . esc_html($label) . '</span></span></label>';
        }
        echo '</div></fieldset>';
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
