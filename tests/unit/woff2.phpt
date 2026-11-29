--TEST--
WOFF2 web fonts are decoded and embedded
--CAPTURE_STDIO--
STDOUT
--FILE--
<?php
require dirname(__DIR__) . '/fixtures/file-url.php';
use PlutoBook\Document;
// The web font is DejaVu Sans Bold and the text stays at normal weight, so the bold face
// reaches the PDF only if FreeType could decode the WOFF2 file (it needs Brotli for that).
$doc = new Document();
$doc->loadHtml(
    '<style>@font-face { font-family: Web; src: url(dejavu-sans-bold.woff2) format("woff2") }'
    . ' p { font-family: Web }</style><p>WOFF2 web font</p>',
    plutobookTestFileUrl(dirname(__DIR__) . '/fixtures/fonts/'),
);
$pdf = $doc->toPdf();
echo 'errors: ', json_encode($doc->getResourceErrors()), "\n";
echo 'web font embedded: ', var_export(str_contains($pdf, 'DejaVuSans-Bold'), true), "\n";
?>
--EXPECT--
errors: []
web font embedded: true
