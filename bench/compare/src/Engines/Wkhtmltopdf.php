<?php

declare(strict_types=1);

namespace PdfBench\Engines;

use Knp\Snappy\Pdf;
use PdfBench\HtmlRenderer;
use PdfBench\PageSetup;

final class Wkhtmltopdf implements HtmlRenderer
{
    private readonly Pdf $snappy;

    public function __construct(string $binary, string $tempDir)
    {
        $this->snappy = new Pdf($binary);
        $this->snappy->setTemporaryFolder($tempDir);
    }

    public function render(string $html, PageSetup $page): string
    {
        // wkhtmltopdf ignores @page, so the document's paper and margins are passed as options.
        return $this->snappy->getOutputFromHtml($html, [
            'page-width' => "{$page->width}mm",
            'page-height' => "{$page->height}mm",
            'margin-top' => "{$page->top}mm",
            'margin-right' => "{$page->right}mm",
            'margin-bottom' => "{$page->bottom}mm",
            'margin-left' => "{$page->left}mm",
            'print-media-type' => true,
        ]);
    }
}
