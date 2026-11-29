<?php

declare(strict_types=1);

namespace PdfBench\Engines;

use PdfBench\HtmlRenderer;
use PdfBench\PageSetup;
use PlutoBook\Document;

final class PlutoBook implements HtmlRenderer
{
    public function render(string $html, PageSetup $page): string
    {
        $document = new Document();
        $document->loadHtml($html);

        return $document->toPdf();
    }
}
