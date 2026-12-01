--TEST--
getResourceErrors() lists files that could not be read, not files PlutoBook could not decode
--CAPTURE_STDIO--
STDOUT
--FILE--
<?php
require dirname(__DIR__) . '/fixtures/file-url.php';
// docs/guides/missing-resources.md describes this split. PlutoBook reports a decode failure
// only on stderr, so the extension never sees it.
$dir = __DIR__ . '/undecodable-assets-' . uniqid();
mkdir($dir);
file_put_contents("$dir/logo.png", "this is not a PNG\n");
file_put_contents("$dir/logo.svg", "<svg xmlns='http://www.w3.org/2000/svg'><broken");
file_put_contents("$dir/face.ttf", str_repeat("not a font\n", 20));
$cases = [
    'missing image' => '<img src="missing.png">',
    'unrecognized image' => '<img src="logo.png">',
    'malformed SVG' => '<img src="logo.svg">',
    'undecodable web font' => '<style>@font-face{font-family:F;src:url(face.ttf)}p{font-family:F}</style><p>x</p>',
];
foreach ($cases as $label => $html) {
    $doc = new PlutoBook\Document();
    $doc->loadHtml($html, plutobookTestFileUrl("$dir/"));
    $pdf = $doc->toPdf();
    printf("%s: %s, %s\n", $label, str_starts_with($pdf, '%PDF-') ? 'PDF' : 'no PDF',
        json_encode(array_column($doc->getResourceErrors(), 'reason')));
}
?>
--CLEAN--
<?php
foreach (glob(__DIR__ . '/undecodable-assets-*', GLOB_ONLYDIR) as $dir) {
    array_map('unlink', glob("$dir/*"));
    rmdir($dir);
}
?>
--EXPECT--
missing image: PDF, ["missing"]
unrecognized image: PDF, []
malformed SVG: PDF, []
undecodable web font: PDF, []
