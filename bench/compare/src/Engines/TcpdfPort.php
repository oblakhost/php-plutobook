<?php

declare(strict_types=1);

namespace PdfBench\Engines;

use PdfBench\InvoiceRenderer;
use RuntimeException;
use TCPDF;
use TCPDF_FONTS;

/**
 * Draws the invoice with TCPDF's drawing API, because TCPDF's HTML parser
 * cannot lay out the template (flexbox, woff2 fonts). Sizes are in millimetres
 * and font sizes in points, taken from the template's CSS.
 *
 * @phpstan-import-type Invoice from InvoiceRenderer
 * @phpstan-import-type Item from InvoiceRenderer
 * @phpstan-type Rgb array{int, int, int}
 */
final class TcpdfPort implements InvoiceRenderer
{
    private const FONT = 'liberationsans';
    private const BLUE = [0, 73, 255];
    private const INK = [23, 28, 42];
    private const MUTED = [89, 98, 115];
    private const LINE = [220, 225, 233];
    private const WASH = [243, 246, 255];

    private const LEFT = 15.0;
    private const RIGHT = 195.0;
    private const WIDTH = 180.0;
    private const LOGO_WIDTH = 38.0;
    /** A 12pt heading line (line-height 1.25) and its baseline. */
    private const HEADING_HEIGHT = 5.29;
    private const HEADING_BASELINE = 4.11;
    /** Item table: description text width, and the right edge of each amount column's text. */
    private const DESCRIPTION_WIDTH = 68.0;
    private const AMOUNT_RIGHT = [1 => 113.8, 2 => 131.8, 3 => 158.8, 4 => 193.0];
    private const HEADER_HEIGHT = 9.2;
    private const TOTALS_HEIGHT = 14.0;

    /** @var array{'': string, B: string} TCPDF font definition files */
    private array $fonts;
    private float $logoHeight;

    public function __construct(string $fontDir, private readonly string $logoPath, string $cacheDir)
    {
        // TCPDF can't embed a TTF directly: addTTFfont() converts it into a PHP
        // metrics file plus compressed font data, and skips fonts already converted.
        $cacheDir = rtrim($cacheDir, '/') . '/';
        foreach (['' => 'Regular', 'B' => 'Bold'] as $style => $name) {
            $font = TCPDF_FONTS::addTTFfont("$fontDir/LiberationSans-$name.ttf", outpath: $cacheDir);
            if ($font === false) {
                throw new RuntimeException("TCPDF could not convert LiberationSans-$name.ttf");
            }
            $fonts[$style] = $cacheDir . $font . '.php';
        }
        $this->fonts = $fonts;
        $size = getimagesize($logoPath) ?: throw new RuntimeException("Cannot read $logoPath");
        $this->logoHeight = self::LOGO_WIDTH * $size[1] / $size[0];
    }

    /** @param Invoice $invoice */
    public function render(array $invoice): string
    {
        // TCPDF's constructor always turns on a hidden "Powered by TCPDF" link on the
        // last page, and only a subclass can turn it off.
        $pdf = new class () extends TCPDF {
            public function __construct()
            {
                parent::__construct('P', 'mm', 'A4', true, 'UTF-8');
                $this->tcpdflink = false;
            }
        };
        $pdf->setTitle("{$invoice['title']} {$invoice['number']}");
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->setMargins(self::LEFT, 14, 210 - self::RIGHT);
        $pdf->setAutoPageBreak(true, 12);
        $pdf->setCellPadding(0);
        $pdf->AddFont(self::FONT, '', $this->fonts['']);
        $pdf->AddFont(self::FONT, 'B', $this->fonts['B']);
        $pdf->AddPage();

        $this->masthead($pdf, $invoice);
        $this->hero($pdf, $invoice);
        $this->billing($pdf, $invoice);
        $this->items($pdf, $invoice);
        $this->settlement($pdf, $invoice);
        $this->payment($pdf, $invoice);
        $this->footer($pdf, $invoice);

        return $pdf->Output('', 'S');
    }

    /** @param Invoice $invoice */
    private function masthead(TCPDF $pdf, array $invoice): void
    {
        $issuer = $invoice['issuer'];
        $contact = [$issuer['registration'], $issuer['website'], $issuer['email']];
        $top = $pdf->GetY();

        // Two columns pushed against the right margin, each as wide as its longest line.
        $this->font($pdf, 9, '', self::MUTED);
        $width = fn (string $line): float => $pdf->GetStringWidth($line);
        $contactWidth = max(array_map($width, $contact));
        $nameWidth = $pdf->GetStringWidth($issuer['name'], self::FONT, 'B');
        $addressWidth = max([$nameWidth, ...array_map($width, $issuer['address'])]);
        $contactX = self::RIGHT - $contactWidth;
        $addressX = $contactX - 6 - $addressWidth;

        $y = $top;
        foreach ($contact as $line) {
            $y = $this->line($pdf, $contactX, $y, $contactWidth, $line, 'R');
        }
        $this->font($pdf, 9, 'B');
        $bottom = $this->line($pdf, $addressX, $top, $addressWidth, $issuer['name']);
        $this->font($pdf, 9, '', self::MUTED);
        foreach ($issuer['address'] as $line) {
            $bottom = $this->line($pdf, $addressX, $bottom, $addressWidth, $line);
        }
        $bottom = max($bottom, $y, $top + $this->logoHeight);

        $logoY = $top + ($bottom - $top - $this->logoHeight) / 2;
        $pdf->Image($this->logoPath, self::LEFT, $logoY, self::LOGO_WIDTH, $this->logoHeight);
        $this->rule($pdf, $bottom + 4);
        $pdf->setY($bottom + 4.26);
    }

    /** @param Invoice $invoice */
    private function hero(TCPDF $pdf, array $invoice): void
    {
        // Every part is a single line, so the offsets are fixed (from the CSS sizes).
        $top = $pdf->GetY() + 4;

        // Left: the title (31pt, letter-spacing -.04em), then the number and a status pill.
        $this->font($pdf, 31, '', self::INK, 1.05);
        $pdf->setFontSpacing(-0.44);
        $this->line($pdf, self::LEFT - 1.1, $top, 100, $invoice['title']);
        $pdf->setFontSpacing(0);
        $this->font($pdf, 10.5);
        $this->line($pdf, self::LEFT, $top + 13, 100, $invoice['number']);
        $pillX = self::LEFT + $pdf->GetStringWidth($invoice['number'] . ' ') + 2;
        $this->font($pdf, 8, '', self::BLUE);
        $pdf->setFillColorArray(self::WASH);
        $pdf->setCellPaddings(2, 0.5, 2, 0.5);
        $pdf->setXY($pillX, $top + 13.1);
        $pdf->Cell($pdf->GetStringWidth($invoice['status']) + 4, 0, $invoice['status'], align: 'C', fill: true);
        $pdf->setCellPadding(0);

        // Right: the total, with the currency in small type on the same baseline.
        $this->eyebrow($pdf, self::RIGHT - 80, $top + 0.75, 80, $invoice['total_label'], self::BLUE, 'R');
        $this->font($pdf, 11, '', self::MUTED);
        $currency = $this->onBaseline($pdf, self::RIGHT, $top + 15.45, $invoice['currency'], 'R');
        $this->font($pdf, 28, 'B');
        $pdf->setFontSpacing(-0.4);
        $this->onBaseline($pdf, self::RIGHT - $currency - 3.35, $top + 15.45, $invoice['total'], 'R');
        $pdf->setFontSpacing(0);

        $pdf->setY($top + 18 + 4);
    }

    /** @param Invoice $invoice */
    private function billing(TCPDF $pdf, array $invoice): void
    {
        $client = $invoice['client'];
        $top = $pdf->GetY();

        // Left column: who the invoice is for.
        $y = $this->eyebrow($pdf, self::LEFT, $top, 114, $client['heading']);
        $this->font($pdf, 9, 'B', self::INK, 1.45);
        $y = $this->line($pdf, self::LEFT, $y, 114, $client['name']);
        $this->font($pdf, 8.5, '', self::MUTED, 1.45);
        foreach ($client['address'] as $line) {
            $y = $this->line($pdf, self::LEFT, $y, 114, $line);
        }
        $this->font($pdf, 7.5, '', self::MUTED);
        $left = $this->line($pdf, self::LEFT, $y + 1.5, 114, $client['identity']);

        // Right column, 58 mm: label and value rows.
        $x = self::RIGHT - 58;
        $y = $this->eyebrow($pdf, $x, $top, 58, $invoice['details']['heading']);
        foreach ($invoice['details']['rows'] as [$label, $value]) {
            $this->font($pdf, 8, '', self::MUTED);
            $this->line($pdf, $x, $y, 58, $label);
            $this->font($pdf, 8);
            $y = $this->line($pdf, $x, $y, 58, $value, 'R') + 1.5;
        }

        $bottom = max($left, $y) + 4;
        $this->rule($pdf, $bottom);
        $pdf->setY($bottom + 5);
    }

    /** @param Invoice $invoice */
    private function items(TCPDF $pdf, array $invoice): void
    {
        // The heading and the header row stay with the first item.
        $firstRow = isset($invoice['items'][0]) ? $this->itemHeight($pdf, $invoice['items'][0]) : 0;
        $this->startBlock($pdf, 0, self::HEADING_HEIGHT + 2 + self::HEADER_HEIGHT + $firstRow);
        $this->heading($pdf, $invoice['items_heading'], $invoice['items_note']);
        $pdf->setY($pdf->GetY() + 2);
        $this->tableHeader($pdf, $invoice['columns']);

        foreach ($invoice['items'] as $item) {
            $height = $this->itemHeight($pdf, $item);
            if ($this->startBlock($pdf, 0, $height)) {
                $this->tableHeader($pdf, $invoice['columns']);
            }
            $y = $pdf->GetY();
            $this->font($pdf, 9);
            $pdf->MultiCell(self::DESCRIPTION_WIDTH, 0, $item['description'], align: 'L', x: self::LEFT + 2, y: $y + 3);
            $this->font($pdf, 7.5, '', self::MUTED, 1.35);
            $periodY = $pdf->GetY() + 0.8;
            $pdf->MultiCell(self::DESCRIPTION_WIDTH, 0, $item['period'], align: 'L', x: self::LEFT + 2, y: $periodY);
            $amounts = [1 => $item['net'], 2 => $item['vat_rate'], 3 => $item['vat'], 4 => $item['gross']];
            foreach ($amounts as $column => $amount) {
                $this->font($pdf, 9, '', $column === 2 ? self::MUTED : self::INK);
                $this->line($pdf, self::LEFT, $y + 3, self::AMOUNT_RIGHT[$column] - self::LEFT, $amount, 'R');
            }
            $this->rule($pdf, $y + $height);
            $pdf->setY($y + $height);
        }

        // Totals row: label vertically centred, each total with its caption under it.
        $totals = $invoice['totals'];
        if ($this->startBlock($pdf, 0, self::TOTALS_HEIGHT)) {
            $this->tableHeader($pdf, $invoice['columns']);
        }
        $y = $pdf->GetY();
        $pdf->Rect(self::LEFT, $y, self::WIDTH, self::TOTALS_HEIGHT, 'F', [], self::WASH);
        $this->font($pdf, 9, 'B');
        $this->line($pdf, self::LEFT + 2, $y + 4.65, 68, $totals['label']);
        $sums = [
            1 => [$totals['net'], $totals['net_label']],
            3 => [$totals['vat'], $totals['vat_label']],
            4 => [$totals['gross'], $totals['gross_label']],
        ];
        foreach ($sums as $column => [$amount, $caption]) {
            $width = self::AMOUNT_RIGHT[$column] - self::LEFT;
            $this->font($pdf, 9, 'B');
            $this->line($pdf, self::LEFT, $y + 2.5, $width, $amount, 'R');
            $this->font($pdf, 6.7, '', self::MUTED);
            $this->line($pdf, self::LEFT, $y + 7.95, $width, $caption, 'R');
        }
        $this->rule($pdf, $y + self::TOTALS_HEIGHT);
        $pdf->setY($y + self::TOTALS_HEIGHT);
    }

    /** @param list<string> $columns */
    private function tableHeader(TCPDF $pdf, array $columns): void
    {
        $y = $pdf->GetY();
        $pdf->Rect(self::LEFT, $y, self::WIDTH, self::HEADER_HEIGHT, 'F', [], self::WASH);
        $this->rule($pdf, $y, self::BLUE);
        $this->rule($pdf, $y + self::HEADER_HEIGHT);
        $this->font($pdf, 7.5, 'B');
        foreach ($columns as $column => $label) {
            if ($column === 0) {
                $this->line($pdf, self::LEFT + 2, $y + 2.75, self::DESCRIPTION_WIDTH, $label);
            } else {
                $this->line($pdf, self::LEFT, $y + 2.75, self::AMOUNT_RIGHT[$column] - self::LEFT, $label, 'R');
            }
        }
        $pdf->setY($y + self::HEADER_HEIGHT);
    }

    /** @param Item $item */
    private function itemHeight(TCPDF $pdf, array $item): float
    {
        $this->font($pdf, 9);
        $height = $pdf->getStringHeight(self::DESCRIPTION_WIDTH, $item['description']);
        $this->font($pdf, 7.5, '', self::MUTED, 1.35);

        // Padding, description, gap, period, padding and the 1px rule under the row.
        return 3 + $height + 0.8 + $pdf->getStringHeight(self::DESCRIPTION_WIDTH, $item['period']) + 3.26;
    }

    /** @param Invoice $invoice */
    private function settlement(TCPDF $pdf, array $invoice): void
    {
        // 3 mm padding around an 11pt line (5.43 mm, baseline 4.06 mm down).
        $height = 3 + 5.43 + 3;
        $this->startBlock($pdf, 0, $height);
        $y = $pdf->GetY();

        // Laid out from the right; the last row is the balance, in blue.
        $x = self::RIGHT - 2;
        foreach (array_reverse($invoice['settlement']) as $index => [$label, $value]) {
            $this->font($pdf, $index === 0 ? 11 : 8.5, 'B', $index === 0 ? self::BLUE : self::INK);
            $x -= $this->onBaseline($pdf, $x, $y + 3 + 4.06, $value, 'R') + 3;
            $this->font($pdf, 8.5, '', $index === 0 ? self::BLUE : self::MUTED);
            $x -= $this->onBaseline($pdf, $x, $y + 3 + 4.06, $label, 'R') + 6;
        }

        $this->rule($pdf, $y + $height);
        $pdf->setY($y + $height);
    }

    /** @param Invoice $invoice */
    private function payment(TCPDF $pdf, array $invoice): void
    {
        $payment = $invoice['payment'];
        $this->font($pdf, 8, '', self::MUTED);
        $noteHeight = $pdf->getStringHeight(self::WIDTH, $payment['note']);
        $boxHeight = 3 + 3.7 + 1 + 5.44 + 3; // padding, 7.5pt label, gap, 11pt value, padding
        $this->startBlock($pdf, 4, 3 + self::HEADING_HEIGHT + 3 + $boxHeight + 3 + $noteHeight);

        $y = $pdf->GetY();
        $this->rule($pdf, $y, self::BLUE);
        $pdf->setY($y + 3);
        $this->heading($pdf, $payment['heading'], $payment['method']);
        $y = $pdf->GetY() + 3;

        // Shaded box with one column per field; the first column is 1.4 times as wide.
        $pdf->Rect(self::LEFT, $y, self::WIDTH, $boxHeight, 'F', [], self::WASH);
        $fields = $payment['fields'];
        $unit = (self::WIDTH - 8 - 5 * (count($fields) - 1)) / (count($fields) + 0.4);
        $x = self::LEFT + 4;
        foreach ($fields as $index => [$label, $value]) {
            $width = $index === 0 ? 1.4 * $unit : $unit;
            $this->font($pdf, 7.5, '', self::MUTED);
            $this->line($pdf, $x, $y + 3, $width, $label);
            $this->font($pdf, 11, 'B');
            $this->line($pdf, $x, $y + 7.7, $width, $value);
            $x += $width + 5;
        }

        $this->font($pdf, 8, '', self::MUTED);
        $pdf->MultiCell(self::WIDTH, 0, $payment['note'], align: 'L', x: self::LEFT, y: $y + $boxHeight + 3);
    }

    /** @param Invoice $invoice */
    private function footer(TCPDF $pdf, array $invoice): void
    {
        $this->startBlock($pdf, 4, 6.4);
        $y = $pdf->GetY();
        $this->rule($pdf, $y);

        // Spread across the width; the first part in ink, the rest muted.
        $this->font($pdf, 6.8, '', self::MUTED);
        $parts = $invoice['footer'];
        $widths = array_map(fn (string $part): float => $pdf->GetStringWidth($part), $parts);
        $gap = count($parts) > 1 ? (self::WIDTH - array_sum($widths)) / (count($parts) - 1) : 0;
        $x = self::LEFT;
        foreach ($parts as $index => $part) {
            $pdf->setTextColorArray($index === 0 ? self::INK : self::MUTED);
            $this->line($pdf, $x, $y + 3, $widths[$index], $part);
            $x += $widths[$index] + $gap;
        }
    }

    /** A 12pt heading with a muted note on the right, on the same baseline. */
    private function heading(TCPDF $pdf, string $title, string $note): void
    {
        $y = $pdf->GetY();
        $this->font($pdf, 12, 'B');
        $this->onBaseline($pdf, self::LEFT, $y + self::HEADING_BASELINE, $title);
        $this->font($pdf, 8, '', self::MUTED);
        $this->onBaseline($pdf, self::RIGHT, $y + self::HEADING_BASELINE, $note, 'R');
        $pdf->setY($y + self::HEADING_HEIGHT);
    }

    /**
     * Small bold uppercase label, letter-spaced; returns the y under its 2 mm margin.
     *
     * @param Rgb $color
     */
    private function eyebrow(
        TCPDF $pdf,
        float $x,
        float $y,
        float $width,
        string $text,
        array $color = self::MUTED,
        string $align = 'L',
    ): float {
        $this->font($pdf, 7.5, 'B', $color);
        $pdf->setFontSpacing(0.21);
        $y = $this->line($pdf, $x, $y, $width, mb_strtoupper($text), $align);
        $pdf->setFontSpacing(0);

        return $y + 2;
    }

    /** @param Rgb $color */
    private function font(
        TCPDF $pdf,
        float $size,
        string $style = '',
        array $color = self::INK,
        float $lineHeight = 1.4,
    ): void {
        $pdf->setFont(self::FONT, $style, $size);
        $pdf->setTextColorArray($color);
        $pdf->setCellHeightRatio($lineHeight);
    }

    /** Writes one line in a box $width wide, as tall as the line height, and returns the y under it. */
    private function line(TCPDF $pdf, float $x, float $y, float $width, string $text, string $align = 'L'): float
    {
        $pdf->setXY($x, $y);
        $pdf->Cell($width, 0, $text, ln: 1, align: $align);

        return $pdf->GetY();
    }

    /** Writes one line on a baseline, starting at $x, or ending there when $align is 'R'; returns its width. */
    private function onBaseline(TCPDF $pdf, float $x, float $baseline, string $text, string $align = 'L'): float
    {
        $width = $pdf->GetStringWidth($text);
        $pdf->setXY($align === 'R' ? $x - $width : $x, $baseline);
        $pdf->Cell($width, 0, $text, calign: 'L', valign: 'T');

        return $width;
    }

    /** @param Rgb $color */
    private function rule(TCPDF $pdf, float $y, array $color = self::LINE): void
    {
        $pdf->Line(self::LEFT, $y, self::RIGHT, $y, ['width' => 0.26, 'color' => $color]);
    }

    /**
     * Starts a block that must not split across pages: after $margin when it fits on
     * this page, otherwise at the top of a new page. Returns whether it started a page.
     */
    private function startBlock(TCPDF $pdf, float $margin, float $height): bool
    {
        if ($pdf->GetY() + $margin + $height <= $pdf->getPageHeight() - $pdf->getBreakMargin()) {
            $pdf->setY($pdf->GetY() + $margin);

            return false;
        }
        $pdf->AddPage();

        return true;
    }
}
