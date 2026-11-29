<?php

declare(strict_types=1);

namespace PdfBench;

/** One benchmark document: its source folder, what it tests and its page setup. */
final class Document
{
    /**
     * @param string $dir the folder under bench/compare/documents/
     * @param string $source the HTML file to build: the folder's index.html, or an already self-contained file
     */
    public function __construct(
        public readonly string $id,
        public readonly string $title,
        public readonly string $about,
        public readonly string $dir,
        public readonly string $source,
        public readonly PageSetup $page,
    ) {
    }
}
