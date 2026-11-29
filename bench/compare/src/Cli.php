<?php

declare(strict_types=1);

namespace PdfBench;

/**
 * Command line entry point.
 *
 * @phpstan-import-type Invoice from InvoiceRenderer
 * @phpstan-import-type Results from Report
 */
final class Cli
{
    private const USAGE = <<<'TEXT'
        Usage:
          bench.php all --out DIR [--runs N] [--warmup N] [--cold N] [--only ID,...] [--documents ID,...]
          bench.php build --out DIR [--documents ID,...]   (writes DIR/documents/ID.html)
          bench.php report --out DIR                       (prints RESULTS.md from DIR/results.json)
          bench.php docs --out DIR --page FILE             (writes the docs page from DIR/results.json)
          bench.php measure --engine ID --document ID --mode warm|cold --out DIR [--runs N] [--warmup N]
          bench.php selftest --out DIR
        TEXT;

    /** @param list<string> $argv */
    public static function main(array $argv): int
    {
        $command = $argv[1] ?? '';
        $options = self::options(array_slice($argv, 2));
        try {
            return match ($command) {
                'measure' => self::measure($options),
                'all' => self::all($options),
                'build' => self::build($options),
                'report' => self::report($options),
                'docs' => self::docs($options),
                'selftest' => SelfTest::run(Env::fromEnvironment(self::required($options, 'out'))),
                default => self::usage(),
            };
        } catch (UsageError $e) {
            fwrite(STDERR, $e->getMessage() . "\n");

            return self::usage();
        }
    }

    /** @param array<string, string> $options */
    private static function measure(array $options): int
    {
        $out = self::required($options, 'out');
        $mode = self::required($options, 'mode');
        if ($mode !== 'warm' && $mode !== 'cold') {
            throw new UsageError("--mode must be warm or cold, not $mode");
        }
        $env = Env::fromEnvironment($out);
        $engines = Registry::engines($env);
        $id = self::required($options, 'engine');
        $spec = $engines[$id] ?? throw new UsageError("Unknown engine $id");
        $documentId = self::required($options, 'document');
        $document = Documents::all($env, [$documentId])[$documentId];
        $html = @file_get_contents("$out/documents/$documentId.html");
        $html !== false || throw new UsageError("Missing $out/documents/$documentId.html: run bench.php build");
        $pdfDir = "$out/pdf/$documentId";
        is_dir($pdfDir) || mkdir($pdfDir, 0777, true) || throw new \RuntimeException("Cannot create $pdfDir");
        $cold = $mode === 'cold';
        $result = Measure::run(
            $spec,
            $env,
            $mode,
            $cold ? 1 : (int) ($options['runs'] ?? 50),
            $cold ? 0 : (int) ($options['warmup'] ?? 3),
            $html,
            $document->page,
            self::invoice($env),
            $pdfDir,
            isset($options['scoped']),
        );
        echo json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), "\n";

        return $result['error'] === null ? 0 : 1;
    }

    /** @param array<string, string> $options */
    private static function all(array $options): int
    {
        $out = self::required($options, 'out');
        $runner = new Runner(
            Env::fromEnvironment($out),
            max(1, (int) ($options['runs'] ?? 50)),
            max(0, (int) ($options['warmup'] ?? 3)),
            max(0, (int) ($options['cold'] ?? 5)),
        );
        $results = $runner->all(self::list($options, 'only'), self::list($options, 'documents'));
        $json = json_encode($results, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
            | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
        file_put_contents("$out/results.json", $json . "\n");

        return 0;
    }

    /** @param array<string, string> $options */
    private static function build(array $options): int
    {
        $out = self::required($options, 'out');
        $env = Env::fromEnvironment($out);
        $dir = "$out/documents";
        is_dir($dir) || mkdir($dir, 0777, true) || throw new \RuntimeException("Cannot create $dir");
        foreach (Documents::all($env, self::list($options, 'documents')) as $id => $document) {
            $file = "$dir/$id.html";
            file_put_contents($file, Documents::build($document, $env));
            printf("%s (%d KB)\n", realpath($file), intdiv((int) filesize($file), 1024));
        }

        return 0;
    }

    /**
     * @param array<string, string> $options
     * @return list<string>
     */
    private static function list(array $options, string $name): array
    {
        return isset($options[$name]) ? array_values(array_filter(explode(',', $options[$name]))) : [];
    }

    /** @param array<string, string> $options */
    private static function report(array $options): int
    {
        $out = self::required($options, 'out');
        echo Report::markdown(self::results($out), $out);

        return 0;
    }

    /** @param array<string, string> $options */
    private static function docs(array $options): int
    {
        $out = self::required($options, 'out');
        $page = self::required($options, 'page');
        file_put_contents($page, DocsPage::markdown(self::results($out)));
        echo "Wrote $page\n";

        return 0;
    }

    /** @return Results */
    private static function results(string $out): array
    {
        $json = @file_get_contents("$out/results.json");
        if ($json === false) {
            throw new UsageError("Missing $out/results.json: run bench.php all first");
        }
        /** @var Results $results */
        $results = json_decode($json, true, 64, JSON_THROW_ON_ERROR);

        return $results;
    }

    /** @return Invoice */
    public static function invoice(Env $env): array
    {
        $json = file_get_contents($env->benchDir . '/invoice.json');
        /** @var Invoice $invoice */
        $invoice = json_decode($json === false ? '' : $json, true, 16, JSON_THROW_ON_ERROR);

        return $invoice;
    }

    /**
     * @param list<string> $args
     * @return array<string, string>
     */
    private static function options(array $args): array
    {
        $options = [];
        while ($args !== []) {
            $arg = array_shift($args);
            if (!str_starts_with($arg, '--')) {
                throw new UsageError("Unexpected argument $arg");
            }
            $flag = !isset($args[0]) || str_starts_with($args[0], '--');
            $options[substr($arg, 2)] = $flag ? '1' : (string) array_shift($args);
        }

        return $options;
    }

    /** @param array<string, string> $options */
    private static function required(array $options, string $name): string
    {
        return $options[$name] ?? throw new UsageError("Missing --$name");
    }

    private static function usage(): int
    {
        fwrite(STDERR, self::USAGE . "\n");

        return 2;
    }
}
