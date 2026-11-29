<?php

declare(strict_types=1);

namespace PdfBench;

/** How much code and how many dependencies an engine adds to an app. */
final class Boilerplate
{
    /**
     * Lines that hold code: not blank and not only comments. Template markup and CSS count as code.
     *
     * @param list<string> $files
     */
    public static function lines(array $files): int
    {
        $total = 0;
        foreach ($files as $file) {
            $source = file_get_contents($file);
            if ($source === false) {
                throw new \RuntimeException("Cannot read $file");
            }
            $lines = [];
            foreach (\PhpToken::tokenize($source) as $token) {
                if ($token->is([T_WHITESPACE, T_COMMENT, T_DOC_COMMENT])) {
                    continue;
                }
                $text = $token->text;
                $line = $token->line;
                foreach (explode("\n", $text) as $offset => $part) {
                    if (trim($part) !== '') {
                        $lines[$line + $offset] = true;
                    }
                }
            }
            $total += count($lines);
        }

        return $total;
    }

    /**
     * The Composer packages that $roots pull in (themselves included), their size on disk and
     * the PHP extensions they declare.
     *
     * @param list<string> $roots
     * @return array{count: int, names: list<string>, bytes: int, extensions: list<string>}
     */
    public static function packages(string $benchDir, array $roots): array
    {
        $byName = [];
        foreach (self::lockedPackages($benchDir) as $package) {
            $byName[$package['name']] = $package['require'];
        }
        $seen = [];
        $extensions = [];
        $queue = $roots;
        while ($queue !== []) {
            $name = array_shift($queue);
            if (isset($seen[$name]) || !isset($byName[$name])) {
                continue; // Already counted, or a virtual package such as psr/http-client-implementation.
            }
            $seen[$name] = true;
            foreach (array_keys($byName[$name]) as $requirement) {
                if (str_starts_with($requirement, 'ext-')) {
                    $extensions[substr($requirement, 4)] = true;
                } elseif (str_contains($requirement, '/')) {
                    $queue[] = $requirement;
                }
            }
        }
        $names = array_keys($seen);
        sort($names);
        $extensions = array_keys($extensions);
        sort($extensions);
        $bytes = 0;
        foreach ($names as $name) {
            $bytes += self::directoryBytes($benchDir . '/vendor/' . $name);
        }

        return ['count' => count($names), 'names' => $names, 'bytes' => $bytes, 'extensions' => $extensions];
    }

    /** @return list<array{name: string, require: array<string, string>}> */
    private static function lockedPackages(string $benchDir): array
    {
        $json = file_get_contents($benchDir . '/composer.lock');
        $lock = json_decode($json === false ? '' : $json, true, 64, JSON_THROW_ON_ERROR);
        $packages = [];
        foreach (is_array($lock) && is_array($lock['packages'] ?? null) ? $lock['packages'] : [] as $package) {
            if (is_array($package) && is_string($package['name'] ?? null)) {
                $require = [];
                foreach (is_array($package['require'] ?? null) ? $package['require'] : [] as $name => $constraint) {
                    if (is_string($name) && is_string($constraint)) {
                        $require[$name] = $constraint;
                    }
                }
                $packages[] = ['name' => $package['name'], 'require' => $require];
            }
        }

        return $packages;
    }

    private static function directoryBytes(string $dir): int
    {
        if (!is_dir($dir)) {
            return 0;
        }
        $bytes = 0;
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if ($file instanceof \SplFileInfo && $file->isFile()) {
                $bytes += (int) $file->getSize();
            }
        }

        return $bytes;
    }
}
