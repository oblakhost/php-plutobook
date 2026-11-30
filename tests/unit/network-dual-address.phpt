--TEST--
A refused internal address does not hide the real outcome of a later address of the same host
--SKIPIF--
<?php
if (PHP_OS_FAMILY !== 'Linux' || !is_readable('/proc/self/maps')) {
    die('skip needs Linux network namespaces');
}
$hosts = tempnam(sys_get_temp_dir(), 'hosts');
exec('unshare -Urmn sh -c ' . escapeshellarg('ip link set lo up && ip addr add 198.51.100.7/32 dev lo'
    . ' && mount --bind ' . escapeshellarg($hosts) . ' /etc/hosts') . ' 2>&1', $output, $status);
unlink($hosts);
if ($status !== 0) {
    die('skip unprivileged user, mount and network namespaces are unavailable');
}
?>
--FILE--
<?php
// The parent still has /proc; use it once to find the module this test loaded.
if (!preg_match('~\s(/\S+/plutobook\.so)$~m', file_get_contents('/proc/self/maps'), $module)) {
    exit("module path not found\n");
}
$dir = __DIR__ . '/network-dual-address-' . uniqid();
mkdir($dir);
file_put_contents("$dir/child.php", <<<'PHP'
<?php
require $argv[1] . '/network.inc';
// 198.51.100.7 (TEST-NET-2) counts as public. In this namespace it is on the loopback device.
putenv('PLUTOBOOK_TEST_LISTEN=198.51.100.7');
$port = plutobook_test_server('tcp');
$doc = new PlutoBook\Document();
echo plutobook_test_image($doc, "http://dual.test:$port/big.png", ['dual.test']), "\n";
PHP);
// dual.test resolves to an internal address first, then to the public one.
$setups = [
    'internal, then public' => "127.0.0.2 dual.test\n198.51.100.7 dual.test\n",
    'internal only' => "127.0.0.2 dual.test\n",
];
foreach ($setups as $label => $hosts) {
    file_put_contents("$dir/hosts", $hosts);
    $setup = 'ip link set lo up && ip addr add 198.51.100.7/32 dev lo && mount --bind '
        . escapeshellarg("$dir/hosts") . ' /etc/hosts && exec "$@"';
    $command = ['unshare', '-Urmn', 'sh', '-c', $setup, 'sh', PHP_BINARY, '-n',
                '-d', 'extension=' . $module[1], '-d', 'plutobook.max_asset_size=1024',
                '-d', 'plutobook.http_timeout=5', "$dir/child.php", __DIR__];
    echo str_pad($label, 23);
    passthru(implode(' ', array_map('escapeshellarg', $command)) . ' 2>/dev/null', $status);
}
?>
--CLEAN--
<?php
foreach (glob(__DIR__ . '/network-dual-address-*') as $dir) {
    exec('rm -rf ' . escapeshellarg($dir));
}
?>
--EXPECT--
internal, then public  too-large (larger than plutobook.max_asset_size)
internal only          blocked-address (connection to internal address 127.0.0.2 refused)
