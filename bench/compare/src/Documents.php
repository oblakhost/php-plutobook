<?php

declare(strict_types=1);

namespace PdfBench;

/**
 * The benchmark documents in bench/compare/documents/ and the step that turns each into one
 * self-contained HTML string, so every engine gets exactly the same input.
 *
 * A document folder holds index.html, its stylesheets and images, document.json
 * ({"title", "size": [w, h], "margins": [top, right, bottom, left]} in mm, and optionally "source", a
 * repository path to an already self-contained HTML file) and about.md, one sentence on what it tests.
 * Stylesheets and url() references to "/fonts/NAME" use documents/fonts/NAME.css and the web fonts
 * that setup fetched.
 */
final class Documents
{
    /** Report order. */
    public const IDS = ['invoice', 'report', 'ticket', 'letter', 'label', 'payment-slip', 'contract'];

    private const TYPES = [
        'woff2' => 'font/woff2',
        'woff' => 'font/woff',
        'ttf' => 'font/ttf',
        'otf' => 'font/otf',
        'svg' => 'image/svg+xml',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'webp' => 'image/webp',
    ];

    /**
     * Every document whose folder exists, in report order.
     *
     * @param list<string> $only ids to keep, or all when empty
     * @return array<string, Document>
     */
    public static function all(Env $env, array $only = []): array
    {
        $documents = [];
        foreach ($only === [] ? self::IDS : $only as $id) {
            $dir = $env->benchDir . "/documents/$id";
            if (!in_array($id, self::IDS, true)) {
                throw new UsageError("Unknown document $id");
            }
            if (is_file("$dir/document.json")) {
                $documents[$id] = self::load($env, $dir);
            } elseif ($only !== []) {
                throw new UsageError("Document $id has no document.json yet");
            }
        }

        return $documents;
    }

    public static function load(Env $env, string $dir): Document
    {
        $json = @file_get_contents("$dir/document.json");
        $data = json_decode($json === false ? '' : $json, true, 8, JSON_THROW_ON_ERROR);
        if (!is_array($data) || !is_string($data['title'] ?? null)) {
            throw new \RuntimeException("$dir/document.json needs a title, size and margins");
        }
        $size = self::numbers($data['size'] ?? null, 2, "$dir/document.json size");
        $margins = self::numbers($data['margins'] ?? null, 4, "$dir/document.json margins");
        $about = trim((string) @file_get_contents("$dir/about.md"));
        $source = is_string($data['source'] ?? null) ? $env->root . '/' . $data['source'] : "$dir/index.html";

        return new Document(
            basename($dir),
            $data['title'],
            $about,
            $dir,
            $source,
            new PageSetup($size[0], $size[1], ...$margins),
        );
    }

    /** The document's HTML with its stylesheets, fonts and images inlined. */
    public static function build(Document $document, Env $env): string
    {
        $html = self::read($document->source);
        $base = dirname($document->source);
        $html = preg_replace_callback(
            '/<link\b[^>]*\brel=["\']?stylesheet["\']?[^>]*>/i',
            static function (array $match) use ($base, $env): string {
                if (preg_match('/\bhref=["\']([^"\']+)["\']/i', $match[0], $href) !== 1) {
                    throw new \RuntimeException("Stylesheet link without href: {$match[0]}");
                }
                $file = self::resolve($href[1], $base, $env, 'css');
                $css = self::inlineUrls(self::read($file), dirname($file), $env);

                return "<style>\n$css</style>";
            },
            $html,
        ) ?? throw new \RuntimeException('Cannot process stylesheet links');
        $html = self::inlineUrls($html, $base, $env);
        $html = preg_replace_callback(
            '/(<img\b[^>]*\bsrc=)(["\'])([^"\']+)\2/i',
            static fn (array $m): string => str_starts_with($m[3], 'data:')
                ? $m[0]
                : $m[1] . $m[2] . self::dataUri(self::resolve($m[3], $base, $env)) . $m[2],
            $html,
        ) ?? throw new \RuntimeException('Cannot process images');
        self::checkSelfContained($html, $document->id);

        return $html;
    }

    private static function inlineUrls(string $text, string $base, Env $env): string
    {
        return preg_replace_callback(
            '/url\(\s*(["\']?)([^"\')]+)\1\s*\)/i',
            static fn (array $m): string => str_starts_with($m[2], 'data:') || str_starts_with($m[2], '#')
                ? $m[0]
                : 'url(' . self::dataUri(self::resolve($m[2], $base, $env)) . ')',
            $text,
        ) ?? throw new \RuntimeException('Cannot process url() references');
    }

    /** A reference as a file path: "/fonts/NAME" is a pinned web font or font stylesheet, anything else is local. */
    private static function resolve(string $ref, string $base, Env $env, string $kind = 'file'): string
    {
        if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $ref) === 1) {
            throw new \RuntimeException(substr($ref, 0, 80) . ': documents may not load anything from the network');
        }
        if (str_starts_with($ref, '/fonts/')) {
            $name = substr($ref, 7);
            $file = $kind === 'css' ? $env->benchDir . "/documents/fonts/$name" : $env->fontDir . "/web/$name";
        } else {
            $file = $base . '/' . $ref;
        }
        if (!is_file($file)) {
            throw new \RuntimeException("$ref is referenced but $file does not exist; run setup for fonts");
        }

        return $file;
    }

    private static function dataUri(string $file): string
    {
        $type = self::TYPES[strtolower(pathinfo($file, PATHINFO_EXTENSION))]
            ?? throw new \RuntimeException("$file: unsupported file type");

        return "data:$type;base64," . base64_encode(self::read($file));
    }

    private static function checkSelfContained(string $html, string $id): void
    {
        $patterns = [
            '/url\(\s*["\']?(?!data:|#)[^)]*\)/i' => 'url()',
            '/<img\b[^>]*\bsrc=["\'](?!data:)/i' => 'img src',
            '/<link\b[^>]*\brel=["\']?stylesheet/i' => 'stylesheet link',
            '/@import\b/i' => '@import',
            '/<script\b/i' => 'script',
        ];
        foreach ($patterns as $pattern => $what) {
            if (preg_match($pattern, $html, $match) === 1) {
                throw new \RuntimeException("Document $id still has an external $what: " . substr($match[0], 0, 80));
            }
        }
    }

    /** @return list<float> */
    private static function numbers(mixed $value, int $count, string $what): array
    {
        if (!is_array($value) || count($value) !== $count) {
            throw new \RuntimeException("$what must be a list of $count numbers in mm");
        }
        $numbers = [];
        foreach ($value as $number) {
            is_int($number) || is_float($number) || throw new \RuntimeException("$what must hold numbers");
            $numbers[] = (float) $number;
        }

        return $numbers;
    }

    private static function read(string $file): string
    {
        $text = @file_get_contents($file);

        return $text === false ? throw new \RuntimeException("Cannot read $file") : $text;
    }
}
