<?php

declare(strict_types=1);

namespace PdfBench;

/**
 * Writes the full RESULTS.md from results.json: `bench.php report`.
 *
 * @phpstan-type Row array{engine: string,
 *     warm: array{times_ms: list<float>, rss_kib: int, peak_kib: int|null, container_kib: int|null,
 *         bytes: int, error: string|null},
 *     cold: array{wall_ms: list<float>, error: string|null},
 *     fidelity: array{pages: int, fonts: list<string>, text: float, missing: list<string>, words?: float,
 *         missingWords?: list<string>}|null,
 *     layout: float|null}
 * @phpstan-type EngineInfo array{id: string, label: string, input: string, needs: string, notes: list<string>,
 *     summary: list<string>,
 *     modules: list<string>, container: string|null, template_changes: string|null,
 *     documents: list<string>|null,
 *     boilerplate: array{files: list<string>, lines: int,
 *         packages: array{count: int, names: list<string>, bytes: int, extensions: list<string>}}}
 * @phpstan-type DocumentResult array{id: string, title: string, about: string, pages: int, html_bytes: int,
 *     results: list<Row>}
 * @phpstan-type Results array{generated: string, settings: array{runs: int, warmup: int, cold: int},
 *     environment: array<string, string>, engines: list<EngineInfo>, documents: list<DocumentResult>}
 */
final class Report
{
    /** @param Results $results */
    public static function markdown(array $results, string $dir): string
    {
        $env = $results['environment'];
        $settings = $results['settings'];
        $grid = Summary::grid($results);
        $documents = $results['documents'];
        $out = [];
        $out[] = sprintf('# PDF engines compared on %d documents', count($documents));
        $out[] = '';
        $out[] = sprintf(
            'Generated %s by `bench/compare/run` on %s. Every engine renders the same self-contained HTML for '
            . 'each document. The reference for each document is the PDF the pinned Gotenberg (Chromium) makes '
            . 'of it with the options WHMCS uses, so Gotenberg matches it by definition. Engines marked *port* '
            . 'rebuild the invoice from its data, because they cannot lay out the HTML; they run on the invoice '
            . 'only.',
            $env['date'] ?? '',
            $env['cpu'] ?? 'this machine',
        );
        $out[] = '';
        $out[] = 'The documents avoid CSS Grid and JavaScript, which PlutoBook does not support yet. The WHMCS '
            . 'invoice\'s own stylesheet uses Grid in 7 rules; its fixture swaps them for flexbox, which Chrome '
            . 'draws the same.';
        $out[] = '';

        $out[] = '## At a glance';
        $out[] = '';
        $out[] = Format::header(
            ['Engine', 'Looks like the reference', 'Text intact (lowest)', 'Words intact (lowest)', 'One PDF, ready',
                'One PDF, cold start', 'Memory (peak)', 'Code you write', 'Composer packages', 'Also needs'],
            ['l', 'l', 'r', 'r', 'r', 'r', 'r', 'l', 'r', 'l'],
        );
        foreach ($results['engines'] as $engine) {
            $stats = Summary::stats($grid[$engine['id']] ?? []);
            $packages = $engine['boilerplate']['packages']['count'];
            $out[] = Format::row([
                Summary::label($engine),
                sprintf('%d of %d documents', $stats['matches'], $stats['documents'])
                    . ($stats['failed'] > 0 ? " ({$stats['failed']} failed)" : ''),
                Format::percent($stats['text']),
                Format::percent($stats['words']),
                Format::ms($stats['warm']),
                Format::ms($stats['cold']),
                Format::bytes($stats['memory_kib'] === null ? null : $stats['memory_kib'] * 1024),
                Summary::code($engine),
                $packages === 0 ? 'none' : (string) $packages,
                $engine['needs'],
            ]);
        }
        $out[] = '';
        $out[] = '- **Looks like the reference**: documents whose layout score is 95% or more. The score compares '
            . 'where ink lands on each page with the reference PDF; below about 50% the layout is broken.';
        $out[] = '- **Text intact**: the share of the reference\'s characters (spaces left out) that `pdftotext` '
            . 'finds in the engine\'s PDF, for its worst document. Missing glyphs ("Ra?un") and dropped text lower '
            . 'it, and so do letters in the wrong case or that a PDF reader can\'t turn back into text ("�"); '
            . 'wrapping and letter spacing don\'t. It counts characters wherever they are, so an amount with two '
            . 'digits swapped (27,00 for 72,00) still counts as intact.';
        $out[] = '- **Words intact**: the share of the reference\'s words, as `pdftotext` separates them at spaces, '
            . 'that it finds in the engine\'s PDF, for its worst document. Each word keeps its letters and digits '
            . 'in order, so a changed amount, a misspelled word or a word split by stray spaces lowers it. Words '
            . 'count wherever they are, so line wrapping and the order of columns don\'t, and a word hyphenated at '
            . 'the end of a line matches it unbroken.';
        $out[] = sprintf(
            '- **One PDF, ready**: the median over documents of each document\'s median time, over %d renders in a '
            . 'process that has already rendered it %d times (browser running, fonts loaded, connection open).',
            $settings['runs'],
            $settings['warmup'],
        );
        $out[] = sprintf(
            '- **One PDF, cold start**: the same median of medians, over %d tries each, of the time from '
            . 'starting a new `php` process until the PDF is on disk, including starting Chrome where needed.',
            $settings['cold'],
        );
        $out[] = '- **Memory**: the largest peak over the documents of the PHP process and everything it '
            . 'started, plus the peak of the engine\'s container over the whole run (cgroup `memory.peak`).';
        $out[] = '- **Code you write**: lines of the adapter in `bench/compare/src/Engines/` (plus the template in '
            . '`bench/compare/templates/` for the Dompdf port), without blank lines and comments.';
        $out[] = '';

        $out[] = '## Time per PDF, engine ready';
        $out[] = '';
        $out[] = self::grid($results, $grid, static fn (array $row): string => Summary::failed($row)
            ? 'failed'
            : Format::ms(Stats::median($row['warm']['times_ms'])));
        $out[] = '## Time per PDF, cold start';
        $out[] = '';
        $out[] = self::grid($results, $grid, static fn (array $row): string => Summary::failed($row)
            ? 'failed'
            : Format::ms(Stats::median($row['cold']['wall_ms'])));
        $out[] = '## Layout compared with the reference';
        $out[] = '';
        $out[] = self::grid($results, $grid, static fn (array $row): string => Format::layout($row['layout']));
        $out[] = '## Text compared with the reference';
        $out[] = '';
        $out[] = self::grid(
            $results,
            $grid,
            static fn (array $row): string => Format::percent($row['fidelity']['text'] ?? null),
        );
        $out[] = '## Words compared with the reference';
        $out[] = '';
        $out[] = self::grid(
            $results,
            $grid,
            static fn (array $row): string => Format::percent($row['fidelity']['words'] ?? null),
        );

        $out[] = '## Code and setup';
        $out[] = '';
        $out[] = Format::header(['Engine', 'Code lines', 'Files', 'Composer packages pulled in', 'PHP modules loaded',
            'PHP extensions the packages declare', 'Also needs'], ['l', 'r', 'l', 'l', 'l', 'l', 'l']);
        foreach ($results['engines'] as $engine) {
            $packages = $engine['boilerplate']['packages'];
            $out[] = Format::row([
                Summary::label($engine),
                (string) $engine['boilerplate']['lines'],
                implode('<br>', array_map(static fn (string $f): string => "`$f`", $engine['boilerplate']['files'])),
                $packages['count'] === 0
                    ? 'none'
                    : sprintf('%d (%s)', $packages['count'], Format::bytes($packages['bytes'])),
                $engine['modules'] === [] ? 'none' : implode(', ', $engine['modules']),
                $packages['extensions'] === [] ? '–' : implode(', ', $packages['extensions']),
                $engine['needs'],
            ]);
        }
        $out[] = '';
        $out[] = 'PHP modules loaded are the ones each engine\'s process starts with on top of a PHP built with '
            . 'dom, iconv, json, openssl and zlib.';
        $out[] = '';

        $out[] = '## The documents';
        $out[] = '';
        $labels = array_column($results['engines'], null, 'id');
        foreach ($documents as $document) {
            $out[] = "### {$document['title']}";
            $out[] = '';
            $out[] = sprintf(
                '%s %d page%s, %s of HTML with its fonts and images inlined.',
                $document['about'],
                $document['pages'],
                $document['pages'] === 1 ? '' : 's',
                Format::bytes($document['html_bytes']),
            );
            $out[] = '';
            $out[] = Format::header(
                ['Engine', 'Layout', 'Text', 'Words', 'Ready: median', 'Ready: 95th percentile', 'Cold: median',
                    'Pages', 'PDF size', 'Used by PHP and what it started'],
                ['l', 'l', 'r', 'r', 'r', 'r', 'r', 'r', 'r', 'r'],
            );
            foreach ($document['results'] as $row) {
                $label = isset($labels[$row['engine']]) ? Summary::label($labels[$row['engine']]) : $row['engine'];
                $warm = $row['warm'];
                $out[] = Format::row(Summary::failed($row) ? [$label, ...array_fill(0, 9, 'failed')] : [
                    $label,
                    Format::layout($row['layout']),
                    Format::percent($row['fidelity']['text'] ?? null),
                    Format::percent($row['fidelity']['words'] ?? null),
                    Format::ms(Stats::median($warm['times_ms'])),
                    Format::ms(Stats::percentile($warm['times_ms'], 95)),
                    Format::ms(Stats::median($row['cold']['wall_ms'])),
                    (string) ($row['fidelity']['pages'] ?? '–'),
                    Format::bytes($warm['bytes']),
                    Format::bytes($warm['peak_kib'] === null ? null : $warm['peak_kib'] * 1024),
                ]);
            }
            $out[] = '';
            foreach ([1, 2] as $page) {
                $image = "contact-{$document['id']}-page-$page.png";
                if (is_file("$dir/$image")) {
                    $out[] = "![Page $page of {$document['title']} from every engine]($image)";
                    $out[] = '';
                }
            }
        }

        $out[] = '## What it took to get each engine working';
        $out[] = '';
        foreach ($results['engines'] as $engine) {
            $out[] = '### ' . Summary::label($engine);
            $out[] = '';
            foreach ($engine['notes'] as $note) {
                $out[] = "- $note";
            }
            foreach ($documents as $document) {
                foreach ($document['results'] as $row) {
                    if ($row['engine'] !== $engine['id']) {
                        continue;
                    }
                    foreach (array_filter([$row['warm']['error'], $row['cold']['error']]) as $error) {
                        $out[] = "- Failed on the {$document['title']}: " . Format::reason($error);
                    }
                }
            }
            $out[] = '';
        }

        $out = [...$out, ...self::method($env)];

        return implode("\n", $out) . "\n";
    }

    /**
     * How the numbers were made, the machine and versions, and how to reproduce them.
     *
     * @param array<string, string> $env
     * @return list<string>
     */
    public static function method(array $env): array
    {
        $out = [];
        $out[] = '## How it was measured';
        $out[] = '';
        $out[] = '- Each engine runs in its own fresh `php` process that loads only the PHP modules it needs, so no '
            . 'engine shares memory, caches or a browser with another. Engines run one after another; the load '
            . 'average when the run started is in the table below.';
        $out[] = sprintf(
            '- Cold starts leave out starting the Gotenberg container (%s until its health check answered): it '
            . 'runs as a service before the first PDF. Chromium inside it starts with the first PDF, which falls '
            . 'in the untimed warm-up renders. Cold starts include starting Chrome for the chrome-php engine.',
            $env['gotenberg start'] ?? 'not measured',
        );
        $out[] = sprintf(
            '- wkhtmltopdf runs inside a container through `%s exec`, which adds about %s to each of its renders.',
            $env['container engine'] ?? 'docker',
            $env['container exec overhead'] ?? 'not measured',
        );
        $out[] = '- wkhtmltopdf, mPDF and TCPDF\'s `writeHTML()` don\'t take the paper size and margins from '
            . '`@page`, so they get each document\'s from its `document.json`. Dompdf, mPDF and TCPDF use the '
            . 'Unicode fonts they ship with for text the documents\' own fonts can\'t give them.';
        $out[] = '- The layout score rasterizes up to eight pages of both PDFs in grey at 30 dpi and treats pixels '
            . 'darker than 200/255 as ink. It is the F1 score of the two ink sets, where a pixel matches when the '
            . 'other PDF has ink within one pixel (about 0.85 mm). A missing page counts as blank.';
        $out[] = '- PHP runs without opcache for every engine. With opcache, as under PHP-FPM, the pure-PHP '
            . 'libraries would skip compiling their code on each cold start, so their cold numbers are '
            . 'pessimistic. Warm numbers are unaffected.';
        $out[] = '';
        $out[] = Format::header(['', 'Detail'], ['l', 'l']);
        foreach ($env as $name => $value) {
            $out[] = Format::row([$name, $value]);
        }
        $out[] = '';
        $out[] = '## Reproduce';
        $out[] = '';
        $out = [...$out, ...self::reproduce($env)];
        $out[] = '';

        return $out;
    }

    /**
     * The commands that repeat a run with the same PHP version.
     *
     * @param array<string, string> $env
     * @return list<string>
     */
    public static function reproduce(array $env): array
    {
        $version = preg_match('/^\d+\.\d+\.\d+/', $env['php'] ?? '', $match) === 1 ? $match[0] : '8.4.28';

        return [
            '```sh',
            "scripts/build-php $version && scripts/build-plutobook && scripts/build-extension $version",
            "bench/compare/setup $version",
            "bench/compare/run $version --save --docs",
            '```',
        ];
    }

    /**
     * A table with one row per engine and one column per document.
     *
     * @param Results $results
     * @param array<string, array<string, Row>> $grid
     * @param \Closure(Row): string $cell
     */
    public static function grid(array $results, array $grid, \Closure $cell): string
    {
        $titles = array_column($results['documents'], 'title');
        $lines = [Format::header(['Engine', ...$titles], ['l', ...array_fill(0, count($titles), 'r')])];
        foreach ($results['engines'] as $engine) {
            $cells = [Summary::label($engine)];
            foreach ($results['documents'] as $document) {
                $row = $grid[$engine['id']][$document['id']] ?? null;
                $cells[] = match (true) {
                    $row === null => '',
                    Summary::failed($row) => 'failed',
                    default => $cell($row),
                };
            }
            $lines[] = Format::row($cells);
        }

        return implode("\n", $lines) . "\n";
    }
}
