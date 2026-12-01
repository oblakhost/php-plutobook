<?php

declare(strict_types=1);

namespace PdfBench;

/**
 * Writes docs/benchmarks.md, the public summary of a run: `bench.php docs`. Every number and every
 * comparison sentence comes from results.json, so the page stays true when it is regenerated.
 *
 * @phpstan-import-type Results from Report
 * @phpstan-import-type EngineInfo from Report
 * @phpstan-import-type EngineStats from Summary
 */
final class DocsPage
{
    private const REPOSITORY = 'https://github.com/oblakhost/php-plutobook';
    private const RESULTS_URL = self::REPOSITORY . '/blob/master/bench/compare/results/RESULTS.md';
    private const BENCH_URL = self::REPOSITORY . '/tree/master/bench/compare';
    private const CHROME_ENGINES = ['gotenberg', 'chrome-php', 'chrome-cli'];

    /** @param Results $results */
    public static function markdown(array $results): string
    {
        $env = $results['environment'];
        $grid = Summary::grid($results);
        $count = count($results['documents']);
        /** @var array<string, EngineStats> $stats */
        $stats = [];
        foreach ($results['engines'] as $engine) {
            $stats[$engine['id']] = Summary::stats($grid[$engine['id']] ?? []);
        }
        $out = [];
        $out[] = '# Benchmarks';
        $out[] = '';
        $out[] = sprintf(
            'How does PlutoBook compare with the other ways PHP apps make PDFs? We rendered %d everyday '
            . 'documents, from an invoice to a shipping label, with PlutoBook, Gotenberg, Chrome, wkhtmltopdf, '
            . 'Dompdf, mPDF and TCPDF, and compared each PDF with the one Chrome makes. The numbers below come '
            . 'from one run on %s (%s). You can [repeat the run](%s) with a few commands.',
            $count,
            $env['date'] ?? '',
            $env['cpu'] ?? 'one machine',
            self::BENCH_URL,
        );
        $out[] = '';
        $out[] = '## In short';
        $out[] = '';
        foreach (self::findings($results, $stats, $count) as $finding) {
            $out[] = "- $finding";
        }
        $out[] = '';
        $out[] = '## What was left out';
        $out[] = '';
        $out[] = 'PlutoBook doesn\'t support CSS Grid or JavaScript yet (see [Limitations](limitations.md)), so the '
            . 'documents don\'t use them. Everything else in them is ordinary CSS for print: flexbox, tables, '
            . 'running headers and footers, page numbers, web fonts, SVG, gradients and right-to-left text. They were '
            . 'written for Chrome and not adjusted for any engine, so where an engine falls short, its notes below '
            . 'say why. The invoice is the one Oblak\'s WHMCS sends, with its 7 Grid rules swapped for flexbox.';
        $out[] = '';
        $out[] = sprintf(
            'The reference for each document is the PDF that %s makes of it, with the options WHMCS uses. So '
            . 'Gotenberg matches the reference by definition. The two other Chrome engines use the Chrome installed '
            . 'on the test machine, and match it on their own.',
            $env['reference'] ?? 'Gotenberg\'s Chromium',
        );
        $out[] = '';

        $out[] = '## Summary';
        $out[] = '';
        $out[] = Format::header(
            ['Engine', 'Looks like Chrome', 'Letters intact', 'One PDF, ready', 'From a cold start', 'Memory',
                'Code you write'],
            ['l', 'l', 'r', 'r', 'r', 'r', 'r'],
        );
        $changes = [];
        foreach ($results['engines'] as $engine) {
            $s = $stats[$engine['id']];
            $out[] = Format::row([
                Summary::label($engine),
                sprintf('%d of %d', $s['matches'], $s['documents']),
                Format::percent($s['text']),
                Format::ms($s['warm']),
                Format::ms($s['cold']),
                Format::bytes($s['memory_kib'] === null ? null : $s['memory_kib'] * 1024),
                $engine['boilerplate']['lines'] . ' lines' . ($engine['template_changes'] === null ? '' : ' *'),
            ]);
            if ($engine['template_changes'] !== null) {
                $changes[] = "{$engine['label']} also needed {$engine['template_changes']}.";
            }
        }
        $out[] = '';
        $out[] = '- **Looks like Chrome**: documents whose pages match the Chrome reference closely (a layout score '
            . 'of 95% or more, see below).';
        $out[] = '- **Letters intact**: how many of the reference\'s letters, digits and signs come out of the PDF '
            . 'as text, on the engine\'s worst document, counted wherever they are. Missing or wrong letters lower '
            . 'it; so do letters a PDF reader can\'t turn back into text, and letters in the wrong case. It doesn\'t '
            . 'check that words and amounts keep their letters in order: 27,00 in place of 72,00 still counts as '
            . 'intact.';
        $out[] = '- **One PDF, ready**: the typical time per document once the engine is loaded. **From a cold '
            . 'start**: a new PHP process that loads the engine, starts Chrome if it needs one, and writes one '
            . 'PDF.';
        $out[] = '- **Memory**: the most that PHP, everything it started and the engine\'s container used at once.';
        $out[] = '- **Code you write**: the lines in each engine\'s adapter. Engines marked *port* draw the invoice '
            . 'from its data instead of the HTML, and ran on the invoice only.';
        foreach ($changes as $change) {
            $out[] = "- \\* $change";
        }
        $out[] = '';

        $out[] = '## Time per document';
        $out[] = '';
        $out[] = 'The median time for one PDF once the engine is loaded.';
        $out[] = '';
        $out[] = Report::grid($results, $grid, static fn (array $row): string => Summary::failed($row)
            ? 'failed'
            : Format::ms(Stats::median($row['warm']['times_ms'])));
        $out[] = '## How close each PDF is to Chrome\'s';
        $out[] = '';
        $out[] = 'The layout score compares where ink lands on each page with Chrome\'s PDF. 100% is identical, '
            . '95% or more looks the same to a reader, and below about 50% the layout is broken.';
        $out[] = '';
        $out[] = Report::grid($results, $grid, static fn (array $row): string => Format::layout($row['layout']));

        $out[] = '## The documents';
        $out[] = '';
        $out[] = 'Each picture shows the first page from Chrome (the reference) and from every engine.';
        $out[] = '';
        foreach ($results['documents'] as $document) {
            $out[] = "### {$document['title']}";
            $out[] = '';
            $out[] = $document['about'];
            $out[] = '';
            $out[] = "![First page of the {$document['title']} from every engine](assets/benchmarks/"
                . "{$document['id']}.webp)";
            $out[] = '';
        }

        $out[] = '## What each engine needs';
        $out[] = '';
        foreach ($results['engines'] as $engine) {
            $out[] = '### ' . Summary::label($engine);
            $out[] = '';
            $out[] = "- Needs {$engine['needs']}.";
            foreach ($engine['summary'] as $line) {
                $out[] = "- $line";
            }
            foreach ($results['documents'] as $document) {
                foreach ($document['results'] as $row) {
                    if ($row['engine'] === $engine['id'] && $row['warm']['error'] !== null) {
                        $out[] = "- Failed on the {$document['title']}: " . Format::reason($row['warm']['error']);
                    }
                }
            }
            $out[] = '';
        }
        $out[] = sprintf(
            'The [full results](%s) have every number, the memory of each engine, pictures of the second pages '
            . 'and detailed notes on setting each engine up.',
            self::RESULTS_URL,
        );
        $out[] = '';

        $out[] = '## How it was measured';
        $out[] = '';
        $out[] = sprintf(
            'Each engine ran in its own PHP process and rendered each document %d times after %d untimed renders; '
            . 'cold starts are the median of %d new processes per document. Results depend on the machine, so '
            . 'compare engines with each other rather than reading the times as absolute.',
            $results['settings']['runs'],
            $results['settings']['warmup'],
            $results['settings']['cold'],
        );
        $out[] = '';
        $out[] = sprintf(
            '- Cold starts leave out starting the Gotenberg container (%s until it answered): it runs as a service '
            . 'before the first PDF. Chromium inside it starts with the first PDF, which falls in the untimed '
            . 'warm-up renders. For chrome-php, cold starts include starting Chrome.',
            $env['gotenberg start'] ?? 'not measured',
        );
        $out[] = sprintf(
            '- wkhtmltopdf ran inside a container through `%s exec`, which adds about %s to each of its PDFs.',
            $env['container engine'] ?? 'docker',
            $env['container exec overhead'] ?? 'not measured',
        );
        $out[] = '- PHP ran without opcache. With opcache, as under PHP-FPM, the pure-PHP libraries would skip '
            . 'compiling their code on each cold start, so their cold-start times are on the slow side.';
        $out[] = '';
        $out[] = Format::header(['', 'Detail'], ['l', 'l']);
        foreach ($env as $name => $value) {
            if (!in_array($name, ['gotenberg start', 'container exec overhead', 'load average at start'], true)) {
                $out[] = Format::row([$name, $value]);
            }
        }
        $out[] = '';
        $out[] = 'To repeat the run on your machine, from a checkout of this repository:';
        $out[] = '';
        $out = [...$out, ...Report::reproduce($env)];
        $out[] = '';
        $out[] = 'The documents use fonts from [Fontsource](https://fontsource.org) under the SIL Open Font License: '
            . 'Inter, Bricolage Grotesque, Noto Sans, Noto Sans Arabic, Noto Sans Devanagari, Barlow Condensed, '
            . 'JetBrains Mono, IBM Plex Sans, IBM Plex Mono and Source Serif 4. The invoice embeds Liberation Sans, '
            . 'also under the SIL Open Font License.';
        $out[] = '';

        return implode("\n", $out);
    }

    /**
     * Plain sentences that compare the engines, built only from the numbers.
     *
     * @param Results $results
     * @param array<string, EngineStats> $stats
     * @return list<string>
     */
    private static function findings(array $results, array $stats, int $count): array
    {
        $engines = array_column($results['engines'], null, 'id');
        $name = static fn (string $id): string => isset($engines[$id]) ? $engines[$id]['label'] : $id;
        $findings = [];
        if (isset($stats['plutobook'])) {
            $p = $stats['plutobook'];
            $findings[] = sprintf(
                'PlutoBook\'s PDFs look like Chrome\'s on %d of %d documents%s; *What each engine needs* lists '
                . 'the differences we found. Once loaded, it takes %s per PDF%s.',
                $p['matches'],
                $count,
                $p['text'] !== null && $p['text'] < 0.99
                    ? sprintf(', and on its worst document %s of the letters are intact', Format::percent($p['text']))
                    : '',
                Format::ms($p['warm']),
                self::against($stats, ['chrome-php', 'gotenberg'], $name),
            );
        }
        $perfect = [];
        $broken = [];
        foreach ($results['engines'] as $engine) {
            $s = $stats[$engine['id']];
            if ($engine['input'] !== 'html' || $engine['id'] === 'plutobook') {
                continue;
            }
            if (in_array($engine['id'], self::CHROME_ENGINES, true)) {
                if ($s['matches'] === $s['documents'] && $s['documents'] > 0) {
                    $perfect[] = $engine['label'];
                }
            } elseif ($s['matches'] === 0) {
                $broken[] = $engine['label'];
            }
        }
        if ($perfect !== []) {
            $findings[] = self::sentenceList($perfect) . ' match Chrome on every document, as they use Chrome; '
                . 'they need Chrome or a Chrome service next to PHP.';
        }
        if ($broken !== []) {
            $findings[] = self::sentenceList($broken) . ' didn\'t look like Chrome on any document: they can\'t '
                . 'lay out flexbox, and some can\'t load web fonts.';
        }
        foreach ($results['engines'] as $engine) {
            $s = $stats[$engine['id']];
            if ($engine['input'] === 'invoice' && $s['matches'] > 0) {
                $findings[] = sprintf(
                    'Rewritten by hand for %s, the invoice looks right and takes %s per PDF, but the rewrite is '
                    . '%d lines of code for that one document.',
                    strtok($engine['label'], ' '),
                    Format::ms($s['warm']),
                    $engine['boilerplate']['lines'],
                );
            }
        }

        return $findings;
    }

    /**
     * @param array<string, EngineStats> $stats
     * @param list<string> $ids
     * @param \Closure(string): string $name
     */
    private static function against(array $stats, array $ids, \Closure $name): string
    {
        $parts = [];
        foreach ($ids as $id) {
            if (isset($stats[$id]) && !is_nan($stats[$id]['warm'])) {
                $parts[] = Format::ms($stats[$id]['warm']) . ' for ' . $name($id);
            }
        }

        return $parts === [] ? '' : ', against ' . self::sentenceList($parts);
    }

    /** @param list<string> $items */
    private static function sentenceList(array $items): string
    {
        if (count($items) < 2) {
            return implode('', $items);
        }
        $last = array_pop($items);

        return implode(', ', $items) . ' and ' . $last;
    }
}
