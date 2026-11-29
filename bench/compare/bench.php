<?php

declare(strict_types=1);

$autoload = __DIR__ . '/vendor/autoload.php';
if (!is_file($autoload)) {
    fwrite(STDERR, "Run bench/compare/setup VERSION first\n");
    exit(1);
}
require $autoload;

exit(PdfBench\Cli::main($argv));
