--TEST--
Asset loading stops at memory_limit while rendering, so PHP raises its usual fatal error instead of being killed
--INI--
memory_limit=128M
--CAPTURE_STDIO--
STDOUT
--FILE--
<?php
$small = new PlutoBook\Document();
$small->loadHtml('<p>small</p>');
$doc = new PlutoBook\Document();
register_shutdown_function(function () use ($small, &$doc): void {
    // The records of the skipped assets keep usage over the limit until their document goes.
    $doc = null;
    echo "shutdown function ran, other document renders: ",
        var_export(str_starts_with($small->toPdf(), '%PDF-'), true), "\n";
});
// Without a base URL every image is skipped while rendering, and each skip adds a
// getResourceErrors() entry. 60000 of them take about 36 MB, past twice the memory limit
// where PHP kills the process, unless loading stops once the limit is reached.
$html = '';
for ($i = 0; $i < 60000; $i++) {
    $html .= "<img src=\"missing-$i.png\">";
}
$doc->loadHtml($html);
unset($html);
ini_set('memory_limit', (string) (memory_get_usage(true) + 1024 * 1024));
$doc->toPdf();
echo "not reached\n";
?>
--EXPECTF--
Fatal error: Allowed memory size of %d bytes exhausted%s(tried to allocate %d bytes) in %s on line %d
shutdown function ran, other document renders: true
