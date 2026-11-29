<?php

declare(strict_types=1);

namespace PdfBench;

/**
 * A document's paper size and margins in millimetres, the same values as its @page rule. Engines that
 * read @page ignore it; wkhtmltopdf and TCPDF's writeHTML() need it passed in.
 */
final class PageSetup
{
    public function __construct(
        public readonly float $width,
        public readonly float $height,
        public readonly float $top,
        public readonly float $right,
        public readonly float $bottom,
        public readonly float $left,
    ) {
    }

    public static function a4(): self
    {
        return new self(210, 297, 15, 15, 15, 15);
    }
}
