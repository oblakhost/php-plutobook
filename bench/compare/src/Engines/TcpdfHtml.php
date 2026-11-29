<?php

declare(strict_types=1);

namespace PdfBench\Engines;

use PdfBench\HtmlRenderer;
use PdfBench\PageSetup;
use TCPDF;

final class TcpdfHtml implements HtmlRenderer
{
    public function render(string $html, PageSetup $page): string
    {
        // writeHTML() ignores @page, so the document's paper and margins are set here.
        $pdf = new TCPDF($page->width > $page->height ? 'L' : 'P', 'mm', [$page->width, $page->height]);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->setMargins($page->left, $page->top, $page->right);
        $pdf->setAutoPageBreak(true, $page->bottom);
        $pdf->setFont('dejavusans', '', 10); // Bundled with TCPDF, and covers far more than Latin-1.
        $pdf->AddPage();
        $pdf->writeHTML($html);

        return $pdf->Output('', 'S');
    }
}
