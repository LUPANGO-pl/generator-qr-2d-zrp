<?php

namespace QR2DZBP;

defined('ABSPATH') || exit;

function register_assets(): void {
    wp_register_style(SLUG, plugins_url('assets/payment.css', PLUGIN_FILE), [], VERSION);
    wp_register_script(SLUG, plugins_url('assets/payment.js', PLUGIN_FILE), [], VERSION, true);
}

function render_shortcode(): string {
    wp_enqueue_style(SLUG);
    wp_enqueue_script(SLUG);
    $id = wp_unique_id('qr2dzbp-');
    ob_start();
    ?>
    <section class="qr2dzbp" aria-label="Generator QR do przelewu"
        data-qr2dzbp="<?php echo esc_url(admin_url('admin-ajax.php', 'relative')); ?>">
        <p class="qr2dzbp-status" role="status">Wczytywanie danych przelewu…</p>
        <noscript><p>Włącz JavaScript, aby wyświetlić dane przelewu i kod QR.</p></noscript>
        <div class="qr2dzbp-content" hidden>
            <div class="qr2dzbp-columns">
                <div class="qr2dzbp-card">
                    <div class="qr2dzbp-field">
                        <label for="<?php echo esc_attr($id); ?>-name">Nazwa odbiorcy <span class="qr2dzbp-required" aria-hidden="true">*</span></label>
                        <input id="<?php echo esc_attr($id); ?>-name" data-field="name" type="text" readonly>
                        <small data-count="name"></small>
                    </div>
                    <div class="qr2dzbp-field">
                        <label for="<?php echo esc_attr($id); ?>-nrb">Numer rachunku (NRB) <span class="qr2dzbp-required" aria-hidden="true">*</span></label>
                        <input id="<?php echo esc_attr($id); ?>-nrb" data-field="nrb" class="qr2dzbp-mono" type="text" readonly>
                        <small>26/26 cyfr</small>
                    </div>
                    <div class="qr2dzbp-fields">
                        <div class="qr2dzbp-field">
                            <label for="<?php echo esc_attr($id); ?>-amount">Kwota (zł)</label>
                            <select id="<?php echo esc_attr($id); ?>-amount" data-field="amount"></select>
                            <form class="qr2dzbp-custom" hidden>
                                <label for="<?php echo esc_attr($id); ?>-custom">Własna kwota (pełne złote)</label>
                                <input id="<?php echo esc_attr($id); ?>-custom" data-field="custom" type="text"
                                    inputmode="numeric" maxlength="<?php echo esc_attr(MAX_WHOLE_DIGITS); ?>" required>
                                <button type="submit">Pokaż kod QR</button>
                            </form>
                        </div>
                        <div class="qr2dzbp-field">
                            <label for="<?php echo esc_attr($id); ?>-nip">NIP odbiorcy (opcjonalnie)</label>
                            <input id="<?php echo esc_attr($id); ?>-nip" data-field="nip" class="qr2dzbp-mono" type="text" readonly>
                        </div>
                    </div>
                    <div class="qr2dzbp-field">
                        <label for="<?php echo esc_attr($id); ?>-title">Tytuł przelewu</label>
                        <input id="<?php echo esc_attr($id); ?>-title" data-field="title" type="text" readonly>
                        <small data-count="title"></small>
                    </div>
                </div>
                <figure class="qr2dzbp-figure qr2dzbp-result" hidden>
                    <img class="qr2dzbp-image" alt="Kod QR z danymi przelewu" width="250" height="250">
                    <figcaption>
                        <span data-summary="name"></span>
                        <strong class="qr2dzbp-mono" data-summary="amount"></strong>
                        <small data-summary="scan"></small>
                    </figcaption>
                </figure>
            </div>
            <div class="qr2dzbp-encoded qr2dzbp-result" hidden>
                <span>Zakodowane dane (standard ZBP 2D)</span>
                <code data-summary="payload"></code>
            </div>
            <p class="qr2dzbp-note">Kod zgodny ze standardem 2D Związku Banków Polskich. Przed zatwierdzeniem przelewu sprawdź numer rachunku i kwotę.</p>
        </div>
    </section>
    <?php
    return ob_get_clean();
}

function serve_payment(): void {
    // This endpoint is read-only and returns public payment data. A cached page does not need a nonce.
    nocache_headers();
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        header('Allow: POST');
        wp_send_json_error('Wymagana metoda POST.', 405);
    }
    if (array_diff_key($_POST, array_flip(['action', 'choice', 'custom', 'revision'])) !== []) {
        wp_send_json_error('Nieobsługiwane pole żądania.', 400);
    }
    $choice = $_POST['choice'] ?? null;
    $custom = $_POST['custom'] ?? '';
    $revision = $_POST['revision'] ?? '';
    if (!is_string($choice) || strlen($choice) > 30 || !is_string($custom) || strlen($custom) > MAX_WHOLE_DIGITS
        || !is_string($revision) || strlen($revision) > 64 || ($revision === '' && $choice !== 'default')) {
        wp_send_json_error('Nieprawidłowy wybór kwoty.', 400);
    }

    try {
        $stored = get_option(OPTION, []);
        $settings = validated_settings(is_array($stored) ? $stored : []);
    } catch (\InvalidArgumentException $error) {
        wp_send_json_error('Dane przelewu są obecnie niedostępne.', 503);
    }

    $current_revision = hash('sha256', wp_json_encode($settings));
    if ($revision !== '' && !hash_equals($current_revision, $revision)) {
        wp_send_json_error('Dane przelewu uległy zmianie. Odśwież stronę.', 409);
    }

    try {
        $minor = selected_amount($settings, $choice, $custom);
        $payload = payment_payload($settings, $minor);
    } catch (\InvalidArgumentException $error) {
        wp_send_json_error($error->getMessage(), 422);
    }

    try {
        $autoload = dirname(__DIR__) . '/vendor/autoload.php';
        if (!is_readable($autoload)) {
            wp_send_json_error('Brakuje składników wtyczki. Zainstaluj pełną paczkę ZIP.', 503);
        }
        require_once $autoload;
        require_once __DIR__ . '/image.php';
        $png = base64_encode(qr_png($payload));
    } catch (\Throwable $error) {
        wp_send_json_error('Nie udało się wygenerować kodu QR.', 503);
    }

    wp_send_json_success([
        'revision' => $current_revision,
        'theme' => $settings['theme'],
        'amountBackground' => $settings['amount_background'],
        'fields' => array_intersect_key($settings, array_flip(['name', 'nrb', 'nip', 'title'])),
        'options' => array_map(static function (string $preset): array {
            return ['value' => $preset, 'label' => amount_label($preset)];
        }, $settings['presets']),
        'allowCustom' => $settings['allow_custom'],
        'amount' => amount_label($minor),
        'payload' => $payload,
        'length' => character_count($payload),
        'png' => $png,
    ]);
}
