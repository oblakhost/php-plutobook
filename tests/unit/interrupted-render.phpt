--TEST--
After a time limit cuts loading short, every skipped asset is listed and the document must be loaded again
--SKIPIF--
<?php
if (PHP_OS_FAMILY === 'Windows') die('skip SIGPROF is a POSIX signal');
if (!is_executable('/bin/sh')) {
    die('skip a shell is needed to deliver SIGPROF');
}
?>
--INI--
plutobook.allow_private_addresses=1
plutobook.http_timeout=10
--CAPTURE_STDIO--
STDOUT
--FILE--
<?php
require __DIR__ . '/network.inc';
$doc = new PlutoBook\Document();
$origin = $other = '';
// Registered before the fixture servers' own shutdown functions, so they still answer.
register_shutdown_function(function () use ($doc, &$origin, &$other) {
    foreach ($doc->getResourceErrors() as $error) {
        echo str_replace($origin, '', $error['url']), " $error[reason] ($error[detail])\n";
    }
    // PlutoBook keeps the skipped images as missing, so a PDF now would silently lack them.
    try {
        $doc->toPdf();
        echo "rendered without the skipped images\n";
    } catch (PlutoBook\Exception $e) {
        echo get_class($e), ': ', $e->getMessage(), "\n";
    }
    // The first server is still busy with slow.png, so load from the second one.
    $doc->loadHtml("<img src=\"$other/img/dot.png\">", allowedHosts: ['127.0.0.1']);
    echo 'after loadHtml: ', str_contains($doc->toPdf(), '/Subtype /Image') ? 'image loaded' : 'image missing', "\n";
});
$port = plutobook_test_server('tcp');
$origin = "http://127.0.0.1:$port";
$other = 'http://127.0.0.1:' . plutobook_test_server('tcp');
// The first image takes seconds to answer; the time limit arrives while it loads.
$html = "<img src=\"$origin/slow.png\">";
for ($i = 1; $i <= 3; $i++) {
    $html .= "<img src=\"$origin/img/dot.png?$i\">";
}
// set_time_limit() installs PHP's SIGPROF timeout handler; deliver the signal as the timer would.
set_time_limit(100);
exec(sprintf('(sleep 0.3; kill -s PROF %d) > /dev/null 2>&1 &', getmypid()));
$doc->loadHtml($html, allowedHosts: ['127.0.0.1']);
$doc->toPdf();
echo "not reached\n";
?>
--EXPECTF--
Fatal error: Maximum execution time of 100 seconds exceeded in %s on line %d
/slow.png timeout (PHP time limit reached)
/img/dot.png?1 timeout (PHP time limit reached)
/img/dot.png?2 timeout (PHP time limit reached)
/img/dot.png?3 timeout (PHP time limit reached)
PlutoBook\Exception: Loading or rendering this document was interrupted, so some of its images, stylesheets or fonts were never loaded. Call loadHtml() again
after loadHtml: image loaded
