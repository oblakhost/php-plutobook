<?php

/**
 * Writes the QR codes and barcodes the benchmark documents show, as SVG files next to each template.
 * The payloads are fictitious but valid, so a phone or scanner can read them.
 *
 *   .local/bench/VERSION/php bench/compare/documents/codes.php
 */

declare(strict_types=1);

use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QRMarkupSVG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Picqer\Barcode\Renderers\SvgRenderer;
use Picqer\Barcode\Types\TypeCode128;

require __DIR__ . '/../vendor/autoload.php';

// The values the templates print next to their codes. QR codes use error correction level M, which the
// EPC ("GiroCode") standard requires.
$codes = [
    'ticket' => [
        'qr.svg' => ['qr', 'https://tickets.example.com/t/NSF26-0417-A12-7F3K'],
        'barcode.svg' => ['code128', 'NSF260417A127F3K'],
    ],
    'label' => [
        'qr.svg' => ['qr', 'https://track.example.com/PB44172026112708'],
        'barcode.svg' => ['code128', 'PB44172026112708'],
    ],
    // EPC069-12 version 002: UTF-8, SEPA credit transfer, no BIC, unstructured remittance.
    'payment-slip' => [
        'epc-qr.svg' => ['qr', "BCD\n002\n1\nSCT\n\nNorthwind Studio GmbH\nDE89370400440532013000\nEUR1284.50\n\n\n"
            . 'Invoice NW-2026-0417'],
    ],
];

$qr = static function (string $data): string {
    $svg = (new QRCode(new QROptions([
        'outputInterface' => QRMarkupSVG::class,
        'outputBase64' => false,
        'svgAddXmlHeader' => false,
        'eccLevel' => EccLevel::M,
        'drawLightModules' => false,
        'connectPaths' => true,
        'addQuietzone' => true,
        'quietzoneSize' => 2,
    ])))->render($data);

    return is_string($svg) ? $svg : throw new RuntimeException('No QR code for ' . $data);
};
$code128 = static function (string $data): string {
    $barcode = (new TypeCode128())->getBarcode($data);

    return (new SvgRenderer())->render($barcode, $barcode->getWidth() * 2, 60);
};

foreach ($codes as $document => $files) {
    foreach ($files as $file => [$type, $data]) {
        $path = __DIR__ . "/$document/$file";
        file_put_contents($path, $type === 'qr' ? $qr($data) : $code128($data));
        echo "$document/$file\n";
    }
}
