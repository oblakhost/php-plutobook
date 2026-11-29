<?php

declare(strict_types=1);

namespace PdfBench\Engines;

use Mpdf\Mpdf;
use Mpdf\Output\Destination;
use PdfBench\HtmlRenderer;
use PdfBench\PageSetup;

final class MpdfHtml implements HtmlRenderer
{
    public function __construct(private readonly string $tempDir)
    {
    }

    public function render(string $html, PageSetup $page): string
    {
        $mpdf = new Mpdf([
            'tempDir' => $this->tempDir,
            // mPDF prints on A4 whatever the @page rule says, so the document's paper and margins are set here.
            'format' => [$page->width, $page->height],
            'margin_top' => $page->top,
            'margin_right' => $page->right,
            'margin_bottom' => $page->bottom,
            'margin_left' => $page->left,
            // Pick mPDF's bundled fonts by script and language, for text beyond Latin.
            'autoScriptToLang' => true,
            'autoLangToFont' => true,
        ]);
        $mpdf->WriteHTML($html);
        $pdf = $mpdf->Output('', Destination::STRING_RETURN);

        return is_string($pdf) ? $pdf : throw new \UnexpectedValueException('mPDF returned no PDF');
    }
}
