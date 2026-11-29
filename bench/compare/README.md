# Comparison bench

How does PlutoBook compare with the other ways PHP apps make PDFs? This bench
renders seven everyday documents with each of them and reports how fast each
one is, how much code and setup it needs, and whether the PDF looks right.
The public summary is the [Benchmarks](../../docs/benchmarks.md) page on
php.plutobook.dev, and every number from the latest saved run is in
[results/RESULTS.md](results/RESULTS.md).

## The documents

| Document | What it tests |
| --- | --- |
| [Invoice](documents/invoice/) | Oblak's WHMCS invoice: flexbox columns, a line-item table, Serbian text |
| [Report](documents/report/) | several A4 pages, running header and footer, a long table, SVG charts |
| [Ticket](documents/ticket/) | a custom page size, gradients, rotated text, a QR code and a barcode |
| [Letter](documents/letter/) | Latin, Cyrillic, Arabic (right to left) and Devanagari in one letter |
| [Shipping label](documents/label/) | a 4 × 6 inch label, condensed type, barcodes, a packing list |
| [Payment slip](documents/payment-slip/) | a SEPA transfer slip with an EPC QR code and boxed fields |
| [Contract](documents/contract/) | US Letter, numbered clauses, hyphenation, page numbers, signatures |

They are written for Chrome the way a web developer writes HTML for print, and
nobody adjusted them for any engine. They leave out CSS Grid and JavaScript,
which PlutoBook doesn't support yet. The invoice is the one WHMCS sends, with
its 7 Grid rules swapped for flexbox; Chrome draws both the same.

For each document, the pinned Gotenberg (Chrome) makes the reference PDF with
the options WHMCS uses, and every engine's PDF is compared with it.

## What it compares

| Engine | How PHP uses it |
| --- | --- |
| PlutoBook | this extension, inside PHP |
| Gotenberg 8 | an HTTP service in a container, through `gotenberg/gotenberg-php` |
| Chrome, kept running | `chrome-php/chrome` drives one browser for all PDFs |
| Chrome, one process per PDF | `google-chrome --headless --print-to-pdf` |
| wkhtmltopdf 0.12.6 | `knplabs/knp-snappy`, with the binary in a container |
| Dompdf, mPDF, TCPDF | each library's HTML entry point, given the same HTML |
| Dompdf port, TCPDF port | the invoice rebuilt for each library from `invoice.json` |

Each engine is one small class in [src/Engines/](src/Engines/), written the
way you would write it in an app. Its line count is the "code you write" in
the report. The two ports show how much code it takes to get a proper invoice
out of Dompdf and TCPDF, which can't lay out the HTML; they run on the invoice
only.

## Run it

You need the checkout's private PHP 8.3 or newer with the extension built,
Docker or Podman, Chrome or Chromium, Poppler and, for the page pictures,
ImageMagick.

```sh
scripts/build-php 8.4.28 && scripts/build-plutobook && scripts/build-extension 8.4.28
bench/compare/setup 8.4.28
bench/compare/run 8.4.28 --save --docs
```

`setup` builds the PHP modules the other engines need (mbstring with
Oniguruma, gd, curl and sockets) into `.local/bench/`, installs their Composer
packages, fetches the documents' web fonts and Liberation Sans for the ports,
pulls Gotenberg and builds a wkhtmltopdf image. Every download is checked
against [sources.sha256](sources.sha256). Apart from about 2.9 GB of container
images, everything stays inside the checkout. To remove the images later:

```sh
docker rmi docker.io/gotenberg/gotenberg:8.40.0 $(docker images -q 'localhost/pdf-bench-wkhtmltopdf')
```

`run` starts the two containers, builds each document into one self-contained
HTML file, makes its reference with Gotenberg, renders it with every engine,
and writes the PDFs, page pictures, `results.json` and `RESULTS.md` to a new
folder under `artifacts/bench/compare/`. It removes the containers and any
Chrome it started when it finishes or when you press Ctrl-C. A full run takes
about 10 to 15 minutes.

| Option | Effect |
| --- | --- |
| `--runs N` | timed renders per engine and document once it's warmed up (default 50) |
| `--cold N` | fresh processes per engine and document for the cold start (default 5) |
| `--only plutobook,gotenberg` | run only these engines |
| `--documents ticket,label` | run only these documents |
| `--save` | also copy the report and page pictures to `bench/compare/results/` |
| `--docs` | also rewrite `docs/benchmarks.md` and `docs/assets/benchmarks/` (needs a full run) |

`CONTAINER_ENGINE` picks `docker` or `podman` during setup, and
`CHROME_BINARY` points at another Chrome or Chromium.

`bench/compare/bench.php selftest --out DIR` checks the bench's own
measuring code.

## Working on a document

Each folder in [documents/](documents/) holds `index.html`, its stylesheet and
images, `document.json` (title, paper size and margins in millimetres, the same
as its `@page` rule) and `about.md` (one sentence for the docs page). Link fonts
with `<link rel="stylesheet" href="/fonts/inter.css">`; the files in
[documents/fonts/](documents/fonts/) list what's available. To preview one in
Chrome:

```sh
.local/bench/8.4.28/php bench/compare/bench.php build --out /tmp/preview --documents ticket
google-chrome --headless --no-pdf-header-footer --print-to-pdf=/tmp/ticket.pdf \
  file:///tmp/preview/documents/ticket.html
```

[documents/codes.php](documents/codes.php) regenerates the QR codes and
barcodes.

## Adding an engine

Write a class in `src/Engines/` that implements `PdfBench\HtmlRenderer` (or
`PdfBench\InvoiceRenderer` for a port), and add an entry to
[src/Registry.php](src/Registry.php) with what it needs and any problems you
hit setting it up. Those notes go into the report.

[DESIGN.md](DESIGN.md) and [DESIGN-documents.md](DESIGN-documents.md) explain
what the bench measures and why.
