<?php

declare(strict_types=1);

use PlutoBook\Document;

// Render billing invoices, by default the three in tests/fixtures/invoices, one PDF per HTML
// file, for tests/integration/compare-billing.py to compare with the Chromium reference PDFs.
$args = $_SERVER['argv'] ?? null;
$strings = is_array($args) ? array_filter(array_slice($args, 1), 'is_string') : [];
if (PHP_SAPI !== 'cli' || !is_array($args) || $strings === [] || count($strings) !== count($args) - 1) {
    throw new InvalidArgumentException('Expected billing-fixtures.php OUTPUT_DIR [INVOICE.html ...]');
}
$strings = array_values($strings);
$out = $strings[0];
$files = array_slice($strings, 1);
if ($files === []) {
    $files = glob(dirname(__DIR__) . '/fixtures/invoices/*.html') ?: [];
    if (count($files) !== 3) {
        throw new RuntimeException('Expected three billing fixtures');
    }
}
foreach ($files as $file) {
    $html = file_get_contents($file);
    if ($html === false) {
        throw new RuntimeException("Cannot read $file");
    }
    // Each invoice embeds its fonts and logo, so it needs no base URL.
    $document = new Document();
    $document->loadHtml($html);
    $document->writeToFile($out . '/' . basename($file, '.html') . '.pdf');
    $errors = $document->getResourceErrors();
    if ($errors !== []) {
        throw new RuntimeException(basename($file) . ' resources failed: ' . json_encode($errors, JSON_THROW_ON_ERROR));
    }
}
