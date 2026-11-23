<?php

namespace QR2DZBP;

defined('ABSPATH') || exit;

function register_settings(): void {
    register_setting(SLUG, OPTION, [
        'type' => 'array',
        'sanitize_callback' => __NAMESPACE__ . '\\sanitize_settings',
        'show_in_rest' => false,
    ]);
}

function sanitize_settings($input): array {
    try {
        if (!is_array($input)) {
            throw new \InvalidArgumentException('Nieprawidłowy format ustawień.');
        }
        return array_intersect_key(validated_settings($input), defaults());
    } catch (\InvalidArgumentException $error) {
        add_settings_error(OPTION, 'qr2dzbp_invalid', $error->getMessage());
        $previous = get_option(OPTION, []);
        return is_array($previous) ? $previous : [];
    }
}

function add_settings_page(): void {
    add_options_page('Generator QR do przelewu', 'Generator QR do przelewu', 'manage_options', SLUG, __NAMESPACE__ . '\\render_settings_page');
}

function enqueue_settings_assets(string $hook): void {
    if ($hook !== 'settings_page_' . SLUG) {
        return;
    }
    wp_enqueue_style('wp-color-picker');
    wp_enqueue_script(SLUG . '-admin', plugins_url('assets/admin.js', PLUGIN_FILE), ['wp-color-picker'], VERSION, true);
}

function render_settings_page(): void {
    if (!current_user_can('manage_options')) {
        return;
    }
    $stored = get_option(OPTION, []);
    $values = (is_array($stored) ? array_filter($stored, 'is_string') : []) + defaults();
    $fields = [
        'name' => ['Nazwa odbiorcy', 20, 'Pole wymagane. Maksymalnie 20 znaków.', true, 'text'],
        'nrb' => ['Numer rachunku (NRB)', 64, 'Pole wymagane. 26 cyfr. Możesz wkleić IBAN z prefiksem PL i spacjami.', true, 'text'],
        'amount' => ['Domyślna kwota (zł)', 31, 'Np. 25 lub 25,50. Gdy pole jest puste, płatnik wpisuje kwotę w aplikacji bankowej.', false, 'decimal'],
        'nip' => ['NIP odbiorcy', 10, 'Pole opcjonalne. Jeśli je wypełniasz, wpisz 10 cyfr.', false, 'numeric'],
        'title' => ['Tytuł przelewu', 32, 'Pole wymagane. Maksymalnie 32 znaki.', true, 'text'],
        'choices' => ['Dodatkowe kwoty (zł)', 1600, 'Np. 25|50|100|200|inna. Pozycja „inna” pozwala wpisać dodatnią kwotę w pełnych złotych.', false, 'text'],
    ];
    ?>
    <div class="wrap">
        <h1>Generator QR do przelewu</h1>
        <p>Umieść <code>[QR2DZBP]</code> w bloku Shortcode na wybranej stronie lub we wpisie.</p>
        <?php if (defined('QR2DZBP_LOCKED_NRB')) : ?>
            <p>Blokada NRB w <code>wp-config.php</code> jest aktywna. Wpisz zgodny numer rachunku.</p>
        <?php endif; ?>
        <form method="post" action="<?php echo esc_url(admin_url('options.php')); ?>">
            <?php settings_fields(SLUG); ?>
            <table class="form-table" role="presentation">
                <?php foreach ($fields as $key => [$label, $max, $description, $required, $mode]) : ?>
                    <tr>
                        <th scope="row"><label for="qr2dzbp-<?php echo esc_attr($key); ?>"><?php echo esc_html($label); ?></label></th>
                        <td>
                            <input class="regular-text" type="text" id="qr2dzbp-<?php echo esc_attr($key); ?>"
                                name="<?php echo esc_attr(OPTION . '[' . $key . ']'); ?>" value="<?php echo esc_attr($values[$key]); ?>"
                                maxlength="<?php echo esc_attr($max); ?>" inputmode="<?php echo esc_attr($mode); ?>"
                                aria-describedby="qr2dzbp-<?php echo esc_attr($key); ?>-hint" <?php if ($required) { echo 'required'; } ?>>
                            <p class="description" id="qr2dzbp-<?php echo esc_attr($key); ?>-hint"><?php echo esc_html($description); ?></p>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <tr>
                    <th scope="row"><label for="qr2dzbp-theme">Wariant wyglądu</label></th>
                    <td>
                        <select id="qr2dzbp-theme" name="<?php echo esc_attr(OPTION); ?>[theme]">
                            <option value="light" <?php selected($values['theme'], 'light'); ?>>Jasny</option>
                            <option value="dark" <?php selected($values['theme'], 'dark'); ?>>Ciemny</option>
                        </select>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="qr2dzbp-amount-background">Kolor tła wyboru kwoty</label></th>
                    <td>
                        <input type="text" id="qr2dzbp-amount-background" name="<?php echo esc_attr(OPTION); ?>[amount_background]"
                            value="<?php echo esc_attr($values['amount_background']); ?>"
                            data-default-color="<?php echo esc_attr(DEFAULT_AMOUNT_BACKGROUND); ?>"
                            aria-describedby="qr2dzbp-amount-background-hint">
                        <p class="description" id="qr2dzbp-amount-background-hint">Wybierz kolor z palety lub wpisz kod RGB w formacie HEX, np. <code>#b9d4ff</code>.</p>
                    </td>
                </tr>
            </table>
            <?php submit_button(); ?>
        </form>
    </div>
    <?php
}
