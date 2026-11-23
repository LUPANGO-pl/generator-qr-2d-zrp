<?php

namespace QR2DZBP;

use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

defined('ABSPATH') || exit;

function png_chunk(string $type, string $data): string {
    return pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
}

function qr_png(string $payload): string {
    $options = new QROptions(['eccLevel' => EccLevel::L, 'addQuietzone' => true, 'quietzoneSize' => 4]);
    $matrix = (new QRCode($options))->addByteSegment($payload)->getQRMatrix();
    $pixels = 250;
    $modules = count($matrix->getMatrix());
    $scale = intdiv($pixels, $modules);
    $before = intdiv($pixels - $modules * $scale, 2);
    $after = $pixels - $modules * $scale - $before;
    $blank = "\0" . str_repeat("\xff", $pixels);
    $scanlines = str_repeat($blank, $before);

    // Use whole pixels for every module and render the extra padding in white.
    for ($y = 0; $y < $modules; $y++) {
        $row = "\0" . str_repeat("\xff", $before);
        for ($x = 0; $x < $modules; $x++) {
            $row .= str_repeat($matrix->check($x, $y) ? "\0" : "\xff", $scale);
        }
        $scanlines .= str_repeat($row . str_repeat("\xff", $after), $scale);
    }
    $scanlines .= str_repeat($blank, $after);

    return "\x89PNG\r\n\x1a\n"
        . png_chunk('IHDR', pack('NNCCCCC', $pixels, $pixels, 8, 0, 0, 0, 0))
        . png_chunk('IDAT', gzcompress($scanlines))
        . png_chunk('IEND', '');
}
