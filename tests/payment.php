<?php

define('ABSPATH', __DIR__);
require dirname(__DIR__) . '/includes/payment.php';
require dirname(__DIR__) . '/vendor/autoload.php';
require dirname(__DIR__) . '/includes/image.php';

use function QR2DZBP\account_number;
use function QR2DZBP\minor_units;
use function QR2DZBP\payment_payload;
use function QR2DZBP\qr_png;
use function QR2DZBP\selected_amount;
use function QR2DZBP\validated_settings;

function same($expected, $actual): void {
    if ($expected !== $actual) {
        throw new RuntimeException('Expected ' . var_export($expected, true) . ', received ' . var_export($actual, true));
    }
}

function rejects(callable $operation): void {
    try {
        $operation();
    } catch (InvalidArgumentException $error) {
        return;
    }
    throw new RuntimeException('Expected validation failure');
}

// Published sample from the ZBP recommendation, not a configured payment destination.
$input = [
    'name' => 'Odbiorca 1', 'nrb' => 'PL 92 1240 1234 0001 5678 9012 3456', 'nip' => '1234567890',
    'title' => 'FV 1234/34/2012', 'amount' => '12,00', 'choices' => '12|25|50|100|200|inna', 'theme' => 'dark',
];
$settings = validated_settings($input);
same('#b9d4ff', $settings['amount_background']);
same('#14635b', validated_settings($input + ['amount_background' => '#14635B'])['amount_background']);
same('#11aa22', validated_settings($input + ['amount_background' => '#1A2'])['amount_background']);
rejects(fn() => validated_settings($input + ['amount_background' => 'red; color: transparent']));
$payload = '1234567890|PL|92124012340001567890123456|001200|Odbiorca 1|FV 1234/34/2012|||';
same($payload, payment_payload($settings, selected_amount($settings, 'default', '')));
same(['1200', '2500', '5000', '10000', '20000'], $settings['presets']);
same('1012', minor_units('10.12'));
same('2500', selected_amount($settings, '2500', ''));
same('4200', selected_amount($settings, 'custom', '42'));
same('1' . str_repeat('0', 29), minor_units('1' . str_repeat('0', 27), true));
same('000000', explode('|', payment_payload(validated_settings(array_replace($input, ['amount' => ''])), '0'))[3]);

foreach (['0', '-2', '2.5', '1e3', '1|PL', str_repeat('9', 29)] as $invalid_amount) {
    rejects(fn() => selected_amount($settings, 'custom', $invalid_amount));
}
rejects(fn() => account_number('93124012340001567890123456'));
rejects(fn() => selected_amount($settings, '3000', ''));
rejects(fn() => selected_amount($settings, '2500', '1'));
rejects(fn() => selected_amount(validated_settings(array_replace($input, ['choices' => '25'])), 'custom', '12'));
rejects(fn() => validated_settings(array_replace($input, ['title' => 'FV|próba'])));
rejects(fn() => validated_settings(array_replace($input, ['title' => str_repeat('ó', 33)])));
rejects(fn() => validated_settings(array_replace($input, ['name' => str_repeat('ł', 21)])));
rejects(fn() => validated_settings(array_replace($input, ['nip' => ['1234567890']])));
same(str_repeat('ł', 20), validated_settings(array_replace($input, ['name' => str_repeat('ł', 20)]))['name']);

$png = qr_png($payload);
same("\x89PNG\r\n\x1a\n", substr($png, 0, 8));
same(['width' => 250, 'height' => 250], unpack('Nwidth/Nheight', substr($png, 16, 8)));

define('QR2DZBP_LOCKED_NRB', '92124012340001567890123456');
same(QR2DZBP_LOCKED_NRB, validated_settings($input)['nrb']);
same('65124012340001567890123457', account_number('65124012340001567890123457'));
rejects(fn() => validated_settings(array_replace($input, ['nrb' => '65124012340001567890123457'])));

echo "OK\n";
