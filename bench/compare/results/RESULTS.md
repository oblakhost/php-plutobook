# PDF engines compared on 7 documents

Generated 2026-11-29 by `bench/compare/run` on AMD Ryzen 9 9950X 16-Core Processor, 32 threads. Every engine renders the same self-contained HTML for each document. The reference for each document is the PDF the pinned Gotenberg (Chromium) makes of it with the options WHMCS uses, so Gotenberg matches it by definition. Engines marked *port* rebuild the invoice from its data, because they cannot lay out the HTML; they run on the invoice only.

The documents avoid CSS Grid and JavaScript, which PlutoBook does not support yet. The WHMCS invoice's own stylesheet uses Grid in 7 rules; its fixture swaps them for flexbox, which Chrome draws the same.

## At a glance

| Engine | Looks like the reference | Text intact (lowest) | One PDF, ready | One PDF, cold start | Memory (peak) | Code you write | Composer packages | Also needs |
| --- | --- | ---: | ---: | ---: | ---: | --- | ---: | --- |
| PlutoBook | 3 of 7 documents | 99% | 17.6 ms | 42.1 ms | 33 MB | 15 lines, plus 7 CSS Grid rules swapped for flexbox in the template | none | the plutobook PHP extension (a self-contained module of about 12 MB per PHP version) |
| Gotenberg 8 | 7 of 7 documents | 100% | 121 ms | 132 ms | 938 MB | 26 lines | 11 | a Gotenberg service (2.4 GB container image with Chromium and LibreOffice) |
| Chrome via chrome-php (kept running) | 7 of 7 documents | 100% | 32.3 ms | 201 ms | 460 MB | 34 lines | 10 | Chrome or Chromium installed on the server |
| Chrome command line (one process per PDF) | 7 of 7 documents | 100% | 225 ms | 235 ms | 224 MB | 32 lines | 1 | Chrome or Chromium installed on the server |
| wkhtmltopdf 0.12.6 via Snappy | 0 of 7 documents | 26% | 268 ms | 274 ms | 143 MB | 27 lines | 3 | the wkhtmltopdf binary with patched Qt (run in a container here) |
| Dompdf 3 (same HTML) | 0 of 7 documents | 17% | 101 ms | 120 ms | 87 MB | 24 lines | 5 | PHP's mbstring and dom extensions, and gd for PNG images |
| mPDF 8 (same HTML) | 0 of 7 documents | 89% | 237 ms | 272 ms | 816 MB | 29 lines | 8 | PHP's mbstring extension with regular expressions (Oniguruma) and gd |
| TCPDF 6 writeHTML() (same HTML) | 0 of 7 documents (1 failed) | 89% | 55.6 ms | 77.6 ms | 96 MB | 21 lines | 1 | PHP's curl extension (required since TCPDF 6.8), and gd or imagick for PNGs with alpha |
| Dompdf 3, template rewritten *port* | 1 of 1 documents | 100% | 42.1 ms | 60.9 ms | 37 MB | 225 lines | 5 | PHP's mbstring and dom extensions, gd for PNG images, and TTF copies of the fonts |
| TCPDF 6, drawn with its API *port* | 1 of 1 documents | 100% | 8.0 ms | 28.7 ms | 19 MB | 338 lines | 1 | PHP's curl extension, and TTF copies of the fonts |

- **Looks like the reference**: documents whose layout score is 95% or more. The score compares where ink lands on each page with the reference PDF; below about 50% the layout is broken.
- **Text intact**: the share of the reference's characters (spaces left out) that `pdftotext` finds in the engine's PDF, for its worst document. Missing glyphs ("Ra?un") and dropped text lower it, and so do letters in the wrong case or that a PDF reader can't turn back into text ("�"); wrapping and letter spacing don't. It counts characters wherever they are, so an amount with two digits swapped (27,00 for 72,00) still counts as intact.
- **One PDF, ready**: the median over documents of each document's median time, over 50 renders in a process that has already rendered it 3 times (browser running, fonts loaded, connection open).
- **One PDF, cold start**: the same median of medians, over 5 tries each, of the time from starting a new `php` process until the PDF is on disk, including starting Chrome where needed.
- **Memory**: the largest peak over the documents of the PHP process and everything it started, plus the peak of the engine's container over the whole run (cgroup `memory.peak`).
- **Code you write**: lines of the adapter in `bench/compare/src/Engines/` (plus the template in `bench/compare/templates/` for the Dompdf port), without blank lines and comments.

## Time per PDF, engine ready

| Engine | Invoice | Operations report | Event ticket | Multilingual letter | Shipping label | SEPA payment slip | Service agreement |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| PlutoBook | 17.8 ms | 28.4 ms | 13.4 ms | 30.5 ms | 17.6 ms | 16.2 ms | 17.1 ms |
| Gotenberg 8 | 120 ms | 154 ms | 263 ms | 130 ms | 103 ms | 108 ms | 121 ms |
| Chrome via chrome-php (kept running) | 33.2 ms | 73.1 ms | 156 ms | 32.3 ms | 13.5 ms | 20.5 ms | 30.2 ms |
| Chrome command line (one process per PDF) | 225 ms | 278 ms | 363 ms | 231 ms | 198 ms | 216 ms | 217 ms |
| wkhtmltopdf 0.12.6 via Snappy | 280 ms | 296 ms | 267 ms | 274 ms | 260 ms | 265 ms | 268 ms |
| Dompdf 3 (same HTML) | 137 ms | 956 ms | 72.5 ms | 101 ms | 59.6 ms | 116 ms | 87.5 ms |
| mPDF 8 (same HTML) | 237 ms | 1.80 s | 29.1 ms | 467 ms | 27.5 ms | 239 ms | 77.6 ms |
| TCPDF 6 writeHTML() (same HTML) | 154 ms | 782 ms | 21.0 ms | 60.8 ms | failed | 48.9 ms | 50.5 ms |
| Dompdf 3, template rewritten *port* | 42.1 ms |  |  |  |  |  |  |
| TCPDF 6, drawn with its API *port* | 8.0 ms |  |  |  |  |  |  |

## Time per PDF, cold start

| Engine | Invoice | Operations report | Event ticket | Multilingual letter | Shipping label | SEPA payment slip | Service agreement |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| PlutoBook | 42.1 ms | 58.3 ms | 41.1 ms | 62.3 ms | 41.2 ms | 41.4 ms | 42.7 ms |
| Gotenberg 8 | 132 ms | 178 ms | 276 ms | 142 ms | 120 ms | 122 ms | 128 ms |
| Chrome via chrome-php (kept running) | 201 ms | 266 ms | 320 ms | 206 ms | 171 ms | 175 ms | 188 ms |
| Chrome command line (one process per PDF) | 248 ms | 291 ms | 365 ms | 235 ms | 202 ms | 227 ms | 224 ms |
| wkhtmltopdf 0.12.6 via Snappy | 285 ms | 299 ms | 273 ms | 278 ms | 268 ms | 272 ms | 274 ms |
| Dompdf 3 (same HTML) | 147 ms | 929 ms | 88.6 ms | 120 ms | 75.2 ms | 131 ms | 110 ms |
| mPDF 8 (same HTML) | 272 ms | 1.83 s | 65.8 ms | 500 ms | 66.8 ms | 276 ms | 113 ms |
| TCPDF 6 writeHTML() (same HTML) | 177 ms | 805 ms | 43.5 ms | 81.4 ms | failed | 73.8 ms | 71.3 ms |
| Dompdf 3, template rewritten *port* | 60.9 ms |  |  |  |  |  |  |
| TCPDF 6, drawn with its API *port* | 28.7 ms |  |  |  |  |  |  |

## Layout compared with the reference

| Engine | Invoice | Operations report | Event ticket | Multilingual letter | Shipping label | SEPA payment slip | Service agreement |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| PlutoBook | matches, 99% | broken, 44% | broken, 13% | matches, 97% | matches, 100% | close, 88% | close, 89% |
| Gotenberg 8 | matches, 100% | matches, 100% | matches, 100% | matches, 100% | matches, 100% | matches, 100% | matches, 100% |
| Chrome via chrome-php (kept running) | matches, 100% | matches, 100% | matches, 100% | matches, 100% | matches, 100% | matches, 100% | matches, 100% |
| Chrome command line (one process per PDF) | matches, 100% | matches, 100% | matches, 100% | matches, 100% | matches, 100% | matches, 100% | matches, 100% |
| wkhtmltopdf 0.12.6 via Snappy | broken, 25% | broken, 24% | broken, 1% | broken, 33% | broken, 48% | broken, 29% | broken, 41% |
| Dompdf 3 (same HTML) | broken, 7% | broken, 22% | broken, 1% | broken, 23% | broken, 39% | broken, 13% | broken, 30% |
| mPDF 8 (same HTML) | broken, 0% | broken, 0% | broken, 16% | broken, 0% | broken, 38% | broken, 0% | broken, 27% |
| TCPDF 6 writeHTML() (same HTML) | broken, 16% | broken, 16% | broken, 1% | broken, 15% | failed | broken, 6% | broken, 24% |
| Dompdf 3, template rewritten *port* | matches, 99% |  |  |  |  |  |  |
| TCPDF 6, drawn with its API *port* | matches, 99% |  |  |  |  |  |  |

## Text compared with the reference

| Engine | Invoice | Operations report | Event ticket | Multilingual letter | Shipping label | SEPA payment slip | Service agreement |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| PlutoBook | 100% | 100% | 99% | 100% | 100% | 100% | 100% |
| Gotenberg 8 | 100% | 100% | 100% | 100% | 100% | 100% | 100% |
| Chrome via chrome-php (kept running) | 100% | 100% | 100% | 100% | 100% | 100% | 100% |
| Chrome command line (one process per PDF) | 100% | 100% | 100% | 100% | 100% | 100% | 100% |
| wkhtmltopdf 0.12.6 via Snappy | 100% | 92% | 26% | 85% | 100% | 100% | 96% |
| Dompdf 3 (same HTML) | 100% | 95% | 98% | 94% | 99% | 100% | 17% |
| mPDF 8 (same HTML) | 90% | 91% | 99% | 89% | 99% | 92% | 95% |
| TCPDF 6 writeHTML() (same HTML) | 95% | 95% | 100% | 89% | failed | 94% | 95% |
| Dompdf 3, template rewritten *port* | 100% |  |  |  |  |  |  |
| TCPDF 6, drawn with its API *port* | 100% |  |  |  |  |  |  |

## Code and setup

| Engine | Code lines | Files | Composer packages pulled in | PHP modules loaded | PHP extensions the packages declare | Also needs |
| --- | ---: | --- | --- | --- | --- | --- |
| PlutoBook | 15 | `src/Engines/PlutoBook.php` | none | plutobook | – | the plutobook PHP extension (a self-contained module of about 12 MB per PHP version) |
| Gotenberg 8 | 26 | `src/Engines/Gotenberg.php` | 11 (2 MB) | none | json | a Gotenberg service (2.4 GB container image with Chromium and LibreOffice) |
| Chrome via chrome-php (kept running) | 34 | `src/Engines/ChromePhp.php` | 10 (1 MB) | sockets | iconv, sockets | Chrome or Chromium installed on the server |
| Chrome command line (one process per PDF) | 32 | `src/Engines/ChromeCli.php` | 1 (115 KB) | none | – | Chrome or Chromium installed on the server |
| wkhtmltopdf 0.12.6 via Snappy | 27 | `src/Engines/Wkhtmltopdf.php` | 3 (196 KB) | none | – | the wkhtmltopdf binary with patched Qt (run in a container here) |
| Dompdf 3 (same HTML) | 24 | `src/Engines/DompdfHtml.php` | 5 (10 MB) | mbstring, gd | dom, iconv, mbstring | PHP's mbstring and dom extensions, and gd for PNG images |
| mPDF 8 (same HTML) | 29 | `src/Engines/MpdfHtml.php` | 8 (97 MB) | mbstring, gd | gd, mbstring, zlib | PHP's mbstring extension with regular expressions (Oniguruma) and gd |
| TCPDF 6 writeHTML() (same HTML) | 21 | `src/Engines/TcpdfHtml.php` | 1 (27 MB) | curl, gd | curl | PHP's curl extension (required since TCPDF 6.8), and gd or imagick for PNGs with alpha |
| Dompdf 3, template rewritten *port* | 225 | `src/Engines/DompdfPort.php`<br>`templates/dompdf-invoice.phtml` | 5 (10 MB) | mbstring, gd | dom, iconv, mbstring | PHP's mbstring and dom extensions, gd for PNG images, and TTF copies of the fonts |
| TCPDF 6, drawn with its API *port* | 338 | `src/Engines/TcpdfPort.php` | 1 (27 MB) | curl | curl | PHP's curl extension, and TTF copies of the fonts |

PHP modules loaded are the ones each engine's process starts with on top of a PHP built with dom, iconv, json, openssl and zlib.

## The documents

### Invoice

Oblak's two-page WHMCS invoice in Serbian: flexbox columns, a line-item table, and a payment block that must stay on one page. 2 pages, 435 KB of HTML with its fonts and images inlined.

| Engine | Layout | Text | Ready: median | Ready: 95th percentile | Cold: median | Pages | PDF size | Used by PHP and what it started |
| --- | --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| PlutoBook | matches, 99% | 100% | 17.8 ms | 18.9 ms | 42.1 ms | 2 | 62 KB | 33 MB |
| Gotenberg 8 | matches, 100% | 100% | 120 ms | 130 ms | 132 ms | 2 | 58 KB | 11 MB |
| Chrome via chrome-php (kept running) | matches, 100% | 100% | 33.2 ms | 36.6 ms | 201 ms | 2 | 85 KB | 460 MB |
| Chrome command line (one process per PDF) | matches, 100% | 100% | 225 ms | 249 ms | 248 ms | 2 | 85 KB | 219 MB |
| wkhtmltopdf 0.12.6 via Snappy | broken, 25% | 100% | 280 ms | 289 ms | 285 ms | 2 | 48 KB | 43 MB |
| Dompdf 3 (same HTML) | broken, 7% | 100% | 137 ms | 149 ms | 147 ms | 3 | 54 KB | 44 MB |
| mPDF 8 (same HTML) | broken, 0% | 90% | 237 ms | 245 ms | 272 ms | 1297 | 691 KB | 151 MB |
| TCPDF 6 writeHTML() (same HTML) | broken, 16% | 95% | 154 ms | 162 ms | 177 ms | 3 | 139 KB | 37 MB |
| Dompdf 3, template rewritten *port* | matches, 99% | 100% | 42.1 ms | 43.7 ms | 60.9 ms | 2 | 50 KB | 37 MB |
| TCPDF 6, drawn with its API *port* | matches, 99% | 100% | 8.0 ms | 8.3 ms | 28.7 ms | 2 | 107 KB | 19 MB |

![Page 1 of Invoice from every engine](contact-invoice-page-1.png)

![Page 2 of Invoice from every engine](contact-invoice-page-2.png)

### Operations report

A six-page monthly report with a running header, "Page X of Y" in the footer, KPI tiles, a two-column summary, SVG charts and a long table that repeats its header on each page. 6 pages, 305 KB of HTML with its fonts and images inlined.

| Engine | Layout | Text | Ready: median | Ready: 95th percentile | Cold: median | Pages | PDF size | Used by PHP and what it started |
| --- | --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| PlutoBook | broken, 44% | 100% | 28.4 ms | 30.3 ms | 58.3 ms | 6 | 76 KB | 33 MB |
| Gotenberg 8 | matches, 100% | 100% | 154 ms | 175 ms | 178 ms | 6 | 107 KB | 10 MB |
| Chrome via chrome-php (kept running) | matches, 100% | 100% | 73.1 ms | 82.5 ms | 266 ms | 6 | 464 KB | 355 MB |
| Chrome command line (one process per PDF) | matches, 100% | 100% | 278 ms | 312 ms | 291 ms | 6 | 464 KB | 222 MB |
| wkhtmltopdf 0.12.6 via Snappy | broken, 24% | 92% | 296 ms | 302 ms | 299 ms | 5 | 59 KB | 46 MB |
| Dompdf 3 (same HTML) | broken, 22% | 95% | 956 ms | 989 ms | 929 ms | 10 | 86 KB | 87 MB |
| mPDF 8 (same HTML) | broken, 0% | 91% | 1.80 s | 1.85 s | 1.83 s | 10257 | 6 MB | 151 MB |
| TCPDF 6 writeHTML() (same HTML) | broken, 16% | 95% | 782 ms | 803 ms | 805 ms | 8 | 87 KB | 96 MB |

![Page 1 of Operations report from every engine](contact-report-page-1.png)

![Page 2 of Operations report from every engine](contact-report-page-2.png)

### Event ticket

A full-bleed festival ticket, 210 × 80 mm, with a gradient background, display fonts, rounded corners, a tear line, rotated text, a QR code and a barcode. 1 page, 335 KB of HTML with its fonts and images inlined.

| Engine | Layout | Text | Ready: median | Ready: 95th percentile | Cold: median | Pages | PDF size | Used by PHP and what it started |
| --- | --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| PlutoBook | broken, 13% | 99% | 13.4 ms | 14.4 ms | 41.1 ms | 1 | 54 KB | 28 MB |
| Gotenberg 8 | matches, 100% | 100% | 263 ms | 273 ms | 276 ms | 1 | 477 KB | 12 MB |
| Chrome via chrome-php (kept running) | matches, 100% | 100% | 156 ms | 163 ms | 320 ms | 1 | 473 KB | 380 MB |
| Chrome command line (one process per PDF) | matches, 100% | 100% | 363 ms | 375 ms | 365 ms | 1 | 473 KB | 224 MB |
| wkhtmltopdf 0.12.6 via Snappy | broken, 1% | 26% | 267 ms | 271 ms | 273 ms | 1 | 34 KB | 41 MB |
| Dompdf 3 (same HTML) | broken, 1% | 98% | 72.5 ms | 78.5 ms | 88.6 ms | 4 | 51 KB | 45 MB |
| mPDF 8 (same HTML) | broken, 16% | 99% | 29.1 ms | 33.0 ms | 65.8 ms | 4 | 55 KB | 83 MB |
| TCPDF 6 writeHTML() (same HTML) | broken, 1% | 100% | 21.0 ms | 22.4 ms | 43.5 ms | 5 | 110 KB | 23 MB |

![Page 1 of Event ticket from every engine](contact-ticket-page-1.png)

### Multilingual letter

A two-page business letter in English with samples in Serbian Cyrillic, right-to-left Arabic and Hindi, a summary table, and a footer and header in the page margins. 2 pages, 505 KB of HTML with its fonts and images inlined.

| Engine | Layout | Text | Ready: median | Ready: 95th percentile | Cold: median | Pages | PDF size | Used by PHP and what it started |
| --- | --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| PlutoBook | matches, 97% | 100% | 30.5 ms | 31.8 ms | 62.3 ms | 2 | 57 KB | 27 MB |
| Gotenberg 8 | matches, 100% | 100% | 130 ms | 138 ms | 142 ms | 2 | 95 KB | 12 MB |
| Chrome via chrome-php (kept running) | matches, 100% | 100% | 32.3 ms | 34.5 ms | 206 ms | 2 | 106 KB | 372 MB |
| Chrome command line (one process per PDF) | matches, 100% | 100% | 231 ms | 253 ms | 235 ms | 2 | 106 KB | 196 MB |
| wkhtmltopdf 0.12.6 via Snappy | broken, 33% | 85% | 274 ms | 282 ms | 278 ms | 2 | 51 KB | 49 MB |
| Dompdf 3 (same HTML) | broken, 23% | 94% | 101 ms | 107 ms | 120 ms | 3 | 47 KB | 48 MB |
| mPDF 8 (same HTML) | broken, 0% | 89% | 467 ms | 478 ms | 500 ms | 7342 | 4 MB | 816 MB |
| TCPDF 6 writeHTML() (same HTML) | broken, 15% | 89% | 60.8 ms | 62.7 ms | 81.4 ms | 4 | 122 KB | 29 MB |

![Page 1 of Multilingual letter from every engine](contact-letter-page-1.png)

![Page 2 of Multilingual letter from every engine](contact-letter-page-2.png)

### Shipping label

A 4 × 6 inch shipping label with big condensed type, a monospace font, thick rules, a barcode, a QR code and a packing list, all on one page. 1 page, 147 KB of HTML with its fonts and images inlined.

| Engine | Layout | Text | Ready: median | Ready: 95th percentile | Cold: median | Pages | PDF size | Used by PHP and what it started |
| --- | --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| PlutoBook | matches, 100% | 100% | 17.6 ms | 19.0 ms | 41.2 ms | 1 | 43 KB | 21 MB |
| Gotenberg 8 | matches, 100% | 100% | 103 ms | 106 ms | 120 ms | 1 | 51 KB | 10 MB |
| Chrome via chrome-php (kept running) | matches, 100% | 100% | 13.5 ms | 14.6 ms | 171 ms | 1 | 56 KB | 316 MB |
| Chrome command line (one process per PDF) | matches, 100% | 100% | 198 ms | 216 ms | 202 ms | 1 | 56 KB | 185 MB |
| wkhtmltopdf 0.12.6 via Snappy | broken, 48% | 100% | 260 ms | 269 ms | 268 ms | 2 | 35 KB | 32 MB |
| Dompdf 3 (same HTML) | broken, 39% | 99% | 59.6 ms | 68.2 ms | 75.2 ms | 2 | 42 KB | 40 MB |
| mPDF 8 (same HTML) | broken, 38% | 99% | 27.5 ms | 29.4 ms | 66.8 ms | 2 | 26 KB | 69 MB |
| TCPDF 6 writeHTML() (same HTML) | failed | failed | failed | failed | failed | failed | failed | failed |

![Page 1 of Shipping label from every engine](contact-label-page-1.png)

### SEPA payment slip

A one-page payment notice with a tear-off SEPA transfer slip: a boxed IBAN, tinted form fields, a dashed cut line and an EPC ("GiroCode") QR code. 1 page, 185 KB of HTML with its fonts and images inlined.

| Engine | Layout | Text | Ready: median | Ready: 95th percentile | Cold: median | Pages | PDF size | Used by PHP and what it started |
| --- | --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| PlutoBook | close, 88% | 100% | 16.2 ms | 18.3 ms | 41.4 ms | 2 | 52 KB | 21 MB |
| Gotenberg 8 | matches, 100% | 100% | 108 ms | 112 ms | 122 ms | 1 | 70 KB | 10 MB |
| Chrome via chrome-php (kept running) | matches, 100% | 100% | 20.5 ms | 22.6 ms | 175 ms | 1 | 84 KB | 361 MB |
| Chrome command line (one process per PDF) | matches, 100% | 100% | 216 ms | 236 ms | 227 ms | 1 | 84 KB | 189 MB |
| wkhtmltopdf 0.12.6 via Snappy | broken, 29% | 100% | 265 ms | 274 ms | 272 ms | 1 | 43 KB | 40 MB |
| Dompdf 3 (same HTML) | broken, 13% | 100% | 116 ms | 126 ms | 131 ms | 4 | 52 KB | 49 MB |
| mPDF 8 (same HTML) | broken, 0% | 92% | 239 ms | 252 ms | 276 ms | 2712 | 1 MB | 183 MB |
| TCPDF 6 writeHTML() (same HTML) | broken, 6% | 94% | 48.9 ms | 52.4 ms | 73.8 ms | 3 | 111 KB | 26 MB |

![Page 1 of SEPA payment slip from every engine](contact-payment-slip-page-1.png)

### Service agreement

A three-page service agreement on US Letter with numbered clauses, justified text, a fee table, page numbers and initials in the margins, and a signature block kept on one page. 3 pages, 418 KB of HTML with its fonts and images inlined.

| Engine | Layout | Text | Ready: median | Ready: 95th percentile | Cold: median | Pages | PDF size | Used by PHP and what it started |
| --- | --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| PlutoBook | close, 89% | 100% | 17.1 ms | 17.6 ms | 42.7 ms | 3 | 49 KB | 31 MB |
| Gotenberg 8 | matches, 100% | 100% | 121 ms | 136 ms | 128 ms | 3 | 71 KB | 11 MB |
| Chrome via chrome-php (kept running) | matches, 100% | 100% | 30.2 ms | 31.7 ms | 188 ms | 3 | 85 KB | 361 MB |
| Chrome command line (one process per PDF) | matches, 100% | 100% | 217 ms | 225 ms | 224 ms | 3 | 85 KB | 194 MB |
| wkhtmltopdf 0.12.6 via Snappy | broken, 41% | 96% | 268 ms | 270 ms | 274 ms | 3 | 50 KB | 49 MB |
| Dompdf 3 (same HTML) | broken, 30% | 17% | 87.5 ms | 98.1 ms | 110 ms | 6 | 30 KB | 39 MB |
| mPDF 8 (same HTML) | broken, 27% | 95% | 77.6 ms | 79.2 ms | 113 ms | 9 | 46 KB | 134 MB |
| TCPDF 6 writeHTML() (same HTML) | broken, 24% | 95% | 50.5 ms | 51.4 ms | 71.3 ms | 5 | 167 KB | 28 MB |

![Page 1 of Service agreement from every engine](contact-contract-page-1.png)

![Page 2 of Service agreement from every engine](contact-contract-page-2.png)

## What it took to get each engine working

### PlutoBook

- Install with PIE or a deb/rpm package; nothing else runs beside PHP.
- It is a native extension: the build must match the PHP minor version and thread-safety mode, and installing it needs root or a host that offers it. The PHP libraries here install with Composer alone.
- It can't lay out CSS Grid yet. The WHMCS stylesheet uses Grid in 7 rules, so the fixture swaps them for flexbox; Chrome draws both versions the same.
- PlutoBook 0.21 doesn't draw CSS gradients (linear-gradient(), radial-gradient()) or more than one background layer, and the documents use them, so those backgrounds are missing. It shows most on the ticket, whose white text sits on a dark gradient, and on the report's title band. The ticket's "2026" is transparent text that shows a gradient through its letters (background-clip: text), so that word is missing, which is the 1% its text score lacks.
- Its page breaks don't always fall where Chrome's do: on the report it leaves section headings at the foot of a page, and on the payment slip the tear-off slip moves to a second page.
- It didn't hyphenate the contract (hyphens: auto) where Chrome did, so its lines break differently.
- Its text sits about 0.35 mm lower than Chrome's, so it matches by layout rather than pixel for pixel.
- The documents' @page rules set the paper and margins, so the adapter passes no options.

### Gotenberg 8

- A separate service to deploy, monitor and keep updated; every PDF is an HTTP request that uploads the whole HTML (430 KB for the invoice).
- gotenberg-php needs a PSR-18 HTTP client (Guzzle here), and version 3.9 needs PHP 8.3 or newer.
- Needs preferCssPageSize, printBackground and zero margins, as the WHMCS addon sets them, or Chromium uses Letter paper with its own margins and drops background colours.

### Chrome via chrome-php (kept running)

- chrome-php needs PHP's sockets extension.
- The app has to start the browser, reuse it across PDFs and close it; a crashed or stuck browser is the app's problem.
- The adapter keeps one tab for every PDF. Opening and closing a tab per PDF made Page::close() time out after about 20 PDFs on three of the documents.
- Same print options as Gotenberg: preferCSSPageSize, printBackground and zero margins.

### Chrome command line (one process per PDF)

- Starts a whole browser for every PDF; the HTML has to go through a temporary file.
- Needs --no-pdf-header-footer, or Chrome prints the date, title and file path on every page.

### wkhtmltopdf 0.12.6 via Snappy

- The project was archived in January 2023; its WebKit dates from about 2012.
- No flexbox and no woff2 web fonts: flexbox layouts stack, and embedded fonts fall back to DejaVu Sans.
- Ignores @page, so each document's paper size and margins are passed as command-line options.

### Dompdf 3 (same HTML)

- CSS 2.1 plus parts of CSS 3: no flexbox or grid, so flexbox layouts stack.
- Reads only TrueType fonts, so it skips woff2 web fonts and falls back to the generic family. The adapter maps sans-serif, serif and monospace to the DejaVu fonts that ship with Dompdf; otherwise they are the core PDF fonts, and letters outside Latin-1 print as "?".
- Applies the styles of @page margin boxes to the whole document: on the contract, a text-transform: uppercase meant for the running header sets every letter in capitals, which the text score counts as wrong text.

### mPDF 8 (same HTML)

- Refuses to start without mbstring's regex functions, which need the Oniguruma library.
- No flexbox: on the invoice it set one letter per line and produced over a thousand pages.
- Ignores @font-face. The adapter turns on autoScriptToLang and autoLangToFont, so mPDF picks its bundled fonts by script; your own fonts have to be registered in its fontdata settings.
- Prints on A4 whatever the @page rule says, so each document's paper size and margins are set in code.
- Needs a writable tempDir.

### TCPDF 6 writeHTML() (same HTML)

- Packagist lists TCPDF 6 as a deprecated legacy engine and points to tc-lib-pdf.
- writeHTML() reads a small subset of HTML and CSS: no flexbox, no web fonts, little of the stylesheet.
- Ignores @page, so each document's paper size and margins are set in code. The adapter uses DejaVu Sans, which ships with TCPDF, for text beyond Latin-1.
- Prints a header rule on every page unless setPrintHeader(false) is called, adds a hidden "Powered by TCPDF" link to the last page, and raises a deprecation notice on first use.
- Stops the whole script on an SVG image given as a data: URI: it reads the type as svg+xml rather than svg, treats the SVG as a bitmap and calls die(). That is why the shipping label fails.
- Failed on the Shipping label: stopped without a PDF: TCPDF ERROR: [Image] Unable to get the size of the image

### Dompdf 3, template rewritten *port*

- No flexbox, grid or box-sizing: the layout is rebuilt from nested tables and inline blocks, with the column widths worked out in millimetres in the template.
- Reads only TrueType fonts, and the font and logo folders must be listed in chroot. When chroot misses the fonts, text silently falls back to Times and č, ć and đ print as "?".
- Line heights come out 26% too tall until fontHeightRatio matches the font's metrics (1 / 1.15 for Liberation Sans); the option's docs don't say how to choose it.
- A weight other than normal or bold, such as the title's 300, switches the text to Times-Bold.
- fontDir and fontCache default to the vendor folder, so both have to be set. Font lookups are cached for the whole process, across Dompdf instances.
- Problems go only to the global $_dompdf_warnings array: no exception and no PHP warning.
- Draws the logo flattened onto white (assets/logo-flat.png). With the original RGBA PNG and no imagick, Dompdf spends about 55 ms of every render splitting the alpha channel in PHP.

### TCPDF 6, drawn with its API *port*

- No layout engine: every position, width and line height is worked out by hand in millimetres from the template's CSS.
- No keep-together and no repeated table header: each row and block is measured with getStringHeight(), and the page break and the header after it are written by hand.
- Fonts have to be converted with addTTFfont() into PHP files that TCPDF includes, so the cache folder holds executable code. It names them after the file, not the family, and the output folder needs a trailing slash.
- Font, colour, line spacing, letter spacing (in mm, not em) and cell padding are document-wide state that every block sets and resets; MultiCell justifies text by default.
- Adds a hidden "Powered by TCPDF" link to the last page, which only a subclass can turn off.
- Errors print HTML and call die(), so they can't be caught unless K_TCPDF_THROW_EXCEPTION_ERROR is defined before TCPDF loads; a missing image is skipped without a warning.
- No kerning, so some lines come out up to 0.5 mm wider than in Chrome.
- Draws the logo flattened onto white (assets/logo-flat.png). With the original RGBA PNG and no imagick, TCPDF needs gd and spends about 35 ms of every render splitting the alpha channel in PHP.

## How it was measured

- Each engine runs in its own fresh `php` process that loads only the PHP modules it needs, so no engine shares memory, caches or a browser with another. Engines run one after another; the load average when the run started is in the table below.
- Cold starts leave out starting the Gotenberg container (231 ms until its health check answered): it runs as a service before the first PDF. Chromium inside it starts with the first PDF, which falls in the untimed warm-up renders. Cold starts include starting Chrome for the chrome-php engine.
- wkhtmltopdf runs inside a container through `docker exec`, which adds about 34 ms to each of its renders.
- wkhtmltopdf, mPDF and TCPDF's `writeHTML()` don't take the paper size and margins from `@page`, so they get each document's from its `document.json`. Dompdf, mPDF and TCPDF use the Unicode fonts they ship with for text the documents' own fonts can't give them.
- The layout score rasterizes up to eight pages of both PDFs in grey at 30 dpi and treats pixels darker than 200/255 as ink. It is the F1 score of the two ink sets, where a pixel matches when the other PDF has ink within one pixel (about 0.85 mm). A missing page counts as blank.
- PHP runs without opcache for every engine. With opcache, as under PHP-FPM, the pure-PHP libraries would skip compiling their code on each cold start, so their cold numbers are pessimistic. Warm numbers are unaffected.

|  | Detail |
| --- | --- |
| date | 2026-11-29 |
| cpu | AMD Ryzen 9 9950X 16-Core Processor, 32 threads |
| os | Linux 7.3.6-300.vanilla.fc44.x86_64 |
| load average at start | 2.92 |
| container engine | docker |
| php | 8.4.28 NTS, no opcache |
| plutobook | extension 0.1.0-dev built from this repository, PlutoBook 0.21.0 |
| chrome | Google Chrome 158.0.8127.88 |
| wkhtmltopdf | wkhtmltopdf 0.12.6.1 (with patched qt) |
| gotenberg image | docker.io/gotenberg/gotenberg:8.40.0 |
| gotenberg start | 231 ms |
| container exec overhead | 34 ms |
| chrome-php/chrome | v1.16.3 |
| dompdf/dompdf | v3.1.6 |
| gotenberg/gotenberg-php | v3.9.0 |
| guzzlehttp/guzzle | 8.6.0 |
| knplabs/knp-snappy | v1.7.3 |
| mpdf/mpdf | v8.3.1 |
| tecnickcom/tcpdf | 6.11.4 |
| reference | Gotenberg 8.40.0 with Chromium 156 |

## Reproduce

```sh
scripts/build-php 8.4.28 && scripts/build-plutobook && scripts/build-extension 8.4.28
bench/compare/setup 8.4.28
bench/compare/run 8.4.28 --save --docs
```

