<?php

declare(strict_types=1);

namespace PdfBench\Engines;

use Dompdf\Dompdf;
use Dompdf\Options;
use PdfBench\InvoiceRenderer;

/**
 * Renders the invoice data through a template written for Dompdf.
 *
 * @phpstan-import-type Invoice from InvoiceRenderer
 */
final class DompdfPort implements InvoiceRenderer
{
    private const TEMPLATE = __DIR__ . '/../../templates/dompdf-invoice.phtml';

    private Options $options;

    public function __construct(private string $fontDir, private string $logoPath, string $cacheDir)
    {
        $this->options = new Options([
            'chroot' => [$fontDir, dirname($logoPath)],
            'fontDir' => $cacheDir,
            'fontCache' => $cacheDir,
            'isRemoteEnabled' => false,
            // Dompdf multiplies line-height by the font's height (ascent + descent + line gap,
            // 1.15 em for Liberation Sans) times this ratio; 1 / 1.15 makes CSS line-heights exact.
            'fontHeightRatio' => 1 / 1.15,
        ]);
    }

    /** @param Invoice $invoice */
    public function render(array $invoice): string
    {
        $dompdf = new Dompdf($this->options);
        $dompdf->loadHtml($this->html($invoice));
        $dompdf->render();

        return (string) $dompdf->output();
    }

    /** @param Invoice $invoice */
    private function html(array $invoice): string
    {
        $fontDir = $this->fontDir;
        $logo = $this->logoPath;
        ob_start();
        try {
            require self::TEMPLATE;

            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }
}
