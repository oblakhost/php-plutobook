<?php

declare(strict_types=1);

namespace PdfBench;

/**
 * Checks the bench's own measuring code: `bench.php selftest`.
 *
 * @phpstan-import-type Results from Report
 */
final class SelfTest
{
    /** @var list<string> */
    private array $failures = [];

    private const TESTS = [
        'countsCodeLinesOnly',
        'countsThePlutoBookAdapter',
        'followsComposerRequirements',
        'findsEveryStringInTheReference',
        'reportsMissingStrings',
        'scoresWordsWithTheirLettersInOrder',
        'disclosesTheGridSwapAndPlutoBookConstraints',
        'givesThePortsALogoWithoutAlpha',
        'reportsFailedEnginesWithoutNumbers',
        'writesADocsPageFromTheResults',
        'describesTheMethodAccurately',
        'scoresAnUnreadablePdfAsAFailure',
        'writesThePdfBeforeClosingTheEngine',
        'loadsOnlyTheModulesAnEngineNeeds',
        'killsTheWholeProcessGroupOnTimeout',
        'skipsColdRunsAfterAWarmFailure',
        'scoresLayoutsThatShareNoInk',
        'takesTheMiddleOfAnEvenCount',
        'statesFailuresInPlainWords',
        'saysGotenbergMadeTheReference',
        'usesPlainSummariesOnTheDocsPage',
        'leavesOutPerDocumentContainerMemory',
        'givesDompdfAUnicodeFontForGenericFamilies',
        'givesMpdfTheDocumentsPaper',
        'buildsSelfContainedDocuments',
        'refusesDocumentsWithMissingFiles',
        'readsEachDocumentsPageSetup',
    ];

    public static function run(Env $env): int
    {
        $test = new self();
        foreach (self::TESTS as $name) {
            try {
                $test->$name($env);
            } catch (\Throwable $e) {
                $test->failures[] = "$name: " . $e::class . ': ' . $e->getMessage();
            }
        }
        foreach ($test->failures as $failure) {
            fwrite(STDERR, "FAIL $failure\n");
        }
        echo $test->failures === [] ? "selftest ok\n" : '';

        return $test->failures === [] ? 0 : 1;
    }

    private function countsCodeLinesOnly(Env $env): void
    {
        $file = $env->scratch('selftest') . '/sample.php';
        file_put_contents($file, "<?php\n\n// comment\n/**\n * doc\n */\n\$a = 1; // trailing\n#[Attr]\n\n");
        $this->same(3, Boilerplate::lines([$file]), 'code lines of a sample with comments and blanks');
    }

    private function countsThePlutoBookAdapter(Env $env): void
    {
        $lines = Boilerplate::lines([$env->benchDir . '/src/Engines/PlutoBook.php']);
        $this->check($lines > 0 && $lines <= 15, "PlutoBook adapter is 1 to 15 code lines, got $lines");
    }

    private function followsComposerRequirements(Env $env): void
    {
        $dompdf = Boilerplate::packages($env->benchDir, ['dompdf/dompdf']);
        $this->check(in_array('masterminds/html5', $dompdf['names'], true), 'dompdf pulls in masterminds/html5');
        $this->check(in_array('mbstring', $dompdf['extensions'], true), 'dompdf needs mbstring');
        $this->check($dompdf['bytes'] > 100_000, 'dompdf packages take disk space');
        $none = Boilerplate::packages($env->benchDir, []);
        $this->same(0, $none['count'], 'no packages for no requirements');
    }

    private function findsEveryStringInTheReference(Env $env): void
    {
        $reference = $env->root . '/tests/fixtures/invoices/rsd-server-maintenance.pdf';
        $result = Fidelity::check($reference, $reference);
        $this->same(2, $result['pages'], 'reference pages');
        $this->same(1.0, $result['text'], 'text score of the reference against itself');
        $this->same([], $result['missing'], 'characters missing from the reference');
        $this->check(in_array('LiberationSans', $result['fonts'], true), 'reference embeds LiberationSans');
        $this->same(1.0, Fidelity::layout($reference, $reference), 'layout score of the reference against itself');
    }

    private function reportsMissingStrings(Env $env): void
    {
        $document = new \PlutoBook\Document();
        $document->loadHtml('<p>Hello</p>');
        $file = $env->scratch('selftest') . '/hello.pdf';
        $document->writeToFile($file);
        $reference = $env->root . '/tests/fixtures/invoices/rsd-server-maintenance.pdf';
        $result = Fidelity::check($file, $reference);
        $this->check($result['text'] < 0.02, "text score of an unrelated PDF is below 2%, got {$result['text']}");
        $this->same(8, count($result['missing']), 'missing characters are listed, at most 8');
        $score = Fidelity::layout($file, $reference);
        $this->check($score < 0.05, "layout score of an unrelated PDF is below 0.05, got $score");
        $split = $env->scratch('selftest') . '/split.pdf';
        $document->loadHtml('<p>Ra čun</p>');
        $document->writeToFile($split);
        $this->check(Fidelity::text($split, $file) === 0.0, '"Ra čun" shares no character with "Hello"');
    }

    private function scoresWordsWithTheirLettersInOrder(Env $env): void
    {
        $dir = $env->scratch('selftest');
        $render = static function (string $name, string $html) use ($dir): string {
            $document = new \PlutoBook\Document();
            $document->loadHtml($html);
            $document->writeToFile("$dir/$name.pdf");

            return "$dir/$name.pdf";
        };
        $amount = $render('amount', '<p>Hosting 72,00 EUR</p>');
        $swapped = $render('swapped', '<p>Hosting 27,00 EUR</p>');
        $this->same(1.0, Fidelity::text($swapped, $amount), 'text score of an amount with two digits swapped');
        $result = Fidelity::check($swapped, $amount);
        $this->same(round(2 / 3, 4), $result['words'], 'word score of an amount with two digits swapped');
        $this->same(['72,00'], $result['missingWords'], 'the amount with swapped digits is listed');

        $fee = $render('negative-fee', '<p>Fee -72,00 deposit 10,00 EUR</p>');
        $deposit = $render('negative-deposit', '<p>Fee 72,00 deposit -10,00 EUR</p>');
        $result = Fidelity::check($deposit, $fee);
        $this->same(1.0, $result['text'], 'moving a minus sign keeps every character');
        $this->same(0.6, $result['words'], 'moving a minus sign changes both amounts');
        $this->same(['-72,00', '10,00'], $result['missingWords'], 'both original amounts are missing');

        $words = 'Hosting renewal for cedar-studio.example, twelve months from the date of this invoice';
        $line = $render('line', "<p>$words</p>");
        $wrapped = $render('wrapped', "<p style=\"width: 22mm\">$words</p>");
        $lines = substr_count(trim((string) shell_exec('pdftotext ' . escapeshellarg($wrapped) . ' -')), "\n");
        $this->check($lines >= 4, "the narrow paragraph wraps onto several lines, got " . ($lines + 1));
        $this->same(1.0, Fidelity::words($wrapped, $line), 'word score of the same paragraph wrapped');
        $this->same(1.0, Fidelity::words($line, $wrapped), 'word score of the paragraph unwrapped');
        $hyphenated = $render('hyphenated', '<p>The agree-<br>ment ends</p>');
        $joined = $render('joined', '<p>The agreement ends</p>');
        $this->same(1.0, Fidelity::words($hyphenated, $joined), 'word score of a word hyphenated at a line end');
    }

    private function disclosesTheGridSwapAndPlutoBookConstraints(Env $env): void
    {
        $markdown = Report::markdown(self::sampleResults(), $env->workDir);
        $intro = explode('## At a glance', $markdown)[0];
        $this->check(str_contains($intro, 'CSS Grid'), 'the report intro says the fixture swaps CSS Grid for flexbox');
        $plutobook = Registry::engines($env)['plutobook'];
        $notes = implode(' ', $plutobook->notes);
        $this->check(str_contains($notes, 'Grid'), 'PlutoBook notes mention that it cannot lay out Grid');
        $this->check(str_contains($notes, 'PHP minor version'), 'PlutoBook notes mention matching the PHP version');
        $this->check($plutobook->templateChanges !== null, 'PlutoBook declares its template changes');
        $this->check(str_contains($markdown, '7 CSS Grid rules'), 'the code column shows the template changes');
    }

    private function givesThePortsALogoWithoutAlpha(Env $env): void
    {
        $png = (string) file_get_contents($env->benchDir . '/' . Registry::PORT_LOGO);
        $this->same(2, ord($png[25] ?? "\0"), 'PNG colour type of the ports\' logo (2 = RGB without alpha)');
    }

    private function reportsFailedEnginesWithoutNumbers(Env $env): void
    {
        $markdown = Report::markdown(self::sampleResults(), $env->workDir);
        $rows = array_filter(explode("\n", $markdown), static fn (string $l): bool => str_starts_with($l, '| Broken'));
        $documentRow = (string) end($rows);
        $this->check(str_contains($documentRow, 'failed'), "a failed engine's row says failed: $documentRow");
        $this->check(!str_contains($documentRow, ' ms'), "a failed engine's row has no timings: $documentRow");
        $this->check(preg_match('/^(====|Output:)/m', $markdown) === 0, 'error output cannot break the Markdown');
        $this->check(
            str_contains($markdown, '- Failed on the Invoice: RuntimeException: boom'),
            'first error line in the notes',
        );
    }

    private function writesADocsPageFromTheResults(Env $env): void
    {
        $page = DocsPage::markdown(self::sampleResults());
        $this->check(str_starts_with($page, '# Benchmarks'), 'the docs page has its title');
        $this->check(str_contains($page, '[Limitations](limitations.md)'), 'it links to Limitations');
        $this->check(str_contains($page, 'Grid'), 'it says Grid was left out');
        $this->check(str_contains($page, '](assets/benchmarks/invoice.webp)'), 'it shows the invoice picture');
        $this->check(str_contains($page, "PlutoBook's PDFs look like Chrome's on 1 of 1"), 'a finding from the data');
        $this->check(!str_contains($page, '<'), 'no raw HTML, which Docusaurus .md pages reject');
    }

    private function describesTheMethodAccurately(Env $env): void
    {
        $markdown = Report::markdown(self::sampleResults(), $env->workDir);
        $this->check(str_contains($markdown, 'templates/'), 'the line-count note mentions templates/');
        $this->check(str_contains($markdown, '`podman exec`'), 'the overhead note names the container engine used');
        $this->check(!str_contains($markdown, 'otherwise idle'), 'no unchecked claim about an idle machine');
        $this->check(str_contains($markdown, 'Chromium inside it starts with the first PDF'), 'Gotenberg start note');
    }

    private function scoresAnUnreadablePdfAsAFailure(Env $env): void
    {
        $empty = $env->scratch('selftest') . '/empty.pdf';
        file_put_contents($empty, '');
        $reference = $env->root . '/tests/fixtures/invoices/rsd-server-maintenance.pdf';
        $score = Runner::score($empty, $reference);
        $this->check($score['error'] !== null, 'an unreadable PDF becomes an error, not an exception');
    }

    private function writesThePdfBeforeClosingTheEngine(Env $env): void
    {
        $closedAt = null;
        $onClose = static function () use (&$closedAt): void {
            usleep(20_000);
            $closedAt = hrtime(true);
        };
        $spec = new EngineSpec(
            id: 'selftest-fake',
            label: 'Fake',
            input: 'html',
            files: [],
            packages: [],
            modules: [],
            needs: '',
            notes: [],
            make: static fn (): HtmlRenderer => new class ($onClose) implements HtmlRenderer {
                public function __construct(private readonly \Closure $onClose)
                {
                }

                public function render(string $html, PageSetup $page): string
                {
                    return '%PDF-1.4 fake';
                }

                public function __destruct()
                {
                    ($this->onClose)();
                }
            },
        );
        $invoice = Cli::invoice($env);
        $result = Measure::run($spec, $env, 'cold', 1, 0, '', PageSetup::a4(), $invoice, $env->scratch('selftest'));
        $this->check(
            $result['done_ns'] !== null && $closedAt !== null && $result['done_ns'] < $closedAt,
            'the PDF is on disk before the engine closes',
        );
    }

    private function loadsOnlyTheModulesAnEngineNeeds(Env $env): void
    {
        $engines = Registry::engines($env);
        $runner = new Runner($env, 1, 0, 0);
        $extensions = static fn (array $command): array => array_values(array_filter(
            $command,
            static fn (mixed $arg): bool => is_string($arg) && str_starts_with($arg, 'extension='),
        ));
        $this->same([], $extensions($runner->command($engines['gotenberg'], 'cold')), 'modules for Gotenberg');
        $dompdf = implode(' ', $extensions($runner->command($engines['dompdf'], 'cold')));
        $this->check(str_contains($dompdf, 'mbstring.so') && str_contains($dompdf, 'gd.so'), 'Dompdf: mbstring, gd');
        $this->check(!str_contains($dompdf, 'plutobook'), 'Dompdf does not load PlutoBook');
        $plutobook = $extensions($runner->command($engines['plutobook'], 'cold'));
        $this->check(count($plutobook) === 1 && str_contains($plutobook[0], 'plutobook'), 'PlutoBook: only itself');
        $warm = implode(' ', $runner->command($engines['plutobook'], 'warm'));
        $this->check(str_starts_with($warm, 'setsid '), 'children start in their own process group');
        $this->check(str_contains($warm, '--scoped'), 'warm children measure their own cgroup');
    }

    private function killsTheWholeProcessGroupOnTimeout(Env $env): void
    {
        $log = $env->scratch('selftest') . '/timeout.log';
        $result = Runner::child(['setsid', 'bash', '-c', 'sleep 299.5 & sleep 299.5'], $log, 1);
        usleep(200_000);
        $left = [];
        exec('pgrep -f "sleep 299.5"', $left);
        $this->check($result['timed_out'], 'the child timed out');
        $this->same([], $left, 'processes left after the timeout');
    }

    private function skipsColdRunsAfterAWarmFailure(Env $env): void
    {
        $runEnv = Env::fromEnvironment($env->scratch('selftest-runner'));
        @mkdir($runEnv->workDir . '/documents');
        $invoice = Documents::all($runEnv, ['invoice'])['invoice'];
        file_put_contents($runEnv->workDir . '/documents/invoice.html', Documents::build($invoice, $runEnv));
        putenv('CHROME_BINARY=/nonexistent/chrome');
        try {
            $runner = new Runner($runEnv, 1, 0, 2);
            $reference = $env->root . '/tests/fixtures/invoices/rsd-server-maintenance.pdf';
            $row = $runner->engineOnDocument(Registry::engines($runEnv)['chrome-cli'], 'invoice', $reference);
        } finally {
            putenv('CHROME_BINARY');
        }
        $this->check($row['warm']['error'] !== null, 'chrome-cli fails without Chrome');
        $this->same([], $row['cold']['wall_ms'], 'cold runs after a failed warm run');
    }

    private function scoresLayoutsThatShareNoInk(Env $env): void
    {
        $this->same(0.0, Fidelity::f1(0, 500, 0, 800), 'F1 when no ink matches');
        $this->same(1.0, Fidelity::f1(0, 0, 0, 0), 'F1 of two blank documents');
        $this->same(0.5, Fidelity::f1(5, 10, 5, 10), 'F1 when half the ink matches both ways');
    }

    private function takesTheMiddleOfAnEvenCount(Env $env): void
    {
        $this->same(2.5, Stats::median([4.0, 1.0, 3.0, 2.0]), 'median of four values');
        $this->same(3.0, Stats::median([5.0, 1.0, 3.0]), 'median of three values');
    }

    private function statesFailuresInPlainWords(Env $env): void
    {
        $raw = 'exit 0: TCPDF ERROR: [Image] Unable to get the size of the image: @<?xml version="1.0" ?>'
            . ' (log: /home/someone/run/scratch/logs/label-tcpdf-warm.log)';
        $reason = Format::reason($raw);
        $this->check(!str_contains($reason, '/home/'), "no local paths in a failure: $reason");
        $this->check(!str_contains($reason, '<?xml'), "no payload in a failure: $reason");
        $this->check(str_contains($reason, 'Unable to get the size of the image'), "the cause stays: $reason");
    }

    private function saysGotenbergMadeTheReference(Env $env): void
    {
        $page = DocsPage::markdown(self::sampleResults());
        $this->check(str_contains($page, 'by definition'), 'the docs page says Gotenberg matches by definition');
        $this->check(str_contains($page, 'Chromium 156'), 'the docs page names the reference Chromium');
        $this->check(str_contains($page, 'Cold starts leave out starting the Gotenberg'), 'Gotenberg cold caveat');
        $this->check(str_contains($page, '`podman exec`'), 'wkhtmltopdf exec caveat');
        $this->check(str_contains($page, 'opcache'), 'opcache caveat');
    }

    private function usesPlainSummariesOnTheDocsPage(Env $env): void
    {
        $page = DocsPage::markdown(self::sampleResults());
        $this->check(str_contains($page, '- Runs inside PHP.'), 'the docs page shows the plain summary');
        $this->check(!str_contains($page, 'internal detail'), 'the docs page leaves the detailed notes out');
        $this->check(str_contains($page, 'Failed on the Invoice: RuntimeException: boom'), 'failures on the docs page');
        foreach (Registry::engines($env) as $spec) {
            $this->check($spec->summary !== [], "{$spec->id} has a plain summary for the docs page");
        }
    }

    private function leavesOutPerDocumentContainerMemory(Env $env): void
    {
        $report = Report::markdown(self::sampleResults(), $env->workDir);
        $documents = explode('## What it took', explode('## The documents', $report)[1] ?? '')[0];
        $this->check(!str_contains($documents, 'Container'), 'per-document tables have no container column');
    }

    private function givesDompdfAUnicodeFontForGenericFamilies(Env $env): void
    {
        $html = '<p style="font-family: \'Missing Font\', sans-serif">Račun Рачун</p>';
        $file = $env->scratch('selftest') . '/dompdf.pdf';
        $dompdf = new Engines\DompdfHtml($env->scratch('selftest-dompdf'));
        file_put_contents($file, $dompdf->render($html, PageSetup::a4()));
        $text = trim((string) shell_exec('pdftotext -enc UTF-8 ' . escapeshellarg($file) . ' -'), " \n\f");
        $this->same('Račun Рачун', $text, 'Dompdf text with a generic family fallback');
    }

    private function givesMpdfTheDocumentsPaper(Env $env): void
    {
        $label = new PageSetup(101.6, 152.4, 3, 3, 3, 3);
        $file = $env->scratch('selftest') . '/mpdf.pdf';
        $engine = new Engines\MpdfHtml($env->scratch('selftest-mpdf'));
        file_put_contents($file, $engine->render('<p>Label</p>', $label));
        $info = (string) shell_exec('pdfinfo ' . escapeshellarg($file));
        $this->check(str_contains($info, '288 x 432'), 'mPDF prints the label on 4 x 6 inch paper');
    }

    private function buildsSelfContainedDocuments(Env $env): void
    {
        $dir = self::sampleDocument($env, 'sample-ok');
        $html = Documents::build(Documents::load($env, $dir), $env);
        $this->check(str_contains($html, 'data:font/woff2;base64,'), 'the pinned font is inlined');
        $this->check(str_contains($html, 'data:image/svg+xml;base64,'), 'the image is inlined');
        $this->check(!str_contains($html, '<link'), 'the stylesheet link is replaced by its contents');
        $this->check(str_contains($html, 'color: #123456'), 'the stylesheet\'s rules are kept');
        $this->check(preg_match('/url\((?![\'"]?(data:|#))/', $html) === 0, 'no url() points outside the document');
    }

    private function refusesDocumentsWithMissingFiles(Env $env): void
    {
        $dir = self::sampleDocument($env, 'sample-missing');
        file_put_contents("$dir/index.html", '<img src="nowhere.png"><p>Hi</p>');
        try {
            Documents::build(Documents::load($env, $dir), $env);
            $this->check(false, 'a missing image fails the build');
        } catch (\RuntimeException $e) {
            $this->check(str_contains($e->getMessage(), 'nowhere.png'), 'the error names the missing file');
        }
    }

    private function readsEachDocumentsPageSetup(Env $env): void
    {
        $document = Documents::load($env, self::sampleDocument($env, 'sample-page'));
        $this->same([101.6, 152.4], [$document->page->width, $document->page->height], 'paper size in mm');
        $this->same([5.0, 6.0, 7.0, 8.0], [$document->page->top, $document->page->right, $document->page->bottom,
            $document->page->left], 'margins in mm');
        $this->same('Sample', $document->title, 'title');
        $this->same('Tests the build.', $document->about, 'about sentence');
    }

    private static function sampleDocument(Env $env, string $id): string
    {
        $dir = $env->scratch('selftest-documents') . "/$id";
        @mkdir($dir, 0777, true);
        file_put_contents("$dir/document.json", '{"title": "Sample", "size": [101.6, 152.4], "margins": [5, 6, 7, 8]}');
        file_put_contents("$dir/about.md", "Tests the build.\n");
        file_put_contents("$dir/style.css", "body { color: #123456; font-family: 'Inter'; }\n");
        file_put_contents("$dir/dot.svg", '<svg xmlns="http://www.w3.org/2000/svg" width="1" height="1"/>');
        file_put_contents(
            "$dir/index.html",
            '<!doctype html><link rel="stylesheet" href="/fonts/inter.css"><link rel="stylesheet" href="style.css">'
            . '<img src="dot.svg" alt=""><p>Hi</p>',
        );

        return $dir;
    }

    /** @return Results */
    private static function sampleResults(): array
    {
        $boilerplate = ['files' => ['src/Engines/PlutoBook.php'], 'lines' => 14,
            'packages' => ['count' => 0, 'names' => [], 'bytes' => 0, 'extensions' => []]];
        $engine = static fn (string $id, string $label, ?string $changes): array => ['id' => $id, 'label' => $label,
            'input' => 'html', 'needs' => 'the extension', 'notes' => ['An internal detail.'],
            'summary' => ['Runs inside PHP.'], 'modules' => [], 'container' => null,
            'template_changes' => $changes, 'documents' => null, 'boilerplate' => $boilerplate];
        $ok = ['engine' => 'plutobook',
            'warm' => ['times_ms' => [17.5, 17.7], 'rss_kib' => 50000, 'peak_kib' => 60000, 'container_kib' => null,
                'bytes' => 60000, 'error' => null],
            'cold' => ['wall_ms' => [44.0], 'error' => null],
            'fidelity' => ['pages' => 2, 'fonts' => ['LiberationSans'], 'text' => 0.98, 'missing' => [],
                'words' => 0.97, 'missingWords' => []],
            'layout' => 0.99];
        $broken = ['engine' => 'broken',
            'warm' => ['times_ms' => [], 'rss_kib' => 20000, 'peak_kib' => null, 'container_kib' => null,
                'bytes' => 0, 'error' => "RuntimeException: boom\nOutput:\n================\nmore"],
            'cold' => ['wall_ms' => [9.7], 'error' => null],
            'fidelity' => null, 'layout' => null];

        return [
            'generated' => '2026-11-27T00:00:00+00:00',
            'settings' => ['runs' => 50, 'warmup' => 3, 'cold' => 5],
            'environment' => ['date' => '2026-11-27', 'cpu' => 'a CPU', 'container engine' => 'podman',
                'gotenberg start' => '200 ms', 'container exec overhead' => '30 ms',
                'reference' => 'Gotenberg 8.40.0 with Chromium 156'],
            'engines' => [
                $engine('plutobook', 'PlutoBook', '7 CSS Grid rules swapped for flexbox'),
                $engine('broken', 'Broken engine', null),
            ],
            'documents' => [['id' => 'invoice', 'title' => 'Invoice', 'about' => 'An invoice.', 'pages' => 2,
                'html_bytes' => 400000, 'results' => [$ok, $broken]]],
        ];
    }

    private function same(mixed $expected, mixed $actual, string $what): void
    {
        $this->check($expected === $actual, sprintf(
            '%s: expected %s, got %s',
            $what,
            json_encode($expected, JSON_UNESCAPED_UNICODE),
            json_encode($actual, JSON_UNESCAPED_UNICODE),
        ));
    }

    private function check(bool $ok, string $what): void
    {
        if (!$ok) {
            $this->failures[] = $what;
        }
    }
}
