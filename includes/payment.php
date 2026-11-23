<?php

namespace QR2DZBP;

defined('ABSPATH') || exit;

const MAX_WHOLE_DIGITS = 28; // ZBP permits 6 amount digits plus the 24 unused reserve-3 positions.
const MAX_PAYLOAD_LENGTH = 160;
const MAX_PRESETS = 50;
const DEFAULT_AMOUNT_BACKGROUND = '#b9d4ff';

function defaults(): array {
    return [
        'name' => '', 'nrb' => '', 'amount' => '', 'nip' => '', 'title' => '', 'choices' => '', 'theme' => 'light',
        'amount_background' => DEFAULT_AMOUNT_BACKGROUND,
    ];
}

function character_count(string $value): int {
    return preg_match_all('/./us', $value);
}

function payment_text(string $value, int $limit, string $label): string {
    $value = trim($value, ' ');
    if (!preg_match('~\A[a-zA-Z0-9 ,./\\\\@#&*¹æê³ñóœŸ¿¥ÆÊ£ÑŹÓŒąćęłńśźżĄĆĘŁŃŚŻ¯_\-]+\z~u', $value)
        || character_count($value) > $limit) {
        throw new \InvalidArgumentException(sprintf('Pole „%s” musi zawierać od 1 do %d znaków dopuszczonych przez ZBP.', $label, $limit));
    }
    return $value;
}

function account_number(string $value): string {
    $value = preg_replace('/[\s\p{Zs}]+/u', '', $value) ?? '';
    $number = preg_replace('/\APL/i', '', $value);
    if (!preg_match('/\A[0-9]{26}\z/', $number)) {
        throw new \InvalidArgumentException('Numer rachunku (NRB) musi zawierać 26 cyfr.');
    }

    // Convert PL to 2521 and validate IBAN modulo 97 without big integers.
    $reordered = substr($number, 2) . '2521' . substr($number, 0, 2);
    $remainder = 0;
    foreach (str_split($reordered) as $digit) {
        $remainder = ($remainder * 10 + (int) $digit) % 97;
    }
    if ($remainder !== 1) {
        throw new \InvalidArgumentException('Numer rachunku (NRB) ma nieprawidłową sumę kontrolną.');
    }
    return $number;
}

function minor_units(string $value, bool $whole_only = false): string {
    $limit = MAX_WHOLE_DIGITS;
    $fraction = $whole_only ? '' : '(?:[,.]([0-9]{1,2}))?';
    if (!preg_match('/\A([0-9]{1,' . $limit . '})' . $fraction . '\z/', $value, $parts)) {
        throw new \InvalidArgumentException($whole_only
            ? 'Wpisz dodatnią kwotę w pełnych złotych (maksymalnie 28 cyfr).'
            : 'Podaj dodatnią kwotę w złotych (do 28 cyfr i do dwóch miejsc po przecinku).');
    }
    $minor = ltrim($parts[1] . str_pad($parts[2] ?? '', 2, '0'), '0');
    if ($minor === '') {
        throw new \InvalidArgumentException('Kwota musi być większa od zera.');
    }
    return $minor;
}

function amount_label(string $minor): string {
    if ($minor === '0') {
        return 'Do wpisania w aplikacji bankowej';
    }
    $digits = str_pad($minor, 3, '0', STR_PAD_LEFT);
    return substr($digits, 0, -2) . ',' . substr($digits, -2) . ' zł';
}

function validated_settings(array $input): array {
    $fields = array_intersect_key($input, defaults()) + defaults();
    foreach ($fields as $value) {
        if (!is_string($value) || strlen($value) > 1600) {
            throw new \InvalidArgumentException('Ustawienia zawierają nieprawidłową wartość.');
        }
    }
    $fields['name'] = payment_text($fields['name'], 20, 'Nazwa odbiorcy');
    $fields['title'] = payment_text($fields['title'], 32, 'Tytuł przelewu');
    $fields['nrb'] = account_number($fields['nrb']);
    if (defined('QR2DZBP_LOCKED_NRB') && (!is_string(\QR2DZBP_LOCKED_NRB) || !hash_equals(\QR2DZBP_LOCKED_NRB, $fields['nrb']))) {
        throw new \InvalidArgumentException('NRB jest niezgodny z blokadą QR2DZBP_LOCKED_NRB w wp-config.php.');
    }
    $fields['nip'] = trim($fields['nip']);
    if (!preg_match('/\A(?:[0-9]{10})?\z/', $fields['nip'])) {
        throw new \InvalidArgumentException('NIP odbiorcy musi zawierać dokładnie 10 cyfr albo pozostać pusty.');
    }
    $fields['amount'] = trim($fields['amount']);
    $fields['default_minor'] = $fields['amount'] === '' ? '0' : minor_units($fields['amount']);
    if (!in_array($fields['theme'], ['light', 'dark'], true)) {
        throw new \InvalidArgumentException('Wybierz jasny lub ciemny wariant wyglądu.');
    }
    $background = strtolower(trim($fields['amount_background']));
    // WordPress's color picker also accepts the three-digit shorthand.
    if (preg_match('/\A#([0-9a-f])([0-9a-f])([0-9a-f])\z/', $background, $rgb)) {
        $background = '#' . str_repeat($rgb[1], 2) . str_repeat($rgb[2], 2) . str_repeat($rgb[3], 2);
    }
    if (!preg_match('/\A#[0-9a-f]{6}\z/', $background)) {
        throw new \InvalidArgumentException('Wybierz kolor tła wyboru kwoty lub wpisz jego kod HEX, np. #b9d4ff.');
    }
    $fields['amount_background'] = $background;

    $fields['choices'] = trim($fields['choices']);
    $entries = $fields['choices'] === '' ? [] : explode('|', $fields['choices']);
    if (count($entries) > MAX_PRESETS) {
        throw new \InvalidArgumentException('Podaj maksymalnie 50 pozycji do wyboru.');
    }
    $fields['presets'] = [$fields['default_minor']];
    $fields['allow_custom'] = false;
    foreach ($entries as $entry) {
        $entry = trim($entry);
        if (strtolower($entry) === 'inna') {
            $fields['allow_custom'] = true;
            continue;
        }
        $minor = minor_units($entry);
        if (!in_array($minor, $fields['presets'], true)) {
            $fields['presets'][] = $minor;
        }
    }
    return $fields;
}

function selected_amount(array $settings, string $choice, string $custom): string {
    if ($choice === 'default' && $custom === '') {
        return $settings['default_minor'];
    }
    if ($choice === 'custom' && $settings['allow_custom']) {
        return minor_units($custom, true);
    }
    if ($custom === '' && in_array($choice, $settings['presets'], true)) {
        return $choice;
    }
    throw new \InvalidArgumentException('Wybierz kwotę dostępną na liście.');
}

function payment_payload(array $settings, string $minor): string {
    $payload = implode('|', [
        $settings['nip'], 'PL', $settings['nrb'], str_pad($minor, 6, '0', STR_PAD_LEFT),
        $settings['name'], $settings['title'], '', '', '',
    ]);
    if (character_count($payload) > MAX_PAYLOAD_LENGTH) {
        throw new \InvalidArgumentException('Dane przelewu przekraczają limit 160 znaków.');
    }
    return $payload;
}
