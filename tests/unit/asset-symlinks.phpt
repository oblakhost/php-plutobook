--TEST--
Asset symlinks may stay inside the base tree; escapes and FIFOs are refused without blocking
--SKIPIF--
<?php
// Win32 reparse points have a separate containment test.
if (PHP_OS_FAMILY === 'Windows') die('skip POSIX symlinks and FIFOs require a Unix filesystem');
foreach (['/usr/bin/mkfifo', '/bin/mkfifo'] as $tool) {
    if (is_executable($tool)) exit;
}
echo 'skip mkfifo is unavailable';
?>
--EXTENSIONS--
zlib
--CAPTURE_STDIO--
STDOUT
--FILE--
<?php
require dirname(__DIR__) . '/fixtures/file-url.php';
use PlutoBook\Document;
$dir = __DIR__ . '/asset-symlinks-' . uniqid();
mkdir("$dir/release/assets/img", 0777, true);
mkdir("$dir/secret");
$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAMAAAACCAIAAAASFvFNAAAAEElEQVR4nGNwmCAAQQxwFgA1tAVBkfyF3QAAAABJRU5ErkJggg==');
file_put_contents("$dir/release/assets/img/dot.png", $png);
file_put_contents("$dir/secret/key.png", $png);
symlink("$dir/release", "$dir/current");
symlink('img/dot.png', "$dir/release/assets/relative.png");
symlink("$dir/release/assets/img/dot.png", "$dir/release/assets/absolute.png");
symlink("$dir/secret/key.png", "$dir/release/assets/escape.png");
symlink("$dir/secret", "$dir/release/assets/escape-dir");
exec('mkfifo ' . escapeshellarg("$dir/release/assets/pipe.png"), $output, $status);
if ($status !== 0) {
    exit("mkfifo failed\n");
}
// The base itself goes through a deploy-style symlink: current -> release.
$doc = new Document();
foreach (['img/dot.png', 'relative.png', 'absolute.png', 'escape.png', 'escape-dir/key.png', 'pipe.png'] as $src) {
    $doc->loadHtml("<img src=\"$src\">", plutobookTestFileUrl("$dir/current/assets/"));
    $loaded = str_contains($doc->toPdf(), '/Subtype /Image');
    printf("%-19s %s\n", $src, $loaded ? 'loaded' : implode(',', array_column($doc->getResourceErrors(), 'reason')));
}

// SVG is the one type PlutoBook decodes by its MIME type. A content-addressed store names
// files by hash, so the URL's extension gives the type; the target's is the fallback.
function plutobook_test_draws(string $pdf, string $fill): bool
{
    preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $streams);
    foreach ($streams[1] as $stream) {
        $content = @gzuncompress($stream);
        if ($content !== false && str_contains($content, "$fill rg")) {
            return true;
        }
    }
    return false;
}
$svg = '<svg xmlns="http://www.w3.org/2000/svg" width="8" height="8"><rect width="8" height="8" fill="%s"/></svg>';
mkdir("$dir/release/assets/store");
file_put_contents("$dir/release/assets/store/3f9a2c", sprintf($svg, '#0000ff'));
file_put_contents("$dir/release/assets/store/icon.svg", sprintf($svg, '#00ff00'));
symlink('store/3f9a2c', "$dir/release/assets/logo.svg");
symlink('store/icon.svg', "$dir/release/assets/icon");
foreach (['logo.svg' => '0 0 1', 'icon' => '0 1 0'] as $src => $fill) {
    $doc->loadHtml("<img src=\"$src\">", plutobookTestFileUrl("$dir/current/assets/"));
    printf("%-19s %s\n", $src, plutobook_test_draws($doc->toPdf(), $fill) ? 'drawn' : 'not drawn');
}
?>
--CLEAN--
<?php
foreach (glob(__DIR__ . '/asset-symlinks-*') as $dir) {
    exec('rm -rf ' . escapeshellarg($dir));
}
?>
--EXPECT--
img/dot.png         loaded
relative.png        loaded
absolute.png        loaded
escape.png          outside-base
escape-dir/key.png  outside-base
pipe.png            not-regular-file
logo.svg            drawn
icon                drawn
