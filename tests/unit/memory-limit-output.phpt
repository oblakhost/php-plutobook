--TEST--
toPdf() stops buffering at memory_limit, so PHP raises its usual fatal error instead of being killed
--INI--
memory_limit=128M
--FILE--
<?php
$small = new PlutoBook\Document();
$small->loadHtml('<p>small</p>');
$large = new PlutoBook\Document();
$large->loadHtml(str_repeat('<p>' . str_repeat('Lorem ipsum dolor sit amet ', 40) . '</p>', 12000));
register_shutdown_function(function () use ($small): void {
    echo "shutdown function ran, other document renders: ",
        var_export(str_starts_with($small->toPdf(), '%PDF-'), true), "\n";
});
// Since PHP 8.2.35, 8.3.36, 8.4.27 and 8.5.12, going over memory_limit only queues the fatal
// error, and PHP kills the process once usage passes twice the limit. With the HTML string
// already freed, the PDF buffer would pass that hard limit if the writes went on.
ini_set('memory_limit', (string) (memory_get_usage(true) + 1024 * 1024));
$large->toPdf();
echo "not reached\n";
?>
--EXPECTF--
Fatal error: Allowed memory size of %d bytes exhausted%s(tried to allocate %d bytes) in %s on line %d
shutdown function ran, other document renders: true
