# Benchmarks

How does PlutoBook compare with the other ways PHP apps make PDFs? We rendered 7 everyday documents, from an invoice to a shipping label, with PlutoBook, Gotenberg, Chrome, wkhtmltopdf, Dompdf, mPDF and TCPDF, and compared each PDF with the one Chrome makes. The numbers below come from one run on 2026-11-29 (AMD Ryzen 9 9950X 16-Core Processor, 32 threads). You can [repeat the run](https://github.com/oblakhost/php-plutobook/tree/master/bench/compare) with a few commands.

## In short

- PlutoBook's PDFs look like Chrome's on 3 of 7 documents; *What each engine needs* lists the differences we found. Once loaded, it takes 17.6 ms per PDF, against 32.3 ms for Chrome via chrome-php (kept running) and 121 ms for Gotenberg 8.
- Gotenberg 8, Chrome via chrome-php (kept running) and Chrome command line (one process per PDF) match Chrome on every document, as they use Chrome; they need Chrome or a Chrome service next to PHP.
- wkhtmltopdf 0.12.6 via Snappy, Dompdf 3 (same HTML), mPDF 8 (same HTML) and TCPDF 6 writeHTML() (same HTML) didn't look like Chrome on any document: they can't lay out flexbox, and some can't load web fonts.
- Rewritten by hand for Dompdf, the invoice looks right and takes 42.1 ms per PDF, but the rewrite is 225 lines of code for that one document.
- Rewritten by hand for TCPDF, the invoice looks right and takes 8.0 ms per PDF, but the rewrite is 338 lines of code for that one document.

## What was left out

PlutoBook doesn't support CSS Grid or JavaScript yet (see [Limitations](limitations.md)), so the documents don't use them. Everything else in them is ordinary CSS for print: flexbox, tables, running headers and footers, page numbers, web fonts, SVG, gradients and right-to-left text. They were written for Chrome and not adjusted for any engine, so where an engine falls short, its notes below say why. The invoice is the one Oblak's WHMCS sends, with its 7 Grid rules swapped for flexbox.

The reference for each document is the PDF that Gotenberg 8.40.0 with Chromium 156 makes of it, with the options WHMCS uses. So Gotenberg matches the reference by definition. The two other Chrome engines use the Chrome installed on the test machine, and match it on their own.

## Summary

| Engine | Looks like Chrome | Letters intact | One PDF, ready | From a cold start | Memory | Code you write |
| --- | --- | ---: | ---: | ---: | ---: | ---: |
| PlutoBook | 3 of 7 | 99% | 17.6 ms | 42.1 ms | 33 MB | 15 lines * |
| Gotenberg 8 | 7 of 7 | 100% | 121 ms | 132 ms | 938 MB | 26 lines |
| Chrome via chrome-php (kept running) | 7 of 7 | 100% | 32.3 ms | 201 ms | 460 MB | 34 lines |
| Chrome command line (one process per PDF) | 7 of 7 | 100% | 225 ms | 235 ms | 224 MB | 32 lines |
| wkhtmltopdf 0.12.6 via Snappy | 0 of 7 | 26% | 268 ms | 274 ms | 143 MB | 27 lines |
| Dompdf 3 (same HTML) | 0 of 7 | 17% | 101 ms | 120 ms | 87 MB | 24 lines |
| mPDF 8 (same HTML) | 0 of 7 | 89% | 237 ms | 272 ms | 816 MB | 29 lines |
| TCPDF 6 writeHTML() (same HTML) | 0 of 7 | 89% | 55.6 ms | 77.6 ms | 96 MB | 21 lines |
| Dompdf 3, template rewritten *port* | 1 of 1 | 100% | 42.1 ms | 60.9 ms | 37 MB | 225 lines |
| TCPDF 6, drawn with its API *port* | 1 of 1 | 100% | 8.0 ms | 28.7 ms | 19 MB | 338 lines |

- **Looks like Chrome**: documents whose pages match the Chrome reference closely (a layout score of 95% or more, see below).
- **Letters intact**: how many of the reference's letters, digits and signs come out of the PDF as text, on the engine's worst document, counted wherever they are. Missing or wrong letters lower it; so do letters a PDF reader can't turn back into text, and letters in the wrong case. It doesn't check that words and amounts keep their letters in order: 27,00 in place of 72,00 still counts as intact.
- **One PDF, ready**: the typical time per document once the engine is loaded. **From a cold start**: a new PHP process that loads the engine, starts Chrome if it needs one, and writes one PDF.
- **Memory**: the most that PHP, everything it started and the engine's container used at once.
- **Code you write**: the lines in each engine's adapter. Engines marked *port* draw the invoice from its data instead of the HTML, and ran on the invoice only.
- \* PlutoBook also needed 7 CSS Grid rules swapped for flexbox in the template.

## Time per document

The median time for one PDF once the engine is loaded.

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

## How close each PDF is to Chrome's

The layout score compares where ink lands on each page with Chrome's PDF. 100% is identical, 95% or more looks the same to a reader, and below about 50% the layout is broken.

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

## The documents

Each picture shows the first page from Chrome (the reference) and from every engine.

### Invoice

Oblak's two-page WHMCS invoice in Serbian: flexbox columns, a line-item table, and a payment block that must stay on one page.

![First page of the Invoice from every engine](assets/benchmarks/invoice.webp)

### Operations report

A six-page monthly report with a running header, "Page X of Y" in the footer, KPI tiles, a two-column summary, SVG charts and a long table that repeats its header on each page.

![First page of the Operations report from every engine](assets/benchmarks/report.webp)

### Event ticket

A full-bleed festival ticket, 210 × 80 mm, with a gradient background, display fonts, rounded corners, a tear line, rotated text, a QR code and a barcode.

![First page of the Event ticket from every engine](assets/benchmarks/ticket.webp)

### Multilingual letter

A two-page business letter in English with samples in Serbian Cyrillic, right-to-left Arabic and Hindi, a summary table, and a footer and header in the page margins.

![First page of the Multilingual letter from every engine](assets/benchmarks/letter.webp)

### Shipping label

A 4 × 6 inch shipping label with big condensed type, a monospace font, thick rules, a barcode, a QR code and a packing list, all on one page.

![First page of the Shipping label from every engine](assets/benchmarks/label.webp)

### SEPA payment slip

A one-page payment notice with a tear-off SEPA transfer slip: a boxed IBAN, tinted form fields, a dashed cut line and an EPC ("GiroCode") QR code.

![First page of the SEPA payment slip from every engine](assets/benchmarks/payment-slip.webp)

### Service agreement

A three-page service agreement on US Letter with numbered clauses, justified text, a fee table, page numbers and initials in the margins, and a signature block kept on one page.

![First page of the Service agreement from every engine](assets/benchmarks/contract.webp)

## What each engine needs

### PlutoBook

- Needs the plutobook PHP extension (a self-contained module of about 12 MB per PHP version).
- Runs inside PHP: install the extension, and nothing else runs next to it.
- Doesn't draw CSS gradients yet, so the ticket, the report's title band and the payment slip's tinted fields lose their backgrounds.
- Breaks pages differently from Chrome on the report and the payment slip, and didn't hyphenate the contract.
- Can't lay out CSS Grid yet, so the invoice's 7 Grid rules were swapped for flexbox.

### Gotenberg 8

- Needs a Gotenberg service (2.4 GB container image with Chromium and LibreOffice).
- Made the reference PDFs, so it matches them by definition.
- Runs as a separate service, a 2.4 GB container, that PHP calls over HTTP for every PDF.

### Chrome via chrome-php (kept running)

- Needs Chrome or Chromium installed on the server.
- Drives a Chrome that stays running between PDFs; the app has to start it, reuse it and close it.
- Needs Chrome on the server and PHP's sockets extension. Closing a tab after each PDF hung after about 20 PDFs, so it reuses one tab.

### Chrome command line (one process per PDF)

- Needs Chrome or Chromium installed on the server.
- Starts a whole Chrome for every PDF: the simplest code, and the slowest way to use Chrome.

### wkhtmltopdf 0.12.6 via Snappy

- Needs the wkhtmltopdf binary with patched Qt (run in a container here).
- Archived in 2023, with a WebKit from about 2012: no flexbox and no web fonts, so these layouts fall apart.
- Ignores the page size and margins in the CSS, so they have to be passed as options.

### Dompdf 3 (same HTML)

- Needs PHP's mbstring and dom extensions, and gd for PNG images.
- Pure PHP, but no flexbox, so these layouts stack, and it reads only TrueType fonts.
- Applied the style of the page header to the whole contract, so it came out in capitals.

### mPDF 8 (same HTML)

- Needs PHP's mbstring extension with regular expressions (Oniguruma) and gd.
- Pure PHP, but no flexbox and no web fonts: on the invoice it set one letter per line over 1,297 pages.
- Needs mbstring with regular expressions, which in turn needs the Oniguruma library.

### TCPDF 6 writeHTML() (same HTML)

- Needs PHP's curl extension (required since TCPDF 6.8), and gd or imagick for PNGs with alpha.
- Reads only a small part of HTML and CSS, and its author marks this version as deprecated.
- Stopped the whole script on the shipping label's SVG barcode.
- Failed on the Shipping label: stopped without a PDF: TCPDF ERROR: [Image] Unable to get the size of the image

### Dompdf 3, template rewritten *port*

- Needs PHP's mbstring and dom extensions, gd for PNG images, and TTF copies of the fonts.
- The invoice rebuilt with tables for Dompdf: a template and code written for this one document, plus font and line-height tuning.

### TCPDF 6, drawn with its API *port*

- Needs PHP's curl extension, and TTF copies of the fonts.
- The invoice drawn by hand with TCPDF's API: code that places every line and page break, for one document.

The [full results](https://github.com/oblakhost/php-plutobook/blob/master/bench/compare/results/RESULTS.md) have every number, the memory of each engine, pictures of the second pages and detailed notes on setting each engine up.

## How it was measured

Each engine ran in its own PHP process and rendered each document 50 times after 3 untimed renders; cold starts are the median of 5 new processes per document. Results depend on the machine, so compare engines with each other rather than reading the times as absolute.

- Cold starts leave out starting the Gotenberg container (231 ms until it answered): it runs as a service before the first PDF. Chromium inside it starts with the first PDF, which falls in the untimed warm-up renders. For chrome-php, cold starts include starting Chrome.
- wkhtmltopdf ran inside a container through `docker exec`, which adds about 34 ms to each of its PDFs.
- PHP ran without opcache. With opcache, as under PHP-FPM, the pure-PHP libraries would skip compiling their code on each cold start, so their cold-start times are on the slow side.

|  | Detail |
| --- | --- |
| date | 2026-11-29 |
| cpu | AMD Ryzen 9 9950X 16-Core Processor, 32 threads |
| os | Linux 7.3.6-300.vanilla.fc44.x86_64 |
| container engine | docker |
| php | 8.4.28 NTS, no opcache |
| plutobook | extension 0.1.0-dev built from this repository, PlutoBook 0.21.0 |
| chrome | Google Chrome 158.0.8127.88 |
| wkhtmltopdf | wkhtmltopdf 0.12.6.1 (with patched qt) |
| gotenberg image | docker.io/gotenberg/gotenberg:8.40.0 |
| chrome-php/chrome | v1.16.3 |
| dompdf/dompdf | v3.1.6 |
| gotenberg/gotenberg-php | v3.9.0 |
| guzzlehttp/guzzle | 8.6.0 |
| knplabs/knp-snappy | v1.7.3 |
| mpdf/mpdf | v8.3.1 |
| tecnickcom/tcpdf | 6.11.4 |
| reference | Gotenberg 8.40.0 with Chromium 156 |

To repeat the run on your machine, from a checkout of this repository:

```sh
scripts/build-php 8.4.28 && scripts/build-plutobook && scripts/build-extension 8.4.28
bench/compare/setup 8.4.28
bench/compare/run 8.4.28 --save --docs
```

The documents use fonts from [Fontsource](https://fontsource.org) under the SIL Open Font License: Inter, Bricolage Grotesque, Noto Sans, Noto Sans Arabic, Noto Sans Devanagari, Barlow Condensed, JetBrains Mono, IBM Plex Sans, IBM Plex Mono and Source Serif 4. The invoice embeds Liberation Sans, also under the SIL Open Font License.
