--TEST--
Internal network addresses are refused by default, checked on the resolved address of each connection
--CAPTURE_STDIO--
STDOUT
--FILE--
<?php
require __DIR__ . '/network.inc';
use PlutoBook\Document;
$doc = new Document();
// Every request stops before connecting, so no traffic leaves the process.
$urls = [
    'http://127.0.0.1:9/a.png',
    'http://[::1]:9/a.png',
    'http://169.254.169.254/latest/meta-data/',
    'http://10.1.2.3/a.png',
    'http://192.168.0.10/a.png',
    'http://[::ffff:172.16.0.1]/a.png',
    'http://[fd00::1]/a.png',
    'http://0.0.0.0:9/a.png',
    // IPv6 forms that carry an internal IPv4 address: 6to4 (169.254.169.254, 127.0.0.1),
    // Teredo with the client address inverted (169.254.169.254, 10.0.0.1; server 1.2.3.4),
    // and local-use NAT64, whose embedded address is checked in the /96 layout and refused
    // in any other.
    'http://[2002:a9fe:a9fe::1]/a.png',
    'http://[2002:7f00:1::1]:9/a.png',
    'http://[2001:0:102:304::5601:5601]/a.png',
    'http://[2001:0:102:304::f5ff:fffe]/a.png',
    'http://[64:ff9b:1::a9fe:a9fe]/a.png',
    'http://[64:ff9b:1:1::a9fe:a9fe]/a.png',
];
foreach ($urls as $url) {
    echo str_pad($url, 42), plutobook_test_image($doc, $url, ['*']), "\n";
}
// A name that resolves to loopback is refused on its resolved address.
echo str_pad('http://localhost:9/a.png', 42), plutobook_test_image($doc, 'http://localhost:9/a.png', ['*'], detail: false), "\n";
// Only php.ini, .user.ini or server configuration can allow internal addresses.
var_dump(ini_set('plutobook.allow_private_addresses', '1'));
?>
--EXPECT--
http://127.0.0.1:9/a.png                  blocked-address (connection to internal address 127.0.0.1 refused)
http://[::1]:9/a.png                      blocked-address (connection to internal address ::1 refused)
http://169.254.169.254/latest/meta-data/  blocked-address (connection to internal address 169.254.169.254 refused)
http://10.1.2.3/a.png                     blocked-address (connection to internal address 10.1.2.3 refused)
http://192.168.0.10/a.png                 blocked-address (connection to internal address 192.168.0.10 refused)
http://[::ffff:172.16.0.1]/a.png          blocked-address (connection to internal address ::ffff:172.16.0.1 refused)
http://[fd00::1]/a.png                    blocked-address (connection to internal address fd00::1 refused)
http://0.0.0.0:9/a.png                    blocked-address (connection to internal address 0.0.0.0 refused)
http://[2002:a9fe:a9fe::1]/a.png          blocked-address (connection to internal address 2002:a9fe:a9fe::1 refused)
http://[2002:7f00:1::1]:9/a.png           blocked-address (connection to internal address 2002:7f00:1::1 refused)
http://[2001:0:102:304::5601:5601]/a.png  blocked-address (connection to internal address 2001:0:102:304::5601:5601 refused)
http://[2001:0:102:304::f5ff:fffe]/a.png  blocked-address (connection to internal address 2001:0:102:304::f5ff:fffe refused)
http://[64:ff9b:1::a9fe:a9fe]/a.png       blocked-address (connection to internal address 64:ff9b:1::a9fe:a9fe refused)
http://[64:ff9b:1:1::a9fe:a9fe]/a.png     blocked-address (connection to internal address 64:ff9b:1:1::a9fe:a9fe refused)
http://localhost:9/a.png                  blocked-address
bool(false)
