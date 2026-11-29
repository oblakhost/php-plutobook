<?php

declare(strict_types=1);

namespace PdfBench;

/** Every engine variant in the comparison, in report order. */
final class Registry
{
    /**
     * The ports draw the logo flattened onto white. The page is white, so it looks the same, and it spares
     * Dompdf and TCPDF the per-pixel alpha handling they do in PHP without imagick.
     */
    public const PORT_LOGO = 'assets/logo-flat.png';

    /** @return array<string, EngineSpec> */
    public static function engines(Env $env): array
    {
        $specs = [
            new EngineSpec(
                id: 'plutobook',
                label: 'PlutoBook',
                input: 'html',
                files: ['src/Engines/PlutoBook.php'],
                packages: [],
                modules: ['plutobook'],
                needs: 'the plutobook PHP extension (a self-contained module of about 12 MB per PHP version)',
                notes: [
                    'Install with PIE or a deb/rpm package; nothing else runs beside PHP.',
                    'It is a native extension: the build must match the PHP minor version and thread-safety mode,'
                    . ' and installing it needs root or a host that offers it. The PHP libraries here install with'
                    . ' Composer alone.',
                    'It can\'t lay out CSS Grid yet. The WHMCS stylesheet uses Grid in 7 rules, so the fixture'
                    . ' swaps them for flexbox; Chrome draws both versions the same.',
                    'PlutoBook 0.20 doesn\'t draw CSS gradients (linear-gradient(), radial-gradient()) or more than'
                    . ' one background layer, and the documents use them, so those backgrounds are missing. It shows'
                    . ' most on the ticket, whose white text sits on a dark gradient, and on the report\'s title band.'
                    . ' The ticket\'s "2026" is transparent text that shows a gradient through its letters'
                    . ' (background-clip: text), so that word is missing, which is the 1% its text score lacks.',
                    'Its page breaks don\'t always fall where Chrome\'s do: on the report it leaves section headings at'
                    . ' the foot of a page, and on the payment slip the tear-off slip moves to a second page.',
                    'It didn\'t hyphenate the contract (hyphens: auto) where Chrome did, so its lines break'
                    . ' differently.',
                    'On the invoice, two line items wrap inside a word ("cPanel Premier 1|00") where Chrome wraps at a'
                    . ' space, because PlutoBook treats overflow-wrap: anywhere like word-break: break-all. Its text'
                    . ' also sits about 0.35 mm lower than Chrome\'s.',
                    'The documents\' @page rules set the paper and margins, so the adapter passes no options.',
                ],
                make: static fn (): HtmlRenderer => new Engines\PlutoBook(),
                templateChanges: '7 CSS Grid rules swapped for flexbox in the template',
                summary: [
                    'Runs inside PHP: install the extension, and nothing else runs next to it.',
                    'Doesn\'t draw CSS gradients yet, so the ticket, the report\'s title band and the payment slip\'s'
                    . ' tinted fields lose their backgrounds.',
                    'Breaks pages differently from Chrome on the report and the payment slip, and didn\'t hyphenate the'
                    . ' contract.',
                    'Can\'t lay out CSS Grid yet, so the invoice\'s 7 Grid rules were swapped for flexbox.',
                ],
            ),
            new EngineSpec(
                id: 'gotenberg',
                label: 'Gotenberg 8',
                input: 'html',
                files: ['src/Engines/Gotenberg.php'],
                packages: ['gotenberg/gotenberg-php', 'guzzlehttp/guzzle'],
                modules: [],
                needs: 'a Gotenberg service (2.4 GB container image with Chromium and LibreOffice)',
                notes: [
                    'A separate service to deploy, monitor and keep updated; every PDF is an HTTP request that'
                    . ' uploads the whole HTML (430 KB for the invoice).',
                    'gotenberg-php needs a PSR-18 HTTP client (Guzzle here), and version 3.9 needs PHP 8.3 or newer.',
                    'Needs preferCssPageSize, printBackground and zero margins, as the WHMCS addon sets them,'
                    . ' or Chromium uses Letter paper with its own margins and drops background colours.',
                ],
                make: static fn (): HtmlRenderer => new Engines\Gotenberg($env->gotenbergUrl),
                container: 'pdf-bench-gotenberg',
                summary: [
                    'Made the reference PDFs, so it matches them by definition.',
                    'Runs as a separate service, a 2.4 GB container, that PHP calls over HTTP for every PDF.',
                ],
            ),
            new EngineSpec(
                id: 'chrome-php',
                label: 'Chrome via chrome-php (kept running)',
                input: 'html',
                files: ['src/Engines/ChromePhp.php'],
                packages: ['chrome-php/chrome'],
                modules: ['sockets'],
                needs: 'Chrome or Chromium installed on the server',
                notes: [
                    'chrome-php needs PHP\'s sockets extension.',
                    'The app has to start the browser, reuse it across PDFs and close it; a crashed or stuck browser'
                    . ' is the app\'s problem.',
                    'The adapter keeps one tab for every PDF. Opening and closing a tab per PDF made'
                    . ' Page::close() time out after about 20 PDFs on three of the documents.',
                    'Same print options as Gotenberg: preferCSSPageSize, printBackground and zero margins.',
                ],
                make: static fn (): HtmlRenderer => new Engines\ChromePhp(
                    $env->chromeBinary,
                    $env->scratch('chrome-php') . '/profile',
                ),
                summary: [
                    'Drives a Chrome that stays running between PDFs; the app has to start it, reuse it and close'
                    . ' it.',
                    'Needs Chrome on the server and PHP\'s sockets extension. Closing a tab after each PDF hung after'
                    . ' about 20 PDFs, so it reuses one tab.',
                ],
            ),
            new EngineSpec(
                id: 'chrome-cli',
                label: 'Chrome command line (one process per PDF)',
                input: 'html',
                files: ['src/Engines/ChromeCli.php'],
                packages: ['symfony/process'],
                modules: [],
                needs: 'Chrome or Chromium installed on the server',
                notes: [
                    'Starts a whole browser for every PDF; the HTML has to go through a temporary file.',
                    'Needs --no-pdf-header-footer, or Chrome prints the date, title and file path on every page.',
                ],
                make: static fn (): HtmlRenderer => new Engines\ChromeCli(
                    $env->chromeBinary,
                    $env->scratch('chrome-cli'),
                ),
                summary: [
                    'Starts a whole Chrome for every PDF: the simplest code, and the slowest way to use Chrome.',
                ],
            ),
            new EngineSpec(
                id: 'wkhtmltopdf',
                label: 'wkhtmltopdf 0.12.6 via Snappy',
                input: 'html',
                files: ['src/Engines/Wkhtmltopdf.php'],
                packages: ['knplabs/knp-snappy'],
                modules: [],
                needs: 'the wkhtmltopdf binary with patched Qt (run in a container here)',
                notes: [
                    'The project was archived in January 2023; its WebKit dates from about 2012.',
                    'No flexbox and no woff2 web fonts: flexbox layouts stack, and embedded fonts fall back to'
                    . ' DejaVu Sans.',
                    'Ignores @page, so each document\'s paper size and margins are passed as command-line options.',
                ],
                make: static fn (): HtmlRenderer => new Engines\Wkhtmltopdf(
                    $env->wkhtmltopdf,
                    $env->scratch('wkhtmltopdf'),
                ),
                container: 'pdf-bench-wkhtmltopdf',
                summary: [
                    'Archived in 2023, with a WebKit from about 2012: no flexbox and no web fonts, so these layouts'
                    . ' fall apart.',
                    'Ignores the page size and margins in the CSS, so they have to be passed as options.',
                ],
            ),
            new EngineSpec(
                id: 'dompdf',
                label: 'Dompdf 3 (same HTML)',
                input: 'html',
                files: ['src/Engines/DompdfHtml.php'],
                packages: ['dompdf/dompdf'],
                modules: ['mbstring', 'gd'],
                needs: 'PHP\'s mbstring and dom extensions, and gd for PNG images',
                notes: [
                    'CSS 2.1 plus parts of CSS 3: no flexbox or grid, so flexbox layouts stack.',
                    'Reads only TrueType fonts, so it skips woff2 web fonts and falls back to the generic family. The'
                    . ' adapter maps sans-serif, serif and monospace to the DejaVu fonts that ship with Dompdf;'
                    . ' otherwise they are the core PDF fonts, and letters outside Latin-1 print as "?".',
                    'Applies the styles of @page margin boxes to the whole document: on the contract, a'
                    . ' text-transform: uppercase meant for the running header sets every letter in capitals, which'
                    . ' the text score counts as wrong text.',
                ],
                make: static fn (): HtmlRenderer => new Engines\DompdfHtml($env->scratch('dompdf')),
                summary: [
                    'Pure PHP, but no flexbox, so these layouts stack, and it reads only TrueType fonts.',
                    'Applied the style of the page header to the whole contract, so it came out in capitals.',
                ],
            ),
            new EngineSpec(
                id: 'mpdf',
                label: 'mPDF 8 (same HTML)',
                input: 'html',
                files: ['src/Engines/MpdfHtml.php'],
                packages: ['mpdf/mpdf'],
                modules: ['mbstring', 'gd'],
                needs: 'PHP\'s mbstring extension with regular expressions (Oniguruma) and gd',
                notes: [
                    'Refuses to start without mbstring\'s regex functions, which need the Oniguruma library.',
                    'No flexbox: on the invoice it set one letter per line and produced over a thousand pages.',
                    'Ignores @font-face. The adapter turns on autoScriptToLang and autoLangToFont, so mPDF picks'
                    . ' its bundled fonts by script; your own fonts have to be registered in its fontdata settings.',
                    'Prints on A4 whatever the @page rule says, so each document\'s paper size and margins are set in'
                    . ' code.',
                    'Needs a writable tempDir.',
                ],
                make: static fn (): HtmlRenderer => new Engines\MpdfHtml($env->scratch('mpdf')),
                summary: [
                    'Pure PHP, but no flexbox and no web fonts: on the invoice it set one letter per line over 1,297'
                    . ' pages.',
                    'Needs mbstring with regular expressions, which in turn needs the Oniguruma library.',
                ],
            ),
            new EngineSpec(
                id: 'tcpdf',
                label: 'TCPDF 6 writeHTML() (same HTML)',
                input: 'html',
                files: ['src/Engines/TcpdfHtml.php'],
                packages: ['tecnickcom/tcpdf'],
                modules: ['curl', 'gd'],
                needs: 'PHP\'s curl extension (required since TCPDF 6.8), and gd or imagick for PNGs with alpha',
                notes: [
                    'Packagist lists TCPDF 6 as a deprecated legacy engine and points to tc-lib-pdf.',
                    'writeHTML() reads a small subset of HTML and CSS: no flexbox, no web fonts, little of the'
                    . ' stylesheet.',
                    'Ignores @page, so each document\'s paper size and margins are set in code. The adapter uses'
                    . ' DejaVu Sans, which ships with TCPDF, for text beyond Latin-1.',
                    'Prints a header rule on every page unless setPrintHeader(false) is called, adds a hidden'
                    . ' "Powered by TCPDF" link to the last page, and raises a deprecation notice on first use.',
                    'Stops the whole script on an SVG image given as a data: URI: it reads the type as svg+xml rather'
                    . ' than svg, treats the SVG as a bitmap and calls die(). That is why the shipping label fails.',
                ],
                make: static fn (): HtmlRenderer => new Engines\TcpdfHtml(),
                summary: [
                    'Reads only a small part of HTML and CSS, and its author marks this version as deprecated.',
                    'Stopped the whole script on the shipping label\'s SVG barcode.',
                ],
            ),
            new EngineSpec(
                id: 'dompdf-port',
                label: 'Dompdf 3, template rewritten',
                input: 'invoice',
                files: ['src/Engines/DompdfPort.php', 'templates/dompdf-invoice.phtml'],
                packages: ['dompdf/dompdf'],
                modules: ['mbstring', 'gd'],
                needs: 'PHP\'s mbstring and dom extensions, gd for PNG images, and TTF copies of the fonts',
                notes: [
                    'No flexbox, grid or box-sizing: the layout is rebuilt from nested tables and inline blocks,'
                    . ' with the column widths worked out in millimetres in the template.',
                    'Reads only TrueType fonts, and the font and logo folders must be listed in chroot. When chroot'
                    . ' misses the fonts, text silently falls back to Times and č, ć and đ print as "?".',
                    'Line heights come out 26% too tall until fontHeightRatio matches the font\'s metrics'
                    . ' (1 / 1.15 for Liberation Sans); the option\'s docs don\'t say how to choose it.',
                    'A weight other than normal or bold, such as the title\'s 300, switches the text to Times-Bold.',
                    'fontDir and fontCache default to the vendor folder, so both have to be set. Font lookups are'
                    . ' cached for the whole process, across Dompdf instances.',
                    'Problems go only to the global $_dompdf_warnings array: no exception and no PHP warning.',
                    'Draws the logo flattened onto white (' . self::PORT_LOGO . '). With the original RGBA PNG and'
                    . ' no imagick, Dompdf spends about 55 ms of every render splitting the alpha channel in PHP.',
                ],
                make: static fn (): InvoiceRenderer => new Engines\DompdfPort(
                    $env->fontDir,
                    $env->benchDir . '/' . self::PORT_LOGO,
                    $env->scratch('dompdf-port'),
                ),
                documents: ['invoice'],
                summary: [
                    'The invoice rebuilt with tables for Dompdf: a template and code written for this one document,'
                    . ' plus font and line-height tuning.',
                ],
            ),
            new EngineSpec(
                id: 'tcpdf-port',
                label: 'TCPDF 6, drawn with its API',
                input: 'invoice',
                files: ['src/Engines/TcpdfPort.php'],
                packages: ['tecnickcom/tcpdf'],
                modules: ['curl'],
                needs: 'PHP\'s curl extension, and TTF copies of the fonts',
                notes: [
                    'No layout engine: every position, width and line height is worked out by hand in millimetres'
                    . ' from the template\'s CSS.',
                    'No keep-together and no repeated table header: each row and block is measured with'
                    . ' getStringHeight(), and the page break and the header after it are written by hand.',
                    'Fonts have to be converted with addTTFfont() into PHP files that TCPDF includes, so the cache'
                    . ' folder holds executable code. It names them after the file, not the family, and the output'
                    . ' folder needs a trailing slash.',
                    'Font, colour, line spacing, letter spacing (in mm, not em) and cell padding are document-wide'
                    . ' state that every block sets and resets; MultiCell justifies text by default.',
                    'Adds a hidden "Powered by TCPDF" link to the last page, which only a subclass can turn off.',
                    'Errors print HTML and call die(), so they can\'t be caught unless K_TCPDF_THROW_EXCEPTION_ERROR'
                    . ' is defined before TCPDF loads; a missing image is skipped without a warning.',
                    'No kerning, so some lines come out up to 0.5 mm wider than in Chrome.',
                    'Draws the logo flattened onto white (' . self::PORT_LOGO . '). With the original RGBA PNG and'
                    . ' no imagick, TCPDF needs gd and spends about 35 ms of every render splitting the alpha channel'
                    . ' in PHP.',
                ],
                make: static fn (): InvoiceRenderer => new Engines\TcpdfPort(
                    $env->fontDir,
                    $env->benchDir . '/' . self::PORT_LOGO,
                    $env->scratch('tcpdf-port'),
                ),
                documents: ['invoice'],
                summary: [
                    'The invoice drawn by hand with TCPDF\'s API: code that places every line and page break, for'
                    . ' one document.',
                ],
            ),
        ];

        $engines = [];
        foreach ($specs as $spec) {
            $engines[$spec->id] = $spec;
        }

        return $engines;
    }
}
