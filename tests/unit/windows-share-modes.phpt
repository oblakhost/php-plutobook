--TEST--
On Windows, a Document does not lock its base folder, and an image another process holds is reported accurately
--SKIPIF--
<?php
if (PHP_OS_FAMILY !== 'Windows') die('skip Windows file sharing modes');
?>
--CAPTURE_STDIO--
STDOUT
--FILE--
<?php
require dirname(__DIR__) . '/fixtures/file-url.php';
$dir = __DIR__ . '\\share-' . uniqid();
mkdir("$dir\\base", 0777, true);
mkdir("$dir\\empty");
$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAMAAAACCAIAAAASFvFNAAAAEElEQVR4nGNwmCAAQQxwFgA1tAVBkfyF3QAAAABJRU5ErkJggg==');
file_put_contents("$dir\\base\\dot.png", $png);
$image = static function (PlutoBook\Document $doc, string $src) use ($dir): string {
    $doc->loadHtml("<img src=\"$src\">", plutobookTestFileUrl("$dir/base/"));
    return str_contains($doc->toPdf(), '/Subtype /Image')
        ? 'loaded' : implode(', ', array_column($doc->getResourceErrors(), 'reason'));
};

// The base folder stays open for the Document's lifetime, but must not block other programs.
$doc = new PlutoBook\Document();
echo 'image: ', $image($doc, 'dot.png'), "\n";
echo 'rename base while alive: ', var_export(@rename("$dir\\base", "$dir\\moved") && @rename("$dir\\moved", "$dir\\base"), true), "\n";
$empty = new PlutoBook\Document();
$empty->loadHtml('<p>x</p>', plutobookTestFileUrl("$dir/empty/"));
$empty->toPdf();
echo 'remove empty base while alive: ', var_export(@rmdir("$dir\\empty"), true), "\n";

// Another process holds the image: exclusively, then with delete access and full sharing.
$holders = [
    'held exclusively' => "\$f=[IO.File]::Open('%s','Open','Read','None')",
    'held with delete access' => "\$f=New-Object IO.FileStream('%s',[IO.FileMode]::Open,"
        . "[Security.AccessControl.FileSystemRights]'Read,Delete',[IO.FileShare]'ReadWrite,Delete',4096,[IO.FileOptions]::None)",
];
foreach ($holders as $label => $open) {
    $script = sprintf($open, "$dir\\base\\dot.png") . "; [Console]::Out.WriteLine('held'); [Console]::Out.Flush(); Start-Sleep -Seconds 60";
    $process = proc_open(['powershell', '-NoProfile', '-NonInteractive', '-Command', $script], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $line = trim((string) fgets($pipes[1]));
    echo "$label: ", $line === 'held' ? $image($doc, 'dot.png') : "holder did not start: $line", "\n";
    proc_terminate($process);
    proc_close($process);
}
?>
--CLEAN--
<?php
foreach (glob(__DIR__ . '/share-*') as $dir) {
    exec('rmdir /s /q ' . escapeshellarg(str_replace('/', '\\', $dir)));
}
?>
--EXPECT--
image: loaded
rename base while alive: true
remove empty base while alive: true
held exclusively: read-error
held with delete access: loaded
