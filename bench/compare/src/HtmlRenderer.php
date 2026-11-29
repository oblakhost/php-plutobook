<?php

declare(strict_types=1);

namespace PdfBench;

/** Turns a finished HTML document into PDF bytes. */
interface HtmlRenderer
{
    /**
     * $page repeats the document's @page size and margins, for engines that can't read @page.
     * Engines that read @page ignore it.
     */
    public function render(string $html, PageSetup $page): string;
}
