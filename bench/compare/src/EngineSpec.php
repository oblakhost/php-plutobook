<?php

declare(strict_types=1);

namespace PdfBench;

use Closure;

/** One engine variant in the comparison and what the report says about it. */
final class EngineSpec
{
    /**
     * @param 'html'|'invoice' $input what the renderer takes: the fixture HTML or invoice.json
     * @param list<string> $files adapter and template files, relative to bench/compare, counted as boilerplate
     * @param list<string> $packages Composer packages the adapter requires directly
     * @param list<'mbstring'|'gd'|'curl'|'sockets'|'plutobook'> $modules PHP modules its process loads
     * @param string $needs what has to be installed or running besides PHP code
     * @param list<string> $notes setup steps and problems met while building the bench
     * @param Closure(): (HtmlRenderer|InvoiceRenderer) $make
     * @param string|null $container the container the engine runs in, whose memory is measured too
     * @param string|null $templateChanges changes the shared fixture needed for this engine
     * @param list<string>|null $documents the documents it renders, or null for every document
     * @param list<string> $summary the same findings in a few plain sentences, for the public docs page
     */
    public function __construct(
        public readonly string $id,
        public readonly string $label,
        public readonly string $input,
        public readonly array $files,
        public readonly array $packages,
        public readonly array $modules,
        public readonly string $needs,
        public readonly array $notes,
        public readonly Closure $make,
        public readonly ?string $container = null,
        public readonly ?string $templateChanges = null,
        public readonly ?array $documents = null,
        public readonly array $summary = [],
    ) {
    }
}
