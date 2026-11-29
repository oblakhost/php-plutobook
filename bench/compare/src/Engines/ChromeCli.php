<?php

declare(strict_types=1);

namespace PdfBench\Engines;

use PdfBench\HtmlRenderer;
use PdfBench\PageSetup;
use Symfony\Component\Process\Process;

final class ChromeCli implements HtmlRenderer
{
    public function __construct(private readonly string $binary, private readonly string $workDir)
    {
    }

    public function render(string $html, PageSetup $page): string
    {
        $input = $this->workDir . '/' . bin2hex(random_bytes(8)) . '.html';
        $output = substr($input, 0, -4) . 'pdf';
        file_put_contents($input, $html);
        try {
            (new Process([
                $this->binary,
                '--headless',
                '--no-pdf-header-footer',
                '--user-data-dir=' . $this->workDir . '/profile',
                '--print-to-pdf=' . $output,
                'file://' . $input,
            ]))->mustRun();

            return (string) file_get_contents($output);
        } finally {
            @unlink($input);
            @unlink($output);
        }
    }
}
