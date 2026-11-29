<?php

declare(strict_types=1);

namespace PdfBench\Engines;

use Dompdf\Dompdf;
use PdfBench\HtmlRenderer;
use PdfBench\PageSetup;

final class DompdfHtml implements HtmlRenderer
{
    public function __construct(private readonly string $fontCache)
    {
    }

    public function render(string $html, PageSetup $page): string
    {
        $dompdf = new Dompdf(['fontDir' => $this->fontCache, 'fontCache' => $this->fontCache]);
        // The generic families are the core PDF fonts, which stop at Latin-1. DejaVu ships with Dompdf.
        $fonts = $dompdf->getFontMetrics();
        $generics = ['sans-serif' => 'dejavu sans', 'serif' => 'dejavu serif', 'monospace' => 'dejavu sans mono'];
        foreach ($generics as $generic => $dejavu) {
            $fonts->setFontFamily($generic, $fonts->getFamily($dejavu));
        }
        $dompdf->loadHtml($html);
        $dompdf->render();

        return (string) $dompdf->output();
    }
}
